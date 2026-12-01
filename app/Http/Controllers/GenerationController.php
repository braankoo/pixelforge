<?php

namespace App\Http\Controllers;

use App\Enums\GenerationStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Http\Requests\StoreGenerationRequest;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pricing\CostCalculator;
use App\Pricing\PricingSource;
use App\Services\Billing\Ledger;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function __construct(
        private readonly PricingSource $pricing,
        private readonly CostCalculator $costs,
    ) {}

    public function index(Request $request): Response
    {
        $generations = $request->user()->generations()->latest()->paginate(12);

        return Inertia::render('Generations/Index', [
            'generations' => $generations->through(fn (Generation $g) => $g->toFrontend()),
        ]);
    }

    public function create(Request $request): Response
    {
        $from = $request->filled('from')
            ? $request->user()->generations()->find($request->query('from'))
            : null;

        return Inertia::render('Generate', [
            'options' => [
                'sizes' => config('pixelforge.sizes'),
                'qualities' => config('pixelforge.qualities'),
                'maxReferenceImages' => config('pixelforge.max_reference_images'),
                'maxPromptLength' => config('pixelforge.max_prompt_length'),
            ],
            'initial' => $from?->only(['prompt', 'size', 'quality', 'reference_images']),
        ]);
    }

    public function estimate(Request $request): JsonResponse
    {
        $input = $request->validate([
            'prompt_length' => ['required', 'integer', 'min:0', 'max:'.config('pixelforge.max_prompt_length')],
            'size' => ['required', Rule::in(config('pixelforge.sizes'))],
            'quality' => ['required', Rule::in(config('pixelforge.qualities'))],
            'reference_images' => ['required', 'integer', 'min:0', 'max:'.config('pixelforge.max_reference_images')],
        ]);

        $estimate = $this->costs->estimate(
            $this->pricing->current(),
            $input['prompt_length'],
            $input['size'],
            $input['quality'],
            $input['reference_images'],
        );

        return response()->json([
            ...$estimate->toArray(),
            'affordable' => $request->user()->balance_nanos >= $estimate->max,
        ]);
    }

    public function store(StoreGenerationRequest $request, Ledger $ledger): RedirectResponse
    {
        $input = $request->validated();
        $user = $request->user();

        $estimate = $this->costs->estimate(
            $this->pricing->current(),
            mb_strlen($input['prompt']),
            $input['size'],
            $input['quality'],
            count($input['reference_images']),
        );

        try {
            $generation = DB::transaction(function () use ($user, $input, $estimate, $ledger) {
                $ledger->lockBalance($user->id);

                $generation = $user->generations()->create([
                    ...$input,
                    'status' => GenerationStatus::Pending,
                    'estimate_min_nanos' => $estimate->min,
                    'estimate_nanos' => $estimate->expected,
                    'estimate_max_nanos' => $estimate->max,
                ]);

                $ledger->hold($generation);

                return $generation;
            });
        } catch (InsufficientCredits) {
            return back()->withErrors([
                'credits' => 'This generation can cost up to '.Money::format($estimate->max)
                    .' and your balance is '.Money::format($user->fresh()->balance_nanos).'. Buy credits to continue.',
            ]);
        }

        SubmitGeneration::dispatch($generation);

        return to_route('generations.index')->with('success', 'Generation submitted. Up to '.Money::format($estimate->max).' is reserved until it finishes.');
    }
}

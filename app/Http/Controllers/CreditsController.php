<?php

namespace App\Http\Controllers;

use App\Models\LedgerEntry;
use App\Services\Billing\Ledger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreditsController extends Controller
{
    public function index(Request $request): Response
    {
        $entries = $request->user()->ledgerEntries()->with('generation:id,prompt')->latest('id')->paginate(25);

        return Inertia::render('Credits', [
            'packs' => config('pixelforge.credit_packs'),
            'purchaseId' => (string) Str::uuid(),
            'entries' => $entries->through(fn (LedgerEntry $entry) => [
                'id' => $entry->id,
                'type' => $entry->type->value,
                'amount' => Money::format($entry->amount_nanos),
                'is_credit' => $entry->amount_nanos >= 0,
                'generation' => $entry->generation ? [
                    'id' => $entry->generation->id,
                    'prompt' => Str::limit($entry->generation->prompt, 60),
                ] : null,
                'created_at' => $entry->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $input = $request->validate([
            'pack' => ['required', 'integer', Rule::in(config('pixelforge.credit_packs'))],
            'purchase_id' => ['required', 'uuid'],
        ]);

        $ledger->purchase($request->user(), $input['pack'] * Money::NANOS_PER_USD, $input['purchase_id']);

        return back()->with('success', 'Added '.Money::format($input['pack'] * Money::NANOS_PER_USD).' in credits.');
    }
}

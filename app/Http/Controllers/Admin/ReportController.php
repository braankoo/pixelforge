<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GenerationStatus;
use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Pixelforge\DTO\UsageReportDTO;
use App\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ReportController extends Controller
{
    private const MAX_DAYS = 92;

    public function __invoke(Request $request, PixelforgeClient $pixelforge): Response
    {
        $input = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $end = CarbonImmutable::parse($input['end_date'] ?? 'today', 'UTC')->startOfDay();
        $start = CarbonImmutable::parse($input['start_date'] ?? $end->subDays(29), 'UTC')->startOfDay();
        $start = $start->max($end->subDays(self::MAX_DAYS - 1));

        $rows = $this->ourCostsByDayAndUser($start, $end);
        [$usage, $usageError] = $this->pixelforgeUsage($pixelforge, $start, $end);

        return Inertia::render('Admin/Report', [
            'range' => ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()],
            'rows' => $rows->map(fn ($row) => [
                'date' => $row->day,
                'user' => ['id' => $row->user_id, 'name' => $row->name, 'email' => $row->email],
                'generations' => (int) $row->generations,
                ...$this->money((int) $row->charged, (int) $row->provider_cost),
            ])->values(),
            'days' => $this->dailyComparison($rows, $usage, $start, $end),
            'totals' => [
                'generations' => (int) $rows->sum('generations'),
                ...$this->money((int) $rows->sum('charged'), (int) $rows->sum('provider_cost')),
                'pixelforge_cost' => $usage === null ? null : Money::format($usage->total->costNanos, 9),
            ],
            'usageError' => $usageError,
        ]);
    }

    private function ourCostsByDayAndUser(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Generation::query()
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->where('generations.status', GenerationStatus::Succeeded)
            ->where('generations.completed_at', '>=', $start)
            ->where('generations.completed_at', '<', $end->addDay())
            ->selectRaw('DATE(generations.completed_at) as day, users.id as user_id, users.name, users.email')
            ->selectRaw('COUNT(*) as generations, SUM(generations.charge_nanos) as charged, SUM(generations.provider_cost_nanos) as provider_cost')
            ->groupByRaw('DATE(generations.completed_at), users.id, users.name, users.email')
            ->orderByDesc('day')
            ->orderBy('users.email')
            ->toBase()
            ->get();
    }

    /** @return array{0: ?UsageReportDTO, 1: ?string} */
    private function pixelforgeUsage(PixelforgeClient $pixelforge, CarbonImmutable $start, CarbonImmutable $end): array
    {
        try {
            return [$pixelforge->usage($start->toDateString(), $end->toDateString()), null];
        } catch (Throwable $e) {
            return [null, 'Could not load usage from Pixelforge: '.$e->getMessage()];
        }
    }

    private function dailyComparison(Collection $rows, ?UsageReportDTO $usage, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $ours = $rows->groupBy('day');
        $days = [];

        for ($day = $end; $day->gte($start); $day = $day->subDay()) {
            $date = $day->toDateString();
            $charged = (int) ($ours[$date] ?? collect())->sum('charged');
            $cost = (int) ($ours[$date] ?? collect())->sum('provider_cost');
            $theirs = $usage?->day($date);
            $pixelforgeCost = $theirs?->costNanos;

            $days[] = [
                'date' => $date,
                'generations' => (int) ($ours[$date] ?? collect())->sum('generations'),
                'pixelforge_generations' => $theirs?->generations,
                ...$this->money($charged, $cost),
                'pixelforge_cost' => $pixelforgeCost === null ? null : Money::format($pixelforgeCost, 9),
                'matches' => $pixelforgeCost === null ? null : $pixelforgeCost === $cost,
            ];
        }

        return $days;
    }

    private function money(int $charged, int $providerCost): array
    {
        return [
            'charged' => Money::format($charged, 9),
            'provider_cost' => Money::format($providerCost, 9),
            'profit' => Money::format($charged - $providerCost, 9),
        ];
    }
}

<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\InteractsWithPixelforge;
use Tests\TestCase;

class AdminReportTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_non_admins_cannot_see_the_report(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/report')->assertForbidden();
    }

    public function test_it_reports_spend_cost_and_profit_per_day_and_user_and_compares_with_pixelforge(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $alice = User::factory()->create(['email' => 'alice@example.com']);
        Generation::factory()->for($alice)->count(2)->create([
            'status' => GenerationStatus::Succeeded,
            'provider_cost_nanos' => self::PROVIDER_COST,
            'charge_nanos' => self::CHARGE,
            'completed_at' => '2026-11-30 23:59:59',
        ]);
        Generation::factory()->for($alice)->create(['status' => GenerationStatus::Failed, 'completed_at' => '2026-11-30 12:00:00']);

        Http::fake(['pixelforge.test/v1/usage*' => Http::response([
            'object' => 'usage',
            'start_date' => '2026-11-30',
            'end_date' => '2026-11-30',
            'data' => [['date' => '2026-11-30', 'generations' => 2, 'input_text_tokens' => 82, 'input_image_tokens' => 0, 'output_tokens' => 6600, 'reasoning_tokens' => 5900, 'cost_usd' => '0.338160000']],
            'total' => ['generations' => 2, 'input_text_tokens' => 82, 'input_image_tokens' => 0, 'output_tokens' => 6600, 'reasoning_tokens' => 5900, 'cost_usd' => '0.338160000'],
        ])]);

        $this->actingAs($admin)->get('/admin/report?start_date=2026-11-30&end_date=2026-11-30')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Report')
                ->where('rows.0.user.email', 'alice@example.com')
                ->where('rows.0.generations', 2)
                ->where('rows.0.charged', '$0.422700000')
                ->where('rows.0.provider_cost', '$0.338160000')
                ->where('rows.0.profit', '$0.084540000')
                ->where('days.0.date', '2026-11-30')
                ->where('days.0.pixelforge_cost', '$0.338160000')
                ->where('days.0.matches', true)
                ->where('totals.profit', '$0.084540000'));
    }
}

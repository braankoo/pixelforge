<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CreditsTest extends TestCase
{
    use RefreshDatabase;

    public function test_buying_credits_adds_to_the_balance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/credits', ['pack' => 10, 'purchase_id' => (string) Str::uuid()])->assertRedirect();

        $this->assertSame(10 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);
    }

    public function test_a_double_submitted_purchase_is_only_recorded_once(): void
    {
        $user = User::factory()->create();
        $purchase = ['pack' => 5, 'purchase_id' => (string) Str::uuid()];

        $this->actingAs($user)->post('/credits', $purchase);
        $this->actingAs($user)->post('/credits', $purchase);

        $this->assertSame(5 * Money::NANOS_PER_USD, $user->fresh()->balance_nanos);
        $this->assertDatabaseCount('ledger_entries', 1);
    }

    public function test_only_the_offered_packs_can_be_bought(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/credits', ['pack' => 1000000, 'purchase_id' => (string) Str::uuid()])->assertSessionHasErrors('pack');

        $this->assertSame(0, $user->fresh()->balance_nanos);
    }
}

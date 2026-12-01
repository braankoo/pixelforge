<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\InteractsWithPixelforge;
use Tests\TestCase;

class GenerationFlowTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    public function test_submitting_reserves_the_maximum_estimate_and_queues_the_job(): void
    {
        Queue::fake();
        $user = $this->userWithCredits(10);

        $this->actingAs($user)->post('/generations', [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/a.png', '', 'https://example.com/b.png'],
        ])->assertRedirect('/generations');

        $generation = Generation::query()->sole();
        $this->assertSame(GenerationStatus::Pending, $generation->status);
        $this->assertSame(['https://example.com/a.png', 'https://example.com/b.png'], $generation->reference_images);
        $this->assertSame(467_343_750, $generation->estimate_max_nanos);
        $this->assertSame(10 * Money::NANOS_PER_USD - 467_343_750, $user->fresh()->balance_nanos);
        Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->is($generation));
    }

    public function test_a_user_who_cannot_afford_the_maximum_is_blocked(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/generations', ['prompt' => 'A cat', 'size' => '1024x1024', 'quality' => 'high'])
            ->assertSessionHasErrors('credits');

        $this->assertDatabaseCount('generations', 0);
        $this->assertSame(0, $user->fresh()->balance_nanos);
        Queue::assertNothingPushed();
    }

    public function test_invalid_parameters_are_rejected(): void
    {
        $user = $this->userWithCredits();

        $this->actingAs($user)->post('/generations', [
            'prompt' => '',
            'size' => '999x999',
            'quality' => 'ultra',
            'reference_images' => ['ftp://example.com/a.png', 'https://a.test/1', 'https://a.test/2', 'https://a.test/3', 'https://a.test/4'],
        ])->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images', 'reference_images.0']);
    }

    public function test_the_estimate_endpoint_returns_the_price_range(): void
    {
        $user = $this->userWithCredits(10);

        $this->actingAs($user)
            ->getJson('/generate/estimate?prompt_length=400&size=1536x1024&quality=high&reference_images=2')
            ->assertOk()
            ->assertJson(['max' => '$0.46734375', 'max_nanos' => 467_343_750, 'affordable' => true]);
    }

    public function test_history_shows_estimated_and_actual_costs(): void
    {
        $user = $this->userWithCredits();
        $generation = $this->heldGeneration($user, ['status' => GenerationStatus::Succeeded, 'charge_nanos' => self::CHARGE]);

        $this->actingAs($user)->get('/generations')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Generations/Index')
            ->where('generations.data.0.id', $generation->id)
            ->where('generations.data.0.estimate', '$0.20')
            ->where('generations.data.0.charge', '$0.21135'));
    }

    public function test_users_only_see_their_own_generations(): void
    {
        $this->heldGeneration($this->userWithCredits());

        $this->actingAs(User::factory()->create())->get('/generations')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('generations.data', 0));
    }

    public function test_the_generate_page_renders(): void
    {
        $this->actingAs(User::factory()->create())->get('/generate')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Generate')->where('options.maxReferenceImages', 4));
    }
}

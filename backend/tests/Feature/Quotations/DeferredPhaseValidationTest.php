<?php

namespace Tests\Feature\Quotations;

use App\Models\PricingConfig;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The admin builder's deferred phase rules (backend-enforced): a deferred phase
 * only on a lump sum billed by phase, at most one per plan, and only the last
 * phase. The flag is stored on the document's phase only where it is true.
 */
class DeferredPhaseValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    protected function setUp(): void
    {
        parent::setUp();

        PricingConfig::factory()->create([
            'config' => ['currency' => 'MYR', 'valid_for_days' => 30, 'rush_multiplier' => 1.20,
                'base_packages' => [], 'modifiers' => [], 'addons' => []],
        ]);
        $this->founder = User::factory()->founder()->create();
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->founder->createToken('admin-spa', ['cockpit'])->plainTextToken];
    }

    private static function phases(): array
    {
        return [
            ['label' => 'On signing', 'pct' => 5],
            ['label' => 'Milestone 2', 'pct' => 5],
            ['label' => 'Milestone 4', 'pct' => 5],
            ['label' => 'Go-live', 'pct' => 5],
            ['label' => 'Baki tertunda, dibayar daripada 30% keuntungan bersih', 'pct' => 80, 'deferred' => true],
        ];
    }

    private function create(array $plan): TestResponse
    {
        return $this->postJson('/api/v1/admin/quotations', [
            'name' => 'YooLead.my', 'email' => 'founder@yoolead.example',
            'document' => array_merge([
                'layout' => 'detailed',
                'payload' => ['project' => 'YooLead.my', 'sections' => [[
                    'title' => 'Build', 'rows' => [['title' => 'Platform', 'price' => 10000]], 'total' => 10000,
                ]]],
            ], $plan),
        ], $this->headers());
    }

    public function test_a_deferred_last_phase_is_saved_and_shown(): void
    {
        $res = $this->create(['payment_plan' => 'lump_sum', 'phases' => self::phases()])->assertCreated();

        $res->assertJsonPath('data.payment_plan.phases.4.deferred', true)
            ->assertJsonPath('data.payment_plan.phases.4.amount', 8000)
            ->assertJsonPath('data.payment_plan.phases.0.deferred', false)
            ->assertJsonPath('data.payment_plan.deferred_phase_no', 5);
        $this->assertTrue(Quotation::findOrFail($res->json('data.id'))->document['phases'][4]['deferred']);
    }

    public function test_a_deferred_phase_needs_a_lump_sum(): void
    {
        $this->create([
            'payment_plan' => 'instalment', 'instalment_months' => 12, 'instalment_amount_myr' => 800,
            'deposit_amount_myr' => 400, 'phases' => self::phases(),
        ])->assertStatus(422)->assertJsonPath('errors', fn (array $e) => $e['document.phases'][0] === "A deferred phase is only for a lump sum billed by phase. An instalment or partner plan can't defer a payment — drop deferred from the phases or use a lump sum.");
    }

    public function test_only_the_last_phase_can_be_deferred(): void
    {
        $phases = self::phases();
        $phases[3]['deferred'] = true;
        unset($phases[4]['deferred']);

        $this->create(['payment_plan' => 'lump_sum', 'phases' => $phases])->assertStatus(422)->assertJsonPath('errors', fn (array $e) => $e['document.phases'][0] === 'Only the last phase can be deferred — it is the balance left after the fixed phases. Move deferred in the phases to the last phase.');
    }

    public function test_at_most_one_phase_can_be_deferred(): void
    {
        $phases = self::phases();
        $phases[2]['deferred'] = true;

        $this->create(['payment_plan' => 'lump_sum', 'phases' => $phases])->assertStatus(422)->assertJsonPath('errors', fn (array $e) => $e['document.phases'][0] === 'Only one phase can be deferred, but 2 are marked in the phases. Defer the last phase only.');
    }

    public function test_deferred_must_be_a_boolean(): void
    {
        $phases = self::phases();
        $phases[4]['deferred'] = 'later';

        $this->create(['payment_plan' => 'lump_sum', 'phases' => $phases])
            ->assertStatus(422)->assertJsonValidationErrors('document.phases.4.deferred');
    }
}

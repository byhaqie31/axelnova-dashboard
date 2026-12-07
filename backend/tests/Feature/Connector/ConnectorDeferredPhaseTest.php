<?php

namespace Tests\Feature\Connector;

use App\Models\PricingConfig;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Connector v6.4 — `detailed.phases[].deferred` on create_draft_quotation /
 * update_draft_quotation: the last phase of a lump sum may be a deferred
 * balance, validated exactly like the admin builder (lump sum only, one per
 * plan, the last phase), shown on get_quotation's payment_plan.phases[].
 */
class ConnectorDeferredPhaseTest extends TestCase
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

    private function connector(): array
    {
        return ['Authorization' => 'Bearer '.$this->founder->createToken('mcp-connector', ['connector:read', 'connector:draft'])->plainTextToken];
    }

    private static function phases(): array
    {
        return [
            ['label' => 'Semasa tandatangan', 'pct' => 5],
            ['label' => 'M2', 'pct' => 5],
            ['label' => 'M4', 'pct' => 5],
            ['label' => 'Go-live', 'pct' => 5],
            ['label' => 'Baki tertunda, dibayar daripada 30% keuntungan bersih', 'pct' => 80, 'deferred' => true],
        ];
    }

    private function body(array $plan): array
    {
        return [
            'client' => ['name' => 'YooLead.my', 'email' => 'founder@yoolead.example'],
            'project' => 'YooLead.my',
            'locale' => 'bm',
            'detailed' => array_merge(['sections' => [['title' => 'Bina', 'rows' => [['title' => 'Platform', 'amount_myr' => 10000]]]]], $plan),
        ];
    }

    private function draft(array $plan): TestResponse
    {
        return $this->postJson('/api/v1/connector/quotations/draft', $this->body($plan), $this->connector());
    }

    public function test_create_and_read_back_a_deferred_phase(): void
    {
        $ref = $this->draft(['payment_plan' => 'lump_sum', 'phases' => self::phases()])
            ->assertCreated()
            ->assertJsonPath('data.payment_plan.phases.4.deferred', true)
            ->json('data.reference_code');

        $this->getJson("/api/v1/connector/quotations/{$ref}", $this->connector())
            ->assertOk()
            ->assertJsonPath('data.payment_plan.deferred_phase_no', 5)
            ->assertJsonPath('data.payment_plan.phases.0.deferred', false)
            ->assertJsonPath('data.payment_plan.phases.3.deferred', false)
            ->assertJsonPath('data.payment_plan.phases.4.deferred', true)
            ->assertJsonPath('data.payment_plan.phases.4.amount', 8000)
            ->assertJsonPath('data.payment_plan.phases.4.label', 'Baki tertunda, dibayar daripada 30% keuntungan bersih');

        $document = Quotation::where('reference_code', $ref)->firstOrFail()->document;
        $this->assertTrue($document['phases'][4]['deferred']);
        $this->assertArrayNotHasKey('deferred', $document['phases'][0]);
    }

    public function test_a_deferred_phase_needs_a_lump_sum(): void
    {
        $this->draft([
            'payment_plan' => 'instalment', 'deposit_amount_myr' => 400, 'instalment_months' => 12,
            'instalment_amount_myr' => 800, 'phases' => self::phases(),
        ])->assertStatus(422)->assertJsonPath('errors', fn (array $e) => $e['detailed.phases'][0] === "A deferred phase is only for a lump sum billed by phase. An instalment or partner plan can't defer a payment — drop deferred from detailed.phases or use a lump sum.");
    }

    public function test_only_the_last_phase_can_be_deferred(): void
    {
        $phases = self::phases();
        $phases[0]['deferred'] = true;
        unset($phases[4]['deferred']);

        $this->draft(['phases' => $phases])->assertStatus(422)->assertJsonPath('errors', fn (array $e) => $e['detailed.phases'][0] === 'Only the last phase can be deferred — it is the balance left after the fixed phases. Move deferred in detailed.phases to the last phase.');
    }

    public function test_at_most_one_phase_can_be_deferred(): void
    {
        $phases = self::phases();
        $phases[3]['deferred'] = true;

        $this->draft(['phases' => $phases])->assertStatus(422)->assertJsonPath('errors', fn (array $e) => $e['detailed.phases'][0] === 'Only one phase can be deferred, but 2 are marked in detailed.phases. Defer the last phase only.');
    }

    public function test_deferred_must_be_a_boolean(): void
    {
        $phases = self::phases();
        $phases[4]['deferred'] = 'yes please';

        $this->draft(['phases' => $phases])->assertStatus(422)->assertJsonValidationErrors('detailed.phases.4.deferred');
    }

    public function test_update_validates_and_moves_the_deferred_phase(): void
    {
        $ref = $this->draft(['phases' => [['label' => 'Mula', 'pct' => 50], ['label' => 'Akhir', 'pct' => 50]]])
            ->assertCreated()->json('data.reference_code');

        // Same rules on update …
        $bad = self::phases();
        $bad[1]['deferred'] = true;
        $this->putJson("/api/v1/connector/quotations/{$ref}", $this->body(['phases' => $bad]), $this->connector())
            ->assertStatus(422)->assertJsonValidationErrors('detailed.phases');

        // … and a valid deferred phase lands on the draft.
        $this->putJson("/api/v1/connector/quotations/{$ref}", array_merge($this->body(['phases' => self::phases()]), ['reseed_document' => true]), $this->connector())
            ->assertOk()
            ->assertJsonPath('data.payment_plan.deferred_phase_no', 5)
            ->assertJsonPath('data.payment_plan.phases.4.deferred', true);
    }
}

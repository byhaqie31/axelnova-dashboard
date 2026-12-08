<?php

namespace Tests\Unit\Quoting;

use App\Services\Quoting\PaymentPlan;
use App\Services\Quoting\ScheduleNetting;
use PHPUnit\Framework\TestCase;

/**
 * The deferred balance phase on a phased lump sum: only the LAST phase can be
 * deferred, at most one per plan, lump sum only. Its amount is an ordinary
 * phase amount (the last phase takes the rounding remainder) — nothing is ever
 * computed from profit. YooLead: 5/5/5/5/80 of RM 10,000.
 */
class PaymentPlanDeferredTest extends TestCase
{
    private const YOOLEAD = [
        ['label' => 'On signing', 'pct' => 5],
        ['label' => 'Milestone 2', 'pct' => 5],
        ['label' => 'Milestone 4', 'pct' => 5],
        ['label' => 'Go-live', 'pct' => 5],
        ['label' => 'Baki tertunda, dibayar daripada 30% keuntungan bersih', 'pct' => 80, 'deferred' => true],
    ];

    private function plan(array $phases, float $total = 10000, string $kind = 'lump_sum'): PaymentPlan
    {
        return PaymentPlan::fromDocument(['payment_plan' => $kind, 'phases' => $phases], $total);
    }

    public function test_the_last_phase_is_the_deferred_balance(): void
    {
        $plan = $this->plan(self::YOOLEAD);

        $this->assertSame([500.0, 500.0, 500.0, 500.0, 8000.0], $plan->phaseAmounts());
        $this->assertSame(5, $plan->deferredPhaseNo());
        $this->assertTrue($plan->isDeferredPhase(5));
        $this->assertFalse($plan->isDeferredPhase(4));
        $this->assertSame(8000.0, $plan->deferredAmount());
        $this->assertSame(500.0, $plan->depositAmount(), 'phase 1 stays the up-front payment');
        $this->assertSame([false, false, false, false, true], array_column($plan->phaseRows(), 'deferred'));
        $this->assertSame(5, $plan->toArray()['deferred_phase_no']);
        $this->assertSame('Phase 5 of 5 · Baki tertunda, dibayar daripada 30% keuntungan bersih', $plan->phaseLabel(5));
    }

    public function test_the_flag_is_stored_only_where_it_is_true(): void
    {
        $phases = PaymentPlan::normalisePhases(self::YOOLEAD);

        $this->assertSame(['label' => 'On signing', 'pct' => 5.0], $phases[0], 'other phases keep their exact shape');
        $this->assertTrue($phases[4]['deferred']);
        $this->assertSame($phases, PaymentPlan::inputsFrom(['phases' => self::YOOLEAD])['phases']);

        // The PDF block tags the deferred phase only.
        $block = $this->plan(self::YOOLEAD)->documentBlock()['phases'];
        $this->assertArrayNotHasKey('deferred', $block[0]);
        $this->assertTrue($block[4]['deferred']);

        // A plain split has no deferred phase and is untouched.
        $plain = $this->plan([['label' => 'A', 'pct' => 50], ['label' => 'B', 'pct' => 50, 'deferred' => false]]);
        $this->assertNull($plain->deferredPhaseNo());
        $this->assertSame(0.0, $plain->deferredAmount());
        $this->assertSame([['label' => 'A', 'pct' => 50.0], ['label' => 'B', 'pct' => 50.0]], $plain->phases());
    }

    public function test_a_stray_flag_off_the_last_phase_is_never_read(): void
    {
        $phases = self::YOOLEAD;
        $phases[1]['deferred'] = true;
        unset($phases[4]['deferred']);

        $plan = $this->plan($phases);
        $this->assertNull($plan->deferredPhaseNo());
        $this->assertArrayNotHasKey('deferred', $plan->phases()[1]);

        // An instalment plan has no phases at all, so nothing can be deferred.
        $this->assertNull($this->plan(self::YOOLEAD, 10000, 'instalment')->deferredPhaseNo());
    }

    public function test_validation_rules(): void
    {
        $this->assertNull(PaymentPlan::deferredPhaseError(self::YOOLEAD, 'lump_sum'));
        $this->assertNull(PaymentPlan::deferredPhaseError(self::YOOLEAD, null), 'an absent plan is a lump sum');
        $this->assertNull(PaymentPlan::deferredPhaseError([['pct' => 50], ['pct' => 50]], 'instalment'), 'no deferred flag, no deferred error');

        $this->assertStringStartsWith('A deferred phase is only for a lump sum billed by phase.', PaymentPlan::deferredPhaseError(self::YOOLEAD, 'instalment'));
        $this->assertStringStartsWith('A deferred phase is only for a lump sum billed by phase.', PaymentPlan::deferredPhaseError(self::YOOLEAD, 'partner'));

        $two = self::YOOLEAD;
        $two[3]['deferred'] = true;
        $this->assertSame('Only one phase can be deferred, but 2 are marked in detailed.phases. Defer the last phase only.', PaymentPlan::deferredPhaseError($two, 'lump_sum', 'detailed.phases'));

        $notLast = self::YOOLEAD;
        $notLast[0]['deferred'] = true;
        unset($notLast[4]['deferred']);
        $this->assertStringStartsWith('Only the last phase can be deferred', PaymentPlan::deferredPhaseError($notLast, 'lump_sum'));
    }

    public function test_the_deferred_phase_nets_like_any_other(): void
    {
        // R1 paid 4 × 500 + 2,300 off the deferred balance (P = 4,300); R2 = 5/5/5/5/80 of RM 12,000.
        $r2 = $this->plan(self::YOOLEAD, 12000);
        $netting = ScheduleNetting::net(4300, 12000, $r2->scheduleItems());

        $this->assertSame(['settled', 'settled', 'settled', 'settled', 'adjustment'], array_column($netting['items'], 'state'));
        $this->assertSame('phase:5', $netting['items'][4]['key']);
        $this->assertSame(1900.0, $netting['items'][4]['covered_myr']);
        $this->assertSame(7700.0, $netting['adjustment_myr']);
    }
}

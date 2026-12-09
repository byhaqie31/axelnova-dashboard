<?php

namespace Tests\Feature\Users;

use App\Models\PayrollEntry;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The `collaborator` workspace role — an outside engineer / dev on project work,
 * paid on agreed terms. Pinned here: provisioning (agreed terms kept, allowance
 * always cleared), the workspace (assigned tasks only — no pool, no claiming),
 * and payroll (never the monthly run; listed but kept out of the team figures;
 * one-off payouts allowed). NB: one authenticated user per test — the sanctum
 * guard caches the first bearer token's user across in-test requests.
 */
class CollaboratorRoleTest extends TestCase
{
    use RefreshDatabase;

    private function adminHeaders(?User $founder = null): array
    {
        $founder ??= User::factory()->founder()->create();
        $token = $founder->createToken('admin-spa', ['cockpit'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    private function teamHeaders(User $user): array
    {
        $token = $user->createToken('team-spa', ['workspace'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    // ── Provisioning ─────────────────────────────────────────────────────────

    public function test_founder_creates_a_collaborator_with_agreed_terms_and_no_allowance(): void
    {
        $this->postJson('/api/v1/admin/users', [
            'name' => 'Dana Example',
            'email' => 'dana@collab.example',
            'role' => 'collaborator',
            'monthly_allowance_myr' => 2500, // ignored — collaborators have none
            'agreed_terms' => 'RM 3,000 per landing page, 50% upfront',
        ], $this->adminHeaders())
            ->assertCreated()
            ->assertJsonPath('role', 'collaborator')
            ->assertJsonPath('monthly_allowance_myr', null)
            ->assertJsonPath('agreed_terms', 'RM 3,000 per landing page, 50% upfront');

        $this->assertNull(User::where('email', 'dana@collab.example')->value('monthly_allowance_myr'));
    }

    public function test_switching_a_teammate_to_collaborator_clears_their_allowance(): void
    {
        $engineer = User::factory()->engineer()->create(['monthly_allowance_myr' => 1800]);

        $this->patchJson("/api/v1/admin/users/{$engineer->id}", [
            'role' => 'collaborator',
            'agreed_terms' => 'Per project, quoted each time',
        ], $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('role', 'collaborator')
            ->assertJsonPath('monthly_allowance_myr', null)
            ->assertJsonPath('agreed_terms', 'Per project, quoted each time');
    }

    public function test_an_allowance_cannot_be_set_on_an_existing_collaborator(): void
    {
        $collaborator = User::factory()->collaborator()->create();

        $this->patchJson("/api/v1/admin/users/{$collaborator->id}", [
            'monthly_allowance_myr' => 900,
        ], $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('monthly_allowance_myr', null);
    }

    public function test_agreed_terms_are_capped_in_length(): void
    {
        $collaborator = User::factory()->collaborator()->create();

        $this->patchJson("/api/v1/admin/users/{$collaborator->id}", [
            'agreed_terms' => str_repeat('a', 2001),
        ], $this->adminHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('agreed_terms');
    }

    // ── Workspace ────────────────────────────────────────────────────────────

    public function test_a_collaborator_sees_their_assigned_tasks_but_never_the_pool(): void
    {
        $collaborator = User::factory()->collaborator()->create();
        Task::factory()->pooled()->create(['title' => 'Internal pool task']);
        $assigned = Task::factory()->assignedTo($collaborator)->create(['title' => 'Landing page build']);

        $response = $this->getJson('/api/v1/team/tasks', $this->teamHeaders($collaborator))->assertOk();

        $this->assertSame([], $response->json('pool'));
        $this->assertEquals([$assigned->id], collect($response->json('mine'))->pluck('id')->all());
        $this->assertArrayNotHasKey('team', $response->json());
    }

    public function test_a_collaborator_cannot_claim_a_pool_task(): void
    {
        $collaborator = User::factory()->collaborator()->create();
        $pooled = Task::factory()->pooled()->create();

        $this->postJson("/api/v1/team/tasks/{$pooled->id}/claim", [], $this->teamHeaders($collaborator))
            ->assertForbidden();

        $this->assertNull($pooled->fresh()->assignee_id);
        $this->assertSame('open', $pooled->fresh()->status);
    }

    public function test_a_collaborator_still_moves_their_own_assigned_task(): void
    {
        $collaborator = User::factory()->collaborator()->create();
        $task = Task::factory()->assignedTo($collaborator)->create(['status' => 'open']);

        $this->patchJson("/api/v1/team/tasks/{$task->id}/status", ['status' => 'in_progress'], $this->teamHeaders($collaborator))
            ->assertOk();

        $this->assertSame('in_progress', $task->fresh()->status);
    }

    // ── Payroll ──────────────────────────────────────────────────────────────

    public function test_the_monthly_run_and_its_preview_refuse_a_collaborator(): void
    {
        $founder = User::factory()->founder()->create();
        $collaborator = User::factory()->collaborator()->create();
        Task::factory()->assignedTo($collaborator)->paymentPending()->create(['pay_amount_myr' => 400]);
        $headers = $this->adminHeaders($founder);

        $this->getJson("/api/v1/admin/payroll/preview?user_id={$collaborator->id}", $headers)
            ->assertUnprocessable();

        $this->postJson('/api/v1/admin/payroll', [
            'user_id' => $collaborator->id,
            'period_label' => '2026-07',
        ], $headers)->assertUnprocessable();

        $this->assertSame(0, PayrollEntry::where('user_id', $collaborator->id)->count());
    }

    public function test_a_collaborator_gets_a_one_time_payout(): void
    {
        $founder = User::factory()->founder()->create();
        $collaborator = User::factory()->collaborator()->create();

        $this->postJson('/api/v1/admin/payroll/one-time', [
            'user_id' => $collaborator->id,
            'one_time_type' => 'collaboration',
            'discretionary_myr' => 3000,
            'mark_paid' => true,
            'paid_at' => '2026-07-10',
            'method' => 'bank_transfer',
        ], $this->adminHeaders($founder))
            ->assertCreated()
            ->assertJsonPath('data.kind', 'one_time')
            ->assertJsonPath('data.gross_myr', 3000);
    }

    public function test_the_roster_lists_collaborators_apart_from_the_team_figures(): void
    {
        $founder = User::factory()->founder()->create();
        $marketer = User::factory()->marketer()->create(['monthly_allowance_myr' => 2000]);
        $collaborator = User::factory()->collaborator()->create(['agreed_terms' => 'RM 500 per page']);
        // Pin created_by so the task factory doesn't spawn a phantom founder (it would inflate the headcount).
        Task::factory()->assignedTo($collaborator)->paymentPending()->create(['pay_amount_myr' => 400, 'created_by' => $founder->id]);
        // Paid this year: one team slip, one collaborator payout.
        PayrollEntry::factory()->create(['user_id' => $marketer->id, 'created_by' => $founder->id, 'period_label' => '2026-06', 'gross_myr' => 2000, 'paid_at' => now()]);
        PayrollEntry::factory()->create(['user_id' => $collaborator->id, 'created_by' => $founder->id, 'kind' => 'one_time', 'one_time_type' => 'collaboration', 'allowance_snapshot_myr' => null, 'period_label' => '2026-06', 'gross_myr' => 3000, 'paid_at' => now()]);

        $response = $this->getJson('/api/v1/admin/payroll/roster?period_label=2026-07', $this->adminHeaders($founder))->assertOk();

        $row = collect($response->json('data'))->firstWhere('user_id', $collaborator->id);
        $this->assertTrue($row['collaborator']);
        $this->assertSame('RM 500 per page', $row['agreed_terms']);
        $this->assertNull($row['monthly_allowance_myr']);
        $this->assertNull($row['period_taken']); // never part of the monthly run
        $this->assertSame(400, $row['pending_extras_myr']);
        $this->assertSame(3000, $row['paid_this_year_myr']);

        $summary = $response->json('summary');
        $this->assertSame(2, $summary['headcount']);              // founder + marketer
        $this->assertSame(2000, $summary['projected_total_myr']); // the collaborator's 400 is not team pay
        $this->assertSame(2000, $summary['paid_this_year_myr']);  // the 3000 payout is not team pay
    }
}

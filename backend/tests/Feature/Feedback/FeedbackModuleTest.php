<?php

namespace Tests\Feature\Feedback;

use App\Jobs\RequestFeedbackJob;
use App\Models\Feedback;
use App\Models\Order;
use App\Models\User;
use App\Support\DocumentType;
use App\Support\ReferenceCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The Feedback & Reviews module: token-gated client submission (one write per
 * token), the publish lifecycle (consent + the approved name + a quote — never
 * published only to be hidden), the cached public testimonial wall, and the
 * admin create modes. See docs/global/FEEDBACK-MODULE.md.
 */
class FeedbackModuleTest extends TestCase
{
    use RefreshDatabase;

    private function adminHeaders(): array
    {
        $founder = User::factory()->founder()->create();
        $token = $founder->createToken('admin-spa', ['cockpit'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    private function makeFeedback(array $overrides = []): Feedback
    {
        return Feedback::create([
            'reference_code' => ReferenceCodeGenerator::generate(DocumentType::Feedback),
            'public_token' => Feedback::mintToken(),
            'name' => 'Aina Client',
            'email' => 'aina@example.com',
            'project_label' => 'Roofly.my engagement',
            ...$overrides,
        ]);
    }

    // ── Public token page ────────────────────────────────────────────────

    public function test_unknown_token_404s_and_known_token_returns_the_shell(): void
    {
        $this->getJson('/api/v1/feedback/'.str_repeat('x', 48))->assertNotFound();

        $feedback = $this->makeFeedback();

        $this->getJson("/api/v1/feedback/{$feedback->public_token}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Aina Client')
            ->assertJsonPath('data.project_label', 'Roofly.my engagement')
            ->assertJsonPath('data.already_submitted', false);
    }

    public function test_client_submit_stores_scores_and_blocks_a_second_submit(): void
    {
        $feedback = $this->makeFeedback();

        $this->postJson("/api/v1/feedback/{$feedback->public_token}", [
            'overall' => 5,
            'rating_design' => 5,
            'rating_delivery' => 4,
            'nps' => 9,
            'praise' => 'Fast, precise, and the UI is gorgeous.',
            'publish_consent' => true,
            'attribution_name' => 'Aina R.',
            'attribution_role' => 'Founder, Roofly',
        ])->assertCreated();

        $feedback->refresh();
        $this->assertNotNull($feedback->submitted_at);
        $this->assertSame('pending', $feedback->status);        // nothing auto-publishes
        $this->assertSame(5, $feedback->overall);
        $this->assertSame(4.5, $feedback->average_rating);      // mean of the 2 non-null dims
        $this->assertSame('promoter', $feedback->nps_bucket);
        $this->assertTrue($feedback->publish_consent);

        // Second (otherwise valid) write on the same token is refused.
        $this->postJson("/api/v1/feedback/{$feedback->public_token}", ['overall' => 1, 'praise' => 'Changed my mind.'])
            ->assertStatus(409);
        $this->assertSame(5, $feedback->fresh()->overall);
    }

    public function test_overall_and_a_quote_are_required_and_consent_gates_attribution(): void
    {
        $feedback = $this->makeFeedback();

        $this->postJson("/api/v1/feedback/{$feedback->public_token}", [
            'nps' => 8,
        ])->assertUnprocessable()->assertJsonValidationErrors(['overall', 'praise']);

        // The quote is compulsory with or without consent.
        $this->postJson("/api/v1/feedback/{$feedback->public_token}", [
            'overall' => 4,
            'publish_consent' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('praise');

        $this->postJson("/api/v1/feedback/{$feedback->public_token}", [
            'overall' => 4,
            'praise' => 'Clear updates.',
            'publish_consent' => true,       // consent without a name to publish under
        ])->assertUnprocessable()->assertJsonValidationErrors('attribution_name');

        // No consent → attribution stays optional.
        $this->postJson("/api/v1/feedback/{$feedback->public_token}", [
            'overall' => 4,
            'praise' => 'Clear updates.',
            'publish_consent' => false,
        ])->assertCreated();
    }

    // ── Publish gating ───────────────────────────────────────────────────

    public function test_publishing_without_consent_is_rejected_on_both_paths(): void
    {
        $headers = $this->adminHeaders();
        $feedback = $this->makeFeedback(['overall' => 5, 'publish_consent' => false]);

        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", [
            'status' => 'published',
        ], $headers)->assertUnprocessable();

        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", [
            'status' => 'published',
        ], $headers)->assertUnprocessable();

        $this->assertSame('pending', $feedback->fresh()->status);
    }

    public function test_publishing_needs_the_approved_name_and_a_quote_on_both_paths(): void
    {
        $headers = $this->adminHeaders();
        // Consent switched on with nothing the wall could print — the shape the
        // old admin toggle allowed, which published reviews the wall then hid.
        $feedback = $this->makeFeedback(['overall' => 5, 'publish_consent' => true]);

        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", [
            'status' => 'published',
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('missing', ['attribution_name', 'praise'])
            ->assertJsonPath('message', 'Cannot publish: needs the name they approved (attribution name) and a quote.');

        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", [
            'status' => 'published',
        ], $headers)->assertUnprocessable();

        $this->assertSame('pending', $feedback->fresh()->status);

        // The admin read model says why, so the portal can gate the button.
        $this->getJson("/api/v1/admin/feedback/{$feedback->id}", $headers)
            ->assertJsonPath('data.wall_blockers', ['attribution_name', 'praise'])
            ->assertJsonPath('data.on_wall', false);
    }

    public function test_admin_consent_needs_the_approved_name_and_a_quote(): void
    {
        $headers = $this->adminHeaders();
        $feedback = $this->makeFeedback(['overall' => 5]);

        // Consent on, no name — judged on the row as the save would leave it.
        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", [
            'publish_consent' => true,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors(['attribution_name', 'publish_consent']);

        // A name, but the review has no quote (the client's words aren't admin-editable here).
        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", [
            'publish_consent' => true, 'attribution_name' => 'Aina R.',
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('publish_consent');
        $this->assertFalse($feedback->fresh()->publish_consent);

        $feedback->update(['praise' => 'Fast and precise.']);
        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", [
            'publish_consent' => true, 'attribution_name' => 'Aina R.',
        ], $headers)->assertOk()->assertJsonPath('data.wall_blockers', []);

        // Log mode always needs the quote, and the name once consent is logged.
        $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'log', 'overall' => 5, 'publish_consent' => true,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors(['attribution_name', 'praise']);
        $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'log', 'overall' => 5,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('praise');
    }

    public function test_legacy_incomplete_reviews_still_save_but_never_publish(): void
    {
        $headers = $this->adminHeaders();

        // Consented on the old form without a quote: other edits still save —
        // the rule judges what a save changes, not the row as it stands.
        $consentedNoQuote = $this->makeFeedback([
            'overall' => 5, 'publish_consent' => true, 'attribution_name' => 'Ash',
        ]);
        $this->putJson("/api/v1/admin/feedback/{$consentedNoQuote->id}", [
            'publish_consent' => true, 'attribution_name' => 'Ash', 'featured' => true,
        ], $headers)->assertOk();
        $this->postJson("/api/v1/admin/feedback/{$consentedNoQuote->id}/status", [
            'status' => 'published',
        ], $headers)->assertUnprocessable()->assertJsonPath('missing', ['praise']);

        // Published before the rule, consented but nameless (hidden from the
        // wall): adding the approved name saves and puts it on the wall.
        $nameless = $this->makeFeedback([
            'overall' => 5, 'status' => 'published', 'publish_consent' => true,
            'praise' => 'Met my expectations.', 'published_at' => now(),
        ]);
        $this->putJson("/api/v1/admin/feedback/{$nameless->id}", [
            'publish_consent' => true, 'attribution_name' => null, 'sort_order' => 0,
        ], $headers)->assertOk();                                  // unchanged, still hidden
        $this->assertFalse($nameless->fresh()->isOnWall());

        $this->putJson("/api/v1/admin/feedback/{$nameless->id}", [
            'publish_consent' => true, 'attribution_name' => 'T. Rahman',
        ], $headers)->assertOk()->assertJsonPath('data.on_wall', true);
    }

    public function test_a_published_review_cannot_be_edited_off_the_wall_in_place(): void
    {
        $headers = $this->adminHeaders();
        $feedback = $this->makeFeedback([
            'overall' => 5, 'status' => 'published', 'publish_consent' => true,
            'attribution_name' => 'Aina R.', 'praise' => 'Gorgeous UI.', 'published_at' => now(),
        ]);

        // Withdrawing consent on a published review would leave it published-but-hidden.
        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", [
            'publish_consent' => false,
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A published review needs the client’s consent — archive it first to change that.');

        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", [
            'attribution_name' => null,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('attribution_name');

        $this->assertTrue($feedback->fresh()->isOnWall());

        // Archive, then withdraw — the two-step path the message points to.
        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", ['status' => 'archived'], $headers)->assertOk();
        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", [
            'publish_consent' => false,
        ], $headers)->assertOk();

        // Unrelated edits to a complete published review still save.
        $other = $this->makeFeedback([
            'overall' => 4, 'status' => 'published', 'publish_consent' => true,
            'attribution_name' => 'B. Tan', 'praise' => 'Solid.', 'published_at' => now(),
        ]);
        $this->putJson("/api/v1/admin/feedback/{$other->id}", ['featured' => true], $headers)->assertOk();
    }

    public function test_publishing_with_consent_stamps_published_at_once(): void
    {
        $headers = $this->adminHeaders();
        $feedback = $this->makeFeedback([
            'overall' => 5, 'publish_consent' => true, 'attribution_name' => 'Aina R.',
            'praise' => 'Fast, precise, and the UI is gorgeous.',
        ]);

        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", [
            'status' => 'approved',
        ], $headers)->assertOk();

        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", [
            'status' => 'published',
        ], $headers)->assertOk();

        $feedback->refresh();
        $this->assertSame('published', $feedback->status);
        $this->assertNotNull($feedback->published_at);

        // Archive + republish keeps the original publication timestamp.
        $stamp = $feedback->published_at;
        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", ['status' => 'archived'], $headers)->assertOk();
        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", ['status' => 'published'], $headers)->assertOk();
        $this->assertTrue($stamp->equalTo($feedback->fresh()->published_at));
    }

    // ── Public testimonial wall ──────────────────────────────────────────

    public function test_testimonials_returns_only_complete_published_reviews_in_wall_order(): void
    {
        // Noise: pending; published-without-consent; and published + consented
        // rows missing the name or the quote (the guard now refuses all three,
        // but rows from before it exist — the feed must never send them: it
        // rides the home page's SSR payload, so "hidden" would still be public).
        $this->makeFeedback(['overall' => 5]);
        $this->makeFeedback(['overall' => 5, 'status' => 'published', 'publish_consent' => false]);
        $this->makeFeedback([
            'overall' => 5, 'status' => 'published', 'publish_consent' => true,
            'project_label' => 'Portfolio for a nameless client', 'praise' => 'Met my expectations.',
        ]);
        $this->makeFeedback([
            'overall' => 5, 'status' => 'published', 'publish_consent' => true,
            'attribution_name' => 'K. Lim', 'praise' => '   ',
        ]);

        $second = $this->makeFeedback([
            'overall' => 4, 'status' => 'published', 'publish_consent' => true,
            'attribution_name' => 'B. Tan', 'sort_order' => 2, 'published_at' => now()->subDay(),
            'praise' => 'Solid work.',
        ]);
        $featured = $this->makeFeedback([
            'overall' => 5, 'status' => 'published', 'publish_consent' => true,
            'attribution_name' => 'Aina R.', 'featured' => true, 'sort_order' => 5,
            'published_at' => now()->subWeek(), 'praise' => 'Gorgeous UI.',
        ]);

        $res = $this->getJson('/api/v1/testimonials')->assertOk()->json('data');

        $this->assertCount(2, $res);
        $this->assertNotContains('Portfolio for a nameless client', array_column($res, 'project_label'));
        $this->assertSame('Aina R.', $res[0]['attribution_name']);   // featured pins first
        $this->assertSame('B. Tan', $res[1]['attribution_name']);
        // Wall-safe fields only — no email, token, or improve text.
        $this->assertSame(
            ['attribution_name', 'attribution_role', 'project_label', 'overall', 'praise'],
            array_keys($res[0]),
        );

        // The admin index tells "published" apart from "on the homepage".
        $this->getJson('/api/v1/admin/feedback', $this->adminHeaders())
            ->assertJsonPath('stats.published', 5)
            ->assertJsonPath('stats.on_wall', 2);

        // Observer invalidation: unpublishing drops the row on the next read.
        $featured->update(['status' => 'archived']);
        $this->assertCount(1, $this->getJson('/api/v1/testimonials')->json('data'));
        $second->delete();
        $this->assertCount(0, $this->getJson('/api/v1/testimonials')->json('data'));
    }

    // ── Admin create modes ───────────────────────────────────────────────

    public function test_request_mode_snapshots_the_order_client_and_queues_the_email(): void
    {
        Queue::fake();
        $headers = $this->adminHeaders();
        $order = Order::factory()->create();

        $res = $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'request',
            'order_id' => $order->id,
            'project_label' => 'Dashboard build',
        ], $headers)->assertCreated();

        $feedback = Feedback::findOrFail($res->json('data.id'));
        $this->assertMatchesRegularExpression('/^AXNF-\d{4}-\d{4}$/', $feedback->reference_code);
        $this->assertSame(48, strlen($feedback->public_token));
        $this->assertStringEndsWith("/feedback/{$feedback->public_token}", $res->json('data.public_url'));
        $this->assertSame($order->client_id, $feedback->client_id);
        $this->assertSame($order->client->email, $feedback->email);
        $this->assertSame('admin', $feedback->source);
        $this->assertSame('pending', $feedback->status);
        $this->assertNull($feedback->submitted_at);              // waits for the client
        Queue::assertPushed(RequestFeedbackJob::class);

        // One feedback per order. (An order-LESS request is fine — that's
        // general feedback, covered by the general-request tests below.)
        $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'request', 'order_id' => $order->id,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('order_id');
    }

    public function test_request_mode_with_send_email_off_mints_the_link_without_emailing(): void
    {
        Queue::fake();
        $headers = $this->adminHeaders();
        $order = Order::factory()->create();

        $res = $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'request',
            'order_id' => $order->id,
            'send_email' => false,
        ], $headers)->assertCreated();

        // The link exists for copy-and-share, but no email job was queued.
        $this->assertStringContainsString('/feedback/', $res->json('data.public_url'));
        Queue::assertNotPushed(RequestFeedbackJob::class);
    }

    public function test_general_mode_is_order_less_and_emails_only_when_an_address_exists(): void
    {
        Queue::fake();
        $headers = $this->adminHeaders();

        // No email: created fine (link to copy), nothing queued.
        $res = $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'general',
        ], $headers)->assertCreated();

        $feedback = Feedback::findOrFail($res->json('data.id'));
        $this->assertNull($feedback->order_id);
        $this->assertNull($feedback->email);
        $this->assertNull($feedback->submitted_at);              // waits for the recipient
        $this->assertStringContainsString('/feedback/', $res->json('data.public_url'));
        Queue::assertNotPushed(RequestFeedbackJob::class);

        // With an address the link goes out.
        $res2 = $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'general',
            'name' => 'Sarah Lim',
            'email' => 'sarah@example.com',
        ], $headers)->assertCreated();

        $this->assertSame('sarah@example.com', Feedback::findOrFail($res2->json('data.id'))->email);
        Queue::assertPushed(RequestFeedbackJob::class);

        // Request mode still demands an order to anchor to — general is its own mode.
        $this->postJson('/api/v1/admin/feedback', ['mode' => 'request'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('order_id');
    }

    public function test_general_mode_send_email_off_keeps_the_link_private(): void
    {
        Queue::fake();
        $headers = $this->adminHeaders();

        $res = $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'general',
            'email' => 'sarah@example.com',
            'send_email' => false,
        ], $headers)->assertCreated();

        $this->assertStringContainsString('/feedback/', $res->json('data.public_url'));
        Queue::assertNotPushed(RequestFeedbackJob::class);
    }

    public function test_log_mode_records_offline_feedback_as_submitted(): void
    {
        Queue::fake();
        $headers = $this->adminHeaders();

        $res = $this->postJson('/api/v1/admin/feedback', [
            'mode' => 'log',
            'name' => 'Walk-in Client',
            'overall' => 4,
            'nps' => 7,
            'praise' => 'Told me over WhatsApp the site doubled their leads.',
        ], $headers)->assertCreated();

        $feedback = Feedback::findOrFail($res->json('data.id'));
        $this->assertSame('admin', $feedback->source);
        $this->assertNotNull($feedback->submitted_at);           // born submitted
        $this->assertNull($feedback->order_id);                  // standalone is fine
        $this->assertSame('passive', $feedback->nps_bucket);
        Queue::assertNotPushed(RequestFeedbackJob::class);

        // Log mode without an overall score is refused.
        $this->postJson('/api/v1/admin/feedback', ['mode' => 'log'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('overall');
    }

    public function test_first_admin_open_stamps_reviewed_at(): void
    {
        $headers = $this->adminHeaders();
        $feedback = $this->makeFeedback(['overall' => 5]);
        $this->assertNull($feedback->reviewed_at);

        $this->getJson("/api/v1/admin/feedback/{$feedback->id}", $headers)->assertOk();
        $stamp = $feedback->fresh()->reviewed_at;
        $this->assertNotNull($stamp);

        // Second open keeps the original stamp.
        $this->getJson("/api/v1/admin/feedback/{$feedback->id}", $headers)->assertOk();
        $this->assertTrue($stamp->equalTo($feedback->fresh()->reviewed_at));
    }

    public function test_reference_codes_are_sequential_per_year(): void
    {
        $a = $this->makeFeedback();
        $b = $this->makeFeedback();

        $year = now()->year;
        $this->assertSame("AXNF-{$year}-0001", $a->reference_code);
        $this->assertSame("AXNF-{$year}-0002", $b->reference_code);
    }
}

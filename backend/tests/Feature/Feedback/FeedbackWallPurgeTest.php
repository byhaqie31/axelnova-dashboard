<?php

namespace Tests\Feature\Feedback;

use App\Models\Feedback;
use App\Models\User;
use App\Support\DocumentType;
use App\Support\ReferenceCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The home page renders the testimonial wall and is swr-cached, so a change to
 * a review that is or was ON the wall asks the Nuxt server to drop its cached
 * pages (POST /_cache/purge), once, after the response. Moderating a review
 * the wall never showed changes nothing public and doesn't purge.
 */
class FeedbackWallPurgeTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://axelnova-frontend:3000/_cache/purge';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.site_cache.purge_url' => self::URL, 'services.site_cache.purge_token' => 'secret-token']);
        Http::fake([self::URL => Http::response(['purged' => 3])]);
    }

    private function adminHeaders(): array
    {
        $token = User::factory()->founder()->create()->createToken('admin-spa', ['cockpit'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    /** Setup rows are created without events, so only the request under test can purge. */
    private function review(array $overrides = []): Feedback
    {
        return Feedback::withoutEvents(fn () => Feedback::create([
            'reference_code' => ReferenceCodeGenerator::generate(DocumentType::Feedback),
            'public_token' => Feedback::mintToken(),
            'name' => 'Aina Client',
            'overall' => 5,
            'publish_consent' => true,
            'attribution_name' => 'Aina R.',
            'praise' => 'Gorgeous UI.',
            ...$overrides,
        ]));
    }

    private function assertPurgedOnce(): void
    {
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === self::URL && $r->method() === 'POST');
    }

    public function test_publishing_purges_once(): void
    {
        $feedback = $this->review(['status' => 'approved']);

        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", ['status' => 'published'], $this->adminHeaders())->assertOk();

        $this->assertPurgedOnce();
    }

    public function test_unpublishing_purges(): void
    {
        $feedback = $this->review(['status' => 'published', 'published_at' => now()]);

        $this->postJson("/api/v1/admin/feedback/{$feedback->id}/status", ['status' => 'archived'], $this->adminHeaders())->assertOk();

        $this->assertPurgedOnce();
    }

    public function test_editing_a_shown_review_purges(): void
    {
        $feedback = $this->review(['status' => 'published', 'published_at' => now()]);

        $this->putJson("/api/v1/admin/feedback/{$feedback->id}", ['attribution_role' => 'Founder, Roofly'], $this->adminHeaders())->assertOk();

        $this->assertPurgedOnce();
    }

    public function test_deleting_a_shown_review_purges(): void
    {
        $feedback = $this->review(['status' => 'published', 'published_at' => now()]);

        $this->deleteJson("/api/v1/admin/feedback/{$feedback->id}", [], $this->adminHeaders())->assertOk();

        $this->assertPurgedOnce();
    }

    public function test_changes_the_wall_never_showed_do_not_purge(): void
    {
        $headers = $this->adminHeaders();
        $pending = $this->review();
        // Published before the completeness rule existed: never on the wall.
        $hidden = $this->review(['status' => 'published', 'attribution_name' => null, 'publish_consent' => false]);

        $this->putJson("/api/v1/admin/feedback/{$pending->id}", ['attribution_role' => 'Founder'], $headers)->assertOk();
        $this->postJson("/api/v1/admin/feedback/{$pending->id}/status", ['status' => 'approved'], $headers)->assertOk();
        $this->postJson("/api/v1/admin/feedback/{$hidden->id}/status", ['status' => 'archived'], $headers)->assertOk();
        $this->deleteJson("/api/v1/admin/feedback/{$pending->id}", [], $headers)->assertOk();

        Http::assertNothingSent();
    }
}

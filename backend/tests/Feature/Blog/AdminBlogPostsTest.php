<?php

namespace Tests\Feature\Blog;

use App\Models\BlogPost;
use App\Models\PageView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The blog CMS (cockpit-only): drafts may be incomplete, `publish` is the
 * completeness gate and stamps published_at once, slugs are generated /
 * normalised / de-duplicated, the list filters and carries page-view counts,
 * delete is soft and hides the post publicly, and `render` previews without
 * saving. Workspace tokens are rejected like every other /v1/admin route.
 */
class AdminBlogPostsTest extends TestCase
{
    use RefreshDatabase;

    private function adminHeaders(?User $founder = null): array
    {
        $founder ??= User::factory()->founder()->create();
        $token = $founder->createToken('admin-spa', ['cockpit'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Still Managing Enquiries Through WhatsApp?',
            'excerpt' => 'WhatsApp is convenient. Most customers already know how to use it.',
            'sections' => [
                ['heading' => 'Notice what keeps repeating', 'body_md' => 'Do customers ask for the same updates?'],
            ],
            'category' => 'Systems',
            'tags' => ['portal', 'whatsapp'],
        ], $overrides);
    }

    public function test_create_generates_the_slug_and_reading_time_and_starts_as_draft(): void
    {
        $res = $this->postJson('/api/v1/admin/blog/posts', $this->payload(), $this->adminHeaders())
            ->assertCreated()
            ->assertJsonPath('data.slug', 'still-managing-enquiries-through-whatsapp')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.reading_minutes', 1)
            ->assertJsonPath('data.sections.0.heading', 'Notice what keeps repeating');

        $this->assertMatchesRegularExpression('/^s_[a-z0-9]{6}$/', $res->json('data.sections.0.id'));
    }

    public function test_format_defaults_to_article_and_accepts_known_values(): void
    {
        $headers = $this->adminHeaders();

        $id = $this->postJson('/api/v1/admin/blog/posts', $this->payload(), $headers)
            ->assertCreated()
            ->assertJsonPath('data.format', 'article')
            ->json('data.id');

        $this->putJson("/api/v1/admin/blog/posts/{$id}", $this->payload(['format' => 'guide']), $headers)
            ->assertOk()
            ->assertJsonPath('data.format', 'guide');

        $this->putJson("/api/v1/admin/blog/posts/{$id}", $this->payload(['format' => 'poem']), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['format']);
    }

    public function test_create_normalises_a_custom_slug_and_suffixes_a_collision(): void
    {
        BlogPost::factory()->create(['slug' => 'my-post']);

        $this->postJson('/api/v1/admin/blog/posts', $this->payload(['slug' => ' My Post! ']), $this->adminHeaders())
            ->assertCreated()
            ->assertJsonPath('data.slug', 'my-post-2');
    }

    public function test_validation_limits(): void
    {
        $this->postJson('/api/v1/admin/blog/posts', $this->payload([
            'title' => str_repeat('x', 161),
            'seo_title' => str_repeat('x', 71),
            'tags' => array_fill(0, 11, 't'),
            'cover_image_url' => 'javascript:alert(1)',
            'sections' => [['heading' => '', 'body_md' => 'x', 'image_url' => 'data:x']],
        ]), $this->adminHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'seo_title', 'tags', 'cover_image_url', 'sections.0.heading', 'sections.0.image_url']);
    }

    public function test_publish_gates_on_completeness_then_stamps_published_at_once(): void
    {
        $headers = $this->adminHeaders();

        // A draft may be incomplete.
        $id = $this->postJson('/api/v1/admin/blog/posts', $this->payload(['excerpt' => '', 'sections' => []]), $headers)
            ->assertCreated()
            ->json('data.id');

        $this->postJson("/api/v1/admin/blog/posts/{$id}/publish", [], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['excerpt', 'sections']);

        $this->putJson("/api/v1/admin/blog/posts/{$id}", $this->payload(), $headers)->assertOk();

        $first = $this->postJson("/api/v1/admin/blog/posts/{$id}/publish", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->json('data.published_at');
        $this->assertNotNull($first);

        $this->postJson("/api/v1/admin/blog/posts/{$id}/unpublish", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.published_at', $first);

        // Re-publishing keeps the original date.
        $this->postJson("/api/v1/admin/blog/posts/{$id}/publish", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.published_at', $first);
    }

    public function test_update_can_change_a_published_slug(): void
    {
        $post = BlogPost::factory()->published()->create(['slug' => 'old-slug']);

        $this->putJson("/api/v1/admin/blog/posts/{$post->id}", $this->payload(['slug' => 'new-slug']), $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('data.slug', 'new-slug')
            ->assertJsonPath('data.status', 'published');

        $this->getJson('/api/v1/blog/posts/old-slug')->assertNotFound();
        $this->getJson('/api/v1/blog/posts/new-slug')->assertOk();
    }

    public function test_index_filters_and_counts_views(): void
    {
        $headers = $this->adminHeaders();
        $pub = BlogPost::factory()->published()->create(['title' => 'Portal timing', 'slug' => 'portal-timing']);
        BlogPost::factory()->create(['title' => 'Draft idea']);
        PageView::create(['path' => '/blog/portal-timing', 'ip_hash' => 'a', 'user_agent' => 'x', 'referrer' => null, 'viewed_at' => now()]);
        PageView::create(['path' => '/blog/portal-timing', 'ip_hash' => 'b', 'user_agent' => 'x', 'referrer' => null, 'viewed_at' => now()]);

        $res = $this->getJson('/api/v1/admin/blog/posts?status=published', $headers)->assertOk();
        $this->assertSame([$pub->id], array_column($res->json('data'), 'id'));
        $this->assertSame(2, $res->json('data.0.views'));

        $this->getJson('/api/v1/admin/blog/posts?q=draft', $headers)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_index_pages_by_the_chosen_size(): void
    {
        $headers = $this->adminHeaders();
        BlogPost::factory()->count(23)->create();

        // 20 a page by default; the "per page" picker offers 10 / 20 / 50.
        $this->getJson('/api/v1/admin/blog/posts', $headers)
            ->assertJsonCount(20, 'data')->assertJsonPath('meta.per_page', 20);
        $this->getJson('/api/v1/admin/blog/posts?per_page=10&page=3', $headers)
            ->assertJsonCount(3, 'data')->assertJsonPath('meta.last_page', 3);
        $this->getJson('/api/v1/admin/blog/posts?per_page=50', $headers)
            ->assertJsonCount(23, 'data')->assertJsonPath('meta.last_page', 1);

        $this->getJson('/api/v1/admin/blog/posts?per_page=500', $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
    }

    public function test_delete_soft_deletes_and_hides_publicly(): void
    {
        $post = BlogPost::factory()->published()->create();

        $this->deleteJson("/api/v1/admin/blog/posts/{$post->id}", [], $this->adminHeaders())->assertOk();

        $this->assertSoftDeleted('blog_posts', ['id' => $post->id]);
        $this->getJson("/api/v1/blog/posts/{$post->slug}")->assertNotFound();
    }

    public function test_render_previews_without_saving(): void
    {
        $res = $this->postJson('/api/v1/admin/blog/render', [
            'excerpt' => 'Intro',
            'sections' => [['heading' => 'Keep the human part', 'body_md' => 'A portal **keeps** people.']],
        ], $this->adminHeaders())->assertOk();

        $this->assertStringContainsString('<strong>keeps</strong>', $res->json('sections.0.body_html'));
        $this->assertSame('keep-the-human-part', $res->json('toc.0.id'));
        $this->assertSame(1, $res->json('reading_minutes'));
        $this->assertSame(0, BlogPost::count());
    }

    public function test_faqs_are_saved_and_returned_on_create_and_update(): void
    {
        $headers = $this->adminHeaders();
        $faqs = [
            ['question' => 'How long does a portal take?', 'answer' => 'Four to eight weeks for a first version.'],
            ['question' => 'Do I need an app?', 'answer' => 'Usually not — a web portal works on every phone.'],
        ];

        $id = $this->postJson('/api/v1/admin/blog/posts', $this->payload(['faqs' => $faqs]), $headers)
            ->assertCreated()
            ->assertJsonPath('data.faqs', $faqs)
            ->json('data.id');
        // MySQL re-orders JSON object keys on store, so compare through faqList() (the shape the resources serve).
        $this->assertSame($faqs, BlogPost::findOrFail($id)->faqList());

        // A full save replaces the list; blank rows are dropped and text trimmed.
        $this->putJson("/api/v1/admin/blog/posts/{$id}", $this->payload(['faqs' => [
            ['question' => ' Is hosting included? ', 'answer' => 'Yes, for the first year.'],
            ['question' => '', 'answer' => ''],
        ]]), $headers)
            ->assertOk()
            ->assertJsonPath('data.faqs', [['question' => 'Is hosting included?', 'answer' => 'Yes, for the first year.']]);

        // The editor always sends the whole post — no `faqs` means none.
        $this->putJson("/api/v1/admin/blog/posts/{$id}", $this->payload(), $headers)
            ->assertOk()
            ->assertJsonPath('data.faqs', []);
    }

    public function test_faq_validation_limits(): void
    {
        $headers = $this->adminHeaders();
        $faq = ['question' => 'Q?', 'answer' => 'A.'];

        $this->postJson('/api/v1/admin/blog/posts', $this->payload(['faqs' => array_fill(0, 9, $faq)]), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['faqs']);

        $res = $this->postJson('/api/v1/admin/blog/posts', $this->payload(['faqs' => [
            ['question' => 'Only a question', 'answer' => ''],
            ['question' => '', 'answer' => 'Only an answer'],
            ['question' => str_repeat('q', 201), 'answer' => str_repeat('a', 1201)],
        ]]), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['faqs.0.answer', 'faqs.1.question', 'faqs.2.question', 'faqs.2.answer']);
        // Readable field names in the editor's error list, not "faqs.0.answer".
        $this->assertStringContainsString('FAQ answer', $res->json('errors')['faqs.0.answer'][0]);

        $this->assertSame(0, BlogPost::count());
    }

    public function test_render_previews_faqs_and_their_toc_entry(): void
    {
        $res = $this->postJson('/api/v1/admin/blog/render', [
            'sections' => [['heading' => 'One', 'body_md' => 'x']],
            'faqs' => [['question' => ' Q? ', 'answer' => 'A.'], ['question' => '', 'answer' => '']],
        ], $this->adminHeaders())->assertOk();

        $this->assertSame([['question' => 'Q?', 'answer' => 'A.']], $res->json('faqs'));
        $this->assertSame([['id' => 'one', 'heading' => 'One'], ['id' => BlogPost::FAQ_ANCHOR, 'heading' => BlogPost::FAQ_HEADING]], $res->json('toc'));
        $this->assertSame(0, BlogPost::count());
    }

    public function test_admin_blog_rejects_a_workspace_token(): void
    {
        $token = User::factory()->marketer()->create()->createToken('team-spa', ['workspace'])->plainTextToken;

        $this->getJson('/api/v1/admin/blog/posts', ['Authorization' => "Bearer {$token}"])->assertForbidden();
    }

    public function test_guide_serves_the_shared_voice_structure_and_cta_defaults(): void
    {
        $this->getJson('/api/v1/admin/blog/guide', $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('data.voice', config('blog.voice'))
            ->assertJsonPath('data.structure', config('blog.structure'))
            ->assertJsonPath('data.cta_defaults', config('blog.cta_defaults'))
            ->assertJsonPath('data.formats', BlogPost::FORMATS);
    }

    public function test_guide_lists_the_categories_and_topics_in_use_for_the_editor_pickers(): void
    {
        BlogPost::factory()->create(['category' => 'Systems', 'tags' => ['Cloudflare', 'portal']]);
        BlogPost::factory()->published()->create(['category' => 'systems', 'tags' => ['cloudflare', 'AI']]);
        BlogPost::factory()->create(['category' => 'Deleted cat', 'tags' => ['gone']])->delete();

        // Case-insensitive de-dupe (the oldest post's spelling wins), sorted
        // case-insensitively, drafts included, deleted posts excluded.
        $this->getJson('/api/v1/admin/blog/guide', $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('data.categories', ['Systems'])
            ->assertJsonPath('data.tags', ['AI', 'Cloudflare', 'portal']);
    }

    public function test_guide_rejects_a_connector_token(): void
    {
        $connector = User::factory()->founder()->create()->createToken('mcp-connector', ['connector:read', 'connector:draft'])->plainTextToken;
        $this->getJson('/api/v1/admin/blog/guide', ['Authorization' => "Bearer {$connector}"])->assertForbidden();
    }
}

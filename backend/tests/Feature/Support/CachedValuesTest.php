<?php

namespace Tests\Feature\Support;

use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\PublicTestimonialsController;
use App\Models\PricingConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

/**
 * config/cache.php sets `serializable_classes => false` (Laravel 13 hardening):
 * in production a PHP object read back from the cache — an Eloquent model, a
 * Collection, a Carbon — comes back unusable. The test suite's array store
 * keeps values as they were written, so each cached path is checked here for
 * what it actually stores. A new Cache::remember belongs in this list.
 */
class CachedValuesTest extends TestCase
{
    use RefreshDatabase;

    private function assertHoldsNoObjects(string $key): void
    {
        $this->assertTrue(Cache::has($key), "{$key} was not cached");
        $this->assertDoesNotMatchRegularExpression(
            '/(^|[;{])O:\d+:"/',
            serialize(Cache::get($key)),
            "{$key} caches a PHP object — store plain arrays / scalars (config/cache.php)",
        );
    }

    private function adminHeaders(): array
    {
        $token = User::factory()->founder()->create()->createToken('admin-spa', ['cockpit'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_the_active_pricing_config_is_cached_as_attributes_and_rebuilt(): void
    {
        $created = PricingConfig::factory()->create();

        $first = PricingConfig::getActive();           // DB → cache
        $this->assertHoldsNoObjects(PricingConfig::ACTIVE_CACHE_KEY);

        $cached = PricingConfig::getActive();          // rebuilt from the cached array
        $this->assertInstanceOf(PricingConfig::class, $cached);
        $this->assertTrue($cached->exists);
        $this->assertSame($created->id, $cached->id);
        $this->assertSame($first->config, $cached->config);    // casts still apply
        $this->assertTrue($cached->active);
        $this->assertFalse($cached->isDirty());
    }

    public function test_every_cached_endpoint_stores_only_arrays_and_scalars(): void
    {
        PricingConfig::factory()->create();
        $headers = $this->adminHeaders();

        $this->getJson('/api/v1/quote-builder/config')->assertOk();
        $this->assertHoldsNoObjects('quote_builder_config_v1');

        $this->getJson('/api/v1/testimonials')->assertOk();
        $this->assertHoldsNoObjects(PublicTestimonialsController::CACHE_KEY);

        $this->getJson('/api/v1/admin/dashboard/counts', $headers)->assertOk();
        $this->assertHoldsNoObjects(DashboardController::COUNTS_CACHE_KEY);

        $this->getJson('/api/v1/admin/analytics/overview?range=30d', $headers)->assertOk();
        $this->assertHoldsNoObjects('admin:analytics:overview:v2:30');

        $this->getJson('/api/v1/admin/analytics/attribution', $headers)->assertOk();
        $this->assertHoldsNoObjects('admin:analytics:attribution:v2');

        $this->getJson('/api/v1/admin/analytics/report', $headers)->assertOk();
        $this->assertHoldsNoObjects('analytics:month:'.now()->format('Y-m').':v1');
    }

    public function test_the_guard_catches_a_cached_object(): void
    {
        Cache::put('probe', ['rows' => collect([1, 2])]);

        $this->expectException(AssertionFailedError::class);
        $this->assertHoldsNoObjects('probe');
    }
}

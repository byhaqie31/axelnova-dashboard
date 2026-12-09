<?php

namespace Tests\Feature\Collaborations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * RekaWARE ships as a data migration (seeders never run on deploy) and starts
 * hidden: the owner makes it Live from the admin after checking the page.
 */
class RekawareSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_rekaware_ships_hidden_with_its_logos(): void
    {
        $this->assertDatabaseHas('collaboration_partners', [
            'slug' => 'rekaware',
            'name' => 'RekaWARE',
            'website_url' => 'https://rekaware.com.my',
            'founder_name' => 'Nur Irfan',
            'logo_url' => '/logos/rekaware-wordmark.png',
            'symbol_url' => '/logos/rekaware-symbol.png',
            'active' => false,
        ]);

        // Hidden means no public page, card or credit until it is made Live.
        $this->getJson('/api/v1/collaborations/rekaware')->assertNotFound();
        $this->assertNotContains('rekaware', collect($this->getJson('/api/v1/collaborations')->json('data'))->pluck('slug'));
    }

    public function test_it_is_public_once_made_live(): void
    {
        DB::table('collaboration_partners')->where('slug', 'rekaware')->update(['active' => true]);

        $this->getJson('/api/v1/collaborations/rekaware')
            ->assertOk()
            ->assertJsonPath('data.name', 'RekaWARE')
            ->assertJsonPath('data.services.0', 'Web design')
            ->assertJsonPath('data.projects', []);
    }

    public function test_the_logo_files_the_seed_points_at_exist(): void
    {
        $public = base_path('../frontend/public');

        if (! is_dir($public)) {
            $this->markTestSkipped('frontend/ is not mounted beside backend/ in this environment.');
        }

        $this->assertFileExists("{$public}/logos/rekaware-wordmark.png");
        $this->assertFileExists("{$public}/logos/rekaware-symbol.png");
    }
}

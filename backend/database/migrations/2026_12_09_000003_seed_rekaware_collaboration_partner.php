<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RekaWARE — the second studio partner, launched as the "Axel Nova × RekaWARE"
 * collaboration (hand-built page: /collaborations/rekaware). Seeders never run
 * on deploy, so the row ships as a data migration (insert-if-missing).
 *
 * It starts HIDDEN (active = false): the owner checks the page and makes it
 * Live from Partners › Collaborations in the admin, where every field but the
 * slug can be edited from then on. Public facts only — the repo is public.
 * See docs/global/COLLABORATIONS.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('collaboration_partners')->where('slug', 'rekaware')->exists()) {
            return;
        }

        DB::table('collaboration_partners')->insert([
            'slug' => 'rekaware',
            'name' => 'RekaWARE',
            'tagline' => 'We build websites.',
            'summary' => 'A Malaysian studio designing and building fast, expressive websites and web apps.',
            'story' => implode("\n\n", [
                'RekaWARE is a small Malaysian studio with big intent. Led by Nur Irfan, it designs and builds '
                .'expressive, fast, dependable websites and web apps for teams that care about craft.',
                'Its work runs from art direction, interface design and design systems to production builds with '
                .'a CMS the team can actually use, scroll-driven motion, and performance and technical SEO, with '
                .'care and maintenance after launch. Small enough to move quickly, serious enough to ship '
                .'production-grade software.',
            ]),
            'logo_url' => '/logos/rekaware-wordmark.png',
            'symbol_url' => '/logos/rekaware-symbol.png',
            'website_url' => 'https://rekaware.com.my',
            'founder_name' => 'Nur Irfan',
            'founder_role' => 'Founder',
            'location' => 'Malaysia',
            'services' => json_encode(['Web design', 'Web development', 'Motion & animation', 'Performance & SEO', 'Care & maintenance']),
            'partner_since' => '2026-12-01',
            'active' => false,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('collaboration_partners')->where('slug', 'rekaware')->delete();
    }
};

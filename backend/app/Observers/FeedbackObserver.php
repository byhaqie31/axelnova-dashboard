<?php

namespace App\Observers;

use App\Http\Controllers\Api\V1\PublicTestimonialsController;
use App\Models\Feedback;
use App\Support\SiteCache;
use Illuminate\Support\Facades\Cache;

/**
 * Every save / delete drops the cached testimonial feed. A change a visitor
 * could see — a review that is or was on the wall (Feedback::isOnWall), so
 * publishing, unpublishing and editing a shown review all count — also purges
 * the Nuxt page cache (SiteCache): the home page renders the wall and is
 * swr-cached, so without the purge a change waits for a re-render.
 */
class FeedbackObserver
{
    public function __construct(private SiteCache $site) {}

    public function saved(Feedback $feedback): void
    {
        Cache::forget(PublicTestimonialsController::CACHE_KEY);

        // `saved` fires before the originals are synced, so wasOnWall() still
        // reads the pre-save row — an unpublish (on → off the wall) counts.
        $touchesWall = $feedback->isOnWall() || $feedback->wasOnWall();

        if ($touchesWall && ($feedback->wasRecentlyCreated || $feedback->wasChanged())) {
            $this->site->purge();
        }
    }

    public function deleted(Feedback $feedback): void
    {
        Cache::forget(PublicTestimonialsController::CACHE_KEY);

        if ($feedback->isOnWall()) {
            $this->site->purge();
        }
    }

    public function restored(Feedback $feedback): void
    {
        $this->deleted($feedback);
    }
}

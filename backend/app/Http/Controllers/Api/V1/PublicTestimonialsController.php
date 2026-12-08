<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * The public testimonial wall feed. Only reviews that are published by an
 * admin, consented by the client, AND complete (the name they approved + a
 * quote — Feedback::scopeOnWall) leave the server; a row the wall can't show
 * is never sent, because the feed also lands in the home page's SSR payload.
 * Only the wall-safe fields are exposed. Cached 1h; FeedbackObserver clears
 * the key on every save/delete.
 */
class PublicTestimonialsController extends Controller
{
    // v2: the feed gained the completeness filter — the bump drops any v1 entry
    // still holding incomplete rows the moment this deploys.
    public const CACHE_KEY = 'public_testimonials_v2';

    public function index(): JsonResponse
    {
        $testimonials = Cache::remember(self::CACHE_KEY, 3600, function () {
            return Feedback::query()
                ->onWall()
                ->orderByDesc('featured')
                ->orderBy('sort_order')
                ->orderByDesc('published_at')
                ->get()
                ->map(fn (Feedback $f) => [
                    'attribution_name' => $f->attribution_name,
                    'attribution_role' => $f->attribution_role,
                    'project_label' => $f->project_label,
                    'overall' => $f->overall,
                    'praise' => $f->praise,
                ])
                ->values()
                ->all();
        });

        return response()->json(['data' => $testimonials]);
    }
}

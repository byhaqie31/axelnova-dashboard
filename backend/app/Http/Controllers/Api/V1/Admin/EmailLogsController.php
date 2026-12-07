<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmailLogResource;
use App\Models\EmailLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/admin/emails — the email log. Two readers:
 *
 * - each record's "Emails" panel: filter by a record (`related_type` +
 *   `related_id`, the EmailLog::RELATED aliases) or by an address (`email` —
 *   a client page lists everything ever sent to them);
 * - the /admin/emails page: no record or address, so every email ever sent,
 *   narrowed by `status` (or `problems`), `route`, `audience` and `search`.
 *
 * Newest first, 25 a page. `meta.problems` counts the bounced / spam / failed
 * sends across EVERY page, so the sidebar card can warn about an old failure
 * that isn't on the first page; `meta.routes` counts the matching sends per
 * route (Resend vs the Hostinger backup) and `meta.first_sent_at` is when the
 * log begins. The log is ours and never pruned — Resend itself keeps an email
 * for only 30 days.
 */
class EmailLogsController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'related_type' => ['nullable', Rule::in(array_keys(EmailLog::RELATED))],
            'related_id' => ['required_with:related_type', 'nullable', 'integer'],
            'email' => ['nullable', 'email', 'max:255'],
            'status' => ['nullable', Rule::in([...array_keys(EmailLog::RANK), 'problems'])],
            'route' => ['nullable', Rule::in(['resend', 'hostinger'])],
            'audience' => ['nullable', Rule::in(['client', 'partner', 'team', 'admin'])],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $query = EmailLog::with('triggeredBy:id,name')
            ->latest('created_at')
            ->latest('id');

        if (filled($data['related_type'] ?? null)) {
            $query->where('related_type', $data['related_type'])->where('related_id', $data['related_id']);
        } elseif (filled($data['email'] ?? null)) {
            $query->where('to_email', $data['email']);
        }

        if (filled($data['route'] ?? null)) {
            $query->where('route', $data['route']);
        }
        if (filled($data['audience'] ?? null)) {
            $query->where('audience', $data['audience']);
        }
        if (filled($data['search'] ?? null)) {
            $term = '%'.addcslashes($data['search'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('to_email', 'like', $term)
                ->orWhere('to_name', 'like', $term)
                ->orWhere('subject', 'like', $term));
        }

        // Counted before the status filter: the warning and the route split
        // describe everything that matches, whichever status pill is chosen.
        $problems = (clone $query)->whereIn('status', EmailLog::PROBLEMS)->count();
        $routes = (clone $query)->reorder()->whereNotNull('route')
            ->selectRaw('route, count(*) as sends')->groupBy('route')
            ->pluck('sends', 'route')->map(fn ($n) => (int) $n);

        if (filled($data['status'] ?? null)) {
            $data['status'] === 'problems'
                ? $query->whereIn('status', EmailLog::PROBLEMS)
                : $query->where('status', $data['status']);
        }

        return EmailLogResource::collection($query->paginate(25))
            ->additional(['meta' => [
                'problems' => $problems,
                'routes' => (object) $routes->all(),
                'first_sent_at' => EmailLog::query()->oldest('created_at')->value('created_at')?->toIso8601String(),
            ]]);
    }
}

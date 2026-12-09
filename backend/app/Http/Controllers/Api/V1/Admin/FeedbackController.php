<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminFeedbackStoreRequest;
use App\Http\Requests\Admin\AdminFeedbackUpdateRequest;
use App\Http\Resources\FeedbackResource;
use App\Jobs\RequestFeedbackJob;
use App\Models\Feedback;
use App\Models\Order;
use App\Support\DocumentType;
use App\Support\ReferenceCodeGenerator;
use App\Support\SortOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class FeedbackController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Feedback::with('order')->latest('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reference_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Stat tiles ride along so the index is one round-trip — and one table
        // scan (conditional aggregates), not four. AVG skips NULLs by itself.
        $statsRow = Feedback::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("COALESCE(SUM(status = 'pending'), 0) as pending")
            ->selectRaw("COALESCE(SUM(status = 'published'), 0) as published")
            ->selectRaw('AVG(overall) as avg_overall')
            ->first();

        $stats = [
            'total' => (int) $statsRow->total,
            'pending' => (int) $statsRow->pending,
            'published' => (int) $statsRow->published,
            // What the homepage actually shows — published AND complete. Its own
            // query so the wall rule stays in one place (Feedback::scopeOnWall).
            'on_wall' => Feedback::onWall()->count(),
            'avg_overall' => round((float) $statsRow->avg_overall, 1) ?: null,
        ];

        return FeedbackResource::collection($query->paginate(20))
            ->additional(['stats' => $stats]);
    }

    /**
     * Every row's wall position, two ints per row — feeds the detail page's
     * sort-order picker, which needs the full occupancy map (the paginated
     * index caps at 20 and would silently hide positions).
     */
    public function sortOrders(): JsonResponse
    {
        return response()->json([
            'data' => Feedback::orderBy('sort_order')->get(['id', 'sort_order']),
        ]);
    }

    /**
     * Three create modes:
     * - `request` — anchor to an order, mint token + AXNF code, email the
     *   client their /feedback/{token} link (queued — or copy-link only).
     *   Name/email are snapshotted from the order's client.
     * - `general` — order-less link for anyone (client, prospect, partner).
     *   Email optional: present = the link is emailed, absent = copy-link only.
     * - `log`     — feedback already received offline; admin enters the
     *   scores directly and the row is born submitted.
     */
    public function store(AdminFeedbackStoreRequest $request): JsonResponse
    {
        $data = $request->validated();
        // request + general both wait for the recipient to fill the form.
        $awaitsClient = in_array($data['mode'], ['request', 'general'], true);

        // General feedback is order-less by definition — ignore any stray id.
        $order = $data['mode'] !== 'general' && isset($data['order_id'])
            ? Order::with('client')->find($data['order_id'])
            : null;

        $feedback = DB::transaction(function () use ($data, $order, $awaitsClient) {
            $placed = SortOrder::placeNew(Feedback::class, [], (int) ($data['sort_order'] ?? 0));

            return Feedback::create([
                'reference_code' => ReferenceCodeGenerator::generate(DocumentType::Feedback),
                'public_token' => Feedback::mintToken(),
                'order_id' => $order?->id,
                'client_id' => $order?->client_id,
                // Snapshot for display — explicit input wins, order's client fills the gap.
                'name' => $data['name'] ?? $order?->client?->name,
                'email' => $data['email'] ?? $order?->client?->email,
                'project_label' => $data['project_label'] ?? null,
                'overall' => $data['overall'] ?? null,
                'rating_design' => $data['rating_design'] ?? null,
                'rating_communication' => $data['rating_communication'] ?? null,
                'rating_delivery' => $data['rating_delivery'] ?? null,
                'rating_value' => $data['rating_value'] ?? null,
                'nps' => $data['nps'] ?? null,
                'praise' => $data['praise'] ?? null,
                'improve' => $data['improve'] ?? null,
                'publish_consent' => (bool) ($data['publish_consent'] ?? false),
                'attribution_name' => $data['attribution_name'] ?? null,
                'attribution_role' => $data['attribution_role'] ?? null,
                'status' => 'pending',
                'source' => 'admin',
                'featured' => (bool) ($data['featured'] ?? false),
                'sort_order' => $placed,
                'submitted_at' => $awaitsClient ? null : now(),
            ]);
        });

        // Emailing is optional — off (or no address on file) means
        // "create + copy the link yourself".
        if ($awaitsClient && $request->boolean('send_email', true) && $feedback->email) {
            RequestFeedbackJob::dispatch($feedback->id);
        }

        return (new FeedbackResource($feedback->load('order')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Feedback $feedback): FeedbackResource
    {
        // First admin open of a pending review stamps the audit timestamp.
        if ($feedback->status === 'pending' && $feedback->reviewed_at === null) {
            $feedback->update(['reviewed_at' => now()]);
        }

        return new FeedbackResource($feedback->load('order'));
    }

    public function update(AdminFeedbackUpdateRequest $request, Feedback $feedback): FeedbackResource|JsonResponse
    {
        $data = $request->validated();

        // The publish guard judges what this save CHANGES, on the row as the
        // save would leave it (the clone is never saved): publishing needs a
        // complete review, and a review the homepage shows can't be edited off
        // it in place (consent off, name cleared) — archive it first. A legacy
        // published-but-hidden review still saves, so its name can be added.
        $resulting = (clone $feedback)->fill(Arr::except($data, ['sort_order']));
        $publishing = $resulting->status === 'published' && $feedback->status !== 'published';
        $knocksOffWall = $feedback->isOnWall() && $resulting->status === 'published' && ! $resulting->isOnWall();
        if (($publishing || $knocksOffWall) && ($error = $this->guardTransition($resulting, 'published'))) {
            return $error;
        }
        if (($data['status'] ?? null) === 'published' && $feedback->published_at === null) {
            $data['published_at'] = now();
        }

        if (array_key_exists('sort_order', $data) && $data['sort_order'] !== null) {
            $data['sort_order'] = DB::transaction(
                fn () => SortOrder::move($feedback, (int) $data['sort_order'], []),
            );
        }

        $feedback->update($data);

        return new FeedbackResource($feedback->fresh()->load('order'));
    }

    /** pending → approved → published (or archived). Nothing auto-publishes; publishing passes guardTransition. */
    public function updateStatus(Request $request, Feedback $feedback): JsonResponse
    {
        $request->validate([
            'status' => ['required', 'in:pending,approved,published,archived'],
        ]);

        if ($error = $this->guardTransition($feedback, $request->status)) {
            return $error;
        }

        $updates = ['status' => $request->status];
        if ($request->status === 'published' && $feedback->published_at === null) {
            $updates['published_at'] = now();
        }

        $feedback->update($updates);

        return response()->json(['message' => 'Status updated.', 'status' => $feedback->status]);
    }

    public function destroy(Feedback $feedback): JsonResponse
    {
        $feedback->delete();

        return response()->json(['message' => 'Feedback deleted.']);
    }

    /**
     * The one publish rule, on every path: a published review must be one the
     * wall can show — the client's consent, the name they approved, and a
     * quote (Feedback::wallBlockers). Nothing is published only to be hidden.
     */
    private function guardTransition(Feedback $feedback, string $status): ?JsonResponse
    {
        if ($status !== 'published' || ($missing = $feedback->wallBlockers()) === []) {
            return null;
        }

        $needs = array_map(fn (string $blocker) => match ($blocker) {
            'consent' => 'the client’s consent',
            'attribution_name' => 'the name they approved (attribution name)',
            'praise' => 'a quote',
        }, $missing);
        $list = count($needs) > 1
            ? implode(', ', array_slice($needs, 0, -1)).' and '.end($needs)
            : $needs[0];
        $message = $feedback->getOriginal('status') === 'published'
            ? "A published review needs {$list} — archive it first to change that."
            : "Cannot publish: needs {$list}.";

        return response()->json(['message' => $message, 'missing' => $missing], 422);
    }
}

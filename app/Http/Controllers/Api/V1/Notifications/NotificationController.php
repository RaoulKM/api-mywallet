<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Resources\Notifications\NotificationResource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    /** GET /notifications?filter=all|unread|operations|savings|security&per_page=20 */
    public function index(Request $request)
    {
        $data = $request->validate([
            'filter' => ['nullable', Rule::in(['all', 'unread', 'operations', 'savings', 'security'])],
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $query = $request->user()->appNotifications()->latest()->latest('id');
        match ($data['filter'] ?? 'all') {
            'unread' => $query->whereNull('read_at'),
            'operations', 'savings', 'security' => $query->where('category', $data['filter']),
            default => null,
        };

        return NotificationResource::collection($query->paginate($data['per_page'] ?? 20))
            ->additional(['unread_count' => $this->unread($request)]);
    }

    public function unreadCount(Request $request)
    {
        return response()->json(['unread_count' => $this->unread($request)]);
    }

    public function markRead(Request $request, int $id)
    {
        $n = $request->user()->appNotifications()->findOrFail($id);
        $n->read_at ??= now();
        $n->save();

        return (new NotificationResource($n))->additional(['unread_count' => $this->unread($request)]);
    }

    public function markAllRead(Request $request)
    {
        $count = $request->user()->appNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['updated' => $count, 'unread_count' => 0, 'message' => __('messages.notifications_read')]);
    }

    public function destroy(Request $request, int $id)
    {
        $request->user()->appNotifications()->whereKey($id)->delete();

        return response()->noContent();
    }

    private function unread(Request $request): int
    {
        return $request->user()->appNotifications()->whereNull('read_at')->count();
    }
}

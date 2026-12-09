<?php

namespace App\Http\Controllers;

use App\Http\Requests\NotificationIndexRequest;
use App\Services\Notifications\InternalNotifications;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(NotificationIndexRequest $request, InternalNotifications $links)
    {
        $filters = $request->validated();
        $query = $request->user()->inbox();
        if (! empty($filters['state'])) {
            $filters['state'] === 'read' ? $query->whereNotNull('read_at') : $query->whereNull('read_at');
        }
        $query->when($filters['kind'] ?? null, fn ($q, $v) => $q->where('data->kind', $v));

        $notifications = $query->latest()->orderByDesc('id')->paginate(15)->withQueryString();
        $notifications->setCollection($links->present($request->user(), $notifications->getCollection()));

        return view('notifications.index', ['notifications' => $notifications, 'filters' => $filters]);
    }

    public function read(Request $request, string $notification)
    {
        $item = $request->user()->inbox()->whereKey($notification)->firstOrFail();
        $request->user()->inbox()->whereKey($item->id)->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->route('notifications.index')->with('status', 'Notificação marcada como lida.');
    }

    public function open(Request $request, string $notification, InternalNotifications $links)
    {
        $item = $request->user()->inbox()->whereKey($notification)->firstOrFail();
        $target = $links->target($request->user(), $item->data);
        abort_unless($target, 403);

        return redirect($target);
    }
}

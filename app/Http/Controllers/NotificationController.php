<?php

namespace App\Http\Controllers;

use App\Support\Notifications;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NotificationController extends Controller
{
    private const SHOWN = 100;

    public function index(Request $request): View
    {
        $items = $this->mine($request)->orderByDesc('id')->limit(self::SHOWN)->get()->map(fn ($n) => [
            'id' => $n->id,
            'icon' => Notifications::icon($n->type),
            'text' => Notifications::text($n->type, json_decode((string) $n->params, true) ?: []),
            'read' => $n->read_at !== null,
            'at' => new \DateTimeImmutable($n->created_at),
        ]);

        return view('notifications', ['items' => $items]);
    }

    /** Marks it as read and opens the page it is about. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $this->mine($request)->where('id', $id)->first() ?? abort(404);
        $this->mine($request)->where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);

        return to_route(...Notifications::target($notification->type, json_decode((string) $notification->params, true) ?: []));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->mine($request)->whereNull('read_at')->update(['read_at' => now()]);

        return to_route('notifications.index')->with('flash', ['type' => 'success', 'message' => __('notif.all_read')]);
    }

    private function mine(Request $request): Builder
    {
        return DB::table('notifications')->where('user_id', $request->user()->id);
    }
}

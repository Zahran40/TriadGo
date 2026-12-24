<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    /**
     * Latest notifications of the logged-in user, with the page each one links to
     */
    public function index()
    {
        $user = Auth::user();

        return response()->json(
            Notification::where('user_id', $user->user_id)->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get()
                ->map(fn (Notification $n) => $n->toArray() + [
                    'url' => $n->linkFor($user),
                    'time' => $n->created_at?->diffForHumans(),
                ])
        );
    }

    public function unreadCount()
    {
        return response()->json(['count' => $this->unread()->count()]);
    }

    public function markAsRead($id)
    {
        Notification::where('user_id', Auth::id())->findOrFail($id)->markAsRead();

        return response()->json(['success' => true]);
    }

    public function markAllAsRead()
    {
        $this->unread()->update(['is_read' => true]);

        return response()->json(['success' => true]);
    }

    private function unread()
    {
        return Notification::where('user_id', Auth::id())->where('is_read', false);
    }
}

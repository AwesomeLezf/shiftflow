<?php

namespace App\Http\Controllers;

use App\Enums\LeaveNotificationKind;
use App\Models\LeaveRequest;
use App\Notifications\LeaveRequestNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

class NotificationInboxController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $profile = $user->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        $entries = $user->notifications()->where('type', LeaveRequestNotification::DATABASE_TYPE)
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
        $requestIds = $entries->getCollection()
            ->map(fn (DatabaseNotification $entry): int => (int) ($entry->data['leave_request_id'] ?? 0));
        $visibleRequests = LeaveRequest::query()->visibleTo($profile)->whereKey($requestIds->all())->pluck('id')->flip();

        return Inertia::render('notifications/Index', [
            'notifications' => $entries->through(function (DatabaseNotification $entry) use ($visibleRequests): array {
                $kind = LeaveNotificationKind::tryFrom((string) ($entry->data['kind'] ?? ''));
                $requestId = (int) ($entry->data['leave_request_id'] ?? 0);

                return [
                    'id' => $entry->id,
                    'title' => $kind?->title() ?? __('Leave request update'),
                    'message' => $kind?->message(),
                    'created_at' => $entry->created_at,
                    'read_at' => $entry->read_at,
                    'can_open' => $visibleRequests->has($requestId),
                ];
            }),
        ]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $user = $request->user();
        $profile = $user->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        $entry = $user->notifications()->where('type', LeaveRequestNotification::DATABASE_TYPE)->findOrFail($notification);
        $data = $request->validate(['open' => ['sometimes', 'boolean']]);

        if ($data['open'] ?? false) {
            $leave = LeaveRequest::query()->visibleTo($profile)->findOrFail((int) ($entry->data['leave_request_id'] ?? 0));
            $entry->markAsRead();

            return to_route('leave-requests.show', $leave);
        }

        $entry->markAsRead();

        return back();
    }
}

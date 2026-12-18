<?php

namespace App\Notifications;

use App\Enums\LeaveNotificationKind;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeaveRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const DATABASE_TYPE = 'leave-request';

    public function __construct(
        public readonly int $leaveRequestId,
        public readonly LeaveNotificationKind $kind,
        public readonly ?int $stepId = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return $notifiable->hasVerifiedEmail() ? ['mail'] : [];
    }

    public function databaseType(User $notifiable): string
    {
        return self::DATABASE_TYPE;
    }

    /** @return array{leave_request_id: int, kind: string} */
    public function toDatabase(User $notifiable): array
    {
        return ['leave_request_id' => $this->leaveRequestId, 'kind' => $this->kind->value];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        if ($channel === 'database') {
            return true;
        }

        $profile = $notifiable->employeeProfile;
        if ($profile?->is_active !== true || ! $notifiable->hasVerifiedEmail()) {
            return false;
        }

        $query = match ($this->kind) {
            LeaveNotificationKind::ApprovalRequested, LeaveNotificationKind::ApprovalReminder => LeaveRequest::query()
                ->assignedTo($profile)->awaitingDecision()
                ->when($this->stepId !== null, fn ($query) => $query
                    ->whereHas('approvalStep', fn ($step) => $step->whereKey($this->stepId))),
            LeaveNotificationKind::Withdrawn => LeaveRequest::query()->visibleTo($profile),
            default => $profile->leaveRequests()->getQuery(),
        };

        return $query->whereKey($this->leaveRequestId)->exists();
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->kind->title())
            ->greeting(__('leave_notifications.greeting'))
            ->line($this->kind->message())
            ->action(__('leave_notifications.action'), route('leave-requests.show', $this->leaveRequestId));
    }
}

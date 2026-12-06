<?php

namespace App\Domain\Workflow\Notifications;

use App\Domain\Notifications\Concerns\UsesConfiguredChannels;
use App\Domain\Notifications\NotificationCategory;
use App\Domain\Workflow\Models\ApprovalEscalation;
use App\Domain\Workflow\Models\ApprovalRequest;
use App\Domain\Workflow\Models\ApprovalRequestStage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApprovalEscalatedNotification extends Notification
{
    use UsesConfiguredChannels;

    public function __construct(
        public ApprovalRequest $request,
        public ApprovalRequestStage $stage,
        public ApprovalEscalation $escalation,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'approval_escalated',
            'title' => 'Approval SLA breached',
            'category' => NotificationCategory::APPROVAL,
            'icon' => 'exclamation-triangle',
            'url' => route('approvals.show', $this->request->id),
            'approval_request_id' => $this->request->id,
            'approval_request_stage_id' => $this->stage->id,
            'escalation_id' => $this->escalation->id,
            'reason' => $this->escalation->reason,
            'message' => 'An approval stage has breached its SLA: '.$this->escalation->reason,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Approval SLA breached')
            ->line('An approval stage has breached its SLA and has been escalated.')
            ->line('Reason: '.$this->escalation->reason)
            ->action('Review approval', route('approvals.show', $this->request->id));
    }
}

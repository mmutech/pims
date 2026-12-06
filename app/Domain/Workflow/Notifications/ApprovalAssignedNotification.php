<?php

namespace App\Domain\Workflow\Notifications;

use App\Domain\Notifications\Concerns\UsesConfiguredChannels;
use App\Domain\Notifications\NotificationCategory;
use App\Domain\Workflow\Models\ApprovalRequest;
use App\Domain\Workflow\Models\ApprovalRequestStage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApprovalAssignedNotification extends Notification
{
    use UsesConfiguredChannels;

    public function __construct(
        public ApprovalRequest $request,
        public ApprovalRequestStage $stage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $document = str_replace('_', ' ', $this->request->document_type);
        $stage = $this->stage->stage?->name ?? "Stage {$this->stage->sequence}";

        return [
            'type' => 'approval_assigned',
            'title' => 'Approval required',
            'category' => NotificationCategory::APPROVAL,
            'icon' => 'inbox',
            'url' => route('approvals.show', $this->request->id),
            'approval_request_id' => $this->request->id,
            'approval_request_stage_id' => $this->stage->id,
            'document_type' => $this->request->document_type,
            'document_id' => $this->request->document_id,
            'stage' => $stage,
            'due_at' => $this->stage->sla_due_at?->toIso8601String(),
            'message' => "A {$document} is awaiting your approval at {$stage}.",
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $document = str_replace('_', ' ', $this->request->document_type);

        return (new MailMessage)
            ->subject('Approval required: '.$document)
            ->line("A {$document} is awaiting your approval.")
            ->line('Document: '.$document.' #'.$this->request->document_id)
            ->line('Stage: '.($this->stage->stage?->name ?? "Stage {$this->stage->sequence}"))
            ->action('Review approval', route('approvals.show', $this->request->id));
    }
}

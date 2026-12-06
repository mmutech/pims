<?php

namespace App\Domain\Workflow\Notifications;

use App\Domain\Notifications\Concerns\UsesConfiguredChannels;
use App\Domain\Notifications\NotificationCategory;
use App\Domain\Workflow\Models\ApprovalRequest;
use App\Enums\ApprovalStatus;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApprovalDecisionNotification extends Notification
{
    use UsesConfiguredChannels;

    public function __construct(
        public ApprovalRequest $request,
        public ApprovalStatus $status,
        public ?string $comment = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $document = str_replace('_', ' ', $this->request->document_type);

        return [
            'type' => 'approval_decision',
            'title' => 'Approval request '.strtolower($this->status->label()),
            'category' => NotificationCategory::APPROVAL,
            'icon' => match ($this->status) {
                ApprovalStatus::Approved => 'check-circle',
                ApprovalStatus::Rejected => 'x-circle',
                ApprovalStatus::Returned => 'arrow-uturn-left',
                default => 'inbox',
            },
            'url' => route('approvals.show', $this->request->id),
            'approval_request_id' => $this->request->id,
            'document_type' => $this->request->document_type,
            'document_id' => $this->request->document_id,
            'status' => $this->status->value,
            'comment' => $this->comment,
            'message' => "Your {$document} approval request was {$this->status->value}.",
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Approval request '.$this->status->label())
            ->line('Your approval request has been '.$this->status->value.'.')
            ->when($this->comment !== null, fn (MailMessage $mail) => $mail->line('Comment: '.$this->comment))
            ->action('View document history', route('approvals.show', $this->request->id));
    }
}

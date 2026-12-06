<?php

namespace App\Domain\Notifications\Concerns;

use App\Domain\Administration\Services\MailSettings;
use Throwable;

/**
 * Routes notifications to email only when the administrator has configured
 * and enabled SMTP mail. Database notifications are always written.
 */
trait UsesConfiguredChannels
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return array_merge(['database'], $this->mailChannelEnabled() ? ['mail'] : []);
    }

    protected function mailChannelEnabled(): bool
    {
        try {
            return app(MailSettings::class)->enabled();
        } catch (Throwable) {
            return false;
        }
    }
}

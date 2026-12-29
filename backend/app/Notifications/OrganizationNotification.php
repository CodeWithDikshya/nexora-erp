<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * An in-app notification that belongs to one organization.
 *
 * It carries plain text only, so the queue worker never needs an active
 * organization to deliver it.
 */
abstract class OrganizationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected string $kind = 'general';

    public function __construct(
        public int $organizationId,
        public string $title,
        public string $body,
        public string $link,
    ) {
        $this->afterCommit();
    }

    /** @return list<class-string> */
    public function via(object $notifiable): array
    {
        return [OrganizationDatabaseChannel::class];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'link' => $this->link];
    }
}

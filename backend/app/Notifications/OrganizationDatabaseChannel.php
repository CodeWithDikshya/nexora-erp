<?php

namespace App\Notifications;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/** Laravel's database channel plus the organization the notification belongs to. */
class OrganizationDatabaseChannel extends DatabaseChannel
{
    protected function buildPayload($notifiable, Notification $notification): array
    {
        return [
            ...parent::buildPayload($notifiable, $notification),
            'organization_id' => $notification instanceof OrganizationNotification ? $notification->organizationId : null,
        ];
    }
}

<?php

namespace App\Notifications;

class LeaveRequestedNotification extends OrganizationNotification
{
    protected string $kind = 'leave_requested';
}

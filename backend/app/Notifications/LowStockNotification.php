<?php

namespace App\Notifications;

class LowStockNotification extends OrganizationNotification
{
    protected string $kind = 'low_stock';
}

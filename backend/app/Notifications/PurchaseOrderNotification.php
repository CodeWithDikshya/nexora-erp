<?php

namespace App\Notifications;

class PurchaseOrderNotification extends OrganizationNotification
{
    protected string $kind = 'purchase_order';
}

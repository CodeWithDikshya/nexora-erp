<?php

namespace App\Notifications;

class InvoicePaymentNotification extends OrganizationNotification
{
    protected string $kind = 'invoice_payment';
}

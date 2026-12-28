<?php

namespace App\Enums;

enum TicketCategory: string
{
    case Printing = 'printing';
    case Agent = 'agent';
    case Orders = 'orders';
    case Billing = 'billing';
    case Other = 'other';
}

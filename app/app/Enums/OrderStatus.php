<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Received = 'received';
    case Processing = 'processing';
    case Review = 'review';
    case Printing = 'printing';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case NeedsCustomer = 'needs_customer';
    case Cancelled = 'cancelled';

    /** Statuses the shop still has to act on (shown on the order board). */
    public static function open(): array
    {
        return [self::Received, self::Processing, self::Review, self::NeedsCustomer, self::Printing, self::Ready];
    }

    /** The three-step stage the customer sees on the status page. */
    public function customerStage(): string
    {
        return match ($this) {
            self::Received, self::Processing, self::Review => 'sent',
            self::Printing => 'printing',
            self::Ready, self::Delivered => 'ready',
            self::NeedsCustomer => 'problem',
            self::Cancelled => 'cancelled',
        };
    }

    /** Which dashboard column the order belongs to. */
    public function boardColumn(): ?string
    {
        return match ($this) {
            self::Received, self::Processing, self::Review, self::NeedsCustomer => 'new',
            self::Printing => 'printing',
            self::Ready => 'ready',
            default => null,
        };
    }
}

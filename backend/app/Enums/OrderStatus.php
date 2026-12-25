<?php

namespace App\Enums;

enum OrderStatus: string
{
    case New = 'new';
    case DepositPaid = 'deposit_paid';
    case InProgress = 'in_progress';
    case Ready = 'ready';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Collected = 'collected';
    case Returned = 'returned';
    case ReturnReceived = 'return_received';
    case Cancelled = 'cancelled';

    /** Orders that ended with nothing sold: out of sales, profit and every count of them. Their payments stay as they were recorded. */
    public const DEAD = ['cancelled', 'returned', 'return_received'];

    public function dead(): bool
    {
        return in_array($this->value, self::DEAD, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::New => 'جديد',
            self::DepositPaid => 'العربون اتدفع',
            self::InProgress => 'بيتعمل',
            self::Ready => 'جاهز',
            self::Shipped => 'اتشحن',
            self::Delivered => 'اتسلّم',
            self::Collected => 'تم التحصيل',
            self::Returned => 'مرتجع لشركة الشحن',
            self::ReturnReceived => 'المرتجع وصل',
            self::Cancelled => 'اتلغى',
        };
    }

    /** «مرتجع» is offered once the parcel left the shop, and stays there after the money was collected. */
    public function canReturn(): bool
    {
        return in_array($this, [self::Shipped, self::Delivered, self::Collected], true);
    }

    /** What the customer is told: whether the courier handed the money over is the shop's business, so it is still delivered. */
    public function forCustomer(): self
    {
        return $this === self::Collected ? self::Delivered : $this;
    }

    public function next(): ?self
    {
        return match ($this) {
            self::New => self::DepositPaid,
            self::DepositPaid => self::InProgress,
            self::InProgress => self::Ready,
            self::Ready => self::Shipped,
            self::Shipped => self::Delivered,
            self::Delivered => self::Collected,
            self::Returned => self::ReturnReceived,
            self::Collected, self::ReturnReceived, self::Cancelled => null,
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::New => 'lilac',
            self::DepositPaid => 'cream',
            self::InProgress => 'mauve',
            self::Ready => 'olive',
            self::Shipped => 'rose',
            self::Delivered, self::Collected => 'success',
            self::Returned, self::ReturnReceived, self::Cancelled => 'error',
        };
    }
}

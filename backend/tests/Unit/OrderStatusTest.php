<?php

namespace Tests\Unit;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_next(): void
    {
        $this->assertSame(OrderStatus::DepositPaid, OrderStatus::New->next());
        $this->assertSame(OrderStatus::Delivered, OrderStatus::Shipped->next());
        $this->assertSame(OrderStatus::Collected, OrderStatus::Delivered->next());
        $this->assertNull(OrderStatus::Collected->next());
        $this->assertSame(OrderStatus::ReturnReceived, OrderStatus::Returned->next());
        $this->assertNull(OrderStatus::ReturnReceived->next());
        $this->assertNull(OrderStatus::Cancelled->next());
    }

    public function test_a_return_is_offered_once_the_parcel_left_even_after_collecting(): void
    {
        $can = array_values(array_filter(OrderStatus::cases(), fn ($s) => $s->canReturn()));
        $this->assertSame([OrderStatus::Shipped, OrderStatus::Delivered, OrderStatus::Collected], $can);
        $this->assertSame(OrderStatus::DEAD, array_values(array_intersect(OrderStatus::DEAD, array_map(fn ($s) => $s->value, OrderStatus::cases()))));
        $this->assertTrue(OrderStatus::Returned->dead());
        $this->assertFalse(OrderStatus::Collected->dead());
    }

    public function test_labels_and_tones(): void
    {
        $this->assertSame('بيتعمل', OrderStatus::InProgress->label());
        $this->assertSame('العربون اتدفع', OrderStatus::DepositPaid->label());
        $this->assertSame('اتلغى', OrderStatus::Cancelled->label());
        $this->assertSame('rose', OrderStatus::Shipped->tone());
        $this->assertSame('error', OrderStatus::Cancelled->tone());
        foreach (OrderStatus::cases() as $s) {
            $this->assertContains($s->tone(), ['lilac', 'cream', 'mauve', 'olive', 'rose', 'success', 'error']);
        }
    }

    public function test_source(): void
    {
        $this->assertSame([OrderSource::Whatsapp, OrderSource::Instagram, OrderSource::Other], OrderSource::adminChoices());
        foreach (OrderSource::cases() as $s) {
            $this->assertNotSame('', $s->label());
        }
    }
}

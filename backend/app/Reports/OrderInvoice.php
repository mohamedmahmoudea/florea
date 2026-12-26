<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Reports\Kit\PdfFile;
use App\Support\Phone;

/** «فاتورة PDF»: one order as the customer may keep it. Never the cost, the shop's notes or where the order came from. */
final class OrderInvoice
{
    /** @param Order $order with withMoney() and its items */
    public static function pdf(Order $order): string
    {
        return (new PdfFile)->invoice('فاتورة', ["\u{200E}".$order->code."\u{200E}", 'بتاريخ '.$order->created_at->format('Y/m/d')], self::data($order));
    }

    /** The arrays of resources/views/report/invoice.blade.php. @return array<string, mixed> */
    public static function data(Order $order): array
    {
        $settings = Setting::current();
        $known = ! $order->price_pending;
        $sums = [['label' => 'المنتجات', 'value' => $known ? (int) $order->items_total : null]];
        if ($order->shipping_fee > 0) {
            $sums[] = ['label' => 'الشحن', 'value' => (int) $order->shipping_fee];
        }
        if ($order->discount > 0) {
            $sums[] = ['label' => 'خصم', 'value' => -(int) $order->discount];
        }
        if ($order->family_discount > 0) {
            $sums[] = ['label' => 'خصم عائلة المتاجر', 'value' => -(int) $order->family_discount];
        }
        if ($order->monthly_discount > 0) {
            $sums[] = ['label' => $order->monthlyLabel(), 'value' => -(int) $order->monthly_discount];
        }
        $sums[] = ['label' => 'الإجمالي', 'value' => $known ? $order->total() : null, 'strong' => true];
        $sums[] = ['label' => 'المدفوع', 'value' => (int) $order->paid];
        $sums[] = ['label' => 'الباقي', 'value' => $known ? max(0, $order->balance()) : null, 'strong' => true];

        return [
            'parties' => [
                ['title' => config('brand.name'), 'lines' => [
                    config('brand.slogan'),
                    [config('brand.site'), true],
                    $settings->whatsapp ? 'واتساب: '."\u{200E}".Phone::local((string) $settings->whatsapp)."\u{200E}" : null,
                    $settings->instagram ? ['@'.ltrim((string) $settings->instagram, '@'), true] : null,
                ]],
                ['title' => 'العميل', 'lines' => [
                    $order->customer_name,
                    [$order->phone, true],
                    implode('، ', array_filter([$order->governorate, $order->address])),
                ]],
            ],
            'items' => $order->items->map(fn (OrderItem $i) => [
                'title' => $i->name_snapshot,
                'detail' => self::detail($i),
                'qty' => $i->qty,
                'price' => $i->unit_price,
                'total' => $i->unit_price === null ? null : $i->unit_price * $i->qty,
            ])->all(),
            'sums' => $sums,
            'words' => ['item' => 'المنتج', 'qty' => 'الكمية', 'price' => 'السعر', 'total' => 'الإجمالي'],
            'thanks' => $order->status->dead() ? null : 'شكرًا إنك اخترت فلوريا، ومبروك عليك الهدية.',
            'note' => match (true) {
                $order->status === OrderStatus::Cancelled => 'الطلب ده اتلغى.',
                $order->status->dead() => 'الطلب ده رجع.',
                ! $known => 'سعر الهدية المخصوصة لسه هيتأكد، والإجمالي بيتحدد بعدها.',
                default => null,
            },
        ];
    }

    private static function detail(OrderItem $i): ?string
    {
        return implode(' · ', array_filter([
            ($size = $i->sizeLine()) !== '' ? 'المقاس: '.$size : null,
            ($notes = $i->sizeNotes()) !== '' ? 'ملاحظات المقاس: '.$notes : null,
            ($colors = $i->colorsLine()) !== '' ? 'الألوان: '.$colors : null,
        ])) ?: null;
    }
}

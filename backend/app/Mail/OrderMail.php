<?php

namespace App\Mail;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Reports\Kit\Brand;
use App\Support\Fmt;
use App\Support\Phone;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * One order email (ShopMails says which), in the kit's layout with a plain-text part. Always Arabic: orders do not keep a language.
 *
 * The customer's address was typed by whoever placed the order and nobody checked it, so a customer email carries nothing the
 * tracking page would not show, and none of the text typed in the order form (a stranger could use it to send his own words):
 * the first name only when it is plain letters, the shop's product names, and never the phone, address, colours, card or notes.
 * Its button opens the tracking page, which still asks for the mobile the order was placed with.
 */
final class OrderMail extends Mailable
{
    /** @param Order $order with withMoney() and its items */
    public function __construct(private readonly string $mailKey, private readonly Order $order, private readonly bool $test = false) {}

    public function envelope(): Envelope
    {
        $replyTo = ShopMails::forAdmin($this->mailKey) ? null : ShopMails::replyTo();

        return new Envelope(
            from: new Address((string) config('mail.from.address'), config('brand.name')),
            replyTo: $replyTo ? [new Address($replyTo, config('brand.name'))] : [],
            subject: $this->subjectLine(),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order', text: 'mail.order-text', with: $this->data());
    }

    /** The email as a page, the logo inside it: for «معاينة». */
    public function page(): string
    {
        return view('mail.order', $this->data())->render();
    }

    /** An order nobody placed, for «معاينة» and «ابعت تجربة». */
    public static function sample(string $key): self
    {
        $status = ShopMails::MAILS[$key]['status'] ?? OrderStatus::New;
        $order = (new Order)->forceFill([
            'code' => 'FL-0042', 'source' => OrderSource::Site, 'status' => $status, 'customer_name' => 'سلمى أحمد', 'phone' => '01012345678',
            'email' => 'salma@example.com', 'governorate' => 'الجيزة', 'due_date' => now()->addDays(6), 'shipping_fee' => $status === OrderStatus::New ? 0 : 80,
            'discount' => 0, 'family_discount' => 0, 'deposit_due' => 620, 'price_pending' => false, 'notes' => 'ياريت التغليف يكون روز.',
            'items_total' => 1240, 'paid' => $status === OrderStatus::New || $status === OrderStatus::Cancelled ? 0 : 620,
        ]);
        $order->created_at = Carbon::now();

        return new self($key, $order->setRelation('items', collect([
            new OrderItem(['kind' => 'product', 'name_snapshot' => 'بوكيه توليب شنيل', 'unit_price' => 790, 'qty' => 1, 'colors' => 'روز وأبيض']),
            new OrderItem(['kind' => 'product', 'name_snapshot' => 'ميدالية وردة كروشيه', 'unit_price' => 225, 'qty' => 2]),
        ])), true);
    }

    private function subjectLine(): string
    {
        $o = $this->order;
        $subject = match ($this->mailKey) {
            'order_received' => "طلب {$o->code} وصلنا",
            'order_confirmed' => "طلب {$o->code} اتأكد",
            'order_ready' => "طلب {$o->code} جاهز",
            'order_shipped' => "طلب {$o->code} اتشحن",
            'order_delivered' => "طلب {$o->code} اتسلّم",
            'order_cancelled' => "طلب {$o->code} اتلغى",
            'admin_cancelled' => "طلب {$o->code} ".($o->status === OrderStatus::Returned ? 'رجع' : 'اتلغى')." · {$o->customer_name}",
            default => "طلب جديد {$o->code}".($o->price_pending ? '' : ' · '.number_format($o->total()).' ج.م'),
        };

        return ($this->test ? 'تجربة: ' : '').trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $subject));
    }

    /** @return array<string, mixed> for mail/order.blade.php and its text twin */
    private function data(): array
    {
        return ['subject' => $this->subjectLine()] + (ShopMails::forAdmin($this->mailKey) ? $this->forAdmin() : $this->forCustomer());
    }

    /** @return array<string, mixed> */
    private function forCustomer(): array
    {
        $o = $this->order;
        $brand = Brand::current();
        $name = self::plainName($o->customer_name);
        $paid = (int) $o->paid;
        $left = $o->price_pending ? null : max(0, $o->balance());
        $due = Fmt::latin(Fmt::day($o->due_date));
        $whatsapp = Phone::local((string) Setting::current()->whatsapp);

        $code = ['label' => 'كود الطلب', 'value' => $o->code, 'ltr' => true];
        $when = ['label' => 'ميعاد التسليم المتوقع', 'value' => $due];
        $total = ['label' => $o->shipping_fee > 0 || $o->price_pending ? 'الإجمالي' : 'الإجمالي من غير الشحن', 'value' => $o->price_pending ? 'السعر لسه هيتحدد' : $brand->money($o->total()), 'strong' => true];
        $ship = ['label' => 'الشحن', 'value' => $o->shipping_fee > 0 ? $brand->money($o->shipping_fee) : 'بنأكده معاك'];
        $cut = (int) $o->discount + (int) $o->family_discount;
        $off = $cut > 0 ? ['label' => 'الخصم', 'value' => $brand->money(-$cut)] : null;
        $month = $o->monthly_discount > 0 ? ['label' => $o->monthlyLabel(), 'value' => $brand->money(-$o->monthly_discount)] : null;
        $had = $paid > 0 ? ['label' => 'المدفوع', 'value' => $brand->money($paid)] : null;
        $rest = $left ? ['label' => 'الباقي', 'value' => $brand->money($left), 'strong' => true] : null;

        [$heading, $lines, $facts] = match ($this->mailKey) {
            'order_received' => ['طلبك وصلنا', ['شكرًا إنك اخترت فلوريا. طلبك اتسجّل، وهنكلمك على واتساب نأكد التفاصيل والشحن والعربون، وبعدها نبدأ نجهزه.'],
                [$code, $when, $off, $month, $ship, $total, $o->deposit_due > 0 ? ['label' => 'العربون المطلوب', 'value' => $brand->money($o->deposit_due)] : null]],
            'order_confirmed' => ['طلبك اتأكد', [$paid > 0 ? 'العربون وصل، وطلبك دخل التجهيز. كل قطعة بتتعمل بالإيد عشانك.' : 'أكدنا طلبك ودخل التجهيز. كل قطعة بتتعمل بالإيد عشانك.'], [$code, $when, $had, $rest]],
            'order_ready' => ['طلبك جاهز', ['خلصنا طلبك وبنجهزه للشحن.'], [$code, $when, $rest]],
            'order_shipped' => ['طلبك في الطريق ليك', ['طلبك خرج للشحن. خلّي موبايلك قريب، المندوب هيكلمك قبل ما يوصل.'], [$code, $rest ? ['label' => 'الباقي عند الاستلام'] + $rest : null]],
            'order_delivered' => ['طلبك وصل', ['يارب الهدية تكون فرّحت صاحبها. لو فيه أي حاجة مش مظبوطة كلمنا على طول.'], [$code]],
            'order_cancelled' => ['طلبك اتلغى', ['لغينا الطلب ده. لو مش إنت اللي طلبت الإلغاء، أو دفعت عربون ولسه مارجعش، كلمنا على واتساب.'], [$code]],
        };

        return [
            'heading' => $name === '' ? $heading : $heading.' يا '.$name,
            'lines' => $lines,
            'items' => in_array($this->mailKey, ['order_received', 'order_confirmed', 'order_shipped'], true) ? $this->items(false) : [],
            'facts' => array_values(array_filter($facts)),
            'button' => ['url' => rtrim((string) config('florea.store_url'), '/').'/track.html?code='.rawurlencode((string) $o->code), 'label' => 'تابع طلبك'],
            'hint' => 'هتكتب رقم الموبايل اللي طلبت بيه عشان تشوف الطلب.',
            'footnote' => (ShopMails::replyTo() ? 'عندك سؤال؟ رد على الميل ده، أو كلمنا على واتساب ' : 'الميل ده مابيستقبلش ردود. عندك سؤال؟ كلمنا على واتساب ')."\u{200E}".$whatsapp."\u{200E}",
        ];
    }

    /** @return array<string, mixed> */
    private function forAdmin(): array
    {
        $o = $this->order;
        $brand = Brand::current();

        return [
            'heading' => $this->mailKey === 'admin_cancelled' ? 'طلب '.$o->code.($o->status === OrderStatus::Returned ? ' رجع لشركة الشحن' : ' اتلغى') : 'طلب جديد '.$o->code,
            'lines' => [],
            'items' => $this->items(true),
            'facts' => array_values(array_filter([
                ['label' => 'العميل', 'value' => $o->customer_name],
                ['label' => 'التليفون', 'value' => $o->phone, 'ltr' => true],
                ['label' => 'المحافظة', 'value' => $o->governorate],
                ['label' => 'ميعاد التسليم', 'value' => Fmt::latin(Fmt::day($o->due_date)).($o->rush ? ' (مستعجل)' : '')],
                $o->notes ? ['label' => 'ملاحظات', 'value' => $o->notes] : null,
                $o->family_discount > 0 ? ['label' => 'خصم عائلة المتاجر', 'value' => $brand->money(-$o->family_discount)] : null,
                $o->monthly_discount > 0 ? ['label' => $o->monthlyLabel(), 'value' => $brand->money(-$o->monthly_discount)] : null,
                ['label' => 'الإجمالي', 'value' => $o->price_pending ? 'فيه هدية مخصوصة سعرها لسه هيتحدد' : $brand->money($o->total()), 'strong' => true],
                $o->deposit_due > 0 ? ['label' => 'العربون المطلوب', 'value' => $brand->money($o->deposit_due)] : null,
            ])),
            'button' => ['url' => url('/admin/orders'.($o->exists ? '/'.$o->id : '')), 'label' => 'افتح الطلب في اللوحة'],
            'hint' => null,
            'footnote' => 'الميل ده وصلك من لوحة فلوريا. تقدر تقفله من «المزيد ← الميلات».',
        ];
    }

    /** @return list<array{title: string, detail: ?string, qty: int, amount: string}> */
    private function items(bool $full): array
    {
        $brand = Brand::current();

        return $this->order->items->map(fn (OrderItem $i) => [
            // what a customer typed for a custom gift stays out of his own email; what the dashboard typed is the shop's word
            'title' => $full || $i->kind !== 'custom' || ! $this->order->source->fromStore() ? $i->name_snapshot : trim('هدية مخصوصة '.(($c = Category::find($i->spec['type'] ?? '')) ? '('.$c->name_ar.')' : '')),
            // the size is the shop's own words; what was written with a special one is not
            'detail' => implode(' · ', array_filter([($size = $i->sizeLine()) !== '' ? 'المقاس: '.$size : null, ...($full ? [
                $i->sizeNotes() !== '' ? 'ملاحظات المقاس: '.$i->sizeNotes() : null,
                $i->colors ?: implode('، ', (array) ($i->spec['colors'] ?? [])),
                $i->card_text ? 'الكارت: «'.$i->card_text.'»' : null,
                $i->photo_path ? 'معاه صورة للبرواز' : null,
            ] : [])])) ?: null,
            'qty' => (int) $i->qty,
            'amount' => $i->unit_price === null ? 'السعر لسه' : $brand->money($i->unit_price * $i->qty),
        ])->all();
    }

    /** The first name when it is plainly one, or nothing: a name is typed by anybody and goes in a mail's heading. */
    public static function plainName(string $name): string
    {
        $first = (preg_split('/\s+/u', trim($name)) ?: [''])[0];

        return preg_match('/^[\p{L}\p{M}]{2,20}$/u', $first) ? $first : '';
    }
}

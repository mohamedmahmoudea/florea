<?php

namespace App\Mail;

use App\Models\Setting;
use App\Reports\Kit\Brand;
use App\Reports\Words;
use App\Support\Fmt;
use App\Support\MonthlyCode;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** To an account: its code of the month is waiting (App\Services\Monthly\MonthlyMailer). The layout of the order emails, and a way out of them. */
final class MonthlyCodeMail extends Mailable
{
    /**
     * @param  string  $kind  App\Models\MonthlyMail::KINDS
     * @param  array{code: string, amount: int, min: ?int, month: string, last_day: string, days_left: int}  $term  MonthlyCode::term()
     * @param  ?string  $stop  the signed link that stops the reminders; null in a sample
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $customer,
        public readonly array $term,
        private readonly ?string $stop = null,
        private readonly bool $test = false,
    ) {}

    /** For «معاينة» and «ابعت تجربة»: this month's code and value, to someone who never was. */
    public static function sample(string $kind): self
    {
        $term = MonthlyCode::term(MonthlyCode::normalize(Setting::current()->monthly));

        return new self($kind, 'سلمى أحمد', ['days_left' => $kind === 'last' ? 0 : max(1, $term['days_left'])] + $term, null, true);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), config('brand.name')),
            replyTo: ($to = ShopMails::replyTo()) ? [new Address($to)] : [],
            subject: $this->subjectLine(),
        );
    }

    /** The mail program's own «unsubscribe» button. */
    public function headers(): Headers
    {
        return new Headers(text: $this->stop === null ? [] : [
            'List-Unsubscribe' => '<'.$this->stop.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.monthly', text: 'mail.monthly-text', with: $this->data());
    }

    /** The email as a page, the logo inside it: for «معاينة». */
    public function page(): string
    {
        return view('mail.monthly', $this->data())->render();
    }

    private function subjectLine(): string
    {
        $month = MonthlyCode::name($this->term['month']);

        return ($this->test ? 'تجربة: ' : '').match ($this->kind) {
            'start' => "كود خصم شهر {$month} وصل",
            'last' => "آخر يوم في كود خصم شهر {$month}",
            default => "كود خصم شهر {$month} لسه مستنيك",
        };
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        $brand = Brand::current();
        $t = $this->term;
        $month = MonthlyCode::name($t['month']);
        $name = OrderMail::plainName($this->customer);
        $left = Words::count($t['days_left'], 'يوم واحد', 'يومين', 'أيام', 'يوم');
        $today = $t['days_left'] === 0;
        [$heading, $line] = match (true) {
            $this->kind === 'start' => ["هدية شهر {$month} وصلت", 'كود خصم جديد بقى في حسابك. استخدمه مرة واحدة في أي طلب لحد آخر الشهر.'],
            $today => ['النهارده آخر يوم في كود الشهر', 'كود خصم الشهر لسه في حسابك وما استخدمتوش. بينتهي النهارده الساعة 12 بالليل.'],
            default => ["فاضل {$left} على كود خصمك", 'كود خصم الشهر لسه في حسابك وما استخدمتوش. ينفع مرة واحدة في أي طلب قبل ما الشهر يخلص.'],
        };

        return [
            'subject' => $this->subjectLine(),
            'heading' => $name === '' ? $heading : $heading.' يا '.$name,
            'lines' => [$line],
            'facts' => array_values(array_filter([
                ['label' => 'الكود', 'value' => $t['code'], 'ltr' => true, 'strong' => true],
                ['label' => 'الخصم', 'value' => $brand->money($t['amount']).' من قيمة المنتجات'],
                $t['min'] ? ['label' => 'أقل قيمة للطلب', 'value' => $brand->money($t['min'])] : null,
                ['label' => 'آخر يوم', 'value' => Fmt::latin(Fmt::day(CarbonImmutable::parse($t['last_day'])))],
            ])),
            'hint' => 'سجّل دخول بحسابك، وفعّل الخصم من الشنطة وإنت بتطلب.',
            'button' => ['url' => rtrim((string) config('florea.store_url'), '/').'/', 'label' => 'تسوّق الآن'],
            'stop' => $this->stop,
            'footnote' => (ShopMails::replyTo() ? 'عندك سؤال؟ رد على الميل ده، أو كلمنا على واتساب ' : 'الميل ده مابيستقبلش ردود. عندك سؤال؟ كلمنا على واتساب ')
                ."\u{200E}".Phone::local((string) Setting::current()->whatsapp)."\u{200E}",
        ];
    }
}

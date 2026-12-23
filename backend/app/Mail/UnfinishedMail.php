<?php

namespace App\Mail;

use App\Models\UnfinishedForm;
use App\Reports\Words;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/** To the owner: who typed their details and stopped, all the ones found together in one email. The layout of the order emails. */
final class UnfinishedMail extends Mailable
{
    private const SHOWN = 10;

    /** @param Collection<int, UnfinishedForm> $forms */
    public function __construct(public readonly Collection $forms, private readonly bool $test = false) {}

    /** Someone who never was, for «معاينة» and «ابعت تجربة». */
    public static function sample(): self
    {
        return new self(collect([new UnfinishedForm(['stage' => 'checkout', 'name' => 'سلمى أحمد', 'phone' => '01012345678', 'governorate' => 'الجيزة', 'items' => [['name' => 'بوكيه توليب شنيل', 'qty' => 3]]])]), true);
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address((string) config('mail.from.address'), config('brand.name')), subject: $this->subjectLine());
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

    private function subjectLine(): string
    {
        $first = $this->forms->first();
        $more = $this->forms->count() - 1;
        $subject = $more > 0 ? "{$first->who()} و{$more} كمان ما كمّلوش" : "{$first->who()} ما كمّلش: وقف عند {$first->stageLabel()}";

        return ($this->test ? 'تجربة: ' : '').trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $subject));
    }

    /** @return array<string, mixed> for mail/order.blade.php and its text twin */
    private function data(): array
    {
        $many = $this->forms->count() > 1;

        return [
            'subject' => $this->subjectLine(),
            'heading' => $many ? 'ناس كتبت بياناتها وما كمّلتش' : 'حد كتب بياناته وما كمّلش',
            'lines' => [$many ? 'ممكن تكلمهم تعرف وقفوا ليه. أول ما حد فيهم يطلب أو يعمل حساب، بيتشال من الصفحة لوحده.' : 'ممكن تكلمه تعرف وقف ليه. أول ما يطلب أو يعمل حساب، بيتشال من الصفحة لوحده.'],
            'items' => [],
            'facts' => $this->forms->take(self::SHOWN)->map(fn (UnfinishedForm $f) => [
                'label' => implode(' · ', array_filter([$f->who(), $f->governorate, $f->stageLabel(), $f->pieces() ? Words::pieces($f->pieces()) : null])),
                'value' => (string) ($f->phone ?: $f->email),
                'ltr' => true,
            ])->values()->all(),
            'button' => ['url' => url('/admin/unfinished'), 'label' => 'افتح «ما كمّلوش»'],
            'hint' => null,
            'footnote' => 'الميل ده وصلك من لوحة فلوريا. تقدر تقفله من «المزيد ← الميلات».',
        ];
    }
}

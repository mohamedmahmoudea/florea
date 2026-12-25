<?php

namespace App\Mail;

use App\Enums\OrderStatus;
use App\Models\Setting;
use App\Models\User;
use App\Support\MonthlyCode;

/**
 * Every email the shop sends: what it is, who gets it and whether it goes out. The switches and the two addresses are typed in
 * «المزيد ← الميلات» and kept in `settings.mail` ({on: {key: bool}, alerts_to, reply_to}); a key never touched follows its default.
 * The owner's own (`admin`) are always in the bell (App\Support\Notices); the switch only says whether an email comes too.
 */
final class ShopMails
{
    public const MAILS = [
        'order_received' => ['label' => 'طلبك وصلنا', 'when' => 'بيروح للعميل أول ما طلبه يتسجّل، وفيه المنتجات والإجمالي والعربون.', 'default' => true],
        'order_confirmed' => ['label' => 'طلبك اتأكد', 'when' => 'بيروح للعميل لما الطلب يبقى «العربون اتدفع».', 'default' => true, 'status' => OrderStatus::DepositPaid],
        'order_ready' => ['label' => 'طلبك جاهز', 'when' => 'بيروح للعميل لما الطلب يبقى «جاهز».', 'default' => false, 'status' => OrderStatus::Ready],
        'order_shipped' => ['label' => 'طلبك اتشحن', 'when' => 'بيروح للعميل لما الطلب يبقى «اتشحن»، وفيه الباقي عند الاستلام.', 'default' => true, 'status' => OrderStatus::Shipped],
        'order_delivered' => ['label' => 'طلبك اتسلّم', 'when' => 'بيروح للعميل لما الطلب يبقى «اتسلّم»: شكر صغير.', 'default' => false, 'status' => OrderStatus::Delivered],
        'order_cancelled' => ['label' => 'طلبك اتلغى', 'when' => 'بيروح للعميل لما الطلب يبقى «اتلغى».', 'default' => true, 'status' => OrderStatus::Cancelled],
        // switched on, and timed, in «المزيد ← كود الخصم الشهري» (App\Support\MonthlyCode)
        'monthly_reminder' => ['label' => 'تذكير كود الشهر', 'when' => 'بيروح لصاحب الحساب اللي حافظ إيميله ولسه ما استخدمش كود الشهر، قبل ما الشهر يخلص.', 'default' => false, 'monthly' => 'reminder'],
        'monthly_start' => ['label' => 'كود الشهر وصل', 'when' => 'بيروح لأصحاب الحسابات أول الشهر بالكود الجديد.', 'default' => false, 'monthly' => 'start'],
        'monthly_last' => ['label' => 'آخر يوم في كود الشهر', 'when' => 'بيروح في آخر يوم من الشهر للي لسه ما استخدمش الكود.', 'default' => false, 'monthly' => 'last'],
        'admin_new_order' => ['label' => 'طلب جديد', 'when' => 'بيروح ليك إنت أول ما ييجي طلب من الموقع، وفيه بيانات العميل وزرار يفتح الطلب.', 'default' => true, 'admin' => true],
        'admin_unfinished' => ['label' => 'حد ما كمّلش', 'when' => 'لما حد يكتب رقمه أو إيميله في الطلب أو الحساب الجديد ويقف نص ساعة. اللي وقفوا مع بعض في ميل واحد.', 'default' => false, 'admin' => true],
        'admin_cancelled' => ['label' => 'طلب اتلغى أو رجع', 'when' => 'لما طلب يبقى «اتلغى» أو «مرتجع لشركة الشحن»، وفيه بيانات العميل واللي كان طالبه.', 'default' => false, 'admin' => true],
    ];

    public static function has(string $key): bool
    {
        return isset(self::MAILS[$key]);
    }

    public static function forAdmin(string $key): bool
    {
        return self::MAILS[$key]['admin'] ?? false;
    }

    /** One of the month's code: which one (App\Models\MonthlyMail::KINDS). */
    public static function monthly(string $key): ?string
    {
        return self::MAILS[$key]['monthly'] ?? null;
    }

    public static function isOn(string $key): bool
    {
        if ($kind = self::monthly($key)) {
            return MonthlyCode::on()['mail'][$kind] ?? false;
        }

        return (bool) (self::saved()['on'][$key] ?? self::MAILS[$key]['default']);
    }

    /** What it looks like, with an order or a visitor that never were: for «معاينة» and «ابعت تجربة». */
    public static function sample(string $key): OrderMail|UnfinishedMail|MonthlyCodeMail
    {
        if ($kind = self::monthly($key)) {
            return MonthlyCodeMail::sample($kind);
        }

        return $key === 'admin_unfinished' ? UnfinishedMail::sample() : OrderMail::sample($key);
    }

    public static function forStatus(OrderStatus $status): ?string
    {
        foreach (self::MAILS as $key => $mail) {
            if (($mail['status'] ?? null) === $status) {
                return $key;
            }
        }

        return null;
    }

    /** Where the owner's alerts go: the typed address, or the first dashboard account's. */
    public static function alertsTo(): ?string
    {
        return (self::saved()['alerts_to'] ?? null) ?: self::ownerEmail();
    }

    public static function ownerEmail(): ?string
    {
        return User::query()->orderBy('id')->value('email');
    }

    public static function replyTo(): ?string
    {
        return (self::saved()['reply_to'] ?? null) ?: null;
    }

    /** @return array{on?: array<string, bool>, alerts_to?: ?string, reply_to?: ?string} */
    public static function saved(): array
    {
        return Setting::current()->mail ?? [];
    }

    /** @param array<string, mixed> $change */
    public static function save(array $change): void
    {
        Setting::current()->update(['mail' => array_replace_recursive(self::saved(), $change)]);
    }

    /** `log` and `array` only write the email down: nobody receives it. */
    public static function isReal(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    /** The address it is sent from is still the one that came with the framework, so mail servers refuse it. */
    public static function fakeSender(): bool
    {
        $from = (string) config('mail.from.address');

        return $from === '' || str_ends_with($from, '@example.com');
    }

    public static function isReady(): bool
    {
        return self::isReal() && ! self::fakeSender();
    }
}

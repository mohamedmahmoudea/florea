<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Mail\ShopMails;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Setting;
use App\Reports\Words;
use App\Support\OrderFilters;
use App\Support\ProductNeeds;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * «محتاج منك» on «النهارده»: what is waiting for the owner or missing, urgent first.
 *
 * - `urgent` touches customers or money now and cannot be hidden. `missing` can be put off for a week (settings.alerts) and is back
 *   earlier if its count grows.
 * - Each count comes from the same scope as the list its button opens (OrderFilters, ProductNeeds, MailLog::stuck).
 * - Only the counts are cached, for two minutes; saving an order, product, category, setting or mail log forgets them (AppServiceProvider).
 */
final class Attention
{
    public const URGENT = 'urgent';

    public const MISSING = 'missing';

    public const SNOOZE_DAYS = 7;

    private const CACHE = 'admin.attention';

    private const LEVELS = [
        'orders_new' => self::URGENT, 'orders_late' => self::URGENT, 'orders_price' => self::URGENT,
        'mail_off' => self::URGENT, 'mail_failed' => self::URGENT, 'whatsapp' => self::URGENT, 'product_price' => self::URGENT,
        'size_stock' => self::MISSING, 'product_photo' => self::MISSING, 'product_cost' => self::MISSING, 'product_text' => self::MISSING, 'product_english' => self::MISSING, 'instagram' => self::MISSING,
    ];

    /** @return array{shown: list<array{key: string, level: string, count: int, title: string, why: string, button: string, url: string}>, snoozed: int} */
    public static function now(): array
    {
        $saved = self::saved();
        [$snoozed, $shown] = collect(self::all())->partition(function (array $a) use ($saved) {
            $s = $saved[$a['key']] ?? null;

            return $a['level'] === self::MISSING && $s !== null && now()->lt($s['until']) && $a['count'] <= $s['count'];
        });

        return ['shown' => $shown->values()->all(), 'snoozed' => $snoozed->count()];
    }

    /** The red ones, for the badge on «النهارده». */
    public static function urgent(): int
    {
        return count(array_filter(self::all(), fn ($a) => $a['level'] === self::URGENT));
    }

    /** Out of sight for a week. False for an urgent one, or one that is not there. */
    public static function snooze(string $key): bool
    {
        $alert = collect(self::all())->firstWhere('key', $key);
        if ($alert === null || $alert['level'] !== self::MISSING) {
            return false;
        }
        self::put([$key => ['until' => now()->addDays(self::SNOOZE_DAYS)->toDateTimeString(), 'count' => $alert['count']]] + self::saved());

        return true;
    }

    public static function showAll(): void
    {
        self::put([]);
    }

    /** The next look counts again. A cache that is down must not stop an order from being saved. */
    public static function forget(): void
    {
        rescue(fn () => Cache::forget(self::CACHE), null, false);
    }

    /** @return list<array<string, mixed>> */
    private static function all(): array
    {
        $out = [];
        foreach (Cache::remember(self::CACHE, 120, self::count(...)) as $key => [$n, $since]) {
            if (isset(self::LEVELS[$key])) {
                [$title, $why, $button, $path] = self::words($key, $n, $since);
                $out[] = ['key' => $key, 'level' => self::LEVELS[$key], 'count' => $n, 'title' => $title, 'why' => $why, 'button' => $button, 'url' => url('/admin/'.$path)];
            }
        }

        return $out;
    }

    /** @return array<string, array{0: int, 1: ?string}> those that found something: how many, and since when where it matters */
    private static function count(): array
    {
        $out = [];
        foreach (array_keys(self::LEVELS) as $key) {
            // one check that fails is logged and left out: the page still opens
            $found = rescue(self::check($key), [0, null]);
            if ($found[0] > 0) {
                $out[$key] = $found;
            }
        }

        return $out;
    }

    /** @return Closure(): array{0: int, 1: ?string} */
    private static function check(string $key): Closure
    {
        $orders = fn (Closure $scope) => [tap(Order::query(), $scope)->count(), null];
        $products = fn (string $need) => [tap(Product::query(), fn ($q) => ProductNeeds::apply($q, $need))->count(), null];
        $when = fn (bool $wrong) => [$wrong ? 1 : 0, null];

        return match ($key) {
            'orders_new' => function () {
                $row = Order::query()->where('status', OrderStatus::New->value)->toBase()->selectRaw('COUNT(*) as n, MIN(created_at) as oldest')->first();

                return [(int) $row->n, $row->oldest];
            },
            'orders_late' => fn () => $orders(OrderFilters::late(...)),
            'orders_price' => fn () => $orders(OrderFilters::pricePending(...)),
            'mail_off' => fn () => $when(! ShopMails::isReady()),
            'mail_failed' => fn () => [MailLog::query()->stuck()->count(), null],
            // the number the shop was first set up with belongs to nobody
            'whatsapp' => fn () => $when(in_array((string) Setting::current()->whatsapp, ['', '201000000000'], true)),
            'product_price' => fn () => $products('price'),
            'size_stock' => fn () => $products('stock'),
            'product_photo' => fn () => $products('photo'),
            'product_cost' => fn () => $products('cost'),
            'product_text' => fn () => $products('text'),
            'product_english' => fn () => $products('english'),
            'instagram' => fn () => $when((string) Setting::current()->instagram === ''),
        };
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} what is wrong, why it matters, the button, and the place it opens under /admin */
    private static function words(string $key, int $n, ?string $since): array
    {
        return match ($key) {
            'orders_new' => [$n === 1 ? 'طلب جديد مستني ردّك' : Words::orders($n).($n === 2 ? ' جداد مستنيين ردّك' : ' جديدة مستنية ردّك'), self::waiting($n, $since).'كلّم العميل وسجّل العربون عشان الشغل يبدأ.', 'افتح الطلبات', 'orders?status=new'],
            'orders_late' => ['ميعاد التسليم عدّى على '.Words::orders($n), 'العميل مستني. سلّمه، أو اتفق معاه على ميعاد جديد وغيّره في الطلب.', 'افتح الطلبات', 'orders?due=late'],
            'orders_price' => ['السعر لسه ماتحددش في '.Words::orders($n), 'العميل مستني السعر، والطلب مش محسوب في المبيعات.', 'حدّد السعر', 'orders?price=pending'],
            'mail_off' => ['الميل مش متظبط على السيرفر', 'ميلات الطلبات مابتوصلش، لا للعميل ولا ليك.', 'افتح الميلات', 'mails'],
            'mail_failed' => [Words::count($n, 'ميل واحد ماوصلش', 'ميلين ماوصلوش', 'ميلات ماوصلتش', 'ميل ماوصلش').' في آخر 7 أيام', 'ممكن عميل يكون مستني تأكيد طلبه. شوف السبب وكلّمه.', 'شوف السبب', 'mails?log=failed#h-log'],
            'whatsapp' => ['رقم الواتساب مش مكتوب', 'أزرار الواتساب في المتجر مش بتوصّل العميل ليك.', 'اكتب الرقم', 'settings#whatsapp'],
            'product_price' => [Words::products($n).' من غير سعر', 'ظاهرة في المتجر، والعميل مايعرفش هيدفع كام.', 'حط السعر', 'products?need=price'],
            'size_stock' => ['مقاس قرب يخلص في '.Words::products($n), 'فاضل منه '.ProductSize::LOW_STOCK.' أو أقل. لو خلص بيظهر للعميل «غير متوفر».', 'شوف المقاسات', 'products?need=stock'],
            'product_photo' => [Words::products($n).' من غير صورة', 'المتجر مش بيعرض منتج من غير صورة، حتى لو متعلّم «ظاهر».', 'ضيف الصور', 'products?need=photo'],
            'product_cost' => [Words::products($n).' من غير تكلفة', 'أرباحك ناقصة لحد ما تكتب القطعة بتتكلف عليك كام.', 'اكتب التكلفة', 'costs'],
            'product_text' => [Words::products($n).' من غير وصف', 'العميل بيشتري من الوصف، وجوجل بيلاقي المنتج بيه.', 'اكتب الوصف', 'products?need=text'],
            'product_english' => ['الإنجليزي ناقص في '.Words::products($n), 'اللي فاتح المتجر بالإنجليزي مش هيفهم الاسم أو الوصف.', 'كمّل الإنجليزي', 'products?need=english'],
            'instagram' => ['حساب إنستجرام مش مكتوب', 'أزرار إنستجرام مستخبية من المتجر لحد ما تكتبه.', 'اكتب الحساب', 'settings#instagram'],
        };
    }

    /** Said only after a whole day: an order of this morning is not late yet. */
    private static function waiting(int $n, ?string $since): string
    {
        $hours = $since === null ? 0 : (int) Carbon::parse($since)->diffInHours(now());
        if ($hours < 24) {
            return '';
        }

        return ($n === 1 ? 'مستني' : 'أقدم واحد مستني').' من '.Words::count(intdiv($hours, 24), 'يوم', 'يومين', 'أيام', 'يوم').'. ';
    }

    /** @return array<string, array{until: string, count: int}> */
    private static function saved(): array
    {
        return Setting::current()->alerts ?? [];
    }

    /** Quietly: the store's pages are not rebuilt for something only the dashboard shows. @param array<string, mixed> $alerts */
    private static function put(array $alerts): void
    {
        $settings = Setting::current();
        $settings->alerts = $alerts;
        $settings->saveQuietly();
    }
}

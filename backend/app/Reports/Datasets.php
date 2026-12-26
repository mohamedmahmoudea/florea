<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\UnfinishedForm;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use App\Support\OrderFilters;
use Illuminate\Database\Eloquent\Builder;

/**
 * Everything «البيانات والتقارير» can download: its group, its name, how many rows it has in a period, and the report behind it.
 * The workbook of all the data is built from the same list, a sheet for each. The dashboard has one kind of account, the owner's,
 * so there is nothing here a signed-in admin may not see.
 */
final class Datasets
{
    public const GROUPS = ['sales' => 'المبيعات', 'products' => 'المنتجات', 'customers' => 'العملاء', 'other' => 'أخرى'];

    /** `period` false: as it is now, whatever period is chosen. `unit`: one, two, 3 to 10, 11 up (Words::count). */
    public const ALL = [
        'orders' => ['group' => 'sales', 'label' => 'الطلبات', 'about' => 'كل طلب بحالته ودفعه وعنوانه والمنتجات اللي فيه', 'unit' => ['طلب واحد', 'طلبين', 'طلبات', 'طلب']],
        'prepare' => ['group' => 'sales', 'label' => 'تجهيز الطلبات', 'about' => 'القطع المطلوبة للطلبات اللي لسه ماجهزتش، والمستعجل والأقرب ميعاد الأول', 'unit' => ['سطر واحد', 'سطرين', 'سطور', 'سطر'], 'period' => false],
        'delivery' => ['group' => 'sales', 'label' => 'كشف الشحن والتحصيل', 'about' => 'العناوين والمطلوب تحصيله من كل طلب جاهز أو مشحون', 'unit' => ['طلب واحد', 'طلبين', 'طلبات', 'طلب'], 'period' => false],
        'payments' => ['group' => 'sales', 'label' => 'المدفوعات', 'about' => 'كل عربون ودفعة واسترجاع، بالطريقة ويوم الدفع', 'unit' => ['دفعة واحدة', 'دفعتين', 'دفعات', 'دفعة']],
        'items' => ['group' => 'sales', 'label' => 'القطع المباعة', 'about' => 'سطر لكل منتج في كل طلب: العدد والسعر والتكلفة والربح', 'unit' => ['سطر واحد', 'سطرين', 'سطور', 'سطر']],
        'governorates' => ['group' => 'sales', 'label' => 'المبيعات بالمحافظة', 'about' => 'طلبات ومبيعات كل محافظة ونسبتها', 'unit' => ['محافظة واحدة', 'محافظتين', 'محافظات', 'محافظة']],
        'profit' => ['group' => 'sales', 'label' => 'الأرباح', 'about' => 'المبيعات والخصم والتكلفة وصافي الربح', 'unit' => ['سطر واحد', 'سطرين', 'سطور', 'سطر']],
        'months' => ['group' => 'sales', 'label' => 'ملخص السنة بالشهور', 'about' => 'كل شهور السنة: الطلبات والمبيعات والفرق عن السنة اللي قبلها', 'unit' => ['شهر واحد', 'شهرين', 'شهور', 'شهر']],
        'cancelled' => ['group' => 'sales', 'label' => 'الملغي والمرتجع', 'about' => 'الطلبات اللي اتلغت أو رجعت، والمكتوب عنها، واللي لسه مارجعش من فلوسها', 'unit' => ['طلب واحد', 'طلبين', 'طلبات', 'طلب']],
        'products' => ['group' => 'products', 'label' => 'المنتجات', 'about' => 'كل منتج اتباع منه كام وجاب كام', 'unit' => ['منتج واحد', 'منتجين', 'منتجات', 'منتج']],
        'prices' => ['group' => 'products', 'label' => 'قائمة الأسعار', 'about' => 'السعر وبعد الخصم والتكلفة والهامش، ظاهر ولا مخفي', 'unit' => ['منتج واحد', 'منتجين', 'منتجات', 'منتج'], 'period' => false],
        'sizes' => ['group' => 'products', 'label' => 'المقاسات', 'about' => 'كل مقاس اتباع منه كام ورجع كام، وتكلفته وربحه والباقي منه', 'unit' => ['مقاس واحد', 'مقاسين', 'مقاسات', 'مقاس']],
        'categories' => ['group' => 'products', 'label' => 'الفئات', 'about' => 'منتجات كل فئة ومبيعاتها', 'unit' => ['فئة واحدة', 'فئتين', 'فئات', 'فئة']],
        'customers' => ['group' => 'customers', 'label' => 'العملاء', 'about' => 'اللي طلبوا في الفترة: كام مرة وبكام', 'unit' => ['عميل واحد', 'عميلين', 'عملاء', 'عميل']],
        'accounts' => ['group' => 'customers', 'label' => 'حسابات الموقع', 'about' => 'كل اللي عملوا حساب، واشتروا بكام في الفترة', 'unit' => ['حساب واحد', 'حسابين', 'حسابات', 'حساب']],
        'unfinished' => ['group' => 'customers', 'label' => 'ما كمّلوش', 'about' => 'اللي كتبوا رقمهم أو إيميلهم في الطلب أو الحساب الجديد وما كمّلوش', 'unit' => ['واحد', 'اتنين', 'أشخاص', 'شخص'], 'period' => false],
        'monthly-used' => ['group' => 'customers', 'label' => 'مين استخدم كود الشهر', 'about' => 'كل طلب عليه خصم كود الشهر: العميل والمبلغ', 'unit' => ['طلب واحد', 'طلبين', 'طلبات', 'طلب']],
        'monthly-mails' => ['group' => 'customers', 'label' => 'تذكير كود الشهر', 'about' => 'مين اتبعتله التذكير ومين لأ وليه، لكل شهر في الفترة', 'unit' => ['سطر واحد', 'سطرين', 'سطور', 'سطر']],
        'mails' => ['group' => 'other', 'label' => 'سجل الميلات', 'about' => 'الميلات اللي المتجر بعتها، وصلت ولا لأ', 'unit' => ['ميل واحد', 'ميلين', 'ميلات', 'ميل']],
    ];

    public static function has(string $key): bool
    {
        return isset(self::ALL[$key]);
    }

    public static function byPeriod(string $key): bool
    {
        return self::ALL[$key]['period'] ?? true;
    }

    public static function make(string $key, Period $period): Report
    {
        return match ($key) {
            'orders' => OrdersReport::make($period, []),
            'prepare' => PrepareReport::make(),
            'delivery' => DeliveryReport::make(),
            'items' => SoldItemsReport::make($period),
            'governorates' => GovernoratesReport::make($period),
            'payments' => PaymentsReport::make($period),
            'profit' => ProfitReport::make(new ProfitFigures($period)),
            'months' => MonthsReport::make($period),
            'cancelled' => CancelledReport::make($period),
            'products' => ProductsReport::make($period, []),
            'prices' => PriceListReport::make(),
            'sizes' => SizesReport::make($period),
            'categories' => CategoriesReport::make($period),
            'customers' => CustomersReport::make($period, []),
            'accounts' => CustomersReport::make($period, ['accounts' => '1']),
            'unfinished' => UnfinishedReport::make(UnfinishedForm::query()->visible()),
            'monthly-used' => MonthlyUsedReport::make($period),
            'monthly-mails' => MonthlyMailsReport::make($period),
            'mails' => MailsReport::make($period),
        };
    }

    /** How many rows its table has, without building it. */
    public static function count(string $key, Period $period): int
    {
        $orders = fn (): Builder => tap(Order::query(), fn (Builder $q) => $period->apply($q));
        $lines = fn (): Builder => tap(OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id'), fn (Builder $q) => SoldItemsReport::scope($q, $period));

        return match ($key) {
            'orders' => $orders()->count(),
            'prepare' => count(PrepareReport::rows()),
            'delivery' => DeliveryReport::query()->count(),
            'items' => $lines()->count(),
            'governorates' => tap($orders(), OrderFilters::sales(...))->distinct()->count('governorate'),
            'payments' => tap(Payment::query(), fn (Builder $q) => $period->applyToDay($q, 'payments.paid_at'))->count(),
            // a row for each day (or month) that sold
            'profit' => (int) tap($orders(), OrderFilters::sales(...))->toBase()->selectRaw('COUNT(DISTINCT SUBSTR(created_at, 1, '.($period->byMonth() ? 7 : 10).')) as n')->value('n'),
            'months' => MonthsReport::count($period),
            'cancelled' => $orders()->whereIn('status', OrderStatus::DEAD)->count(),
            // a deleted product that sold in the period is still listed
            'products' => Product::withTrashed()->where(fn ($q) => $q->whereNull('deleted_at')->orWhereIn('id', $lines()->whereNotNull('order_items.product_id')->select('order_items.product_id')))->count(),
            // a product in sizes has a line for each of them
            'prices' => Product::query()->withCount('sizes')->get(['id', 'sizes_on'])->sum(fn (Product $p) => $p->sizes_on ? max(1, $p->sizes_count) : 1),
            'sizes' => SizesReport::count($period),
            'categories' => Category::query()->count() + ($lines()->whereNull('order_items.product_id')->exists() ? 1 : 0), // the custom gifts have a row of their own
            'customers' => $orders()->whereNotIn('status', OrderStatus::DEAD)->distinct()->count('phone'),
            'accounts' => Customer::query()->count(),
            'unfinished' => UnfinishedForm::query()->visible()->count(),
            'monthly-used' => MonthlyUsedReport::query($period)->count(),
            'monthly-mails' => MonthlyMailsReport::count($period),
            'mails' => tap(MailLog::query(), fn (Builder $q) => $period->apply($q, 'mail_logs.created_at'))->count(),
        };
    }

    /** «12 طلب», «3 منتجات». */
    public static function counted(string $key, int $n): string
    {
        return $n === 0 ? 'فاضي' : Words::count($n, ...self::ALL[$key]['unit']);
    }

    /** «نزّل كل البيانات»: the main table of every dataset, each on its own sheet, and on the first sheet how many rows each one has. */
    public static function workbook(Period $period): Report
    {
        $figures = $sections = [];
        foreach (self::ALL as $key => $d) {
            $table = self::make($key, $period)->sections[0];
            $sections[] = new Section($d['label'], $table->columns, $table->rows, $table->note, $table->count, $table->totals);
            $figures[] = ['label' => $d['label'], 'value' => self::count($key, $period), 'type' => Column::INT, 'hint' => $d['about']];
        }

        return new Report('all-data', 'كل البيانات', $period->label(), $figures, $sections, [], null, [
            'كل رقم فوق هو عدد صفوف الورقة بتاعته. «تجهيز الطلبات» و«كشف الشحن والتحصيل» و«قائمة الأسعار» و«حسابات الموقع» و«ما كمّلوش» كاملين دايمًا، و«ملخص السنة بالشهور» للسنة كلها، والباقي في الفترة المكتوبة فوق.',
            'المبيعات = كل طلب مش ملغي ولا مرتجع وسعره معروف، بيوم تسجيله. والمدفوعات بيوم الدفع.',
            'الملف فيه بيانات العملاء وتكلفة المنتجات، فخليه معاك إنت.',
        ]);
    }
}

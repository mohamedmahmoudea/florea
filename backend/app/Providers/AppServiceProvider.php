<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Setting;
use App\Services\Attention;
use App\Services\Family\FamilySnapshot;
use App\Services\StorePages;
use App\Support\IndexNow;
use App\Support\Notices;
use App\Support\Phone;
use App\Support\Unfinished;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // one copy per request: the settings are read once, however many parts of the page ask
        $this->app->scoped(FamilySnapshot::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('orders', fn (Request $r) => [
            Limit::perMinute(5)->by('orders-m:'.$r->ip()),
            Limit::perDay(40)->by('orders-d:'.$r->ip()),
        ]);
        RateLimiter::for('uploads', fn (Request $r) => [
            Limit::perMinute(10)->by('uploads-m:'.$r->ip()),
            Limit::perDay((int) config('florea.uploads.per_ip_per_day'))->by('uploads-d:'.$r->ip()),
            Limit::perDay((int) config('florea.uploads.global_per_day'))->by('uploads-global'),
        ]);
        RateLimiter::for('track', fn (Request $r) => Limit::perMinute(10)->by('track:'.$r->ip()));
        // codes are 256-bit signatures, so this is not about guessing: it keeps the check from being used as a free load
        RateLimiter::for('family-code', fn (Request $r) => [Limit::perMinute(20)->by('family-code-m:'.$r->ip()), Limit::perDay(300)->by('family-code-d:'.$r->ip())]);
        // the hub reads every shop's feed from one address, for the dashboards' product search
        RateLimiter::for('family-feed', fn (Request $r) => Limit::perMinute(120)->by('family-feed:'.$r->ip()));
        // store accounts: password guessing is slowed per address and per mobile (whatever address it comes from)
        RateLimiter::for('account-login', function (Request $r) {
            $phone = is_string($r->input('phone')) ? Phone::normalize($r->input('phone')) : null;
            $who = $r->attributes->get('customer')?->phone ?? $phone ?? 'ip:'.$r->ip();

            return [
                Limit::perMinute(10)->by('acct-login-m:'.$r->ip()),
                Limit::perDay(100)->by('acct-login-d:'.$r->ip()),
                Limit::perHour(20)->by('acct-login-p:'.$who),
            ];
        });
        RateLimiter::for('account-register', fn (Request $r) => [
            Limit::perMinute(5)->by('acct-reg-m:'.$r->ip()),
            Limit::perDay(30)->by('acct-reg-d:'.$r->ip()),
        ]);
        RateLimiter::for('account', fn (Request $r) => Limit::perMinute(120)->by('acct:'.$r->ip()));
        RateLimiter::for('account-claim', fn (Request $r) => Limit::perMinute(10)->by('acct-claim:'.$r->ip()));

        // forms still being typed: over the limit nothing is kept, and the answer stays the same empty one
        RateLimiter::for('unfinished', fn (Request $r) => array_map(fn (Limit $l) => $l->response(fn () => response()->noContent()), [
            Limit::perMinute(20)->by('unfinished-m:'.(Unfinished::visitor($r) ?? 'ip:'.$r->ip())),
            Limit::perHour(200)->by('unfinished-h:'.$r->ip()),
        ]));

        RateLimiter::for('reports', fn (Request $r) => Limit::perMinute(20)->by('reports:'.($r->user()?->id ?? $r->ip()))
            ->response(fn () => back()->with('error', 'طلبت ملفات كتير ورا بعض. استنى دقيقة وجرّب تاني.')));
        RateLimiter::for('mail-test', fn (Request $r) => array_map(
            fn (Limit $l) => $l->response(fn () => response()->json(['message' => 'بعت تجارب كتير ورا بعض. استنى شوية وجرّب تاني.'], 429)),
            [Limit::perMinute(5)->by('mail-test-m:'.$r->user()?->id), Limit::perDay(40)->by('mail-test-d:'.$r->user()?->id)]
        ));

        // «محتاج منك» counts again after anything it looks at is saved
        foreach ([Order::class, Product::class, ProductSize::class, Category::class, Setting::class, MailLog::class] as $model) {
            $model::saved(Attention::forget(...));
            $model::deleted(Attention::forget(...));
        }

        Unfinished::register();
        Notices::register();

        $this->rebuildStorePagesAfterCatalogChanges();
    }

    /** One rebuild per request, after the response is sent: the admin never waits for it and a failure is only logged. */
    private function rebuildStorePagesAfterCatalogChanges(): void
    {
        if (! config('florea.live_pages')) {
            return;
        }
        $queued = false;
        $queue = function () use (&$queued) {
            if ($queued || $this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
                return;
            }
            $queued = true;
            $this->app->terminating(function () use (&$queued) {
                if (! $queued) {
                    return;
                }
                $queued = false;
                rescue(fn () => IndexNow::submit($this->app->make(StorePages::class)->build(config('florea.store_dir'))['changed']));
            });
        };
        foreach ([Product::class, ProductSize::class, Category::class, Setting::class] as $model) {
            $model::saved($queue);
            $model::deleted($queue);
        }
    }
}

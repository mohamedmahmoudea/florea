<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\UnfinishedForm;
use App\Services\CustomerTokens;
use App\Services\OrderMailer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * «ما كمّلوش». The store's order and new-account forms send what is typed as soon as it holds a real number or email; an
 * order or an account clears it again. Never a password, a note, a photo, a card or a map link: only the fields named here
 * are read. The store has no session on this origin, so its browser sends a random key it made itself, and only the hash
 * of it is kept: nothing here is ever read back to the store.
 */
final class Unfinished
{
    private const SWEEP = 'unfinished.swept';

    private const SWEEP_SECONDS = 300;

    private const MAX_LINES = 20;

    private const MAX_QTY = 20;

    /** An order or an account clears what was left with its number. */
    public static function register(): void
    {
        Order::created(fn (Order $o) => self::after(fn () => self::finished($o->phone, $o->email)));
        Customer::created(fn (Customer $c) => self::after(fn () => self::finished($c->phone, null)));
    }

    /**
     * Once the order or the account is safely in. Never inside its transaction: a deadlock here would undo the order. And
     * never an error to the visitor: what is left behind goes on its own after KEEP_DAYS.
     */
    private static function after(callable $clear): void
    {
        DB::afterCommit(function () use ($clear) {
            try {
                $clear();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** What was typed so far. Says nothing back: the store must never tell whose number is known here. */
    public static function save(Request $request): void
    {
        if (app(CustomerTokens::class)->fromRequest($request) !== null) {
            self::forget($request); // known already, and this can be the last send of the form that signed them in

            return;
        }

        $visitor = self::visitor($request);
        $phone = Phone::normalize((string) self::text($request, 'phone', 30));
        $email = Email::clean(self::text($request, 'email', Email::MAX));

        // `website` is the forms' honeypot
        if ($visitor === null || ($phone === null && $email === null) || filled($request->input('website'))) {
            return;
        }
        if (self::cleared($request, $phone, $email)) {
            return;
        }

        $stage = (string) self::text($request, 'stage', 20);
        $governorate = self::text($request, 'governorate', 80);
        $typed = array_filter([
            'stage' => isset(UnfinishedForm::STAGES[$stage]) ? $stage : 'checkout',
            'name' => self::text($request, 'name', 80),
            'phone' => $phone,
            'email' => $email,
            'governorate' => in_array($governorate, Setting::current()->governorates ?? [], true) ? $governorate : null,
            'items' => self::items($request->input('items')),
        ]);

        try {
            self::write($visitor, $typed);
        } catch (UniqueConstraintViolationException) {
            self::write($visitor, $typed); // two sends of the same form at once: the second finds the first's row
        }
        // the order can go in while this was being written, and then neither saw the other: look once more
        self::cleared($request, $phone, $email);
    }

    /**
     * Known by an order or an account: nothing to keep. Only what is itself known clears a row, so a known email sent
     * with somebody else's number never removes theirs.
     */
    private static function cleared(Request $request, ?string $phone, ?string $email): bool
    {
        $phone = self::known($phone, null) ? $phone : null;
        $email = self::known(null, $email) ? $email : null;
        if ($phone === null && $email === null) {
            return false;
        }
        self::finished($phone, $email);
        self::forget($request);

        return true;
    }

    /** One row per person: the one from this browser, joined with those left from another one. */
    private static function write(string $visitor, array $typed): void
    {
        DB::transaction(function () use ($visitor, $typed) {
            $rows = UnfinishedForm::query()
                ->where(fn (Builder $q) => $q->where('visitor', $visitor)->orWhere(fn (Builder $w) => self::same($w, $typed['phone'] ?? null, $typed['email'] ?? null)))
                ->latest('typed_at')->lockForUpdate()->get()
                ->sortByDesc(fn (UnfinishedForm $f) => $f->visitor === $visitor)->values();
            $row = $rows->shift() ?? new UnfinishedForm;
            foreach ($rows as $other) {
                foreach (['name', 'phone', 'email', 'governorate', 'items'] as $field) {
                    $row->$field ??= $other->$field;
                }
                $other->delete();
            }
            if ($row->exists) {
                Notices::forget('unfinished', (string) $row->id);
            }
            // back again: whoever was written to before is new once more
            $row->fill($typed + ['visitor' => $visitor, 'typed_at' => now(), 'contacted_at' => null, 'notified_at' => null])->save();
        }, 3); // two visitors typing at once can deadlock on the empty places between rows
    }

    /** An order or an account with this number or email: nothing is unfinished any more. */
    public static function finished(?string $phone, ?string $email): void
    {
        if ($phone || $email) {
            UnfinishedForm::query()->where(fn (Builder $q) => self::same($q, $phone, $email))->get()->each->delete();
        }
    }

    /** The form this browser left, whatever number was in it: it has been sent. */
    public static function forget(Request $request): void
    {
        if (($visitor = self::visitor($request)) !== null) {
            self::after(fn () => UnfinishedForm::query()->where('visitor', $visitor)->get()->each->delete());
        }
    }

    /**
     * No cron on this host: a visit that finds it due does this after its own answer (App\Http\Middleware\SweepUnfinished).
     * Tells the shop who went quiet, once each, and deletes what is too old to keep.
     *
     * @return bool whether this visit took the turn, so what else waits for one goes with it
     */
    public static function sweep(): bool
    {
        if (! Cache::add(self::SWEEP, 1, self::SWEEP_SECONDS)) {
            return false;
        }

        UnfinishedForm::query()->where('typed_at', '<', now()->subDays(UnfinishedForm::KEEP_DAYS))->get()->each->delete();
        Notices::prune();

        $quiet = UnfinishedForm::query()->visible()->waiting()->whereNull('notified_at')->oldest('typed_at')->limit(50)->get()
            // the turn is taken in the database, so two visits at once never tell twice
            ->filter(fn (UnfinishedForm $f) => UnfinishedForm::query()->whereKey($f->id)->whereNull('notified_at')->update(['notified_at' => now()]) === 1)->values();
        foreach ($quiet as $form) {
            Notices::add('unfinished', (string) $form->id, $form->who().' وقف عند '.$form->stageLabel(), '/admin/unfinished');
            if (! UnfinishedForm::query()->whereKey($form->id)->exists()) {
                Notices::forget('unfinished', (string) $form->id); // the order went in just now, before there was a line to take away
            }
        }
        if ($quiet->isNotEmpty()) {
            app(OrderMailer::class)->unfinished($quiet);
        }

        return true;
    }

    /** The key the store's browser made (assets/js/order.js), hashed. Null when it is missing or not one of ours. */
    public static function visitor(Request $request): ?string
    {
        $key = $request->input('visitor');

        return is_string($key) && preg_match('/^[A-Za-z0-9-]{20,64}$/D', $key) ? hash('sha256', $key) : null;
    }

    private static function known(?string $phone, ?string $email): bool
    {
        return Order::query()->where(fn (Builder $q) => self::same($q, $phone, $email))->exists()
            || ($phone !== null && Customer::query()->where('phone', $phone)->exists()); // an account's email is only for its own reminder
    }

    private static function same(Builder $q, ?string $phone, ?string $email): void
    {
        $q->when($phone, fn (Builder $w) => $w->orWhere('phone', $phone))->when($email, fn (Builder $w) => $w->orWhere('email', $email));
        if (! $phone && ! $email) {
            $q->whereRaw('1 = 0');
        }
    }

    /**
     * The names come from the shop's own products and categories, never from the browser. The size is what the store called it
     * (order.js), in front of the colours: the page, the mail and the report all show that line.
     *
     * @return list<array{name: string, colors: ?string, qty: int}>|null
     */
    private static function items(mixed $lines): ?array
    {
        $lines = collect(is_array($lines) ? $lines : [])->take(self::MAX_LINES)
            ->filter(fn ($l) => is_array($l) && is_int($l['qty'] ?? null) && $l['qty'] > 0);
        $ids = fn (string $key) => $lines->pluck($key)->filter(fn ($id) => is_string($id) && preg_match('/^[a-z0-9-]{1,60}$/D', $id))->unique()->values();
        $products = Product::query()->whereIn('id', $ids('id'))->pluck('name_ar', 'id');
        $types = Category::query()->whereIn('id', $ids('type'))->pluck('name_ar', 'id');

        return $lines->map(function (array $l) use ($products, $types) {
            $name = match (true) {
                is_string($l['id'] ?? null) => $products[$l['id']] ?? null,
                is_string($l['type'] ?? null) && isset($types[$l['type']]) => 'هدية مخصوصة: '.$types[$l['type']],
                default => null,
            };

            $size = self::clean($l['size'] ?? null, 80);
            $line = array_filter([$size === null ? null : 'المقاس: '.$size, self::clean($l['colors'] ?? null, 120)], fn (?string $t) => $t !== null);

            return $name === null ? null : ['name' => $name, 'colors' => implode('، ', $line) ?: null, 'qty' => min($l['qty'], self::MAX_QTY)];
        })->filter()->values()->all() ?: null;
    }

    private static function text(Request $request, string $key, int $max): ?string
    {
        return self::clean($request->input($key), $max);
    }

    /** One plain line, or null. */
    private static function clean(mixed $value, int $max): ?string
    {
        $value = is_scalar($value) ? trim((string) preg_replace('/\p{C}+/u', '', (string) $value)) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}

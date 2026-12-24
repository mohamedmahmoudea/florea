<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Mail\ShopMails;
use App\Models\MailLog;
use App\Services\OrderMailer;
use App\Support\Email;
use Illuminate\Http\Request;

/** «المزيد ← الميلات»: which emails go out, where the owner's alerts go, a look at each one, and the last sends. */
class MailController extends Controller
{
    use Responds;

    public function edit(Request $request)
    {
        $stuck = $request->query('log') === 'failed';

        return view('admin.mails', [
            'tab' => 'more',
            'real' => ShopMails::isReal(),
            'from' => (string) config('mail.from.address'),
            'fake' => ShopMails::fakeSender(),
            'saved' => ShopMails::saved(),
            'owner' => ShopMails::ownerEmail(),
            // ?log=failed: the ones «محتاج منك» counted, all of them
            'logs' => MailLog::query()->when($stuck, fn ($q) => $q->stuck(), fn ($q) => $q->limit(30))->orderByDesc('id')->get(),
            'stuck' => $stuck,
            'failed' => MailLog::query()->stuck()->count(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'alerts_to' => ['nullable', ...Email::RULES],
            'reply_to' => ['nullable', ...Email::RULES],
        ], ['alerts_to.*' => 'الإيميل مش مكتوب صح. صلّحه أو سيبه فاضي.', 'reply_to.*' => 'الإيميل مش مكتوب صح. صلّحه أو سيبه فاضي.']);
        ShopMails::save(['alerts_to' => $data['alerts_to'] ?? null, 'reply_to' => $data['reply_to'] ?? null]);

        return $this->saved($request, 'اتحفظت العناوين', url('/admin/mails'));
    }

    public function toggle(Request $request, string $key)
    {
        // the month's code has its switches with its days and its hour, in its own page
        abort_unless(ShopMails::has($key) && ShopMails::monthly($key) === null, 404);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        ShopMails::save(['on' => [$key => $on]]);

        return $this->saved($request, ShopMails::forAdmin($key)
            ? '«'.ShopMails::MAILS[$key]['label'].'» '.($on ? 'هيوصلك بميل كمان.' : 'بقى في الجرس بس.')
            : 'ميل «'.ShopMails::MAILS[$key]['label'].'» '.($on ? 'اتشغّل' : 'اتقفل'), url('/admin/mails'));
    }

    /** The real template with an order (or a visitor) that never was. It runs in a sandboxed frame and may load nothing. */
    public function preview(string $key)
    {
        abort_unless(ShopMails::has($key), 404);

        return response(ShopMails::sample($key)->page())->withHeaders([
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src data:; style-src 'unsafe-inline'; frame-ancestors 'self'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** To the signed-in admin's own address, never to one that was typed. */
    public function test(Request $request, string $key, OrderMailer $mailer)
    {
        abort_unless(ShopMails::has($key), 404);
        $to = (string) $request->user()->email;
        $error = $mailer->test($key, $to);
        if ($error !== null) {
            return $request->expectsJson() ? response()->json(['message' => 'التجربة ماوصلتش: '.$error], 422) : back()->with('error', 'التجربة ماوصلتش: '.$error);
        }

        return $this->saved($request, ShopMails::isReal()
            ? 'التجربة اتبعتت على '.$to.'. لو مالقيتهاش بص في الـ Spam.'
            : 'الميل مش متظبط على السيرفر، فالتجربة اتكتبت في اللوج بس وماوصلتش لحد.', url('/admin/mails'));
    }
}

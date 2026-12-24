{{-- «وقّف التذكير» from an email about the month's code (App\Http\Controllers\ReminderController). It stands alone: no script, no store files. --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>تذكير كود الخصم | {{ config('brand.name') }}</title>
<style>
body{margin:0;min-height:100vh;box-sizing:border-box;display:grid;place-items:center;background:#FFF9F3;color:#2D202C;font-family:'Noto Naskh Arabic','Segoe UI',Tahoma,sans-serif;line-height:1.9;padding:24px}
main{max-width:30rem;text-align:center;background:#fff;border:1px solid #DDD0CA;border-radius:16px;padding:28px 24px}
h1{font-size:1.4rem;color:#482D43;margin:0 0 10px;line-height:1.5}
p{margin:0 0 18px;color:#6B5866}
button,a{display:inline-block;min-height:48px;box-sizing:border-box;padding:8px 26px;border-radius:999px;font:inherit;font-weight:700;border:1px solid #482D43;cursor:pointer;text-decoration:none}
button{background:#482D43;color:#FFF9F3}
a{background:none;color:#482D43}
form{margin:0 0 10px}
:focus-visible{outline:3px solid #875369;outline-offset:3px}
</style>
</head>
<body>
<main>
@if ($state === 'ask')
<h1>توقّف تذكير كود الخصم؟</h1>
<p>مش هيوصلك ميل بكود الشهر تاني. الكود نفسه هيفضل في حسابك كل شهر، وتقدر ترجّع التذكير من الحساب في أي وقت.</p>
<form method="post" action="{{ request()->getRequestUri() }}"><button type="submit">وقّف التذكير</button></form>
@else
<h1>التذكير واقف</h1>
<p>مش هيوصلك ميل بكود الشهر. الكود نفسه لسه في حسابك كل شهر، وتقدر ترجّع التذكير من الحساب في أي وقت.</p>
@endif
<a href="{{ rtrim((string) config('florea.store_url'), '/') }}/">افتح المتجر</a>
</main>
</body>
</html>

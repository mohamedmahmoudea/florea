# فلوريا

متجر فلوريا الثابت (عربي أولًا، وإنجليزي اختياري): HTML وCSS وJS من غير build، والكتالوج في `data/catalog.json`.
للتشغيل محليًا: `python -m http.server 8140` من جذر المشروع وافتح `http://localhost:8140`، وللفحص: `node tests/check-site.mjs`.
الصفحات الإنجليزي (`en/`) و`faq/` و`about/` و`how-to-order/` و`privacy/` بيكتبها `node scripts/build-pages.mjs`، فماتتعدّلش بالإيد (التفاصيل في `docs/HOSTING.md`).

الأسعار ويوزر انستجرام (`instagram` في الكتالوج، فاضي دلوقتي وكل روابط وأزرار انستجرام بتختفي لحد ما يتملى) مبدئيين وهيتغيّروا قبل الإطلاق (JSON مابيقبلش تعليقات).
للصور: `python scripts/import-florida-assets.py ../florida` (محتاج Pillow).

لوحة التحكم والـ API (Laravel 12) في `backend/`: المتجر بيقرا منها الكتالوج وبيسجّل الطلبات، ولو وقعت بيكمّل من `data/catalog.json` وواتساب. الاختبارات: `php artisan test` من `backend/`.
النشر والإعداد على السيرفر: `docs/HOSTING.md` (قسم «اللوحة والـ API») و`.cpanel.yml`.

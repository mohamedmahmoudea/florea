# الاستضافة والرفع — فلوريا

آخر تحديث: 2026-12-20 (الكود بقى بيوصل من ريبو على السيرفر زي سمو ورفيق، مش من GitHub). عائلة المتاجر: (المشهدين شغالين والسكشن المشترك في الرئيسية مخفي، ومفاتيحها في `backend/.env`؛ نسخة القاعدة قبله: `~/backups/db/florea-before-family-20261213.sql.gz`. النسخ اليومي `~/bin/db-backup.sh` بقى شامل فلوريا: `~/backups/db/florea-YYYY-MM-DD.sql.gz`، آخر 14 يوم، الساعة 3:30 الفجر؛ الصور المرفوعة مش ضمنه). **الموقع شغّال على `https://floreahandmade.com`** لحد ما يتشترى دومين خاص.
مفيش أي كلمة سر في الملف ده.

| البند | القيمة |
|---|---|
| الاستضافة | نفس حساب سمو ورفيق: IT Plus، باقة Business، حساب cPanel `rafeeq63`، السيرفر `server.host-in.net` (95.216.111.103) |
| الدومين | `floreahandmade.com` (Spaceship، لحد 2027-12-13، nameservers `ns1/ns2.host-in.net`)، addon domain على نفس المجلد `/home/rafeeq63/florea` (هو نفسه الريبو). العنوان الأول `florea.rafeeqbooks.com` و`www` بيتحولوا 301 من `.htaccess`، **فسيب الصب دومين القديم شغال**. اللوحة والـ API على `admin.floreahandmade.com` |
| الكود | `~/florea` كلون على `main` من ريبو bare على السيرفر نفسه: `~/repos/florea.git` (نفس طريقة سمو ورفيق، من 2026-12-20). GitHub (`mohamedmahmoudea/florea`) نسخة الشغل بس، والسيرفر مش بيسحب منه |
| SSH | حساب `rafeeq63` بورت 22022 بمفتاح المتاجر على جهاز صاحب المشروع: `~/.ssh/id_ed25519_sumu`. **مدخل `itplus` ميتستخدمش** |
| SSL | Let's Encrypt من AutoSSL، بيتجدد لوحده (الصب دومين كان مستبعد من AutoSSL، واتشال من الاستبعاد) |
| الحماية | `.htaccess` في الريبو: https بس، ومجلدات `docs` و`scripts` و`tests` و`.git` و`.claude` والملفات المخفية و`README.md` بترجّع 404/403 |
| نسخة احتياطية | `~/florea-setup-backup` و`~/florea-cpanel-htaccess.bak`: ملفات cPanel الافتراضية اللي اتشالت وقت الإعداد (موقع ثابت، مش محتاج PHP) |

## الرفع (كل تحديث)
من جهاز صاحب المشروع. `stores` تحت = `rafeeq63@95.216.111.103` بورت 22022 بالمفتاح `id_ed25519_sumu`:

```bash
git push origin main && git push stores:repos/florea.git main
ssh stores 'bash -s' <<'EOF'
set -e
cd ~/florea && git pull --ff-only --autostash
cd backend && P=/opt/cpanel/ea-php83/root/usr/bin/php
$P /opt/cpanel/composer/bin/composer install --no-dev --optimize-autoloader --no-interaction
$P artisan florea:init-env && $P artisan migrate --force && $P artisan florea:import-catalog --if-empty
[ -L public/storage ] || $P artisan storage:link
$P artisan florea:prune-uploads
$P artisan config:cache && $P artisan route:cache && $P artisan view:cache
$P artisan family:sync && $P artisan florea:build-pages
EOF
```

- دي نفس خطوات `.cpanel.yml` وبنفس الترتيب. آخر خطوة لازم مع كل رفع، لأنها بتولّد صفحات المنتجات.
- `--autostash` علشان cPanel بيزوّد بلوكين في آخر `.htaccess` على السيرفر. `php.ini` و`.user.ini` و`error_log` متسجّلين في `.git/info/exclude`.
- لو فيه migration جديد، خد نسخة من القاعدة الأول في `~/backups/db`.
- اتأكد: `curl -I https://floreahandmade.com/` (200)، و`curl -I https://admin.floreahandmade.com/up` (200)، و`curl -I https://floreahandmade.com/docs/HOSTING.md` (404).
- **الرجوع للطريقة القديمة:** `git -C ~/florea remote set-url origin https://github.com/mohamedmahmoudea/florea.git`.

## Google Search Console
`https://floreahandmade.com/` متضاف من 2026-12-14 على حساب المتاجر (نفس ملف الإثبات `google2d6feb7a4576a663.html`، **ما يتمسحش**)، وخريطة الموقع متبعتة، و«Change of address» من `florea.rafeeqbooks.com` متسجّل. سيب تحويل 301 شغال سنة على الأقل.

## اللوحة والـ API (Laravel)
- **الصب دومين:** `admin.floreahandmade.com`، ومجلده `/home/rafeeq63/florea/backend/public` (جوه نفس ريبو المتجر). الاتنين على نفس الكلون، فأي pull بيحدّث المتجر واللوحة مع بعض.
- **الـ API والصفحات العامة:** `/api/catalog` و`/api/orders` و`/api/uploads` و`/api/track` و`/api/account/*` و`/p/{id}` و`/sitemap.xml` و`/up`. أي حاجة تانية ورا دخول الأدمن (`/admin`).
- **حسابات العملاء (`/api/account/*`):** دخول بالموبايل وكلمة سر، والمفضّلة والشنطة بتتحفظ في الحساب، و«طلباتي». توكن Bearer محفوظ في المتصفح (مفيش كوكيز لأن المتجر على صب دومين تاني)، والقاعدة فيها الـ SHA-256 بتاعه بس. الـ CORS لنفس `STORE_ORIGINS` وبقى يسمح بـ `PUT`.
  - الطلب بيدخل «طلباتي» لو اتبعت والعميل داخل حسابه، أو لو العميل كتب كوده والطلب متسجّل بنفس رقم الحساب. مش بنعرض كل الطلبات اللي عليها نفس الرقم، لأن الرقم مش متأكد منه (مفيش SMS) وأي حد ممكن يعمل حساب برقم حد تاني.
  - نسيان كلمة السر: العميل بيكلّم المحل واتساب، والأدمن يفتح «المزيد ← العملاء ← العميل» ويدوس «اعمل كلمة سر مؤقتة» (بتظهر مرة واحدة وكل أجهزته بتخرج)، ويبعتهاله، وهو يغيّرها من «حسابي».
  - أول deploy بعد الميزة دي: `migrate --force` بيعمل جدولين جداد (`customers` و`customer_tokens`) وعمود `customer_id` فاضي في `orders`، ومفيش تعديل على بيانات موجودة. والـ `config:cache` اللي في `.cpanel.yml` بيقرا إعداد الـ CORS الجديد.
- **`.env` على السيرفر بس:** `/home/rafeeq63/florea/backend/.env`، بيتعمل مرة واحدة من `backend/.env.production.example` (مفيش أسرار في git). أول deploy بيولّد `APP_KEY` و`SETUP_TOKEN` لوحده بـ `php artisan florea:init-env` (بيملّي الفاضي بس ومابيطبعش ولا بيغيّر قيمة موجودة). `DB_PASSWORD` بيتكتب على السيرفر بس. لو `.env` مش موجود الـ deploy بيقف قبل `migrate`.
- **الرفع:** قسم «الرفع (كل تحديث)» فوق.
- **أي تعديل في `.env` محتاج `php artisan config:cache` بعده**، لأن الـ config بيتعمله cache وبيفضل بالقيم القديمة لحد ما يتعمل من جديد.
- **لوج الـ deploy:** `~/.cpanel/logs/` (أحدث ملف `build.log`)، ولوج اللوحة في `backend/storage/logs/`.
- **أول أدمن:** من `/admin/setup?token=` بـ `SETUP_TOKEN` اللي اتولّد في `.env`، وMohamed بيكتب الباسوورد بنفسه.
- **اتأكد بعد الرفع:** `curl -I https://admin.floreahandmade.com/up` (200)، و`curl https://admin.floreahandmade.com/api/catalog` بيرجّع JSON، و`curl -I https://admin.floreahandmade.com/sitemap.xml` (200).
- **بعد أول استيراد اللوحة هي المصدر الوحيد للكتالوج:** أي تعديل في `data/catalog.json` (بما فيه الثيم) مابيوصلش للمتجر الشغّال.
- عدّل من شاشة «شكل الموقع» في اللوحة، واستخدم زرار النسخة الاحتياطية عشان تحدّث النسخة الثابتة اللي المتجر بيرجع لها لو الـ API وقع.

## لوحة التحكم والـ API (اتنشروا ١٢ ديسمبر ٢٠٢٦)

- **العنوان اللي بيتحفظ:** `https://floreahandmade.com/admin` (نفس قاعدة رفيق وسمو). قاعدة في `.htaccess` الجذر بتحوّله 302 على اللوحة.
- **العنوان الفعلي:** `https://admin.floreahandmade.com`. (من 2026-12-14، بـ `uapi SubDomain addsubdomain` وبعدها `LangPHP php_set_vhost_versions` لأن cPanel بيدّي الصب دومين الجديد PHP 8.2 وبيكتبها في `backend/public/.htaccess` المشترك). القديم `florea-admin.rafeeqbooks.com` بيحوّل `/admin` بـ 301، و`/api` و`/storage` لسه بيردّوا عليه للصفحات المتكاشة، **فما يتمسحش**. الصب دومين مجلده `~/florea/backend/public`، ونسخة PHP `ea-php83`، وشهادة AutoSSL.
- **القاعدة:** `rafeeq63_florea`، والمستخدم بنفس الاسم، على نفس نظام `rafeeq63_rafeeq` و`rafeeq63_sumu`. الباسوورد اتولّد عشوائي جوه صفحة cPanel، واتكتب في `~/florea/backend/.env` بس. ومحدش شافه.
- **`.env`:** على السيرفر بس، ومش في git. `florea:init-env` ولّد `APP_KEY` و`SETUP_TOKEN` في أول deploy.
- **النشر:** قسم «الرفع (كل تحديث)» فوق. `florea:import-catalog --if-empty` عمره ما يكتب فوق تعديلات اللوحة. وتعديلات المتجر بس محتاجة الخطوات كلها كمان، علشان صفحات المنتجات تتولّد بنسخة الـ CSS/JS الجديدة.
- **cPanel بيعدّل `backend/public/.htaccess` و`.user.ini`** لما نسخة PHP تتغير. النسخ اللي في الريبو مطابقة لكلامه، و`php.ini` و`cgi-bin` متجاهلين. لو اتغيّروا تاني والـ update رفض («could not contact the remote repository»)، رجّع الملفين لنسخة الريبو بـ `Fileman/save_file_content` كـ urlencoded، لأن FormData بيحوّل نهايات السطور لـ CRLF.
- **صور المشاركة:** المنتجات من `assets/img/og/<id>.jpg` (`php scripts/build-og-images.php`، والعنوان بياخد `?v=` لوحده لما الصورة تتغير)، والأقسام والمناسبات والأدلة وأي منتج صورته مرفوعة من اللوحة بيترسم لهم كارت 1200×630 في `products/share/` وقت التوليد (`App\Support\ShareCard`، نفس الملف في رفيق)، والقديم بيتمسح لوحده. أول توليد بعد تغيير `ShareCard::VERSION` بياخد أقل من دقيقة. `/favicon.ico` قاعدة في `.htaccess`.
- **رفع صور المنتجات من اللوحة:** `backend/public/admin/photo-fit.js` بيراجع الصورة قبل الرفع: لو مش 4:5 بيكمّل خلفيتها من ألوان أركانها (أو قص، أو زي ما هي) وبيوريها في مقاس المتجر، ولو صغيرة بينبّه. المثال الصح والغلط في `form.blade.php`، ومعاينة المشاركة من `GET admin/products/{id}/share.jpg`. كارت المنتج اللي صورته مرفوعة بقى من أول صورة بس. تحت كل صورة «تغيير» (ملف تاني مكانها، `POST admin/products/{id}/images/{index}`) و«تعديل» (`photo-edit.js`: قص ولف وإضاءة على الجهاز، وبيقرا الصورة من `GET admin/products/{id}/images/{index}/file` لأن صور المتجر على دومين تاني). الملفات القديمة بتتمسح بس لو كانت مرفوعة من اللوحة.
- **الكاش:** ملفات CSS/JS والخطوط عليها `?v=` (بصمة المحتوى) وبتتكاش سنة، والـ HTML و`products/theme.js` بيتكاشوا دقيقة (`max-age=60, stale-while-revalidate=600`): بعد الدقيقة ولحد ١١ دقيقة الزائر ممكن يشوف النسخة اللي عنده مرة واحدة والجديدة بتتجاب وراها. الأسعار والشكل بييجوا من الـ API في كل الحالات. بعد أي تعديل في CSS أو JS أو `index.html` أو `product.html` أو `data/catalog.json` شغّل بالترتيب: `node scripts/stamp-assets.mjs`، وبعده `node scripts/build-pages.mjs`، وبعده `node scripts/build-sitemap.mjs`. و`node tests/check-site.mjs` بيفشل لو اتنست.
- **اتأكد بعد النشر (١٢ ديسمبر):**
  - `/up` بيرجّع 200، و`/api/catalog` فيه 41 منتج وفيه `settings.theme`.
  - `/admin` بيروح لصفحة الدخول، و`/admin/setup` من غير توكن بيرجّع 404.
  - `/.env` و`/php.ini` و`/.user.ini` و`/storage/logs/laravel.log` بيرجّعوا 404.
  - الـ CORS بيرد على المتجر بس.
  - المتجر بيقرا من الـ API (`FL.catalogSource = "api"`).
- **أول أدمن:** Mohamed بيفتح File Manager على `florea/backend/.env`، وينسخ `SETUP_TOKEN`، ويفتح `https://admin.floreahandmade.com/admin/setup?token=…`، ويكتب بياناته بنفسه. وبعدها الصفحة بتتقفل.

## التقارير والميلات (ديسمبر ٢٠٢٦)
الشرح كله في `docs/REPORTS-AND-MAIL.md`. اللي يخص السيرفر:
- **أول Deploy بعدها:** `composer install` بينزّل مكتبة الـ PDF (`mpdf/mpdf`، محتاجة `gd` و`mbstring` في ea-php83)، و`migrate --force` بيزوّد أعمدة فاضية (`products.cost` و`order_items.unit_cost` و`orders.email` و`settings.mail`) وجدولين جداد (`order_mails` و`mail_logs`). مفيش تعديل على بيانات موجودة.
- **`backend/storage/framework/cache/mpdf`** بيتعمل لوحده أول ما يطلع PDF، ومينفعش يبقى الفولدر ده مقفول للكتابة.
- **اتنشر والميل شغّال من 2026-12-14:** من 2026-12-24 كل الميلات بتطلع من صندوق `info@floreahandmade.com` (وردود العملاء بتنزل فيه)، وSMTP على `server.host-in.net:465` (smtps)، وكلمة السر في `backend/.env` بس. SPF وDKIM سليمين. لو كلمة سر الصندوق اتغيّرت من cPanel لازم تتغيّر في `.env` كمان، وإلا الإرسال بيقف. الصندوق القديم `no-reply@` متساب زي ما هو. بعد أي تعديل في `.env` لازم `config:cache`.
- **لو «Deploy HEAD Commit» من `uapi VersionControlDeployment create` رجّع نجاح ومفيش لوج جديد في `~/.cpanel/logs/`** (حصل يوم 2026-12-14)، الخطوات ما اشتغلتش: شغّل أوامر `.cpanel.yml` بالترتيب من SSH بنفسك على طول، لأن الكود الجديد بيبقى شغّال من غير جداوله.
- نسخة القاعدة قبل النشر: `~/backups/db/florea-before-reports-20261214-1650.sql.gz`.
- خانة «الإيميل (اختياري)» بتظهر في الشنطة أول ما المتجر يتنشر، فظبّط الميل في نفس اليوم: الخانة بتوعد بتأكيد.
- **اتأكد بعد النشر:** «الطلبات ← تقرير ← PDF» بينزل، و«المزيد ← الميلات» بيقول «الميل شغّال»، و«ابعت تجربة» بتوصل.

## قياس الزيارات والمبيعات وملف المنتجات (اتنشر 2026-12-15 والخانتين فاضيين، مستنيين الأرقام من محمد)
- **الخانتين:** «المزيد ← الإعدادات ← قياس الزيارات والمبيعات»: رقم بيكسل ميتا، وكود GA4. فاضيين افتراضيًا، والخانة الفاضية معناها إن المتجر مابيحمّلش أي سكربت. الأرقام بتوصل للمتجر من `/api/catalog` و`products/catalog.json` (`settings.tracking`)، ومش بتدخل النسخة الاحتياطية.
- **`assets/js/measure.js`:** بينزل بعد ما الصفحة تخلص تحميل، ومش بينزل في `track.html` نهائيًا. الأحداث: زيارة صفحة، وفتح منتج، وإضافة للشنطة، وبداية الطلب (أول لمسة في فورم الشنطة)، وشراء. مابيتبعتش اسم ولا موبايل ولا إيميل.
- **الشراء:** مرة واحدة لكل كود طلب، لحظة ما السيرفر يسجّله وقبل فتح واتساب. القيمة هي تمن القطع بعد خصم العائلة من غير الشحن، والتصميم الخاص من غير قيمة. يعني «طلب اتسجل»، مش «عربون اتدفع». والطلب اللي اتبعت على واتساب من غير تسجيل مابيتحسبش.
- **ملف المنتجات:** `https://floreahandmade.com/feeds/products.xml` لـ Google Merchant ولكتالوج ميتا. بيكتبه `florea:build-pages` في `products/feed.xml`، فبيتحدّث مع كل Deploy وبعد أي تعديل في المنتجات. الـ `id` هو نفسه اللي في أحداث ميتا وجوجل. اللي من غير سعر أو من غير صورة مابيدخلش.
- **`products/photos/`:** نسخ JPEG من الصور للملف ده بس، لأن ميتا بتطلب JPEG أو PNG (حوالي 83 ميجا). أول توليد بياخد حوالي 40 ثانية وبعده الجديد بس.
- **أول Deploy:** `migrate --force` بيزوّد عمودين فاضيين (`settings.pixel_id` و`settings.ga4_id`).
- **في GA4 نفسه:** Admin ← Data streams ← Enhanced measurement ← Page views، واقفل «Page changes based on browser history events».
- **اتأكد بعد النشر:** `curl -I https://floreahandmade.com/feeds/products.xml` (200)، و`/api/catalog` مافيهوش `tracking` طول ما الخانتين فاضيين.

## أجواء الموسم (اتنشر 2026-12-15 ومقفولة لحد ما محمد يفتحها، نسخة القاعدة قبله: `~/backups/db/florea-before-season-20261215-1349.sql.gz`)
الشرح كله في `docs/SEASONS.md`. اللي يخص السيرفر:
- **أول Deploy:** `migrate --force` بيزوّد عمود فاضي (`settings.ambience`). مقفولة لحد ما تتفتح من «المزيد ← أجواء الموسم».
- **اتأكد بعد النشر:** `/api/catalog` مافيهوش `ambience` طول ما هي مقفولة، و`https://floreahandmade.com/?ambience=autumn.petals` بيوريها من غير ما تتفتح لحد.

## «ما كمّلوش» والجرس وصفحة الخصوصية (**اتنشر 2026-12-23**، نسخة القاعدة قبله: `~/backups/db/florea-before-notices-20261223-1614.sql.gz`)
الشرح كله في `docs/UNFINISHED-AND-NOTICES.md`. اللي يخص السيرفر:
- **اتعمل وقت النشر:** `migrate --force` بيزوّد جدولين جداد (`unfinished_forms` و`staff_notices`)، وفهرس على `orders.email`، ومابيغيّرش أي بيانات قديمة. مفيش كرون ولا إعداد جديد في `.env`.
- **اتأكد بعد النشر:** `/privacy/` و`/en/privacy/` (200)، و`/sitemap.xml` فيه الاتنين، والجرس ظاهر فوق في اللوحة. وفي المتجر اكتب رقم تجريبي في الشنطة من غير ما تبعت: `POST /api/unfinished` لازم يرد 204، والسطر يظهر في «ما كمّلوش» بعد نص ساعة. امسحه بعدها.
- **لسه:** كلام صفحة الخصوصية محتاج عين صاحبة المتجر.

## كود الخصم الشهري (**اتنشر 2026-12-24** ومقفول، نسخة القاعدة قبله: `~/backups/db/florea-before-monthly-20261224-2239.sql.gz`)
الشرح كله في `docs/MONTHLY-CODE.md`. اللي يخص السيرفر:
- `migrate --force` بيزوّد أعمدة فاضية في `settings` و`customers` و`orders` وجدولين جداد. مفيش كرون ولا إعداد جديد في `.env`. خد نسخة من القاعدة قبله.
- **اتأكد بعد النشر:** `/api/catalog` مافيهوش `monthly` طول ما الكود مقفول، وصفحة «المزيد ← كود الخصم الشهري» بتفتح.

## صفحات المنتجات ومحركات البحث (ديسمبر ٢٠٢٦)
- **`products/` و`en/products/`** صفحة HTML كاملة لكل منتج بالعربي وتوأمها بالإنجليزي، ومعاهم `sitemap.xml` و`llms.txt` و`llms-full.txt` وملف مفتاح IndexNow. بيولّدهم `php artisan florea:build-pages` من قاعدة اللوحة: مع كل Deploy، وبعد أي تعديل في المنتجات أو الشكل من اللوحة. المجلدين متجاهلين في git، فماتعدّلش فيهم بإيدك.
- **`guides/` و`en/guides/`** (الدليل): `/guides/` وصفحة لكل دليل، بيكتبهم نفس الأمر `florea:build-pages` والمجلدين متجاهلين في git. الكلام في `data/guides/<slug>.json` بالعربي والإنجليزي، والترتيب في `data/guides/index.json` وفيه شرح الملف. الأسعار ومدة التجهيز والعربون والقطع بييجوا من اللوحة، فماتكتبش سعر في الكلام. عشان تزوّد دليل: ملف جديد واسمه في `order`، وبعدها `stamp-assets` و`build-pages.mjs` و`build-sitemap.mjs`. لو عدّلت كلام دليل غيّر `updated` بتاعه.
- **باقي الصفحات** بيكتبها `scripts/build-pages.mjs` وبتتحفظ في git: `/faq/` و`/about/` و`/how-to-order/` و`/privacy/`، وكل اللي تحت `/en/`. كلامها من `assets/js/common.js` ومن السكربت نفسه، والهيدر والفوتر من `product.html`. ماتعدّلش فيها بإيدك: عدّل المصدر وشغّل السكربت.
- **الإنجليزي:** كل صفحة ليها توأم تحت `/en/`، والاتنين بيشاوروا على بعض بـ `hreflang`. زرار اللغة لينك حقيقي للتوأم، واللي اختار إنجليزي وفتح صفحة عربي بيروح للتوأم لوحده. `track.html` و`404.html` مالهمش توأم (مش للبحث) وبيبدّلوا في مكانهم.
- **نسخة المنتج اتنين لازم يفضلوا زي بعض:** كلام صفحة المنتج في `assets/js/product.js` وفي `backend/lang/{ar,en}/store.php`، ووصف الصور والسعر في `assets/js/common.js` (`altOf` و`priceBoth`) وفي `StorePages` (`alt` و`price`). اختبار `StorePagesTest` بيفشل لو الكلام اختلف.
- **العناوين القديمة:** `product.html?id=…` و`p/….html` بيتحوّلوا 301 للصفحة الجديدة. منتج من غير صفحة لسه ← 302 لـ `product.html`. و`/faq` من غير شرطة ← 301 لـ `/faq/`.
- **`/sitemap.xml` و`/llms.txt` و`/llms-full.txt`** بيتقدّموا من `products/` عن طريق `.htaccess`. `llms.txt` فهرس قصير، و`llms-full.txt` الكتالوج كله والأسئلة. ملف `sitemap.xml` اللي في الريبو احتياطي لـ GitHub Pages.
- **اسم رفيق** مسموح في لينك الفوتر و`/about/` و`llms` بس (`no-mixed-brand` في `tests/check-site.mjs`).
- **IndexNow:** بيبعت الصفحات اللي اتغيّرت لـ Bing وأخواته لوحده، والإنتاج بس (`florea.live_pages`).
- **الخطوط:** نسخ woff2 مخفّفة من `scripts/build-fonts.py`.
- **اتأكد بعد الرفع:** `curl -I https://floreahandmade.com/sitemap.xml` و`/llms.txt` و`/llms-full.txt` و`/en/` و`/faq/` و`/en/products/bouquet-tulip.html` (200)، وأي `product.html?id=…` (301).

### السياسات (Mohamed فوّضنا نكتبها يوم 2026-12-12، **والعميلة لسه ما راجعتهاش**)
- **التجهيز:** من أيام التجهيز المسجلة لكل منتج في اللوحة (3 لـ 10). صفحة المنتج و`llms` بيقروها لوحدهم، ورقمي «٣ لـ ١٠» في الأسئلة و`/how-to-order/` نص ثابت.
- **الشحن:** «غالبًا من ٧٠ لـ ١٢٠ جنيه، وبيتأكد قبل العربون»، والتوصيل 3 لـ 10 أيام. دي **تقدير** مأخوذ من أسعار ومدد رفيق، مش سعر شركة شحن لفلوريا. عشان كده مفيش `shippingDetails`.
- **العربون:** بيرجع كامل قبل بدء الشغل، ومش بيرجع بعده.
- **الإرجاع:** مفيش رجوع لتغيير الرأي (القطعة مخصوصة). كسر أو عيب أو اختلاف: إصلاح أو إعادة أو فلوس، خلال 30 يوم والشحن على المتجر.
- الكلام في `assets/js/common.js` و`assets/js/product.js` و`backend/lang/*/store.php` و`scripts/build-pages.mjs`.
- **رقم الواتساب والتليفون:** `201012314240` (2026-12-12)، في إعدادات اللوحة وفي `data/catalog.json` (منه `telephone`). لو اتغيّر غيّر الاتنين وشغّل `build-pages.mjs`.
- **لسه ناقص:** المدينة لو هتتعلن (`address`)، ولينكات انستجرام وفيسبوك (`sameAs`).

**نسبة العربون (٥٠٪)** مكتوبة كنص في `index.html` و`assets/js/common.js` و`scripts/build-pages.mjs`. لو اتغيّرت من اللوحة، الشنطة وصفحات المنتجات و`llms` بيتحدّثوا لوحدهم، لكن النص ده لازم يتعدّل بالإيد ويتشغّل `build-pages.mjs`.

كل رقم يتحط في JSON-LD لازم يكون ظاهر في الصفحة. فحص `structured-data` بيمنع الحقول دي لحد ما القيم تتكتب، فعدّله ساعتها.

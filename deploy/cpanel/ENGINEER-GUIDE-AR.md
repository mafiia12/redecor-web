# دليل المهندس: رفع أنظمة RE DECOR على cPanel في جلسة واحدة

كل نظام بينزل في حزمة ZIP لوحده: الكود وvendor والملفات المبنية والمثبّت. مفيش Node ولا Python ولا Docker ولا Composer على السيرفر، ومش محتاج Terminal.

**قواعد الجلسة**

- كل نظام له مجلد وقاعدة ومستخدم وSubdomain وCron لوحده. ممنوع نظام يستخدم قاعدة أو مجلد نظام تاني.
- البريد وسجلات MX وأي Subdomain موجود مانلمسهمش في أي خطوة.
- أي تغيير DNS، ونقل الدومين الرئيسي (خطوة 9)، بموافقة مكتوبة من Mostafa الأول.
- لو نظام فشل، ارجع فيه هو بس (خطوة 11) وكمّل الباقي.

## 1. نسخة احتياطية كاملة قبل أي حاجة

1. cPanel ← Backup ← **Download a Full Account Backup**. لو مش متاح: نزّل Home Directory وكل قاعدة لوحدها وEmail Forwarders وFilters.
2. نزّلها على جهازك وافتحها واتأكد إنها مش ناقصة.
3. صوّر صفحات Domains وZone Editor وEmail Accounts. دي مرجعك لو حاجة اتغيرت.

## 2. فحص الاستضافة

| الحاجة | المطلوب | فين |
|---|---|---|
| PHP | 8.3 أو أحدث | MultiPHP Manager |
| إضافات PHP | pdo_mysql, mbstring, bcmath, intl, zip, gd, fileinfo, openssl, tokenizer, ctype, xml, dom, curl, iconv | Select PHP Version أو الدعم الفني |
| قاعدة البيانات | MySQL 8 أو MariaDB 10.6 أو أحدث | يمين صفحة cPanel، أو phpMyAdmin |
| المساحة | 700 MB فاضية للموقع، ومساحة للنسخ الاحتياطي | Statistics |
| عدد الملفات (Inodes) | حوالي 22,000 للموقع | Statistics |
| حد الرفع في File Manager | أكبر من حجم الـZIP. لو أقل، ارفع بـFTP | File Manager ← Upload |
| Cron كل دقيقة | مسموح | Cron Jobs |

المثبّت بيفحص PHP والإضافات والصلاحيات وإصدار القاعدة تاني، وبيقف لو في حاجة ناقصة.

## 3. القواعد والـSubdomains

لكل نظام، بالبيانات اللي في جدوله تحت:

1. **MySQL Databases**: قاعدة جديدة، ومستخدم جديد بكلمة سر من Password Generator، وبعدين Add User To Database ← **ALL PRIVILEGES** على القاعدة دي بس.
2. **Domains ← Create A New Domain**: اكتب الـSubdomain، وشيل علامة Share document root، واكتب الـDocument Root من الجدول. خليه برّه `public_html`: أي مجلد جواها بيتفتح من الدومين الرئيسي كمان، وبياخد قواعد الـ`.htaccess` بتاعته.
3. لو الـNameservers على GoDaddy، الـSubdomain محتاج سجل A واحد هناك على IP الاستضافة. ده إضافة سجل جديد بس، ومن غير لمس MX أو أي سجل موجود، وبعد الموافقة.

| | الموقع |
|---|---|
| Subdomain التجربة | `new.redecorgroup.com` |
| Document Root | `redecor-web/public` |
| القاعدة والمستخدم | `ACCOUNT_redecor` |

<!-- OTHER-SYSTEMS-TABLE -->

## 4. الموقع: رفع وتثبيت

1. احسب SHA-256 للـZIP وقارنه باللي في الـManifest. على Windows: `certutil -hashfile redecor-web-YYYYMMDD.zip SHA256`
2. ارفع الـZIP في مجلد الحساب الرئيسي، جنب `public_html` مش جواها، واعمل Extract. هيطلع مجلد `redecor-web`.
3. **MultiPHP Manager**: اختار PHP 8.3 للـSubdomain ده بس. الخطوة دي بعد فك الحزمة، لأن cPanel بيكتب الاختيار جوه `.htaccess`.
4. **SSL/TLS Status**: شغّل Run AutoSSL للـSubdomain واستنى القفل الأخضر.
5. افتح `https://new.redecorgroup.com/install.php`
6. المثبّت بيطلب مفتاح. افتح الملف اللي مكتوب في الصفحة من File Manager (`redecor-web/storage/app/install.key`) وانسخ المفتاح.
7. اكتب بيانات القاعدة ودوس **جرّب الاتصال**. اكتب بيانات المدير. خانات البريد ممكن تتساب وتتكمل بعدين.
8. دوس **ابدأ التثبيت** وسيب الصفحة مفتوحة، حوالي دقيقة. في الآخر المثبّت بيفتح الصفحات ويتأكد، وبيقفل نفسه وبيمسح `install.php`.
9. ضيف سطر الـCron اللي ظهر في الآخر، مرة واحدة.
10. امسح ملف الـZIP، ومجلد `redecor-web/content-pack` بعد ما تتأكد إن المشاريع ظهرت في اللوحة.

**تجربة الموقع على الـSubdomain**

- [ ] الرئيسية بالإنجليزي وبالعربي (`/ar`) بتفتح على كمبيوتر وموبايل.
- [ ] الدخول على `/admin`، وصفحة **الجاهزية** مفيهاش أحمر في جزء السيرفر.
- [ ] المشاريع واللوجوهات موجودة في اللوحة ومش ظاهرة للزائر. ده مقصود: النشر بعد تسجيل الموافقة.
- [ ] ابعت طلب من Plan a Project ومعاه ملف PDF: يظهر في اللوحة، والملف ينزل منها.
- [ ] بعد دقيقتين، الجاهزية بتقول إن المهام المجدولة شغالة.
- [ ] `/.env` بيرد 403، و`/install.php` بيرد 404.

<!-- OTHER-SYSTEMS -->
## 5. باقي الأنظمة

أي نظام تاني للشركة له حزمة ومثبّت بنفس الشكل ودليله معاه. كرر خطوات 3 و4 بمجلده وقاعدته والـSubdomain بتاعه، بعد ما الموقع يشتغل.
<!-- /OTHER-SYSTEMS -->

## 6. البريد وWhatsApp والسوشيال

- [ ] **SMTP**: لو ماكتبتوش في المثبّت، افتح `redecor-web/.env` وكمّل `MAIL_MAILER=smtp` و`MAIL_HOST` و`MAIL_PORT` و`MAIL_SCHEME` (‏`smtps` مع 465، و`smtp` مع 587) و`MAIL_USERNAME` و`MAIL_PASSWORD` و`MAIL_FROM_ADDRESS` و`ENQUIRY_NOTIFY_TO`. التعديل بيشتغل فورًا.
  - لو بريد الشركة على Zoho: `MAIL_HOST=smtppro.zoho.com` (أو `smtp.zoho.com` للخطة المجانية)، و`MAIL_PORT=465`، و`MAIL_SCHEME=smtps`، و`MAIL_USERNAME` و`MAIL_FROM_ADDRESS` نفس صندوق البريد. لو التحقق بخطوتين شغال، كلمة السر بتبقى App Password من Zoho.
  - ماتبعتش من سيرفر الاستضافة نفسه (`localhost` أو `sendmail`) لو الدومين عليه DMARC بـ`p=reject`: الرسايل بتترفض.
- [ ] ابعت طلب تجربة واتأكد إن الإشعار وصل، ومش في Spam.
- [ ] زر WhatsApp بيفتح على الرقم اللي Mostafa أكده.
- [ ] Behance وLinkedIn وFacebook وInstagram وTikTok بيفتحوا صفحات الشركة الصح.
- [ ] ابعت واستقبل إيميل عادي من حساب الشركة. البريد لازم يفضل زي ما كان.

## 7. الفحص النهائي

- [ ] مفيش `install.php` ولا `install.key` في أي نظام.
- [ ] مفيش طلبات أو مشاريع أو مستخدمين تجربة.
- [ ] `APP_DEBUG=false` في كل `.env`، وصلاحيات الملف 600.
- [ ] مفيش 404 أو 500 في صفحات المنيو والفوتر، ومفيش ERROR في `storage/logs`.
- [ ] كل نظام بيفتح لوحده. وقّف نظام دقيقة (غيّر اسم `.env` بتاعه) واتأكد إن الباقي شغال، ورجّعه.

## 8. اللي يتسجل ويتسلم

إصدار PHP والقاعدة، واسم كل حزمة وSHA-256، ومسار كل مجلد، واسم كل قاعدة، وسطور الـCron، ومكان النسخ الاحتياطية. كلمات السر تتسلم لوحدها، مش في نفس الملف.

## 9. نقل الموقع للدومين الرئيسي (بعد موافقة Mostafa بس)

1. نسخة احتياطية جديدة، ومعاها `public_html` كاملة.
2. اعمل مجلد `public_html.before-redecor` جنب `public_html`، وانقل فيه ملفات الموقع القديم بس. **سيب** `.well-known` و`cgi-bin` وأي مجلد Subdomain أو نظام تاني.
3. انسخ محتوى `redecor-web/public` كله إلى `public_html`، ومعاه `.htaccess` و`.user.ini` (فعّل Show Hidden Files). **ماعدا** مجلد `media`: الموقع بيعمله لوحده.
4. MultiPHP Manager: PHP 8.3 للدومين الرئيسي. لو تحت الدومين ده مجلدات أنظمة PHP قديمة، ثبّت إصدارها هي الأول.
5. AutoSSL للدومين ولـ`www`.
6. في `redecor-web/.env` غيّر سطر واحد: `APP_URL=https://www.redecorgroup.com`
7. لو الدومين لسه بيوجّه على استضافة تانية، سجلات `@` و`www` بس هي اللي بتتغير على GoDaddy. **MX وTXT وأي سجل تاني زي ما هو.** سجّل القيمة القديمة قبل التغيير، هي دي الرجوع.
8. جرّب `http://redecorgroup.com/clients`: لازم يوصل لـ`https://www.redecorgroup.com/clients`.
9. افتح `/robots.txt`: لازم يكون فيه سطر Sitemap. نسخة التجربة بتفضل ممنوعة من جوجل.
10. Google: من حساب الشركة افتح [Search Console](https://search.google.com/search-console)، ضيف `https://www.redecorgroup.com/` كـURL prefix، وارفع ملف التحقق (`google….html`) في `public_html`. بعدها ابعت `sitemap.xml` من صفحة Sitemaps.
11. النسخ الاحتياطية بتتعمل كل ليلة على نفس السيرفر. نزّل واحدة كاملة من **النسخ الاحتياطية** في اللوحة على جهاز تاني يوم الإطلاق، وبعدها كل أسبوع.

## 10. تحديث نظام لنسخة جديدة

1. غيّر اسم المجلد القديم: `redecor-web` ← `redecor-web-old`.
2. ارفع الـZIP الجديد وفكه. هيطلع `redecor-web` جديد.
3. امسح `redecor-web/storage` الجديد (فاضي)، وانقل `storage` و`.env` من القديم للجديد.
4. لو الموقع على `public_html`: انسخ عليها محتوى `redecor-web/public` زي خطوة 9.
5. راجع إصدار PHP في MultiPHP Manager.
6. افتح `/install.php`. هياخد نسخة من القاعدة في `storage/app/backups` الأول، وبعدين يضيف الجديد.
7. بعد يومين من غير مشاكل امسح `redecor-web-old`.

## 11. الرجوع لنظام واحد

**بعد تحديث فشل**

1. `redecor-web` ← `redecor-web-failed`، و`redecor-web-old` ← `redecor-web`.
2. انقل `storage` و`.env` من `redecor-web-failed` لـ`redecor-web`.
3. phpMyAdmin ← قاعدة الموقع ← Import ← أحدث ملف `db-….sql.gz` من `storage/app/backups`. (بـTerminal: `php artisan redecor:restore <اسم الملف>`). لو كام صورة ماظهروش بعدها، بيرجعوا لوحدهم مع مهمة الساعة 03:30 بالليل.
4. لو الموقع على `public_html`: انسخ عليها محتوى `redecor-web/public` تاني.
5. استنى دقيقة قبل ما تراجع الصفحات: PHP بيفتكر ملفات النسخة اللي قبلها كام ثانية، وممكن يرد 500 فيهم. لو كمّل بعد دقيقة، غيّر إصدار PHP في MultiPHP Manager واحفظ، ورجّعه تاني.

**بعد نقل الدومين الرئيسي**: رجّع محتوى `public_html.before-redecor` مكانه، ورجّع سجلات `@` و`www` القديمة لو اتغيرت.

**أول تثبيت فشل**: غيّر اسم المجلد وامسح القاعدة بتاعته بس. باقي الأنظمة مش هتحس.

سجّل السبب: الوقت، والخطوة، ونص الرسالة، وآخر سطور من `storage/logs`.

## 12. لو حصلت مشكلة

| اللي ظاهر | السبب الغالب | الحل |
|---|---|---|
| "الموقع بيتجهّز" | `.env` مش موجود | كمّل التثبيت، أو انقل `.env` من المجلد القديم |
| 500 في كل الصفحات | إصدار PHP أو صلاحيات | MultiPHP Manager، و`storage` 755، وراجع `storage/logs` |
| الرئيسية شغالة والباقي 404 | `.htaccess` ناقص | انسخه تاني من الحزمة وإظهار الملفات المخفية شغال |
| الصفحة بتلف حوالين نفسها | الـhttps بيخلص عند Proxy خارجي | `FORCE_HTTPS=false` في `.env` |
| رفع الصور بيفشل | حدود الرفع | MultiPHP INI Editor: ‏64M و72M |
| "القاعدة دي فيها جداول نظام تاني" | قاعدة غلط | اعمل قاعدة جديدة فاضية. المثبّت مش بيمسح حاجة |
| الإشعارات مش بتوصل | SMTP أو الـCron | الجاهزية بتقول أنهي واحد. الطلبات نفسها محفوظة في اللوحة |

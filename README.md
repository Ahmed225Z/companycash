# Xtreme CompanyCash

نظام حسابات داخلي لشركة: الدخل، والمصروفات، وتكاليف العملاء، والمرتبات، والمستحقات، ورأس المال، والتقارير. عربي وإنجليزي، ونهاري وليلي.

| الملف | فيه إيه |
|---|---|
| [docs/USER_GUIDE_AR.md](docs/USER_GUIDE_AR.md) | دليل الاستخدام لغير التقنيين |
| [docs/DECISIONS.md](docs/DECISIONS.md) | كل قرار اتاخد وسببه (D-001 وطالع) |
| [docs/SRS_INCOME_PLAN.md](docs/SRS_INCOME_PLAN.md) | خطة نظام الدخل وحالة كل تاسك |
| [docs/SRS-Income-v1.2-AMENDMENTS.md](docs/SRS-Income-v1.2-AMENDMENTS.md) | التعديلات على المواصفة، وبتغلب الـ PDF |
| [docs/FINAL_REVIEW.md](docs/FINAL_REVIEW.md) | المراجعة النهائية على معايير القبول |
| [docs/screenshots](docs/screenshots) | صورة لكل شاشة في الوضعين واللغتين |

## المتطلبات

- PHP 8.2 أو أحدث، ومعاه: `bcmath` و`intl` و`gd` و`zip` و`mbstring` و`pdo_mysql` (أو `pdo_sqlite`).
- Composer 2، وNode 20 أو أحدث.
- MySQL 8 / MariaDB 10.4، أو SQLite للتجربة.

**`intl` لازم:** كل رقم في النظام بيتكتب من خلاله. من غيره الشاشات بتقع بخطأ `Class "NumberFormatter" not found`. في Laraenv متفعّل هو و`gd` و`zip` من الأول. لو أمر `php` في الـ terminal طلع بتاع XAMPP (`where.exe php`) استخدم `C:\laraenv\php\8.5\php.exe`. للتأكد:

```bash
php -m
```

## التنصيب

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

قبل `migrate` اضبط `DB_*` في `.env`. القيمة الافتراضية SQLite، وساعتها اعمل ملف فاضي `database/database.sqlite`.

`--seed` بيعمل الحسابات والبنود والإعدادات. لو `APP_ENV` مش `production` بيضيف كمان 18 شهر مصروفات تجريبية وحساب لكل دور. بيانات الدخول في `database/seeders/AdminUserSeeder.php`، و**لازم كلمة المرور تتغيّر من شاشة «حسابي» قبل أي استخدام حقيقي**.

شهر تجريبي كامل بالدخل والعملاء (للتطوير بس):

```bash
php artisan db:seed --class=DecemberDemoSeeder
```

## على السيرفر

| محتاج إيه | ليه |
|---|---|
| سطر cron: `* * * * * cd /path && php artisan schedule:run` | النسخة اليومية 2 الصبح، والمتكررات 6 الصبح |
| `php artisan queue:work` شغّال دايماً | التصدير الأكبر من 5000 صف بيتعمل في الخلفية |
| `APP_ENV=production` و`APP_DEBUG=false` | |
| نسخة احتياطية قبل أي `php artisan migrate` | فيه migration بيستبدل شجرة البنود القديمة وينقل مصروفاتها (D-076) |

إعدادات اختيارية: `BACKUP_AT` و`BACKUP_KEEP` و`BACKUP_DISK` و`EXPORT_QUEUE_THRESHOLD`.

## الاختبارات

```bash
php artisan test --parallel
```

```bash
vendor/bin/pint --test
```

الاختبارات على SQLite في الذاكرة ومابتلمسش قاعدة البيانات. اختبار `QueryBudgetTest` بيقيس وقت حقيقي، فلو وقع والجهاز مضغوط شغّله لوحده.

## المعمارية

```
app/
  Domain/<الموديول>/     القواعد كلها هنا
    Actions/             الطريق الوحيد للكتابة: كل إضافة وتعديل وحذف
    Services/            الحسابات والقراءة المجمّعة
    Models/  Enums/  DTOs/  Exceptions/
  Livewire/              الشاشات: بتتحقق من الصلاحية وتنده Action أو Service
  Exports/  Imports/  Backups/  Reports/
  Support/               Money وFormat وSettings وActivityLogger وNavigation
```

الموديولات: `Access` (الأدوار والصلاحيات) · `Approvals` · `Audit` · `Capital` · `Catalog` (الخدمات وأنواع التكاليف) · `Clients` · `Expenses` · `Income` · `Organization` (الأقسام والموظفين) · `Payroll` · `Periods` (قفل الشهور) · `Receivables` · `Recurring` · `Reporting` · `Settings` · `Treasury` (الحسابات والعملات).

قواعد ماتتكسرش:

1. **الكتابة من Action بس.** هناك بيحصل قفل الشهر، والاعتماد، وسجل التعديلات. الكتابة على الموديل مباشرة بتعدّي على التلاتة.
2. **الفلوس نص عشري مش float**، من خلال `App\Support\Money`. والكتابة على الشاشة من `App\Support\Format`.
3. **كل كلمة من ملفات اللغة**، وفيه اختبار بيقع لو مفتاح ناقص في لغة أو محدّش بيقراه.
4. **`Expense::approved()` و`IncomeEntry::approved()` في أي رقم**، عشان المستني اعتماد مايدخلش التقارير.

### الصلاحيات

كل صلاحية سطر في `Ability`، وكل دور بيقول اللي معاه في `Role::abilities()`. من هناك بتتقرا المسارات والقوايم والشاشات. `MatrixTest` و`RouteGuardTest` بيثبتوا المصفوفة، وأي مسار جديد من غير حماية بيوقّع الاختبار.

### صافي الدخل

كل خدمة ليها قاعدة صافي ونِسَب بتاريخ سريان. الصافي **بيتخزّن** وقت التسجيل ومابيتحسبش تاني، فتغيير نسبة النهاردة مابيغيّرش حركة قديمة (D-080 وD-081). تكاليف العملاء بتتخصم من الدخل ومش بتدخل مصروفات الشركة.

### الحدود

`LimitChecker` بيقيس كل بند على فترته (يومي، أسبوعي من السبت، شهري، سنوي)، ومعاه كل اللي تحته في الشجرة. ترتيب القراءة: الحد الاستثنائي الساري ثم حد البند. **الحد بينبّه وعمره ما بيمنع الحفظ.** نسبة «اقترب من الحد» من الإعدادات (80%).

### الإحصائيات

`AnalyticsService` ومعاه `CategoryAnalytics` و`PatternAnalytics` للمصروفات، و`Domain/Reporting/Services` للأقسام والعملاء والسيلز والمؤشرات. التجميع كله في قاعدة البيانات، والنتيجة في الكاش. أي تعديل على مصروف أو بند بيلغي الكاش كله (`AnalyticsCache::bump`).

### إضافة شاشة

`routes/web.php` بصلاحية · سطر في `Navigation::ITEMS` · مفاتيح `common.*` و`common.keywords.*` باللغتين · سطر في `RouteGuardTest::screens()`.

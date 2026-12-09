# Roki deployment

## تحديث نظام الإدارة — 4 ديسمبر 2026

نفذ المراحل السبع معًا؛ سجل التنفيذ في `docs/SYSTEM-IMPLEMENTATION.md`. تم النشر على `https://roki.etviral.com` يوم 4 ديسمبر 2026 بعد نسخة احتياطية، ونجحت الترقية ومطابقة السجل المالي وفحص 15 صفحة إدارية على السيرفر.

قبل النشر، شغّل:

```sh
php artisan test
node --test tests/js/*.test.mjs
npm run build
```

`deploy.sh` يحفظ SQLite والإعدادات والملفات، ويضيف الآن `receipts.tar.gz` للإيصالات الخاصة، ثم يشغّل migrations و`roki:setup` و`roki:verify-ledger` قبل بناء caches. إذا فشل التحقق لا تعتبر الإصدار صالحًا للتشغيل.

بعد النشر:

1. افتح الإدارة بحساب المالك القديم؛ الدور ينتقل تلقائيًا. `/register` مغلق.
2. أكمل `/admin/setup` مرة واحدة للأرصدة والشريكين، ثم عيّن روابط المستخدمين والموظفين من `/admin/users`.
3. راجع «رصيد قديم — غير محدد» ودفعات الطلبات المستوردة، وانقلها للحسابات الفعلية.
4. اضبط تكلفة الكارت والمطبعة وحساب أراميكس وأيام تنبيه التحصيل في الإعدادات.
5. اختبر طلبًا وعربونه وتسليمه وتسوية الشحن، ثم أعد `php artisan roki:verify-ledger`.

الـPWA يتطلب HTTPS. الـservice worker يحفظ ملفات `/build/assets` فقط ولا يحفظ صفحات أو استجابات مالية. افحص manifest وأيقونات 192 و512 بكسل عند تغيير إعدادات الاستضافة.

للرجوع بعد وجود حركات، استعد مصدر الإصدار ونسخة SQLite والملفات الخاصة من النسخة نفسها، ثم امسح caches. اختبار `migrate:rollback` يتحقق من سلامة مخطط الاختبار ولا يغني عن استعادة بيانات الإنتاج كاملة.

### فحص المتصفح المحلي بقاعدة منفصلة

مثال PowerShell، من جذر المشروع. اختر كلمة مرور محلية للتجربة في المتغير المشار إليه؛ لا تستخدم بيانات إنتاج:

```powershell
$env:APP_ENV = 'local'
$env:APP_URL = 'http://127.0.0.1:8787'
$env:ASSET_URL = 'http://127.0.0.1:8787'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path (Get-Location) 'storage/framework/testing/system-smoke.sqlite'
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'file'
$env:ROKI_SMOKE_PASSWORD = '<local test password>'
New-Item -ItemType Directory -Force storage/framework/testing | Out-Null
if (-not (Test-Path $env:DB_DATABASE)) { New-Item -ItemType File $env:DB_DATABASE | Out-Null }
php artisan migrate --force
php artisan db:seed --class=FinanceScenarioSeeder --force
php artisan serve --host=127.0.0.1 --port=8787 --no-reload
```

في طرفية ثانية، عيّن نفس `ROKI_SMOKE_PASSWORD` ثم شغّل `npx playwright test`. الاختبار يستخدم Edge المثبت محليًا، ولا يغير قاعدة المشروع. استخدم `APP_ENV=local` لسيرفر المتصفح؛ بيئة `testing` تخصص قرصًا وهميًا لرفع ملفات Livewire داخل اختبارات PHP. ضبط `ASSET_URL` على نفس منفذ السيرفر ضروري لتحميل JavaScript والخطوط دون CORS. النتائج والصور في `storage/framework/testing/`.

## النشر المعتاد

Live site: https://roki.etviral.com

From a terminal, run:

```sh
ssh -p 65002 u783616692@62.72.37.49 'cd /home/u783616692/domains/etviral.com/etmanss/public/project/backendRoki && bash deploy.sh'
```

Enter the SSH password when prompted. No credentials belong in Git or in this command.

The script pulls `main` with `--ff-only`, installs locked Composer and npm dependencies, builds Vite assets with public read permissions, applies migrations, rebuilds Laravel caches, and checks `/up`, the homepage, and the compiled CSS/JavaScript URLs. It uses the existing Node installation under `~/.local/node/bin`. Production requires `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL=https://roki.etviral.com` in the server's `.env`.

Each deployment stores the previous revision, source archive, environment, public uploads and a consistent SQLite snapshot under `~/roki-backups/<timestamp>-<revision>/`. A lock prevents concurrent deployments. The script stops if there are tracked server changes or a diverged branch; it never resets them. A failure exits nonzero and takes the app out of maintenance mode. Inspect its log before retrying.

For recovery, enter maintenance mode, restore the recorded source revision and matching dependencies/assets, then restore `database.sqlite` and uploads from the same backup if migrations changed the schema. Preserve the database path from `.env`, rebuild caches and run `php artisan up`. Restoring a database discards writes since the snapshot; inspect the current data before doing so.

Contact settings and the logo are managed at `/admin/settings`. Design image migration retains original paths and creates media records for existing uploads.

The print editor lives at `/admin/print-studio`. Original print backgrounds and image layers are private files under `storage/app/private/print-studio`, included in `print-studio-assets.tar.gz` backups when present. Restore that archive alongside the matching SQLite snapshot. Never move print assets into the public uploads directory.

Customer orders live at `/admin/orders`. Original uploaded images and PDFs are stored under `storage/app/private/orders`; deployments also back them up as `order-files.tar.gz`. Restore that archive alongside the matching database. Public file links use opaque IDs and expose only files explicitly marked public; customer records, pricing, and revision history require an active administrator. Archived orders and attachments retain their originals and can be restored from the dashboard.

Simple order PDFs and immutable manual-stock product images are private under `storage/app/private/orders/simple-orders` and `storage/app/private/orders/manual-stock-images`, included in the same `order-files.tar.gz` backup. Order lines retain image paths when catalog images are replaced; retain those original files when restoring or cleaning uploads. PDFs require the simple-orders permission; none are public. The PDF bundle endpoint requires PHP ZipArchive.

Per-order item designs are immutable private images under `storage/app/private/orders/simple-order-images`, covered by `order-files.tar.gz`. Custom items remain within simple orders and do not create manual-stock catalog items. Replacing a per-order image retains its prior original.

Simple-order deposits are stored as integer cents and reduce only the displayed remaining amount. The gross total stays unchanged. The five follow-up statuses are metadata only: new, at courier, delivered, collection requested, collected. Neither deposits nor status changes write ledger, courier settlement or stock movements. Status updates increment the order version and leave saved lines and files intact.

Simple orders support separate `simple_orders.view`, `simple_orders.create` and `simple_orders.status` permissions. A role containing exactly these three can register orders and update their statuses, and lands directly in simple orders after login. Editing saved orders and adding catalog items require `simple_orders.manage`; existing full-management roles retain all three narrower abilities. HTTP routes, FormRequests and Livewire actions enforce the same restrictions. Assign a separate role to the intended user instead of changing a shared employee role. This permission split needs no migration and does not change financial records.

Simple-order follow-up supports compact rows (the initial default) and cards, with the chosen view remembered in the session. Status changes save asynchronously with version checks, then refresh the visible results so filters, counts and priority sorting stay consistent. Created-date filters use Cairo day boundaries. Aramex tracking opens the provider's website using saved order codes; bulk selection removes duplicate codes and splits more than ten shipments into separate links. Tracking does not fetch or change order statuses. This listing update needs no schema migration.

Independent custody is linked to simple accounts by migration `2026_12_14_000001_link_custody_to_simple_accounts`. A grant (including a new person's initial funded amount) debits simple cash; a return credits cash. Neither is income or expense. Custody expenses enter the central expense totals and categories once and have zero cash effect. Cash expenses debit cash normally. Both entry points share a unique linked entry, acquire the book lock before the holder lock, and save or cancel both sides in one transaction. Monetary custody actions require both module permissions. No legacy ledger, original custody module, order or stock records are changed.

The migration imports existing custody history as `is_legacy_custody` entries, retaining dates, amounts and cancellation flags, with zero cash effect so existing balances are preserved. The new source column identifies cash/custody and the person, and legacy imports are labeled in both histories. After new linked movements exist, the down migration refuses to remove their financial history; recovery uses the matching full database/source backup. Verify preexisting simple cash, courier and holder balances, old entry rows and the legacy ledger before and after deployment, and check that imported history matches the original custody records.

The independent workspace now uses Livewire for account/custody/stock forms, filters, pagination, order saving and status changes, with SPA navigation between its four pages. All filters are inside «التصفية المتقدمة». Accounts, custody and stock use compact summaries and modal forms; order rows/cards retain their existing layout. Order uploads use Livewire temporary storage (20 MB per PDF, 8 MB per image), then the existing private immutable media service. Failed saves retain the editor draft and file selections.

Simple cash may be negative, including when granting custody or funding a new holder beyond available cash, or cancelling a previous receipt. These movements keep their full cash effect without creating artificial income. Custody balances and stock quantities retain their existing nonnegative checks. This workspace update requires no schema or historical-data changes. Before and after deployment, compare every business row (including linked custody entries), all balances and the legacy ledger. Run overdraft, expense and return checks inside a rolled-back transaction.

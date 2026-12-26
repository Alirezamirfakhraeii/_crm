# ASA-019 — سامان‌دهی ساختار CRM

این بسته صرفاً روی نسخه CRM ارسالی (ASA-CRM-Current) تهیه شده است.
پروژه سایت اصلی با CRM ادغام نشده است. هیچ migration جدید یا تغییر migration قبلی، تغییر وابستگی Composer/npm، تغییر مسیر وب، تغییر فایل عملیاتی manifest یا تغییر تنظیمات واقعی .env در بسته وجود ندارد.

## نصب روی لوکال

از فایل‌های تغییر کرده نسخه پشتیبان داشته باشید و تغییرات جاری Git را بررسی کنید. اگر بعد از تهیه ZIP مبنا تغییر دیگری در فایل‌های مشترک ایجاد شده، قبل از جایگزینی Git diff را بررسی کنید. فایل‌های پچ را در ریشه پروژه CRM (کنار artisan) قرار دهید؛ ساختار پوشه‌ها حفظ شود. فایل .env و دیتابیس را جایگزین نکنید.

```powershell
git status --short
php artisan optimize:clear
php artisan list --raw | Select-String 'gallery:|holoo:'
php artisan gallery:sync --from-manifest --dry-run
php artisan test --filter=ProductGalleryRefactorTest
php artisan test --filter=HolooMonitorTest
```

انتظار برای dry-run بر اساس ZIP ورودی: 698 تصویر؛ 0 نام و 0 دسته. اگر manifest واقعی شما جدیدتر باشد، اعداد آن معتبرند. این دستور فایل را تغییر نمی‌دهد و به FTPS متصل نمی‌شود.

### حذف فایل‌های قدیمی

پس از موفقیت تست بالا فقط این پنج مسیر قدیمی را حذف کنید؛ هیچ اسکریپت دیگری حذف نشود.

```powershell
Remove-Item -LiteralPath 'scripts/asa016-enable-webhook-reads.php','scripts/asa017-enable-customer-read.php','scripts/asa-gallery-sync.php','scripts/asa-gallery-export-site.php','scripts/asa-gallery-import-font.php'
git status --short
```

این دستور حذف فایل است، نه نصب‌کننده و نه تغییر خودکار سورس. در Git حذف فایل‌ها به صورت D ثبت می‌شود. در صورت نبود فایل، خطای File not found مربوط به همان مسیر را نادیده بگیرید. پوشه scripts اگر خالی باشد حذف آن اختیاری است؛ حذف بازگشتی انجام ندهید.

### کارهای روزمره

```powershell
# فهرست موجود را بدون FTPS و بدون تغییر نام فایل‌های CDN دوباره تولید کن
php artisan gallery:sync --from-manifest

# فقط در صورت تنظیم صحیح FTPS و تأیید TLS؛ فهرست‌خوانی، بدون هیچ آپلود یا حذف
php artisan gallery:sync --dry-run
php artisan gallery:sync

# اختیاری: فهرست محلی یا پوشه تصاویر
php artisan gallery:sync --from-file=storage/app/private/gallery-names.txt --dry-run
php artisan gallery:sync --from-dir=C:/images --dry-run

# تمام عملیات با همان رابط و URL قبلی
php artisan serve
npm run dev
```

گالری در `/product-gallery/` یا `/product-gallery/index.html` پابرجاست. فایل HTML/CSS/JS، فونت Vazirmatn و manifest فعلی در پچ نیستند تا نسخه سالم و تصاویر فعلی جایگزین نشوند. اگر قرار است URL عمومی روی دامنه اصلی باشد، همان خروجی‌های استاتیک را به پروژه مستقل سایت منتقل کنید؛ این بسته آن سایت را تغییر نمی‌دهد.

## نام و دسته واقعی کالا از سایت

بدون نیاز به وصل شدن مرورگر یا گالری به دیتابیس، فرمان gallery:catalog به صورت اختیاری اطلاعات عمومی سایت را از یک اتصال جداگانه می‌خواند.

- خواندن از دیتابیس اصلی CRM یا هلو به‌عنوان منبع نام سایت انجام نمی‌شود.
- دیتابیس MySQL سایت روی سرور را با حساب اختصاصی دارای مجوز SELECT فقط روی جداول کاتالوگ (ترجیحاً همان سرور/شبکه خصوصی) تنظیم کنید؛ حساب عملیاتی دارای INSERT/UPDATE/DELETE استفاده نشود. MySQL را برای دسترسی عمومی باز نکنید.
- مقادیر زیر فقط به .env همان محیطی که مجاز به خواندن سایت است اضافه شوند. فایل .env را به Git نفرستید. در لوکال اگر دسترسی خصوصی به پایگاه داده سایت ندارید، فایل JSON خصوصی صادرشده روی سرور را به لوکال منتقل کنید.

```dotenv
GALLERY_SITE_DB_ENABLED=true
GALLERY_SITE_DB_HOST=127.0.0.1
GALLERY_SITE_DB_PORT=3306
GALLERY_SITE_DB_DATABASE=
GALLERY_SITE_DB_USERNAME=
GALLERY_SITE_DB_PASSWORD=
PRODUCT_GALLERY_AUTO_SYNC=false
```

```powershell
php artisan config:clear
php artisan gallery:catalog --inspect
```

از خروجی Inspect ساختار واقعی جدول‌های products/categories، ستون کد و عنوان، رابطه مستقیم یا pivot و معنای ستون وضعیت را مشخص کنید. فرمان بدون تأیید وضعیت مبهم متوقف می‌شود. مثلاً **فقط اگر خروجی واقعی تأیید کرد** که status=1 عمومی است:

```powershell
php artisan gallery:catalog --product-status=status:1 --category-status=status:1 --dry-run
php artisan gallery:catalog --product-status=status:1 --category-status=status:1
php artisan gallery:sync --from-manifest
```

اگر ساختار غیر از پیش‌فرض باشد، گزینه‌های `--product-table`، `--category-table`، `--code-column`، `--name-column`، `--category-name-column`، `--relation`، `--pivot-table`، `--product-category-column`، `--pivot-product-column` و `--pivot-category-column` موجودند. با `php artisan help gallery:catalog` نمایش داده می‌شوند. `none` فقط وقتی مناسب است که عدم وجود شرط اضافه انتشار را بررسی کرده باشید. ردیف‌های soft-deleted و پرچم‌های انتشار صریح همچنان فیلتر می‌شوند.

فایل خصوصی `storage/app/private/gallery-categories.json` فقط کد/نام/دسته دارد. در صورت نبود فایل، اطلاعات نام و دسته موجود در manifest حفظ می‌شود. در صورت وجود مسیر مجاز می‌توانید `--categories-file=...` را نیز استفاده کنید. در هیچ مرحله‌ای قیمت یا اطلاعات حساب مشتری وارد manifest نمی‌شود. فعال کردن PRODUCT_GALLERY_AUTO_SYNC فقط فهرست تصاویر و metadata موجود را هر نیم ساعت تازه می‌کند؛ استخراج metadata از سایت عمداً دستی و نیازمند قرارداد انتشار تأیید شده است.

## تفکیک مسئولیت

```text
app/Modules/ProductGallery/
  Application/
    GalleryManifestBuilder.php    # قواعد کد تصویر، اولویت فرمت و metadata
    SyncGallery.php              # هماهنگی منابع و انتشار اتمیک manifest
    ExportGalleryCatalog.php     # دریافت اطلاعات سایت و ذخیره خصوصی
  Infrastructure/
    FtpsImageListing.php         # FTPS خواندنی، با بررسی TLS کامل
    WebsiteCatalogReader.php     # Query خواندنی و محدود سایت
    GalleryFiles.php             # خواندن/نوشتن JSON محدود و اتمیک
  Console/
    SyncGalleryCommand.php       # ورود Artisan
    ExportGalleryCatalogCommand.php
  Providers/
    ProductGalleryServiceProvider.php
```

HolooClient موجود، همان تنظیمات قبلی، token cache و HTTP فقط با opt-in محیط local را حفظ می‌کند. خواندن GET Customer و چهار مسیر موجود وضعیت وب‌هوک به allowlist دائمی منتقل شده‌اند. پاسخ JSON boolean برای وضعیت وب‌هوک در همان لایه نرمال می‌شود. هیچ مسیر نوشتن هلو اضافه نشده است.

## نکته درباره آرشیو ورودی

ZIP ارسالی پوشه `app/Modules/ImageManager/Infrastructure/Storage` را ندارد؛ در نسخه Git قبلی سه کلاس زیر وجود دارند:

- ImageStorage.php
- FreshFtpsClient.php
- VerifiedFtpsAdapter.php

پچ عمداً این فایل‌ها را جایگزین نمی‌کند چون ممکن است نسخه لوکال شما جدیدتر باشد. در پروژه واقعی، بررسی کنید که وجود دارند:

```powershell
Get-ChildItem app/Modules/ImageManager/Infrastructure/Storage
git ls-tree -r --name-only HEAD -- app/Modules/ImageManager/Infrastructure/Storage
```

اگر واقعاً در working tree حذف شده‌اند و نسخه HEAD دقیقاً نسخه سالم شماست، صرفاً فایل‌های گمشده را از HEAD بازگردانید. اگر در HEAD نیستند، نسخه سالم Git قبلی را پیدا کنید؛ بدون بررسی فایل‌های شخصی را بازنویسی نکنید. آرشیو ورودی همچنین فقط شامل سورس است و vendor، node_modules و runtime storage را ارائه نمی‌کند. این پچ باید روی همان checkout فعلی اعمال شود، نه به عنوان پروژه مستقل.

## بررسی و انتشار

Node syntax check روی فایل JavaScript موجود، ساختار فایل‌ها، تفاوت بایت‌به‌بایت و سالم بودن ZIP بررسی شدند. تست‌های Pest اضافه شده‌اند، اما PHP/Composer و وابستگی‌های پروژه در محیط ساخت در دسترس نبودند؛ اجرای PHP/Pest باید روی لوکال انجام شود. ارتباط واقعی FTPS، دیتابیس سایت و هلو در محیط ساخت آزمایش نشده است. نام و دسته واقعی هنوز استخراج نشده‌اند.

هیچ دستور migrate، seed، reset، composer update یا تغییر سرور لازم نیست. پس از تست موفق، git diff را بررسی و در branch جدید ثبت کنید. برای پروداکشن همان روند قبلی deploy، config cache و restart worker برقرار است؛ این بسته خود به سرور چیزی deploy نمی‌کند.

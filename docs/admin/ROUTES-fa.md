# جدول پوشش مسیرهای پنل — نسخهٔ 0.5.0-sina

منبع: `tests/routes-registry.js` (همان فهرستی که آزمون و اسکرین‌شات‌ها استفاده می‌کنند) + نتیجهٔ اجرای `tests/shots-workspace.js` در سه عرض ۳۹۰/۷۶۸/۱۴۴۰.

- «مؤلفهٔ مشترک»: صفحه با اجزای PHP/CSS مشترک جدید (AdminList، AdminUi، admin-ws.css/js) بازنویسی شد.
- «سبک مشترک»: ساختار و رفتار قبلی حفظ شد؛ فقط ظاهر، فاصله‌ها، فوکوس و حالت کارتی موبایل از سبک مشترک آمد.
- ستون‌های ۳۹۰/۷۶۸/۱۴۴۰: وضعیت HTTP، سرریز افقی صفحه (px)، و خطای JS/نشانهٔ خام؛ ✓ یعنی بدون مشکل.

| مسیر | صفحه | الگو | مجوز | کنترلر | وضعیت پیاده‌سازی | کنترل‌ها | ۳۹۰ | ۷۶۸ | ۱۴۴۰ | تصویر قبل/بعد |
|---|---|---|---|---|---|---|---|---|---|---|
| `/admin/` | پیشخوان | پیشخوان/جزئیات | `inquiries.view` | AdminController | مؤلفهٔ مشترک | کارت‌های شمار، آخرین درخواست‌ها (جدول مشترک)، وضعیت بکاپ | ✓ | ✓ | ✓ | [قبل](ws-shots/before-dashboard-1440.png) · [بعد](ws-shots/after-dashboard-1440.png) |
| `/admin/inquiries` | صندوق درخواست‌ها | فهرست مشترک | `inquiries.view` | AdminController | مؤلفهٔ مشترک | جست‌وجو، فیلتر وضعیت/صنعت/نوع، مرتب‌سازی، صفحه‌بندی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-inquiries-1440.png) · [بعد](ws-shots/after-inquiries-1440.png) |
| `/admin/inquiries/46` | جزئیات درخواست | پیشخوان/جزئیات | `inquiries.view` | AdminController | مؤلفهٔ مشترک | وضعیت پیگیری، مسئول، یادداشت، تاریخچه | ✓ | ✓ | ✓ | [بعد](ws-shots/after-inquiries_46-1440.png) |
| `/admin/forms` | فرم‌ساز | فهرست آیتم بازشو | `forms.view` | AdminSystem | مؤلفهٔ مشترک | ردیف فیلد شماره‌دار، بالا/پایین، الزامی، فعال/غیرفعال، حذف با تأیید، افزودن | ✓ | ✓ | ✓ | [قبل](ws-shots/before-forms-1440.png) · [بعد](ws-shots/after-forms-1440.png) |
| `/admin/feedback` | دیدگاه‌ها و پرسش‌های محصول | ابزار/جادوگر | `comments` | AdminReviews | سبک مشترک | تأیید/رد/پاسخ، اثر بر امتیاز | ✓ | ✓ | ✓ | [قبل](ws-shots/before-feedback-1440.png) · [بعد](ws-shots/after-feedback-1440.png) |
| `/admin/products` | محصولات | فهرست مشترک | `products` | AdminLists | مؤلفهٔ مشترک | جست‌وجو، ۵ فیلتر، مرتب‌سازی، ستون‌ها/تراکم/اندازهٔ صفحه، اقدام گروهی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-products-1440.png) · [بعد](ws-shots/after-products-1440.png) |
| `/admin/products/new` | محصول تازه | فرم بخش‌بندی‌شده | `products` | AdminController | مؤلفهٔ مشترک | دو گروه + کارت کناری و نوار ذخیره | ✓ | ✓ | ✓ | [قبل](ws-shots/before-products_new-1440.png) · [بعد](ws-shots/after-products_new-1440.png) |
| `/admin/products/270` | ویرایش محصول (چسب 704.5) | ویرایشگر برگه‌ای | `products` | AdminController | مؤلفهٔ مشترک | ۸ برگه، کارت جانبی وضعیت/تصویر | ✓ | ✓ | ✓ | [قبل](ws-shots/before-products_270-1440.png) · [بعد](ws-shots/after-products_270-1440.png) |
| `/admin/products/71` | ویرایش محصول پرمشخصه | ویرایشگر برگه‌ای | `products` | AdminController | مؤلفهٔ مشترک | مشخصات، اسناد، پرسش‌ها، بلوک‌ها | — | — | — | [قبل](ws-shots/before-products_71-1440.png) · [بعد](ws-shots/after-products_71-1440.png) |
| `/admin/categories` | دسته‌های محصول | فهرست مشترک | `products` | AdminLists | مؤلفهٔ مشترک | جست‌وجو، صنعت، مسیر عمومی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-categories-1440.png) · [بعد](ws-shots/after-categories-1440.png) |
| `/admin/brands` | برندها | فهرست مشترک | `brands` | AdminLists | مؤلفهٔ مشترک | لوگو، لاتین، گروه مادر، شمار محصول | ✓ | ✓ | ✓ | [قبل](ws-shots/before-brands-1440.png) · [بعد](ws-shots/after-brands-1440.png) |
| `/admin/brands/2` | ویرایش برند | ویرایشگر برگه‌ای | `brands` | AdminController | مؤلفهٔ مشترک | نام، معرفی، لوگو | ✓ | ✓ | ✓ | [قبل](ws-shots/before-brands_2-1440.png) · [بعد](ws-shots/after-brands_2-1440.png) |
| `/admin/catalog-docs` | کاتالوگ و اسناد | فهرست مشترک | `blocks` | AdminExtra | مؤلفهٔ مشترک | جدول مشترک، ترتیب و وضعیت، اقدام اصلی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-catalog_docs-1440.png) · [بعد](ws-shots/after-catalog_docs-1440.png) |
| `/admin/catalog-docs/1` | ویرایش کاتالوگ | فرم بخش‌بندی‌شده | `blocks` | AdminExtra | مؤلفهٔ مشترک | سه گروه + کارت انتشار | ✓ | ✓ | ✓ | [قبل](ws-shots/before-catalog_docs_1-1440.png) · [بعد](ws-shots/after-catalog_docs_1-1440.png) |
| `/admin/pages` | برگه‌ها | فهرست مشترک | `pages.edit` | AdminPages | مؤلفهٔ مشترک | جست‌وجو، وضعیت، طراحی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-pages-1440.png) · [بعد](ws-shots/after-pages-1440.png) |
| `/admin/pages/new` | برگهٔ تازه | فرم بخش‌بندی‌شده | `pages.create` | AdminPages | مؤلفهٔ مشترک | گروه + کارت کناری | ✓ | ✓ | ✓ | [قبل](ws-shots/before-pages_new-1440.png) · [بعد](ws-shots/after-pages_new-1440.png) |
| `/admin/pages/1` | ویرایش برگه | ویرایشگر برگه‌ای | `pages.edit` | AdminPages | سبک مشترک | محتوا، سئو، انتشار، نسخه‌ها | ✓ | ✓ | ✓ | [قبل](ws-shots/before-pages_1-1440.png) · [بعد](ws-shots/after-pages_1-1440.png) |
| `/admin/articles` | مقالات | فهرست مشترک | `articles` | AdminLists | مؤلفهٔ مشترک | جست‌وجو، وضعیت/نویسنده، اقدام گروهی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-articles-1440.png) · [بعد](ws-shots/after-articles-1440.png) |
| `/admin/articles/new` | مقالهٔ تازه | ویرایشگر برگه‌ای | `articles` | AdminContent | سبک مشترک | ویرایشگر بصری، سئو، تصویر | ✓ | ✓ | ✓ | [قبل](ws-shots/before-articles_new-1440.png) · [بعد](ws-shots/after-articles_new-1440.png) |
| `/admin/articles/2` | ویرایش مقاله | ویرایشگر برگه‌ای | `articles` | AdminContent | سبک مشترک | ویرایشگر بصری، سئو، روابط | ✓ | ✓ | ✓ | [قبل](ws-shots/before-articles_2-1440.png) · [بعد](ws-shots/after-articles_2-1440.png) |
| `/admin/topics` | دسته‌های مقاله | فهرست آیتم بازشو | `articles` | AdminContent | مؤلفهٔ مشترک | نام، توضیح، ترتیب | ✓ | ✓ | ✓ | [قبل](ws-shots/before-topics-1440.png) · [بعد](ws-shots/after-topics-1440.png) |
| `/admin/authors` | نویسندگان | فهرست مشترک | `authors` | AdminLists | مؤلفهٔ مشترک | تصویر، نوع، شمار مقاله، مشاهدهٔ صفحه | ✓ | ✓ | ✓ | [قبل](ws-shots/before-authors-1440.png) · [بعد](ws-shots/after-authors-1440.png) |
| `/admin/authors/new` | نویسندهٔ تازه | فرم بخش‌بندی‌شده | `authors` | AdminContent | مؤلفهٔ مشترک | سه گروه + کارت کناری | ✓ | ✓ | ✓ | [قبل](ws-shots/before-authors_new-1440.png) · [بعد](ws-shots/after-authors_new-1440.png) |
| `/admin/authors/1` | ویرایش نویسنده | فرم بخش‌بندی‌شده | `authors` | AdminContent | مؤلفهٔ مشترک | نام، نامک، بیو، تصویر | ✓ | ✓ | ✓ | [قبل](ws-shots/before-authors_1-1440.png) · [بعد](ws-shots/after-authors_1-1440.png) |
| `/admin/media` | کتابخانهٔ رسانه | ابزار/جادوگر | `media` | AdminContent | مؤلفهٔ مشترک | بارگذاری، جست‌وجو، فیلتر بدون alt، صفحه‌بندی، حالت خالی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-media-1440.png) · [بعد](ws-shots/after-media-1440.png) |
| `/admin/media/1256` | جزئیات رسانه | فرم بخش‌بندی‌شده | `media` | AdminContent | سبک مشترک | عنوان، توضیح، محل‌های استفاده | ✓ | ✓ | ✓ | [بعد](ws-shots/after-media_1256-1440.png) |
| `/admin/design` | ویرایشگر سایت | ویرایشگر/صفحهٔ ویژه | `design.page` | AdminDesign | مؤلفهٔ مشترک | جدول فهرستی: قالب‌ها، برگه‌ها، بنر، بخش‌ها، پیش‌نویس | ✓ | ✓ | ✓ | [قبل](ws-shots/before-design-1440.png) · [بعد](ws-shots/after-design-1440.png) |
| `/admin/design/global` | طراحی سراسری | ویرایشگر/صفحهٔ ویژه | `design.global` | AdminDesign | مؤلفهٔ مشترک | تب‌ها، گروه‌های فرم، نوار انتشار، پیش‌نمایش | ✓ | ✓ | ✓ | [قبل](ws-shots/before-design_global-1440.png) · [بعد](ws-shots/after-design_global-1440.png) |
| `/admin/design/rec/product:270` | طراحی یک محصول | ویرایشگر/صفحهٔ ویژه | `design.page` | AdminDesign | مؤلفهٔ مشترک | تب‌ها، بخش‌های آکاردئونی، نسخه‌ها، پیش‌نمایش | ✓ | ✓ | ✓ | [قبل](ws-shots/before-design_rec_product_270-1440.png) · [بعد](ws-shots/after-design_rec_product_270-1440.png) |
| `/admin/landings` | صفحه‌ساز (ورودی‌ها) | فهرست مشترک | `blocks` | AdminExtra | مؤلفهٔ مشترک | هویت صفحه، نوع، صنعت، نشان وضعیت، ساخت از قالب | ✓ | ✓ | ✓ | [قبل](ws-shots/before-landings-1440.png) · [بعد](ws-shots/after-landings-1440.png) |
| `/admin/landings/50` | ویرایش صفحهٔ ورود | ویرایشگر برگه‌ای | `blocks` | AdminExtra | سبک مشترک | بخش‌ها | ✓ | ✓ | ✓ | [قبل](ws-shots/before-landings_50-1440.png) · [بعد](ws-shots/after-landings_50-1440.png) |
| `/admin/menus` | منو و فوتر | فهرست آیتم بازشو | `blocks` | AdminExtra | مؤلفهٔ مشترک | بخش/گروه/نوع/ترتیب، جابه‌جایی بالا/پایین | ✓ | ✓ | ✓ | [قبل](ws-shots/before-menus-1440.png) · [بعد](ws-shots/after-menus-1440.png) |
| `/admin/menus?m=footer` | فوتر | فهرست آیتم بازشو | `blocks` | AdminExtra | مؤلفهٔ مشترک | ستون‌های فوتر | ✓ | ✓ | ✓ | [قبل](ws-shots/before-menus_m_footer-1440.png) · [بعد](ws-shots/after-menus_m_footer-1440.png) |
| `/admin/blocks` | بلوک‌های خانه | ابزار/جادوگر | `blocks` | AdminController | مؤلفهٔ مشترک | جدول فهرستی + سئو + کارت کناری | ✓ | ✓ | ✓ | [قبل](ws-shots/before-blocks-1440.png) · [بعد](ws-shots/after-blocks-1440.png) |
| `/admin/redirects` | ریدایرکت‌ها | فهرست مشترک | `settings` | AdminExtra | مؤلفهٔ مشترک | جست‌وجو، کد، حذف گروهی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-redirects-1440.png) · [بعد](ws-shots/after-redirects-1440.png) |
| `/admin/users` | کاربران و نقش‌ها | فهرست آیتم بازشو | `users` | AdminSystem | مؤلفهٔ مشترک | نقش، فعال، گذرواژه، ماتریس | ✓ | ✓ | ✓ | [قبل](ws-shots/before-users-1440.png) · [بعد](ws-shots/after-users-1440.png) |
| `/admin/settings` | تنظیمات سایت | فرم بخش‌بندی‌شده | `settings` | AdminController | مؤلفهٔ مشترک | چهار بخش موضوعی + کادر انتشار و ذخیرهٔ همیشه‌پیدا | ✓ | ✓ | ✓ | [قبل](ws-shots/before-settings-1440.png) · [بعد](ws-shots/after-settings-1440.png) |
| `/admin/history` | تاریخچهٔ تغییرات | فهرست مشترک | `settings` | AdminSystem | مؤلفهٔ مشترک | جست‌وجو، گروه رویداد | ✓ | ✓ | ✓ | [قبل](ws-shots/before-history-1440.png) · [بعد](ws-shots/after-history-1440.png) |
| `/admin/backups` | بکاپ و به‌روزرسانی | ابزار/جادوگر | `settings` | AdminExtra | مؤلفهٔ مشترک | ساخت، بازیابی، دانلود، ارتقا | ✓ | ✓ | ✓ | [قبل](ws-shots/before-backups-1440.png) · [بعد](ws-shots/after-backups-1440.png) |
| `/admin/import` | ورود داده | ابزار/جادوگر | `import` | AdminController | مؤلفهٔ مشترک | مراحل، پیش‌نمایش و نگاشت ستون، ستون الزامی، آزمایشی، تأیید، اجرای واقعی، خطای ردیفی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-import-1440.png) · [بعد](ws-shots/after-import-1440.png) |
| `/admin/migration` | مهاجرت داده | ابزار/جادوگر | `settings` | AdminMigration | مؤلفهٔ مشترک | مراحل با جدول و دکمهٔ استاندارد، شروع/ادامه/از صفر، گزارش تطبیق | ✓ | ✓ | ✓ | [قبل](ws-shots/before-migration-1440.png) · [بعد](ws-shots/after-migration-1440.png) |
| `/admin/review` | موارد برای بازبینی | فهرست مشترک | `products` | AdminLists | مؤلفهٔ مشترک | جست‌وجو، فیلتر وضعیت/نوع، اقدام گروهی رفع/بازگشایی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-review-1440.png) · [بعد](ws-shots/after-review-1440.png) |
| `/admin/media-import` | انتقال رسانه | ابزار/جادوگر | `settings` | AdminExtra | مؤلفهٔ مشترک | کارت تنظیم و اجرای مرحله‌ای | ✓ | ✓ | ✓ | [قبل](ws-shots/before-media_import-1440.png) · [بعد](ws-shots/after-media_import-1440.png) |
| `/admin/enrichment` | غنی‌سازی محصول | ابزار/جادوگر | `settings` | AdminExtra | مؤلفهٔ مشترک | ویرایش در دو گروه + کارت بازبینی | ✓ | ✓ | ✓ | [قبل](ws-shots/before-enrichment-1440.png) · [بعد](ws-shots/after-enrichment-1440.png) |
| `/admin/showcase` | ویترین خانه | ابزار/جادوگر | `blocks` | AdminExtra | مؤلفهٔ مشترک | جدول فهرستی با نشان وضعیت | ✓ | ✓ | ✓ | [قبل](ws-shots/before-showcase-1440.png) · [بعد](ws-shots/after-showcase-1440.png) |
| `/admin/search?q=چسب` | جست‌وجوی پنل | پیشخوان/جزئیات | `inquiries.view` | AdminContent | سبک مشترک | نتایج گروه‌بندی‌شده | ✓ | ✓ | ✓ | [قبل](ws-shots/before-search_q-1440.png) · [بعد](ws-shots/after-search_q-1440.png) |

جمع: 46 مسیر × ۳ عرض = 138 بررسی؛ مورد مشکل‌دار: 0.

پیش از تغییر (نسخهٔ 0.4.1 روی همان داده): 138 بررسی، مشکل‌دار: 13 (سرریز افقی صفحهٔ منوها/ریدایرکت‌ها، و نمایش رشتهٔ خام «<a href…» در بنر دامنهٔ اثر محصول/مقاله).


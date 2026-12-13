// فهرست مسیرهای واقعی پنل (/admin/…): الگوی نمایش، کنترل‌های موجود، وضعیت پیاده‌سازی. منبع واحد برای اسکرین‌شات‌ها، آزمون و جدول مستند.
// الگو: L=فهرست مشترک (AdminList)، E=ویرایشگر برگه‌ای/دوستونه، F=فرم بخش‌بندی‌شده، I=فهرست آیتم قابل بازشدن، W=جادوگر/ابزار، D=پیشخوان/جزئیات، S=ویرایشگر طراحی
// وضعیت: «مؤلفهٔ مشترک» = با جزء مشترک PHP/CSS بازنویسی شد؛ «سبک مشترک» = ساختار قبلی با CSS/JS مشترک جدید (جدول→کارت در موبایل، فوکوس، فاصله‌ها).
module.exports = async function routes(sql) {
  const id = q => { try { return sql(q) || ''; } catch (e) { return ''; } };
  const prod = id("select id from ario_products where status='published' and title like '%704.5%' order by id limit 1") || id("select id from ario_products where status='published' limit 1");
  const rich = id("select p.id from ario_products p join ario_product_attributes a on a.product_id=p.id where p.status='published' group by p.id order by count(*) desc limit 1") || prod;
  const art = id("select id from ario_articles where legacy_id is not null and status='published' limit 1");
  const lead = id('select id from ario_leads order by id desc limit 1');
  const author = id('select id from ario_authors order by id limit 1');
  const brand = id("select id from ario_brands where kind='brand' order by id limit 1");
  const page = id("select id from ario_pages where template='page' limit 1");
  const land = id("select id from ario_pages where template='landing' limit 1");
  const media = id('select id from ario_media where path is not null order by id desc limit 1');
  const cdoc = id('select id from ario_catalog_docs limit 1');
  const R = (path, name, pattern, perm, ctl, status, controls) => ({ path, name, pattern, perm, ctl, status, controls });
  const M = 'مؤلفهٔ مشترک', S = 'سبک مشترک';
  return [
    R('', 'پیشخوان', 'D', 'inquiries.view', 'AdminController', M, 'کارت‌های شمار، آخرین درخواست‌ها (جدول مشترک)، وضعیت بکاپ'),
    R('inquiries', 'صندوق درخواست‌ها', 'L', 'inquiries.view', 'AdminController', M, 'جست‌وجو، فیلتر وضعیت/صنعت/نوع، مرتب‌سازی، صفحه‌بندی'),
    lead && R('inquiries/' + lead, 'جزئیات درخواست', 'D', 'inquiries.view', 'AdminController', M, 'وضعیت پیگیری، مسئول، یادداشت، تاریخچه'),
    R('forms', 'فرم‌ساز', 'I', 'forms.view', 'AdminSystem', M, 'ردیف فیلد شماره‌دار، بالا/پایین، الزامی، فعال/غیرفعال، حذف با تأیید، افزودن'),
    R('feedback', 'دیدگاه‌ها و پرسش‌های محصول', 'W', 'comments', 'AdminReviews', S, 'تأیید/رد/پاسخ، اثر بر امتیاز'),
    R('products', 'محصولات', 'L', 'products', 'AdminLists', M, 'جست‌وجو، ۵ فیلتر، مرتب‌سازی، ستون‌ها/تراکم/اندازهٔ صفحه، اقدام گروهی'),
    R('products/new', 'محصول تازه', 'F', 'products', 'AdminController', M, 'دو گروه + کارت کناری و نوار ذخیره'),
    prod && R('products/' + prod, 'ویرایش محصول (چسب 704.5)', 'E', 'products', 'AdminController', M, '۸ برگه، کارت جانبی وضعیت/تصویر'),
    rich && rich !== prod && R('products/' + rich, 'ویرایش محصول پرمشخصه', 'E', 'products', 'AdminController', M, 'مشخصات، اسناد، پرسش‌ها، بلوک‌ها'),
    R('categories', 'دسته‌های محصول', 'L', 'products', 'AdminLists', M, 'جست‌وجو، صنعت، مسیر عمومی'),
    R('brands', 'برندها', 'L', 'brands', 'AdminLists', M, 'لوگو، لاتین، گروه مادر، شمار محصول'),
    brand && R('brands/' + brand, 'ویرایش برند', 'E', 'brands', 'AdminController', M, 'نام، معرفی، لوگو'),
    R('catalog-docs', 'کاتالوگ و اسناد', 'L', 'blocks', 'AdminExtra', M, 'جدول مشترک، ترتیب و وضعیت، اقدام اصلی'),
    cdoc && R('catalog-docs/' + cdoc, 'ویرایش کاتالوگ', 'F', 'blocks', 'AdminExtra', M, 'سه گروه + کارت انتشار'),
    R('pages', 'برگه‌ها', 'L', 'pages.edit', 'AdminPages', M, 'جست‌وجو، وضعیت، طراحی'),
    R('pages/new', 'برگهٔ تازه', 'F', 'pages.create', 'AdminPages', M, 'گروه + کارت کناری'),
    page && R('pages/' + page, 'ویرایش برگه', 'E', 'pages.edit', 'AdminPages', S, 'محتوا، سئو، انتشار، نسخه‌ها'),
    R('articles', 'مقالات', 'L', 'articles', 'AdminLists', M, 'جست‌وجو، وضعیت/نویسنده، اقدام گروهی'),
    R('articles/new', 'مقالهٔ تازه', 'E', 'articles', 'AdminContent', S, 'ویرایشگر بصری، سئو، تصویر'),
    art && R('articles/' + art, 'ویرایش مقاله', 'E', 'articles', 'AdminContent', S, 'ویرایشگر بصری، سئو، روابط'),
    R('topics', 'دسته‌های مقاله', 'I', 'articles', 'AdminContent', M, 'نام، توضیح، ترتیب'),
    R('authors', 'نویسندگان', 'L', 'authors', 'AdminLists', M, 'تصویر، نوع، شمار مقاله، مشاهدهٔ صفحه'),
    R('authors/new', 'نویسندهٔ تازه', 'F', 'authors', 'AdminContent', M, 'سه گروه + کارت کناری'),
    author && R('authors/' + author, 'ویرایش نویسنده', 'F', 'authors', 'AdminContent', M, 'نام، نامک، بیو، تصویر'),
    R('media', 'کتابخانهٔ رسانه', 'W', 'media', 'AdminContent', M, 'بارگذاری، جست‌وجو، فیلتر بدون alt، صفحه‌بندی، حالت خالی'),
    media && R('media/' + media, 'جزئیات رسانه', 'F', 'media', 'AdminContent', S, 'عنوان، توضیح، محل‌های استفاده'),
    R('design', 'ویرایشگر سایت', 'S', 'design.page', 'AdminDesign', M, 'جدول فهرستی: قالب‌ها، برگه‌ها، بنر، بخش‌ها، پیش‌نویس'),
    R('design/global', 'طراحی سراسری', 'S', 'design.global', 'AdminDesign', M, 'تب‌ها، گروه‌های فرم، نوار انتشار، پیش‌نمایش'),
    prod && R('design/rec/product:' + prod, 'طراحی یک محصول', 'S', 'design.page', 'AdminDesign', M, 'تب‌ها، بخش‌های آکاردئونی، نسخه‌ها، پیش‌نمایش'),
    R('landings', 'صفحه‌ساز (ورودی‌ها)', 'L', 'blocks', 'AdminExtra', M, 'هویت صفحه، نوع، صنعت، نشان وضعیت، ساخت از قالب'),
    land && R('landings/' + land, 'ویرایش صفحهٔ ورود', 'E', 'blocks', 'AdminExtra', S, 'بخش‌ها'),
    R('menus', 'منو و فوتر', 'I', 'blocks', 'AdminExtra', M, 'بخش/گروه/نوع/ترتیب، جابه‌جایی بالا/پایین'),
    R('menus?m=footer', 'فوتر', 'I', 'blocks', 'AdminExtra', M, 'ستون‌های فوتر'),
    R('blocks', 'بلوک‌های خانه', 'W', 'blocks', 'AdminController', M, 'جدول فهرستی + سئو + کارت کناری'),
    R('redirects', 'ریدایرکت‌ها', 'L', 'settings', 'AdminExtra', M, 'جست‌وجو، کد، حذف گروهی'),
    R('users', 'کاربران و نقش‌ها', 'I', 'users', 'AdminSystem', M, 'نقش، فعال، گذرواژه، ماتریس'),
    R('settings', 'تنظیمات سایت', 'F', 'settings', 'AdminController', M, 'چهار بخش موضوعی + کادر انتشار و ذخیرهٔ همیشه‌پیدا'),
    R('history', 'تاریخچهٔ تغییرات', 'L', 'settings', 'AdminSystem', M, 'جست‌وجو، گروه رویداد'),
    R('backups', 'بکاپ و به‌روزرسانی', 'W', 'settings', 'AdminExtra', M, 'ساخت، بازیابی، دانلود، ارتقا'),
    R('import', 'ورود داده', 'W', 'import', 'AdminController', M, 'مراحل، پیش‌نمایش و نگاشت ستون، ستون الزامی، آزمایشی، تأیید، اجرای واقعی، خطای ردیفی'),
    R('migration', 'مهاجرت داده', 'W', 'settings', 'AdminMigration', M, 'مراحل با جدول و دکمهٔ استاندارد، شروع/ادامه/از صفر، گزارش تطبیق'),
    R('review', 'موارد برای بازبینی', 'L', 'products', 'AdminLists', M, 'جست‌وجو، فیلتر وضعیت/نوع، اقدام گروهی رفع/بازگشایی'),
    R('media-import', 'انتقال رسانه', 'W', 'settings', 'AdminExtra', M, 'کارت تنظیم و اجرای مرحله‌ای'),
    R('enrichment', 'غنی‌سازی محصول', 'W', 'settings', 'AdminExtra', M, 'ویرایش در دو گروه + کارت بازبینی'),
    R('showcase', 'ویترین خانه', 'W', 'blocks', 'AdminExtra', M, 'جدول فهرستی با نشان وضعیت'),
    R('search?q=چسب', 'جست‌وجوی پنل', 'D', 'inquiries.view', 'AdminContent', S, 'نتایج گروه‌بندی‌شده'),
  ].filter(Boolean);
};

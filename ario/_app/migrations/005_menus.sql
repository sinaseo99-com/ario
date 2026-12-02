-- منوی اصلی، نوار بالا و ستون‌های فوتر قابل ویرایش از پنل (ردیف‌های مسطح؛ گروه‌بندی با section/subgroup)
CREATE TABLE {p}menu_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  menu VARCHAR(12) NOT NULL,                    -- header | utility | footer
  section VARCHAR(120) NOT NULL DEFAULT '',     -- عنوان منوی بازشونده یا ستون فوتر
  subgroup VARCHAR(120) NOT NULL DEFAULT '',    -- عنوان گروه داخل منوی بزرگ
  kind VARCHAR(10) NOT NULL DEFAULT 'link',     -- link | feature (کارت تصویری انتهای منو)
  title VARCHAR(200) NOT NULL,
  url VARCHAR(1000) NOT NULL,
  badge VARCHAR(40) NOT NULL DEFAULT '',
  image VARCHAR(500) NOT NULL DEFAULT '',
  position INT NOT NULL DEFAULT 0,
  visible TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY ix_menu (menu, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

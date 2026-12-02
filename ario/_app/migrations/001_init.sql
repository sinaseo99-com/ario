-- آریو · مهاجرت ۰۰۱ · هسته مرحله اول
-- پیشوند جدول: {p} · موتور InnoDB · utf8mb4 (متن فارسی، نیم‌فاصله، ایموجی)
-- ایندکس‌های متنی طولانی عمداً روی هش (SHA1) ساخته شده تا روی نسخه‌های قدیمی MySQL هم کار کند.

CREATE TABLE {p}settings (
  k VARCHAR(100) NOT NULL,
  v MEDIUMTEXT NULL,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(60) NOT NULL,
  pass_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(120) NOT NULL DEFAULT '',
  role VARCHAR(20) NOT NULL DEFAULT 'editor',
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_hash CHAR(40) NOT NULL,
  username_hash CHAR(40) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_ip (ip_hash, created_at),
  KEY ix_user (username_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}rate_limits (
  bucket VARCHAR(120) NOT NULL,
  window_start INT UNSIGNED NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}media (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  path VARCHAR(255) NULL,                 -- مسیر نسبی داخل assets یا uploads (null = هنوز دانلود نشده)
  storage VARCHAR(10) NOT NULL DEFAULT 'uploads',  -- uploads | assets
  mime VARCHAR(60) NULL,
  width INT UNSIGNED NULL,
  height INT UNSIGNED NULL,
  alt VARCHAR(255) NOT NULL DEFAULT '',
  sha256 CHAR(64) NULL,
  source_url VARCHAR(1000) NULL,          -- آدرس اولیه در سایت قدیم
  source_hash CHAR(40) NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_media_source (source_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}brands (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id INT UNSIGNED NULL,            -- Felder Group ← Felder / Hammer
  kind VARCHAR(10) NOT NULL DEFAULT 'brand',   -- brand | group
  name_fa VARCHAR(120) NOT NULL,
  name_latin VARCHAR(120) NOT NULL DEFAULT '',
  slug VARCHAR(120) NOT NULL,
  filter_value VARCHAR(190) NULL,         -- مقدار دیده‌شده در ?filter_brand= سایت قدیم (null = تأییدنشده)
  logo_media_id INT UNSIGNED NULL,
  intro MEDIUMTEXT NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_brand_slug (slug),
  KEY ix_brand_parent (parent_id),
  KEY ix_brand_filter (filter_value)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id INT UNSIGNED NULL,
  name VARCHAR(255) NOT NULL,
  name_path VARCHAR(600) NOT NULL,        -- «ریشه > زیردسته» دقیقاً مطابق CSV
  path_hash CHAR(40) NOT NULL,
  display_name VARCHAR(255) NULL,         -- برچسب کوتاه نمایش (بردکرامب/منو)
  public_path VARCHAR(500) NULL,          -- مسیر عمومی؛ فقط وقتی شاهد دارد
  path_status VARCHAR(30) NOT NULL DEFAULT 'unverified',   -- unverified | inferred_from_product_uri | live_verified
  industry VARCHAR(10) NOT NULL DEFAULT 'wood',
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cat_path (path_hash),
  KEY ix_cat_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}products (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  legacy_id INT UNSIGNED NULL,            -- شناسه ووکامرس
  locale VARCHAR(8) NOT NULL DEFAULT 'fa',
  translation_of INT UNSIGNED NULL,       -- آماده‌سازی ترجمه آینده
  title VARCHAR(300) NOT NULL,
  model VARCHAR(160) NOT NULL DEFAULT '',
  kind VARCHAR(12) NOT NULL DEFAULT 'machine',   -- machine|tool|part|adhesive|used
  industry VARCHAR(10) NOT NULL DEFAULT 'wood',
  brand_id INT UNSIGNED NULL,             -- اختیاری
  status VARCHAR(12) NOT NULL DEFAULT 'draft',   -- draft | published
  source_status VARCHAR(10) NULL,         -- مقدار خام ستون «منتشر شده» (1 / -1)
  source_hash CHAR(40) NULL,              -- اثر انگشت ردیف منبع (تشخیص بدون‌تغییر)
  catalog_visibility VARCHAR(10) NOT NULL DEFAULT 'visible',  -- visible | hidden
  summary TEXT NULL,
  body_html MEDIUMTEXT NULL,
  video_url VARCHAR(500) NULL,
  sku VARCHAR(100) NULL,
  seo_title VARCHAR(255) NULL,
  seo_description VARCHAR(500) NULL,
  home_showcase TINYINT(1) NOT NULL DEFAULT 0,
  home_order INT NOT NULL DEFAULT 0,
  home_family VARCHAR(20) NULL,
  admin_locked TINYINT(1) NOT NULL DEFAULT 0,   -- ویرایش دستی؛ import مجدد رونویسی نمی‌کند
  source_date DATETIME NULL,
  published_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_product_legacy (legacy_id),
  KEY ix_product_list (status, catalog_visibility, deleted_at),
  KEY ix_product_brand (brand_id),
  KEY ix_product_home (home_showcase, home_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}product_category (
  product_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (product_id, category_id),
  KEY ix_pc_cat (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}product_attributes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  position INT NOT NULL DEFAULT 0,
  name VARCHAR(255) NOT NULL,
  short_label VARCHAR(120) NULL,          -- برچسب کوتاه برای شاخص‌های بالای صفحه
  raw_value TEXT NOT NULL,                -- مقدار خام منبع؛ همیشه حفظ می‌شود
  group_name VARCHAR(120) NULL,
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  is_highlight TINYINT(1) NOT NULL DEFAULT 0,
  num_min DECIMAL(24,6) NULL,             -- مقدار عددی به واحد نمایش
  num_max DECIMAL(24,6) NULL,
  unit VARCHAR(20) NULL,
  base_min DECIMAL(28,6) NULL,            -- نرمال‌شده به واحد پایه بُعد (برای فیلتر عددی)
  base_max DECIMAL(28,6) NULL,
  dimension VARCHAR(20) NULL,
  PRIMARY KEY (id),
  KEY ix_pa_product (product_id, position),
  KEY ix_pa_filter (name(100), dimension, base_min, base_max)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}product_media (
  product_id INT UNSIGNED NOT NULL,
  media_id INT UNSIGNED NOT NULL,
  role VARCHAR(10) NOT NULL DEFAULT 'gallery',   -- main | card | gallery | pdf
  position INT NOT NULL DEFAULT 0,
  PRIMARY KEY (product_id, media_id, role),
  KEY ix_pm_product (product_id, role, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}permalinks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  path_hash CHAR(40) NOT NULL,            -- sha1(path_key)
  path_key VARCHAR(900) NOT NULL,         -- رمزگشایی‌شده، NFC، بدون اسلش ابتدا/انتها، حروف کوچک
  path_raw VARCHAR(900) NOT NULL,         -- دقیقاً مقدار منبع (Custom URI)
  target_type VARCHAR(20) NOT NULL,
  target_id INT UNSIGNED NOT NULL,
  is_canonical TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_permalink_hash (path_hash),
  KEY ix_permalink_target (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- دفتر ثبت URL: هیچ محتوایی نمی‌سازد؛ فقط شواهد و تصمیم‌ها را نگه می‌دارد
CREATE TABLE {p}url_registry (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  source_type VARCHAR(30) NOT NULL,       -- wc_product | wp_page | wp_post | homepage_link | design
  legacy_id VARCHAR(40) NOT NULL DEFAULT '',
  entry_hash CHAR(40) NOT NULL,           -- sha1(source_type|legacy_id|path_raw)
  kind VARCHAR(30) NOT NULL DEFAULT '',
  title VARCHAR(300) NOT NULL DEFAULT '',
  path_raw VARCHAR(1000) NOT NULL,        -- مقدار اول (Permalink یا Custom URI)
  path_alt_raw VARCHAR(1000) NULL,        -- مقدار دوم (Custom URI) در صورت وجود
  comparison VARCHAR(20) NOT NULL DEFAULT '',   -- same_path | different_path | n/a
  source_status VARCHAR(20) NULL,
  source_date VARCHAR(30) NULL,
  live_status VARCHAR(20) NOT NULL DEFAULT 'unchecked',
  decision VARCHAR(30) NOT NULL DEFAULT 'keep_existing',
  notes VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_registry_entry (entry_hash),
  KEY ix_registry_type (source_type, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}review_flags (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  entity_type VARCHAR(30) NOT NULL,
  entity_id VARCHAR(40) NOT NULL,
  code VARCHAR(50) NOT NULL,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  resolved TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_flag (entity_type, entity_id, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}pages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  page_key VARCHAR(40) NOT NULL,
  locale VARCHAR(8) NOT NULL DEFAULT 'fa',
  title VARCHAR(255) NOT NULL,
  seo_title VARCHAR(255) NULL,
  seo_description VARCHAR(500) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'published',
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_page_key (page_key, locale)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}page_blocks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  page_id INT UNSIGNED NOT NULL,
  position INT NOT NULL DEFAULT 0,
  block_key VARCHAR(60) NOT NULL,
  type VARCHAR(30) NOT NULL,              -- html_static | product_showcase
  label VARCHAR(120) NOT NULL DEFAULT '',
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  data LONGTEXT NULL,                     -- JSON
  schema_version INT NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_block (page_id, block_key),
  KEY ix_block_pos (page_id, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}leads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id CHAR(26) NOT NULL,            -- شناسه ثابت برای CRM آینده
  idempotency_key CHAR(64) NOT NULL,
  form_type VARCHAR(20) NOT NULL DEFAULT 'product',
  product_id INT UNSIGNED NULL,
  product_title VARCHAR(300) NOT NULL DEFAULT '',    -- snapshot سمت سرور
  product_model VARCHAR(160) NOT NULL DEFAULT '',
  brand_name VARCHAR(120) NOT NULL DEFAULT '',
  name VARCHAR(160) NOT NULL,
  mobile CHAR(11) NOT NULL,
  source_url VARCHAR(700) NOT NULL DEFAULT '',
  ip_hash CHAR(40) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'new',  -- new | contacted | closed | spam
  notes TEXT NULL,
  crm_state VARCHAR(12) NOT NULL DEFAULT 'not_sent',
  crm_external_id VARCHAR(100) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lead_public (public_id),
  UNIQUE KEY uq_lead_idem (idempotency_key),
  KEY ix_lead_status (status, created_at),
  KEY ix_lead_product (product_id),
  KEY ix_lead_dedupe (mobile, product_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}lead_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id INT UNSIGNED NOT NULL,
  type VARCHAR(30) NOT NULL,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_le_lead (lead_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}import_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  source VARCHAR(30) NOT NULL,            -- wc_products | registry
  file_name VARCHAR(255) NOT NULL DEFAULT '',
  file_sha1 CHAR(40) NULL,
  mode VARCHAR(8) NOT NULL DEFAULT 'dry', -- dry | real
  only_ids VARCHAR(500) NULL,
  state VARCHAR(12) NOT NULL DEFAULT 'pending',   -- pending | running | done | failed
  cursor_pos INT UNSIGNED NOT NULL DEFAULT 0,
  total_rows INT UNSIGNED NOT NULL DEFAULT 0,
  summary TEXT NULL,
  user_id INT UNSIGNED NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}import_rows (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_id INT UNSIGNED NOT NULL,
  legacy_id VARCHAR(40) NOT NULL DEFAULT '',
  action VARCHAR(20) NOT NULL,            -- created | updated | skipped_locked | unchanged | error | filtered
  entity_id INT UNSIGNED NULL,
  message VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  KEY ix_ir_run (run_id, action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}audit_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40) NOT NULL DEFAULT '',
  entity_id VARCHAR(40) NOT NULL DEFAULT '',
  ip_hash CHAR(40) NOT NULL DEFAULT '',
  detail VARCHAR(500) NOT NULL DEFAULT '',   -- هرگز موبایل یا رمز ثبت نمی‌شود
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_audit (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

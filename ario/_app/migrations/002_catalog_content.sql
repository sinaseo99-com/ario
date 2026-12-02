-- آریو · مهاجرت ۰۰۲ · کاتالوگ سمت سرور، محتوای غنی محصول، مقاله، جست‌وجو، دیدگاه/پرسش

ALTER TABLE {p}product_attributes ADD COLUMN value_norm VARCHAR(255) NULL AFTER raw_value;
ALTER TABLE {p}product_attributes ADD KEY ix_pa_facet (name(80), value_norm(80));
ALTER TABLE {p}leads ADD COLUMN config_note TEXT NULL AFTER brand_name;
ALTER TABLE {p}pages ADD COLUMN template VARCHAR(30) NOT NULL DEFAULT 'page' AFTER page_key;
ALTER TABLE {p}pages ADD COLUMN source_legacy_id VARCHAR(40) NULL AFTER template;

CREATE TABLE {p}product_faqs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NULL,                 -- null = پرسش راهنمای عمومی آریو برای همه محصول‌ها
  kind VARCHAR(10) NOT NULL DEFAULT 'guide',    -- guide (راهنمای آریو) | customer
  question VARCHAR(500) NOT NULL,
  answer TEXT NOT NULL,
  position INT NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'published',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_faq_product (product_id, status, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}product_documents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,                    -- video | pdf | link
  title VARCHAR(300) NOT NULL DEFAULT '',
  url VARCHAR(1000) NOT NULL,                   -- فقط https
  thumb_url VARCHAR(1000) NULL,
  source_name VARCHAR(120) NOT NULL DEFAULT '', -- مثل «Felder» یا «آریو»
  source_url VARCHAR(1000) NULL,
  lang VARCHAR(8) NOT NULL DEFAULT 'fa',
  position INT NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'published',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_doc_product (product_id, kind, status, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}product_relations (
  product_id INT UNSIGNED NOT NULL,
  related_id INT UNSIGNED NOT NULL,
  type VARCHAR(12) NOT NULL DEFAULT 'similar',  -- similar | related | accessory
  position INT NOT NULL DEFAULT 0,
  source VARCHAR(12) NOT NULL DEFAULT 'manual', -- manual | documented (accessory فقط با تطبیق فنی تأییدشده)
  PRIMARY KEY (product_id, related_id, type),
  KEY ix_rel_type (product_id, type, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}product_blocks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  position INT NOT NULL DEFAULT 0,
  type VARCHAR(30) NOT NULL,                    -- keytiles | factbar | longcopy | options | spec_groups | config_table | fit_guide | catalog_notes | views
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  data LONGTEXT NOT NULL,                       -- JSON با شمای هر نوع
  schema_version INT NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pblock (product_id, type),
  KEY ix_pblock (product_id, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}feedback (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,                    -- review | question
  name VARCHAR(120) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  rating TINYINT UNSIGNED NULL,                 -- فقط اگر کاربر داده و منتشر شده باشد
  status VARCHAR(12) NOT NULL DEFAULT 'pending',-- pending | published | rejected
  answer TEXT NULL,
  ip_hash CHAR(40) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  answered_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_fb_product (product_id, kind, status, created_at),
  KEY ix_fb_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}articles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  legacy_id INT UNSIGNED NOT NULL,
  locale VARCHAR(8) NOT NULL DEFAULT 'fa',
  translation_of INT UNSIGNED NULL,
  title VARCHAR(400) NOT NULL,
  excerpt TEXT NULL,
  body_html MEDIUMTEXT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  source_status VARCHAR(12) NULL,
  source_date VARCHAR(30) NULL,                 -- مقدار خام منبع (۱۹۷۰ هم حفظ می‌شود)
  date_flag VARCHAR(20) NULL,                   -- date_1970 → نمایش تاریخ عمومی خاموش، برای بازبینی
  category_names VARCHAR(500) NULL,
  tag_names VARCHAR(500) NULL,
  author_name VARCHAR(120) NULL,                -- فقط نام نمایشی؛ ایمیل نویسنده هرگز وارد نمی‌شود
  image_url VARCHAR(1000) NULL,
  image_alt TEXT NULL,
  video_urls TEXT NULL,                         -- embedهای مجاز آپارات استخراج‌شده از متن (iframe از HTML پاک می‌شود)
  is_video TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_article_legacy (legacy_id),
  KEY ix_article_list (status, source_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}search_docs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_type VARCHAR(12) NOT NULL,                -- product | brand | category | article | page
  entity_id INT UNSIGNED NOT NULL,
  title VARCHAR(400) NOT NULL,
  title_norm VARCHAR(500) NOT NULL,
  body_norm MEDIUMTEXT NOT NULL,
  url VARCHAR(1000) NOT NULL,
  snippet VARCHAR(400) NOT NULL DEFAULT '',
  image_url VARCHAR(1000) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sdoc (doc_type, entity_id),
  KEY ix_sdoc_type (doc_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

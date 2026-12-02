-- آریو · مهاجرت ۰۰۳ · صفحه‌های ورود صنعت/برند/دسته، نسخه‌های صفحه، ریدایرکت، بکاپ

ALTER TABLE {p}pages ADD COLUMN industry VARCHAR(10) NULL AFTER template;
ALTER TABLE {p}pages ADD COLUMN owner_type VARCHAR(12) NULL AFTER industry;
ALTER TABLE {p}pages ADD COLUMN owner_id INT UNSIGNED NULL AFTER owner_type;
ALTER TABLE {p}pages ADD COLUMN publish_at DATETIME NULL AFTER status;
ALTER TABLE {p}pages ADD COLUMN og_image VARCHAR(500) NULL AFTER seo_description;
ALTER TABLE {p}pages ADD COLUMN robots VARCHAR(20) NULL AFTER og_image;
ALTER TABLE {p}pages ADD KEY ix_page_owner (owner_type, owner_id);
ALTER TABLE {p}leads ADD COLUMN industry VARCHAR(10) NOT NULL DEFAULT 'wood' AFTER form_type;
ALTER TABLE {p}leads ADD KEY ix_lead_industry (industry, status);
ALTER TABLE {p}brands ADD COLUMN group_relation VARCHAR(40) NULL AFTER note;

CREATE TABLE {p}page_revisions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  page_id INT UNSIGNED NOT NULL,
  version INT UNSIGNED NOT NULL,
  snapshot LONGTEXT NOT NULL,                 -- JSON: متا + همه بلوک‌ها
  note VARCHAR(200) NOT NULL DEFAULT '',
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rev (page_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}redirects (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  from_hash CHAR(40) NOT NULL,
  from_path VARCHAR(700) NOT NULL,
  to_path VARCHAR(700) NOT NULL,
  code SMALLINT NOT NULL DEFAULT 301,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(200) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_redirect_from (from_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}backups (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  file VARCHAR(200) NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'manual',   -- weekly | manual | pre_update
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NULL,
  state VARCHAR(12) NOT NULL DEFAULT 'running', -- running | ok | failed
  detail VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_backup_state (state, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}enrichment_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  source_status VARCHAR(20) NOT NULL DEFAULT 'find_source',   -- find_source | verify_candidate | matched_partial | matched | rejected
  source_url VARCHAR(1000) NULL,
  source_brand VARCHAR(120) NULL,
  source_model VARCHAR(160) NULL,
  source_lang VARCHAR(8) NOT NULL DEFAULT 'en',
  fetched_at DATETIME NULL,
  original_text MEDIUMTEXT NULL,
  fa_text MEDIUMTEXT NULL,
  review_status VARCHAR(12) NOT NULL DEFAULT 'queue',         -- queue | in_review | approved | rejected
  approved_at DATETIME NULL,
  notes VARCHAR(500) NOT NULL DEFAULT '',
  hand_edited TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_enrich_product (product_id),
  KEY ix_enrich_status (review_status, source_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

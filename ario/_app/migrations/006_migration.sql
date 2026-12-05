-- دور ۵: مهاجرت داده از وردپرس (بسته خصوصی، مرحله‌ای و ادامه‌پذیر)
ALTER TABLE {p}products ADD COLUMN tag_names VARCHAR(500) NULL;
ALTER TABLE {p}products ADD COLUMN seo_canonical VARCHAR(1000) NULL;
ALTER TABLE {p}articles ADD COLUMN seo_canonical VARCHAR(1000) NULL;
ALTER TABLE {p}articles ADD COLUMN seo_title VARCHAR(255) NULL;
ALTER TABLE {p}articles ADD COLUMN seo_description VARCHAR(500) NULL;
ALTER TABLE {p}pages ADD COLUMN seo_canonical VARCHAR(1000) NULL;

CREATE TABLE {p}product_variations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  legacy_id INT UNSIGNED NOT NULL,
  sku VARCHAR(100) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  attrs TEXT NULL,
  image_url VARCHAR(1000) NULL,
  position INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_variation_legacy (legacy_id),
  KEY ix_variation_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}comments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  legacy_id INT UNSIGNED NOT NULL,
  target_type VARCHAR(12) NOT NULL,
  target_id INT UNSIGNED NOT NULL,
  parent_legacy_id INT UNSIGNED NOT NULL DEFAULT 0,
  author_name VARCHAR(160) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  rating TINYINT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'hold',
  source_date VARCHAR(30) NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_comment_legacy (legacy_id),
  KEY ix_comment_target (target_type, target_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}legacy_content (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  entity_type VARCHAR(12) NOT NULL,
  legacy_id INT UNSIGNED NOT NULL,
  title VARCHAR(400) NOT NULL DEFAULT '',
  status VARCHAR(20) NOT NULL DEFAULT '',
  path_raw VARCHAR(900) NULL,
  reason VARCHAR(200) NOT NULL DEFAULT '',
  html MEDIUMTEXT NULL,
  target_page_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_legacy_content (entity_type, legacy_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}migration_steps (
  step VARCHAR(24) NOT NULL,
  state VARCHAR(10) NOT NULL DEFAULT 'pending',
  cursor_pos BIGINT UNSIGNED NOT NULL DEFAULT 0,
  total INT UNSIGNED NOT NULL DEFAULT 0,
  done_count INT UNSIGNED NOT NULL DEFAULT 0,
  message VARCHAR(500) NOT NULL DEFAULT '',
  started_at DATETIME NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (step)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}migration_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  step VARCHAR(24) NOT NULL,
  legacy_id VARCHAR(60) NOT NULL,
  action VARCHAR(12) NOT NULL,
  entity_type VARCHAR(16) NOT NULL DEFAULT '',
  entity_id INT UNSIGNED NULL,
  message VARCHAR(500) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mig_item (step, legacy_id),
  KEY ix_mig_action (step, action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {p}migration_files (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  rel_path VARCHAR(700) NOT NULL,
  rel_hash CHAR(40) NOT NULL,
  state VARCHAR(14) NOT NULL,
  bytes BIGINT UNSIGNED NULL,
  message VARCHAR(300) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mig_file (rel_hash),
  KEY ix_mig_file_state (state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- دور ۴: نوع و جزئیات فرم‌ها (خدمات/مشاوره/عاملیت) و کتابخانه کاتالوگ قابل مدیریت از پنل
ALTER TABLE {p}leads ADD COLUMN subtype VARCHAR(120) NOT NULL DEFAULT '' AFTER form_type;
ALTER TABLE {p}leads ADD COLUMN extra TEXT NULL;
ALTER TABLE {p}leads ADD KEY ix_lead_type (form_type, created_at);

CREATE TABLE {p}catalog_docs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(200) NOT NULL,
  brand VARCHAR(80) NOT NULL DEFAULT '',
  family VARCHAR(80) NOT NULL DEFAULT '',
  tone VARCHAR(12) NOT NULL DEFAULT 'machine',          -- tool | machine | glue (رنگ جلد در طرح)
  cover_label VARCHAR(120) NOT NULL DEFAULT '',
  cover_image VARCHAR(500) NOT NULL DEFAULT '',
  file_url VARCHAR(1000) NOT NULL DEFAULT '',            -- مسیر فایل بارگذاری‌شده یا نشانی خارجی
  file_kind VARCHAR(10) NOT NULL DEFAULT 'external',     -- upload | external
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  position INT NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'published',       -- published | draft
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_doc_list (status, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO {p}catalog_docs (title, brand, family, tone, cover_label, cover_image, file_url, file_kind, position, status, updated_at) VALUES
('ابزارهای لایکو', 'لایکو', 'ابزار', 'tool', 'کاتالوگ لایکو', '/assets/media/8fd1e423c8de.webp', 'https://ario.co/wp-content/uploads/2025/08/لایکو.pdf', 'external', 1, 'published', UTC_TIMESTAMP()),
('ماشین‌آلات صنایع چوب', 'آریو', 'ماشین‌آلات', 'machine', 'کاتالوگ آریو', '/assets/media/92521b7ea799.webp', 'https://ario.co/wp-content/uploads/2024/08/catalogue.pdf', 'external', 2, 'published', UTC_TIMESTAMP()),
('چسب‌های کلایبریت', 'کلایبریت', 'چسب', 'glue', 'کاتالوگ کلایبریت', '/assets/media/bc611165e3e2.webp', 'https://ario.co/wp-content/uploads/2025/08/کلایبریت.pdf', 'external', 3, 'published', UTC_TIMESTAMP());

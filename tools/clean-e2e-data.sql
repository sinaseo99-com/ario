-- حذف داده‌های آزمونِ پذیرش (فقط روی پایگاه آزمون اجرا شود)
DELETE c FROM ario_comments c JOIN ario_articles a ON c.target_type='article' AND c.target_id=a.id WHERE a.legacy_id IS NULL;
DELETE p FROM ario_permalinks p JOIN ario_articles a ON p.target_type='article' AND p.target_id=a.id WHERE a.legacy_id IS NULL;
DELETE FROM ario_articles WHERE legacy_id IS NULL;
DELETE FROM ario_form_fields;
DELETE FROM ario_rate_limits;
DELETE FROM ario_menu_items WHERE section LIKE 'آزمون %';
UPDATE ario_settings SET v = v + 1 WHERE k = 'cache_version';

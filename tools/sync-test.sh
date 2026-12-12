#!/usr/bin/env bash
# ابزار توسعه: کپی ario/ روی نصب آزمون محلی (config و storage دست‌نخورده می‌ماند)
mkdir -p /var/www/ario-test/sina/uploads; chown www-data:www-data /var/www/ario-test/sina/uploads 2>/dev/null
rsync -a --chmod=D755,F644 --exclude '_storage/' --exclude 'uploads/*' --exclude 'wp-content/uploads/*' "$(dirname "$0")/../ario/" /var/www/ario-test/sina/

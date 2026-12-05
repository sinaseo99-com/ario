#!/usr/bin/env bash
# ابزار توسعه: کپی ario/ روی نصب آزمون محلی (config و storage دست‌نخورده می‌ماند)
rsync -a --chmod=D755,F644 --exclude '_storage/' --exclude 'uploads/*' --exclude 'wp-content/uploads/*' "$(dirname "$0")/../ario/" /var/www/ario-test/sina/

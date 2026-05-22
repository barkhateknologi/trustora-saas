#!/bin/bash
# ============================================================
# Trustora SaaS — Cron Jobs
# Install: crontab -e  then add the lines below
# ============================================================
#
# 0 9 * * *   /var/www/trustora/cron/expire-warnings.sh >> /var/log/trustora-cron.log 2>&1
# 0 * * * *   /var/www/trustora/cron/expire-licenses.sh >> /var/log/trustora-cron.log 2>&1
# 0 0 * * *   /var/www/trustora/cron/cleanup.sh         >> /var/log/trustora-cron.log 2>&1
# */5 * * * * /var/www/trustora/cron/process-pending.sh >> /var/log/trustora-cron.log 2>&1
# ============================================================

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Trustora cron started"

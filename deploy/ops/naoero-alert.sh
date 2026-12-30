#!/bin/bash
# Records an ops alert: always in /var/log/naoero-alerts.log, and through the
# backend (server log shown in the admin panel, plus email to OPS_ALERT_EMAILS
# when mail is set up). The queue container runs it, so it works even when
# the web container is down.
LEVEL=${1:-error}; shift; MSG="$*"
echo "$(date -Is) [$LEVEL] $MSG" >> /var/log/naoero-alerts.log
timeout 60 docker exec naoero-laravel-queue php artisan naoero:ops-alert "$LEVEL" "$MSG" >/dev/null 2>&1 || true

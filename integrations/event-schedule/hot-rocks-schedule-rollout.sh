#!/bin/bash
# Existing Hostinger cron entry. Only reconcile sandbox holds and log preview messages.
set -euo pipefail
cd "$(dirname "$0")"
test "$(basename "$PWD")" = schedule.thehotrockssauna.co.uk
umask 077
exec 8>hot-rocks-schedule-booking/worker.lock
flock -n 8 || exit 0
exec /opt/alt/php83/usr/bin/php hot-rocks-schedule-booking/final-reconcile.php

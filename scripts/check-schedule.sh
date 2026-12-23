set -euo pipefail
cd integrations/event-schedule
# Blade templates require compilation by Laravel. Only lint standalone PHP here.
for file in *.php; do
  php8.3 -l "$file"
done
php8.3 check-bookings.php
php8.3 check-email.php

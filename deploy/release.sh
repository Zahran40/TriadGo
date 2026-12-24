#!/bin/sh
# Runs once per deployment, before the new version goes live
set -e
# A sleeping database needs a moment to wake up
for attempt in 1 2 3 4 5 6; do
    php artisan migrate --force && break
    [ "$attempt" = 6 ] && exit 1
    sleep 5
done
php artisan app:first-setup

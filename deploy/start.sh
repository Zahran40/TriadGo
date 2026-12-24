#!/bin/sh
# Starts the web server. Also runs every time a sleeping server wakes up, so it must stay short.
set -e
php artisan config:cache
exec frankenphp run --config deploy/Caddyfile

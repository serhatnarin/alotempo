#!/bin/sh
# Builds Laravel's configuration, route and event caches from the task's
# environment, then starts the given command (FrankenPHP by default). The
# caches live on the task's writable scratch volume; the image itself is
# read-only at runtime.
set -eu
php /app/artisan optimize --no-interaction
exec "$@"

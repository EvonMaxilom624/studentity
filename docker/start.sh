#!/bin/sh
set -eu
if [ "${STUDENTITY_DEVELOPMENT:-false}" = "true" ]; then
    php artisan development:initialize --no-interaction
    if [ -n "${DEVELOPMENT_BOOTSTRAP_EMAIL:-}" ] || [ -n "${DEVELOPMENT_BOOTSTRAP_PASSWORD_HASH:-}" ]; then
        php artisan development:account --bootstrap --no-interaction
    fi
fi
exec apache2-foreground

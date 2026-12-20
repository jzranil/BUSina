#!/bin/sh
# Railway pre-deploy command (Settings > Deploy > Pre-deploy Command):
#   sh ./railway/init-app.sh
# Runs before each new version goes live. If it fails, Railway keeps the old version running.
set -e

# Create or update the tables. Existing data is kept.
php artisan migrate --force

# First deploy only: load demo accounts and trips when SEED_DEMO_DATA=true and the database is empty.
if [ "$SEED_DEMO_DATA" = "true" ]; then
    php artisan busina:seed-demo
fi

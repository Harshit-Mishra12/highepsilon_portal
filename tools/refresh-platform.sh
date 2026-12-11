#!/usr/bin/env sh
# Refresh the mirrored shared package in both Laravel apps (run sequentially, never concurrently).
set -e
root="$(cd "$(dirname "$0")/../portal" && pwd)"
for app in website admin; do (cd "$root/$app" && composer reinstall highepsilon/platform --no-interaction --quiet); done
echo "platform package refreshed in website and admin"

#!/usr/bin/env bash
# Build an installable zip (dist/mme-seo-connector-<version>.zip) from the committed HEAD.
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n 's/^ \* Version: *//p' mme-seo-connector.php | tr -d '[:space:]')
mkdir -p dist
git archive --format=zip --prefix=mme-seo-connector/ -o "dist/mme-seo-connector-${version}.zip" HEAD
echo "dist/mme-seo-connector-${version}.zip"

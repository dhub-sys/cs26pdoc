#!/usr/bin/env bash
# Creates build/woo-offers-<version>.zip, ready for Plugins → Add New → Upload.
set -euo pipefail
cd "$(dirname "$0")/.."
V=$(sed -n 's/^ \* Version: //p' woo-offers/woo-offers.php)
mkdir -p build; rm -f "build/woo-offers-$V.zip"
zip -qr "build/woo-offers-$V.zip" woo-offers -x '*.DS_Store'
ls -lh "build/woo-offers-$V.zip"

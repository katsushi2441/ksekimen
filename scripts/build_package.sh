#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定と見本は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-sekimen.zip; tmp=$(mktemp -d); d="$tmp/kurage-sekimen"
mkdir -p "$d/docs" outputs
cp public/ksekimen.php public/ksekimen_seido.php public/ksekimen_rrs.php public/ksekimen_print.php public/ksekimen_mcp.php public/ksekimen_config.php.example public/ksekimen-mascot.png public/.htaccess README.md LICENSE "$d/"
cp data/NOTICE.md "$d/NOTICE.md"
cp docs/01_setup.md docs/02_mcp.md "$d/docs/"
for f in ksekimen.php ksekimen_seido.php ksekimen_rrs.php ksekimen_print.php ksekimen_mcp.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/ksekimen_config.php" ] && [ ! -e "$d/ksekimen_data" ] && [ ! -e "$d/demo_seed" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if grep -rqE 'sk-[A-Za-z0-9]{20}|KS_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-sekimen) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3

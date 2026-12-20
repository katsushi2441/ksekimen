#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる（18300番台→18400番台の空きの最若番号）。常駐させない。試験が終わったら止める。
# outputs/local/ に public の写し（シンボリックリンク）と試験用の設定を置いて php -S で開く。データは outputs/local/ksekimen_data（demo のときは outputs/local_demo/）
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; d=outputs/local${2:+_$2}; mkdir -p "$d"
for f in ksekimen.php ksekimen_seido.php ksekimen_rrs.php ksekimen_print.php ksekimen-mascot.png; do ln -sf "$PWD/public/$f" "$d/$f"; done
ln -sfn "$PWD/demo/demo_seed" "$d/demo_seed"
ln -sf "$PWD/demo/index.php" "$d/index.php"
[ -f outputs/ksekimen-ogp.png ] && ln -sf "$PWD/outputs/ksekimen-ogp.png" "$d/ksekimen-ogp.png"
if [ "${2:-}" = demo ]; then
  printf "<?php\ndefine('KS_DEMO', true);\ndefine('KS_ORG_NAME', 'くらげ解体工業株式会社（デモ・架空）');\n" > "$d/ksekimen_config.php"
else
  printf "<?php\ndefine('KS_API_TOKEN', 'testtoken123');\ndefine('KS_PASS', 'localtest');\ndefine('KS_ORG_NAME', '試験解体株式会社');\n" > "$d/ksekimen_config.php"
fi
exec php -d upload_max_filesize=10M -d post_max_size=20M -S 127.0.0.1:$port -t "$d"

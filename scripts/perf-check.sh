#!/bin/sh
# 200k-row scale/memory check. Run inside the api container (PHP 8.4, 128M).
set -e
ROWS=${1:-200000}
php scripts/generate-big-csv.php "$ROWS" var/big.csv
php -d memory_limit=128M scripts/perf-check.php var/big.csv

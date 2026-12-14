#!/usr/bin/env bash
# Reinstalla il database, avvia il server PHP integrato ed esegue i test.
set -e
cd "$(dirname "$0")/.."
php database/install.php
php -S 127.0.0.1:8099 -t public > /tmp/cup-server.log 2>&1 &
PID=$!
trap 'kill $PID 2>/dev/null' EXIT
sleep 1
CUP_BASE_URL=http://127.0.0.1:8099 php tests/run_tests.php

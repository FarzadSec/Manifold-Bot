#!/usr/bin/env bash
# Manifold Bot: runs every integration test (tests/integration/test_*.php) in turn.
# Needs MariaDB/MySQL reachable on 127.0.0.1 with MB_DB_USER/MB_DB_PASS (default mbot/mbotpass).
set -u
cd "$(dirname "$0")"
status=0
for t in test_*.php; do
  if [ $# -gt 0 ] && [[ " $* " != *" ${t%.php} "* ]] && [[ " $* " != *" $t "* ]]; then
    continue
  fi
  printf '%-34s ' "$t"
  out=$(php -d display_errors=stderr "$t" 2>&1)
  code=$?
  if [ -n "$out" ]; then echo "$out" | tail -1; else echo "crashed (exit $code)"; fi
  if [ $code -ne 0 ]; then
    echo "$out" | head -40
    status=1
  fi
done
exit $status

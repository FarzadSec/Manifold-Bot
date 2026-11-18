#!/usr/bin/env bash
# Manifold Bot: lints every PHP file and fails on syntax errors and on compile-time
# deprecations (for example PHP 8.4's implicitly nullable parameters).
# Another PHP can be used: PHP_LINT="npx php-wasm-cli" PHP=8.4 tests/lint.sh
set -u
cd "$(dirname "$0")/.."
lint=${PHP_LINT:-php}
out=$(find . -name '*.php' -not -path './vendor/*' -not -path './.git/*' -print0 | xargs -0 -n 60 $lint -l 2>&1)
bad=$(echo "$out" | grep -v '^No syntax errors detected' | grep -v '^\s*$')
if [ -n "$bad" ]; then
  echo "$bad"
  exit 1
fi
echo "lint ok ($(echo "$out" | grep -c '^No syntax errors detected') files)"

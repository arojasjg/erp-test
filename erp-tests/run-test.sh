#!/usr/bin/env bash
# Run erp-tests with ERP vendor PHPUnit (no coverage).
# Usage: ./run-test.sh [extra phpunit args...]
# Requires: php on PATH or ERP_PHP pointing to PHP 8.3 executable.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PHPUNIT="$SCRIPT_DIR/../erp/vendor/bin/phpunit"
CONFIG="$SCRIPT_DIR/phpunit.xml"

if [ ! -f "$PHPUNIT" ]; then
    echo "ERROR: Missing $PHPUNIT. Run composer install in erp/." >&2
    exit 1
fi

PHP_EXE="${ERP_PHP:-php}"

exec "$PHP_EXE" "$PHPUNIT" -c "$CONFIG" --no-coverage "$@"

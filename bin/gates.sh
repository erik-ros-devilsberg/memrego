#!/usr/bin/env bash
#
# Every check code must pass to count as done. Stops at the first one that
# fails and says which.
#
# Usage: composer gates

set -uo pipefail

cd "$(dirname "$0")/.." || exit 1

# The nested `composer test` has its own process timeout.
export COMPOSER_PROCESS_TIMEOUT=0

run() {
    local name="$1"
    shift
    echo "== ${name}"
    if "$@"; then
        echo "PASS ${name}"
    else
        echo "GATES FAILED: ${name}"
        exit 1
    fi
    echo
}

run "Composer audit" composer audit
run "npm audit" npm audit --audit-level=high
run "Pint" vendor/bin/pint --test
run "Larastan" vendor/bin/phpstan analyse --memory-limit=1G --no-progress
run "PHPUnit" composer test
run "Vitest" npm run test:vue
run "Hub CLI" python3 -m unittest discover plugins/hub/tests

echo "ALL GATES PASSED"

#!/usr/bin/env bash
#
# Every check code must pass to count as done. Runs all of them even if one
# fails, then exits non-zero if any did, so one pass shows every problem.
#
# Usage: composer gates

set -uo pipefail

cd "$(dirname "$0")/.." || exit 1

# The nested `composer test` has its own process timeout.
export COMPOSER_PROCESS_TIMEOUT=0

failed=()

run() {
    local name="$1"
    shift
    echo "== ${name}"
    if "$@"; then
        echo "PASS ${name}"
    else
        echo "FAIL ${name}"
        failed+=("${name}")
    fi
    echo
}

run "Pint" vendor/bin/pint --test
run "Larastan" vendor/bin/phpstan analyse --memory-limit=1G --no-progress
run "PHPUnit" composer test
run "Vitest" npm run test:vue
run "Hub CLI" python3 -m unittest discover plugins/hub/tests
run "Composer audit" composer audit
run "npm audit" npm audit --audit-level=high

if [ "${#failed[@]}" -ne 0 ]; then
    echo "GATES FAILED: ${failed[*]}"
    exit 1
fi

echo "ALL GATES PASSED"

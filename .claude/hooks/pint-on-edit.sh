#!/usr/bin/env bash
# PostToolUse hook: format the PHP file Claude just edited, so CI's `pint --test` stays green.
# Reads the hook JSON on stdin; silent and non-blocking when there is nothing to do.
set -euo pipefail
file="$(jq -r '.tool_input.file_path // empty' 2>/dev/null || true)"
[[ -n "$file" && "$file" == *.php && -f "$file" ]] || exit 0
cd "${CLAUDE_PROJECT_DIR:-.}"
[[ -x ./vendor/bin/pint ]] || exit 0
./vendor/bin/pint -q "$file" || true

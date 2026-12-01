#!/bin/bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
cd "$PROJECT_ROOT"

DRY_RUN=""
if [[ "${1:-}" == "--dry-run" || "${1:-}" == "-n" ]]; then
  DRY_RUN="-n"
  echo ">>> RUNNING IN DRY-RUN MODE (Fixtures & files only) <<<"
  echo
fi

rsync -rlvzt $DRY_RUN --delete --no-p --stats -h \
  --chmod=D2775,F664 \
  --filter="P /fixture-prev/***" \
  --filter="P /fixtures-prev/***" \
  --filter="P /fixtures-last/***" \
  --filter="P *.php" \
  --include="/fixtures/***" \
  --include="/files/***" \
  --exclude="*" \
  ./tests/Api/ www-data@kam-motion.com:/var/www/html/greenjeans/tests/Api/

echo
echo "Tests upload time: $SECONDS seconds."
echo
date
#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
exec php "$ROOT_DIR/build/build_package.php" "$@"

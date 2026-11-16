#!/bin/sh
# Run from any directory.
set -eu

TEST_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
FIELD_DIR="$TEST_DIR/../com_easyverein_oidc/administrator/src/Field"

extract_script() {
    awk '
        /^<script>$/ { if (inside || ++blocks != 1) exit 1; inside = 1; next }
        /^<\/script>$/ { if (!inside) exit 1; inside = 0; closed++; next }
        inside { print }
        END { if (blocks != 1 || closed != 1 || inside) exit 1 }
    ' "$1"
}

CLAIM_SCRIPT=$(extract_script "$FIELD_DIR/GroupclaimpathsField.php")
MAP_SCRIPT=$(extract_script "$FIELD_DIR/GroupmappingbuilderField.php")
node "$TEST_DIR/group_fields_test.js" "$CLAIM_SCRIPT" "$MAP_SCRIPT"
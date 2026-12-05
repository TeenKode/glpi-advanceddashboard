#!/usr/bin/env bash
# Run explicitly as DBA/root, not as the web user. No core schema DDL.
set -euo pipefail
umask 077
DB="${1:-}"
if [[ -z "$DB" ]]; then read -rp "GLPI database [glpi]: " DB; DB="${DB:-glpi}"; fi
[[ "$DB" =~ ^[a-zA-Z0-9_]{1,64}$ ]] || { echo "Invalid database name" >&2; exit 1; }
DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
SQL="$DIR/provision-reporting.sql"
test -r "$SQL"
command -v mariadb >/dev/null
command -v openssl >/dev/null
# Never touch or replace an existing user.
test "$(mariadb -Nse "SELECT COUNT(*) FROM mysql.user WHERE User='advdash_direct'")" = 0 ||
  { echo "advdash_direct already exists; no changes made." >&2; exit 1; }
test "$(mariadb -Nse "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB' AND TABLE_TYPE='BASE TABLE' AND TABLE_NAME IN ('glpi_computers','glpi_items_disks','glpi_printers','glpi_printerlogs','glpi_tickets')")" = 5 ||
  { echo "Expected GLPI tables not found; no changes made." >&2; exit 1; }
SOCKET="$(mariadb -Nse 'SELECT @@socket')"
PASS="$(openssl rand -hex 24)"
# Create user and grant access. If a grant fails, report the partially created
# user; never drop or overwrite an account automatically.
if ! sed -e "s/ON glpi\./ON $DB./g" -e "s/REPLACE_READER_PASSWORD/$PASS/g" "$SQL" | mariadb >/dev/null; then
  echo "Provisioning failed. Inspect grants for advdash_direct before retrying." >&2
  exit 1
fi
printf '\n=== Advanced Dashboards 1.1.1 ===\nSocket: %s\nDatabase: %s\nUsername: advdash_direct\nPassword: %s\nTables: glpi_computers, glpi_items_disks, glpi_printers, glpi_printerlogs, glpi_tickets\n' "$SOCKET" "$DB" "$PASS"
printf '\nEnter these values in Dashboard setup. Keep the password private.\n'

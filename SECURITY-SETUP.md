# Direct mode (recommended for 1.1.1)

Run `docs/provision-reporting.sql` as DBA after replacing `glpi` with the actual schema and `REPLACE_READER_PASSWORD` with a random password. Configure user `advdash_direct`, that schema, the local socket, and the five tables: glpi_computers, glpi_items_disks, glpi_printers, glpi_printerlogs, glpi_tickets. The plugin checks exact per-column grants; full table SELECT, excess columns, other tables, write grants and mixed direct/view configurations are refused. No DDL is run on GLPI's core tables. Existing GLPI plugin tables are still required. Legacy view instructions below use `docs/provision-views-legacy.sql` instead of the direct script. Recreate built-in dashboards when switching modes; custom queries need manual adjustment. No previous account or view is automatically removed.

# Reporting database configuration

The fork intentionally fails closed. Reports run only for authenticated global
administrators (configuration UPDATE, root entity selected, all entities visible,
and plugin READ; arbitrary query preview and configuration also require UPDATE).
This is a global report tool, not an entity-filtered reporting engine.

On a staging instance, use a DBA account to create a dedicated reporting schema
and SQL SECURITY DEFINER views containing ONLY approved columns and rows. Use
a restricted, non-administrative view definer with only the required base-table
SELECT grants. Example (replace database names and credentials):

~~~sql
CREATE DATABASE advdash_reporting CHARACTER SET utf8mb4;
CREATE USER 'advdash_reader'@'localhost' IDENTIFIED BY 'REPLACE_WITH_RANDOM_PASSWORD';
CREATE USER 'advdash_view_definer'@'localhost' IDENTIFIED BY 'REPLACE_WITH_ANOTHER_RANDOM_PASSWORD' ACCOUNT LOCK;
GRANT SELECT (id,name,entities_id,is_deleted) ON glpi.glpi_computers TO 'advdash_view_definer'@'localhost';
CREATE DEFINER='advdash_view_definer'@'localhost' SQL SECURITY DEFINER VIEW advdash_reporting.glpi_report_computers AS
 SELECT id,name,entities_id FROM glpi.glpi_computers WHERE is_deleted=0;
GRANT SELECT ON advdash_reporting.glpi_report_computers TO 'advdash_reader'@'localhost';
SHOW GRANTS FOR 'advdash_reader'@'localhost';
~~~

Never grant SELECT on the full GLPI database, global privileges, FILE, EXECUTE,
write privileges or roles carrying them. The account must not be GLPI's main
database user. Grant individual reporting views only. SQL filtering is defense
in depth, not the authorization boundary. Metadata is limited to the configured
allowlist; raw SQL is ultimately restricted by database grants. Existing reports
and demo sources referring to base tables need migration to approved views.

Create `advanceddashboard-reporting.json` in GLPI_CONFIG_DIR (outside
the public web root), readable by the PHP service account only (0600 or 0640
with the appropriate owner/group). Never commit this file.

~~~json
{
  "socket": "/run/mysqld/mysqld.sock",
  "database": "advdash_reporting",
  "username": "advdash_reader",
  "password": "REPLACE_WITH_RANDOM_PASSWORD",
  "tables": ["glpi_report_computers"]
}
~~~

Requires PHP 8.3+ and pdo_mysql, MariaDB or MySQL with server-side SELECT
timeouts, and a local Unix socket. A remote database is not yet supported.
The PHP error log contains user ID, SQL SHA-256, result status and duration;
no raw query or result data. Review logs and rotate them. The result cache is
request-local; refresh intervals below 60 seconds are disabled.

Before production, test with a database copy: no-config behavior; view queries;
attempted writes and denied base-table reads; restricted and anonymous users;
read-only profile cannot preview arbitrary SQL; CSRF; native dashboards;
malicious labels and Markdown; performance and upgrade from 1.0.0. No automatic
migration of old queries to reporting views is performed.

The reporting connection validates SHOW GRANTS and refuses accounts with roles, database-wide or global SELECT, additional grants, grant/admin options, or access to base tables. Each configured name must correspond to an actual view and an individual SELECT grant. Chart labels neutralize HTML delimiters and links are limited to same-origin root-relative paths. Full browser-level XSS/CSRF testing remains a release requirement.

The CI suite starts an isolated MariaDB 11.4 container with synthetic data to exercise both valid and excessive grants, metadata restrictions, write denial and result limits. This does not substitute for testing the full GLPI application.

Fresh installations no longer create demo sources. Existing source definitions are left untouched on upgrade and must be adjusted to approved reporting views. See [report templates](docs/REPORT-TEMPLATES.md).

## Web setup (1.1.0)

Open Tools → Advanced Dashboards → Dashboard setup. Enter the local socket, reporting schema, restricted reader and approved views. Test validates the grants without writing; Save validates again and atomically writes the existing protected JSON path with mode 0600. Password is never sent back to the browser. A read-only config directory is supported via the documented offline file; do not make the entire GLPI installation writable. Always use HTTPS outside local test environments. Templates require DBA-provisioned views; import/export transfers definitions only, not credentials or result rows. Treat imported SQL and Markdown as trusted administrator content.

For all five templates, use docs/provision-views-legacy.sql on a fresh reporting schema, with your GLPI schema and real random passwords. Enter the four view names in the setup wizard: glpi_report_computers, glpi_report_disks, glpi_report_printer_counters, glpi_report_tickets. The file is not an upgrade script; do not run blindly against an existing reporting schema.

Direct-mode helper: `bash docs/provision-direct.sh YOUR_GLPI_DATABASE`. Run on the database host with an authorized local MariaDB administrative login; the helper creates only a fresh user and grants. If the account already exists it aborts. The output contains a password, so keep it private.

-- Fresh setup only. Run as a database administrator.
-- Replace glpi with your actual GLPI schema and both password placeholders.
-- Do not execute on an existing reporting setup; review grants and migrate it instead.
CREATE DATABASE advdash_reporting CHARACTER SET utf8mb4;
CREATE USER 'advdash_reader'@'localhost' IDENTIFIED BY 'REPLACE_READER_PASSWORD';
CREATE USER 'advdash_view_definer'@'localhost' IDENTIFIED BY 'REPLACE_DEFINER_PASSWORD' ACCOUNT LOCK;
GRANT SELECT (id,name,entities_id,locations_id,states_id,is_deleted,is_template,last_inventory_update)
ON glpi.glpi_computers TO 'advdash_view_definer'@'localhost';
GRANT SELECT (items_id,itemtype,mountpoint,totalsize,freesize,is_deleted)
ON glpi.glpi_items_disks TO 'advdash_view_definer'@'localhost';
GRANT SELECT (id,name,entities_id,locations_id,is_deleted,is_template)
ON glpi.glpi_printers TO 'advdash_view_definer'@'localhost';
GRANT SELECT (items_id,itemtype,date,total_pages,bw_pages,color_pages,rv_pages,prints,copies,scanned)
ON glpi.glpi_printerlogs TO 'advdash_view_definer'@'localhost';
GRANT SELECT (id,status,date_creation,is_deleted)
ON glpi.glpi_tickets TO 'advdash_view_definer'@'localhost';

CREATE DEFINER='advdash_view_definer'@'localhost' SQL SECURITY DEFINER VIEW advdash_reporting.glpi_report_computers AS
SELECT id,name,entities_id,locations_id,states_id,last_inventory_update FROM glpi.glpi_computers
WHERE is_deleted=0 AND is_template=0;
CREATE DEFINER='advdash_view_definer'@'localhost' SQL SECURITY DEFINER VIEW advdash_reporting.glpi_report_disks AS
SELECT c.id AS computer_id,c.name AS computer_name,c.entities_id,c.locations_id,c.last_inventory_update,
       d.mountpoint,d.totalsize AS total_mib,d.freesize AS free_mib,
       ROUND(100.0*d.freesize/NULLIF(d.totalsize,0),2) AS free_pct
FROM glpi.glpi_computers c JOIN glpi.glpi_items_disks d ON d.items_id=c.id AND d.itemtype='Computer'
WHERE c.is_deleted=0 AND c.is_template=0 AND d.is_deleted=0
AND d.totalsize>0 AND d.freesize BETWEEN 0 AND d.totalsize;
CREATE DEFINER='advdash_view_definer'@'localhost' SQL SECURITY DEFINER VIEW advdash_reporting.glpi_report_printer_counters AS
SELECT p.id AS printer_id,p.name AS printer_name,p.entities_id,p.locations_id,l.date AS observation_date,
       l.total_pages,l.bw_pages,l.color_pages,l.rv_pages,l.prints,l.copies,l.scanned
FROM glpi.glpi_printers p JOIN glpi.glpi_printerlogs l ON l.items_id=p.id AND l.itemtype='Printer'
WHERE p.is_deleted=0 AND p.is_template=0 AND l.date IS NOT NULL;
CREATE DEFINER='advdash_view_definer'@'localhost' SQL SECURITY DEFINER VIEW advdash_reporting.glpi_report_tickets AS
SELECT id,status,date_creation FROM glpi.glpi_tickets WHERE is_deleted=0;

GRANT SELECT ON advdash_reporting.glpi_report_computers TO 'advdash_reader'@'localhost';
GRANT SELECT ON advdash_reporting.glpi_report_disks TO 'advdash_reader'@'localhost';
GRANT SELECT ON advdash_reporting.glpi_report_printer_counters TO 'advdash_reader'@'localhost';
GRANT SELECT ON advdash_reporting.glpi_report_tickets TO 'advdash_reader'@'localhost';
SHOW GRANTS FOR 'advdash_reader'@'localhost';

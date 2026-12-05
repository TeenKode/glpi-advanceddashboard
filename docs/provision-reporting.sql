-- Direct mode: no schema, view, or table DDL. Run as DBA after replacing the schema and password.
-- Fresh dedicated account only. Do not reuse the GLPI application account.
CREATE USER 'advdash_direct'@'localhost' IDENTIFIED BY 'REPLACE_READER_PASSWORD';
GRANT SELECT (id,name,entities_id,locations_id,states_id,is_deleted,is_template,last_inventory_update) ON glpi.glpi_computers TO 'advdash_direct'@'localhost';
GRANT SELECT (items_id,itemtype,mountpoint,totalsize,freesize,is_deleted) ON glpi.glpi_items_disks TO 'advdash_direct'@'localhost';
GRANT SELECT (id,name,entities_id,locations_id,is_deleted,is_template) ON glpi.glpi_printers TO 'advdash_direct'@'localhost';
GRANT SELECT (items_id,itemtype,date,total_pages,bw_pages,color_pages,rv_pages,prints,copies,scanned) ON glpi.glpi_printerlogs TO 'advdash_direct'@'localhost';
GRANT SELECT (id,status,date_creation,is_deleted) ON glpi.glpi_tickets TO 'advdash_direct'@'localhost';
SHOW GRANTS FOR 'advdash_direct'@'localhost';

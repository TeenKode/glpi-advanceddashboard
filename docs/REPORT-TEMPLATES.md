# Готовые SQL-источники для аналитики

Примеры рассчитаны на GLPI 12.0.x и локальную MariaDB. Они не требуют
дополнительных агентов и используют только существующие инвентарные данные.
Сначала настройте безопасное подключение по SECURITY-SETUP.md. Создание
представлений и выдачу прав выполняет администратор БД, а не веб-приложение.
Замените имя основной базы glpi, если оно отличается.

## 1. Диски компьютеров

Создайте представление с ограниченным составом полей. Пользователь
advdash_view_definer должен иметь SELECT только на перечисленные столбцы
исходных таблиц; учётная запись advdash_reader — только на представление.

~~~sql
GRANT SELECT (id,name,entities_id,locations_id,is_deleted,is_template,last_inventory_update)
ON glpi.glpi_computers TO 'advdash_view_definer'@'localhost';

GRANT SELECT (items_id,itemtype,mountpoint,totalsize,freesize,is_deleted)
ON glpi.glpi_items_disks TO 'advdash_view_definer'@'localhost';

CREATE DEFINER='advdash_view_definer'@'localhost'
SQL SECURITY DEFINER VIEW advdash_reporting.glpi_report_disks AS
SELECT c.id AS computer_id, c.name AS computer_name,
       c.entities_id, c.locations_id, c.last_inventory_update,
       d.mountpoint, d.totalsize AS total_mib, d.freesize AS free_mib,
       ROUND(100.0*d.freesize/NULLIF(d.totalsize,0),2) AS free_pct
FROM glpi.glpi_computers c
JOIN glpi.glpi_items_disks d
  ON d.items_id=c.id AND d.itemtype='Computer'
WHERE c.is_deleted=0 AND c.is_template=0 AND d.is_deleted=0
  AND d.totalsize>0 AND d.freesize BETWEEN 0 AND d.totalsize;

GRANT SELECT ON advdash_reporting.glpi_report_disks TO 'advdash_reader'@'localhost';
~~~

Добавьте glpi_report_disks в список tables конфигурации. Затем создайте
источники SQL в интерфейсе плагина.

### Карточка «Диски C: со свободным местом менее 10%» (крупное число)

~~~sql
SELECT COUNT(DISTINCT computer_id) AS computers
FROM glpi_report_disks
WHERE UPPER(REPLACE(REPLACE(TRIM(mountpoint),CHAR(92),''),'/',''))='C:'
AND free_pct < 10
~~~

### Карточка «Диски C: со свободным местом менее 10 ГиБ» (таблица)

~~~sql
SELECT computer_name, ROUND(free_mib/1024,2) AS free_gib,
       free_pct, last_inventory_update
FROM glpi_report_disks
WHERE UPPER(REPLACE(REPLACE(TRIM(mountpoint),CHAR(92),''),'/',''))='C:'
AND free_mib < 10240
ORDER BY free_mib
~~~

### Карточка «Распределение дисков C: по заполненности» (кольцевая)

~~~sql
SELECT CASE
    WHEN free_pct < 5 THEN 'Менее 5%'
    WHEN free_pct < 10 THEN '5–10%'
    WHEN free_pct < 20 THEN '10–20%'
    ELSE '20% и более'
END AS status, COUNT(*) AS volumes
FROM glpi_report_disks
WHERE UPPER(REPLACE(REPLACE(TRIM(mountpoint),CHAR(92),''),'/',''))='C:'
GROUP BY status
~~~

В БД GLPI 12 размер хранится в МиБ. C: — эвристика, а не подтверждённый
признак системного тома; в штатной таблице glpi_items_disks нет поля
systemdrive. Для Windows с системным томом другой буквы потребуется отдельная
достоверная привязка. Последняя инвентаризация показывает свежесть данных.
Историческая динамика заполненности не создаётся этими запросами.

## 2. Счётчики принтеров

~~~sql
GRANT SELECT (id,name,entities_id,locations_id,is_deleted,is_template)
ON glpi.glpi_printers TO 'advdash_view_definer'@'localhost';

GRANT SELECT (items_id,itemtype,date,total_pages,bw_pages,color_pages,rv_pages,
prints,copies,scanned)
ON glpi.glpi_printerlogs TO 'advdash_view_definer'@'localhost';

CREATE DEFINER='advdash_view_definer'@'localhost'
SQL SECURITY DEFINER VIEW advdash_reporting.glpi_report_printer_counters AS
SELECT p.id AS printer_id, p.name AS printer_name, p.entities_id,p.locations_id,
       l.date AS observation_date, l.total_pages,l.bw_pages,l.color_pages,
       l.rv_pages,l.prints,l.copies,l.scanned
FROM glpi.glpi_printers p
JOIN glpi.glpi_printerlogs l
  ON l.items_id=p.id AND l.itemtype='Printer'
WHERE p.is_deleted=0 AND p.is_template=0 AND l.date IS NOT NULL;

GRANT SELECT ON advdash_reporting.glpi_report_printer_counters TO 'advdash_reader'@'localhost';
~~~

Добавьте glpi_report_printer_counters в список tables.

### Карточка «Прирост счётчиков страниц за 30 дней» (столбчатая диаграмма)

~~~sql
WITH readings AS (
  SELECT printer_id,printer_name,observation_date,total_pages,
         LAG(total_pages) OVER (
           PARTITION BY printer_id ORDER BY observation_date
         ) AS previous_pages
  FROM glpi_report_printer_counters
)
SELECT CONCAT(printer_name,' (',printer_id,')') AS printer,
       SUM(total_pages-previous_pages) AS observed_pages
FROM readings
WHERE observation_date >= CURRENT_DATE - INTERVAL 30 DAY
  AND previous_pages IS NOT NULL AND total_pages >= previous_pages
GROUP BY printer_id,printer_name
ORDER BY observed_pages DESC
~~~

Счётчики накопительные. Сбросы и отсутствующая предыдущая точка исключаются;
если интервал между наблюдениями пересекает границу периода, прирост целиком
отнесён к дате следующего наблюдения. Это наблюдаемый прирост, не точное
число распечатанных в календарном периоде листов. Для анализа двухсторонней
печати, копий и сканов следует учитывать возможности и семантику конкретной
модели принтера. Местоположение здесь текущее, а не историческое.

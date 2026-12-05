# Version 1.1.1 — direct reporting

For new setups use `docs/provision-reporting.sql`: creates only a restricted MariaDB login and column-level grants on five existing GLPI tables. No new schema or views, no changes to core table structures. The plugin still needs its own three ordinary GLPI plugin tables. Configure the reader and the five table names in Dashboard setup. Existing view-based setups remain supported; saved custom SQL referencing old views must be adapted if switching modes.

# Version 1.1.0

Open Tools → Advanced Dashboards → Dashboard setup. First provision the restricted database account and views using [SECURITY-SETUP.md](SECURITY-SETUP.md). Test and save the connection, then create a template or import/export JSON. The web service must be able to write the protected GLPI config directory to save settings; otherwise provision the JSON file offline. No privileged database account is ever accepted.

# Security hardening (TeenKode fork)

**Do not install on production until staging tests pass.** [Готовые примеры отчётов](docs/REPORT-TEMPLATES.md). Version 1.0.1 changes database setup: reports are disabled until a separate reporting database account is configured. See [SECURITY-SETUP.md](SECURITY-SETUP.md). Only authenticated administrators with configuration UPDATE rights, the root entity selected, access to every entity, and explicit plugin rights can use global dashboards. Entity-scoped dashboards are not supported yet. Do not grant the reporting account access to the primary GLPI database.

# Advanced Dashboards

Plugin GLPI 12 — tableaux de bord très personnalisables avec des sources de données
**requêtes SQL** ou **éditeur de requête visuel**, et des graphiques (courbes, aires,
multi-séries, barres, secteurs, nombres…) construits avec le moteur de graphiques
du cœur de GLPI.

Advanced Dashboards ne livre **aucune librairie externe** : il réutilise les
composants déjà présents dans GLPI (ECharts pour les graphiques, GridStack pour la
grille), ce qui garantit la cohérence visuelle et des mises à jour de sécurité
suivant celles du cœur.

## Fonctionnalités

- **Sources de données** (`Configuration > Sources de données de tableaux de bord avancés`) :
  - *Requête SQL* : n'importe quelle requête `SELECT` (ou `WITH … SELECT`), exécutée
    en lecture seule avec un garde-fou (une seule instruction, pas de commentaires,
    motifs interdits, délai d'exécution, nombre de lignes limité) ;
  - *Éditeur visuel* : choisissez une table GLPI, des colonnes (avec agrégations
    `COUNT/SUM/AVG/MIN/MAX`, `COUNT DISTINCT`), des filtres (y compris des valeurs
    prédéfinies dynamiques : aujourd'hui, il y a 7 jours…), un regroupement par
    période (jour, semaine, mois, année) et un tri — le SQL généré est affiché,
    avec aperçu des résultats ;
  - aperçu des données avant enregistrement, exécution protégée par un
    `max_statement_time` MariaDB.
- **Tableaux de bord** (`Outils > Tableaux de bord avancés`) :
  - grille **redimensionnable et réorganisable** (GridStack du cœur, sauvegarde
    automatique des positions) de 12 colonnes et de lignes de 80 px ; sur les
    écrans étroits les cartes sont empilées sur une colonne ;
  - visualisation plein écran des tableaux de bord ;
  - rafraîchissement automatique optionnel de chaque carte.
- **Cartes** (widgets) : courbe, aire, courbe/aire multi-séries, barres (horizontales,
  empilées, multi-séries), secteurs, anneau, demi-anneau, grand nombre, nombres
  multiples, tableau, Markdown. Correspondance des colonnes automatique ou manuelle
  (étiquette, valeurs, colonne de série pour les multi-séries, colonne d'URL
  cliquable), palette de couleurs, légende, valeurs affichées, points, dégradé…
  Aperçu en direct dans le formulaire de la carte.
- **Intégration aux tableaux de bord natifs** : chaque source active est
  proposée dans le sélecteur de cartes des tableaux de bord de GLPI (groupe
  « Advanced dashboards »), en version simple (nombres, secteurs, barres,
  courbe…) et multi-séries.
- **Permissions** : droit dédié « Advanced Dashboards » (Lecture / Mise à jour),
  réglable dans l'onglet du même nom des profils (`Administration > Profils`).

## Prérequis

- GLPI **12.0.x** ;
- plugin activé dans l'administration des plugins ;
- le droit « Advanced Dashboards » sur le profil concerné (accordé automatiquement
  au profil Super-Admin à l'installation).

## Installation

1. Téléchargez `glpi-advanceddashboard-<version>.tar.gz` depuis les
   [releases](https://github.com/loonaire/glpi-advanceddashboard/releases) et
   extrayez-le dans le répertoire `plugins/` de GLPI (cela crée
   `plugins/advanceddashboard`) ;
2. Admin > Général > Plugins : installer puis activer « Advanced Dashboards » ;
3. Configurez la connexion de reporting et les vues autorisées (voir SECURITY-SETUP.md). Aucune source de démonstration n'est créée automatiquement.

## Utilisation rapide

1. `Configuration > Sources de données de tableaux de bord avancés > Ajouter` — SQL
   ou éditeur visuel, puis « Prévisualiser les résultats » ;
2. `Outils > Tableaux de bord avancés > Ajouter un tableau de bord` — nom et
   commentaire uniquement ;
3. ouvrez le tableau de bord (bouton « Visualiser ») et ajoutez des cartes :
   choisissez le type de widget, la source de données, éventuellement la
   correspondance des colonnes, la taille dans la grille — puis glissez-déposez
   les cartes pour les réorganiser (les positions sont enregistrées).

## Détails techniques

- Espace de nommage `GlpiPlugin\Advanceddashboard\*` (objets `Dashboard`, `Source`,
  `Card`) ; tables `glpi_plugin_advanceddashboard_{dashboards,sources,cards}` ;
- les fichiers JS/CSS (`public/js/advdash.js`, `public/css/advdash.css`) sont
  servis par `front/asset.php`, sur les pages du plugin uniquement : cela
  fonctionne même si le serveur web répond lui-même aux fichiers `.js`/`.css`
  (ce qui empêche le routeur de GLPI de servir le dossier `public/` des
  plugins) ;
- le formulaire d'une source utilise le gabarit Twig
  `templates/source.form.html.twig` (formulaire standard de GLPI) ;
- point d'entrée AJAX dédié : `front/ajax.php` (actions `preview_source`,
  `preview_card`, `get_card`, `source_columns`, `table_columns`, `save_grid`) ;
  les endpoints exigent une session GLPI valide et le droit du plugin ;
- le SQL de l'éditeur visuel est construit par `QueryBuilder` (identifiants
  échappés, whitelist d'opérateurs) ; les requêtes SQL brutes passent par
  `QueryRunner` (contrôles + limite d'exécution) ;
- traductions : `locales/` (`fr_FR`, `en_GB`, `en_US`).

## Licence

GNU GPL v2 ou ultérieure (GPLv2+). Voir [`LICENSE`](LICENSE).

For a legacy view-based setup, [docs/provision-views-legacy.sql](docs/provision-views-legacy.sql) provisions all four reporting views needed for the five templates. Replace the schema name and both password placeholders before executing as DBA.

Computer state and organization cards group by GLPI state and entity IDs; they are inventory metadata, not live online/offline monitoring. Empty query results show a neutral no-data state rather than an error.

The fork publishes milestone 1.1.0 from main only after the PHP, MariaDB and GLPI/browser CI jobs succeed. Release archives include a SHA-256 checksum.

### Direct provisioning helper
On the MariaDB host, as DBA/root, run `bash docs/provision-direct.sh YOUR_GLPI_DATABASE` from the installed plugin directory. It checks for the five existing GLPI tables and refuses an existing reader account. It prints the generated password for the setup wizard. No schema, view or core table DDL is issued. If a grant fails, inspect the account before retrying. Do not run with shell tracing enabled.


## Мониторинг дисков (1.2.0)

После обновления выполните штатное обновление плагина GLPI (не удаляйте его). В **Инструменты → Advanced Dashboards → Мониторинг дисков** доступна сводка, фильтры подразделений и предполагаемых системных разделов. В карточке компьютера есть вкладка «История дисков». Доступ соответствует существующей глобальной административной политике плагина.

В **Настройка → Автоматические действия** найдите `diskhistory`, режим CLI, период 15 минут. При каждом запуске сохраняется последняя доступная инвентаризация динамических разделов (не старше 7 дней); повторные записи не добавляются. Если между запусками было несколько инвентаризаций, промежуточные могут быть пропущены. История начинается после установки, прошлые измерения не восстанавливаются. Хранение 365 дней. Новая таблица находится в существующей БД GLPI; отдельная БД и дополнительные права reporting-пользователя не нужны. Удаление плагина удаляет его историю.

Пороги 85/90/95% отображаются в сводке. Для уведомлений через штатную систему GLPI создайте шаблон типа «Мониторинг дисков», затем активные уведомления для событий 85%, 90%, 95% и назначьте получателей. Доступные теги: `##disk.computer##`, `##disk.mountpoint##`, `##disk.used##`, `##disk.free##`, `##disk.inventory##`, `##disk.url##`. По умолчанию рассылка не активирована. Событие возникает только при повышении уровня заполненности; при первом измерении уже заполненного диска также генерируется событие. Выбирается наивысший достигнутый порог. GLPI маршрутизирует событие по подразделению компьютера. Прогноз — линейная оценка при наличии минимум 3 измерений за 7 дней, без изменения ёмкости, на горизонте до года. C: и / — эвристика, а не достоверный признак системного раздела.

## 1.2.1 — Native dashboard layout
Plugin-source cards on the native GLPI dashboard resize ECharts with their actual container, use horizontal category labels and compact value labels in small charts. The native card form exposes width/height for plugin sources (grid cells); existing card dimensions and colors are preserved unless edited. No core files, reporting grants or disk history are changed. The dashboard edit mode is still required to drag and resize cards.

## 1.3.0
В штатном дашборде выберите группу **Advanced Dashboards — мониторинг**. Встроенные карточки не требуют отдельной учётной записи отчётов; показывают все подразделения и доступны только глобальным администраторам. Существующие произвольные SQL-источники сохраняются. На странице мониторинга можно настраивать пороги, скрывать служебные разделы или исключать их по ID, искать, сортировать, фильтровать и экспортировать CSV. Сбор истории продолжается для всех динамических разделов, исключения относятся к сводке и уведомлениям. События GLPI сохраняют прежние идентификаторы disk85/disk90/disk95, но обозначают уровни, а не фиксированные проценты. Изменение порогов не отправляет ретроспективные уведомления. Служебные разделы определяются эвристически; их можно показать фильтром.

Встроенные карточки также охватывают количество компьютеров, подразделения и состояния, прирост счётчиков печати за 30 дней и заявки. Линейные диаграммы предназначены для времени; для сравнения компьютеров и принтеров выбирайте горизонтальные столбцы. Ранее сохранённые карточки не удаляются; для смены типа используйте редактирование карточки. Глобальные встроенные карточки не реагируют на фильтры штатной панели GLPI; их заголовки явно обозначают все подразделения.

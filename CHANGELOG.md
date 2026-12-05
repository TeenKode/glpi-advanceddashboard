## [1.3.2]

- Restore native disk template click-through to computers, including multi-series bar charts. Resolve duplicate names via a filtered list instead of guessing.
- Link printer ranking, ticket status, disk counts and stale inventory to their corresponding objects or lists.
- Preserve safe same-origin explicit URL columns in native charts and non-pivot multi-series data.
- Wait for the actual rendered test row before asserting on the monitoring page.

## [1.3.1]

- Fix legacy disk ranking selection with GLPI's opposite first/last-N truncation rules for flat and multi-series bar charts.
- Display the least free space first in horizontal disk charts; preserve existing card IDs and settings.

## [1.3.0]

- Built-in inventory, computer-state, printer-counter and ticket cards with explicit units and suitable widget choices; template-source compatibility.
- Responsive native dashboard cards and explicit grid dimensions; built-in disk and inventory cards without reporting credentials.
- Configurable disk thresholds and exclusions, search, severity filters, sorting, pagination, CSV export and separate computer/volume counts.
- Interactive disk history, percent/GiB, comparison, daily organization trend, forecast overlay and optional auto refresh.
- Preserve existing disk history and reporting configuration. Keep legacy source IDs; avoid mixed units in legacy disk source charts.
- Release metadata and automatic publishing after tests.

## [1.2.0]

- Add disk monitoring, historical inventory observations, threshold indicators, system-volume heuristics, entity filtering and a per-computer history tab.
- Store history for 365 days in a plugin-owned table; collect via GLPI automatic actions, without changing core schemas or reporting grants.
- Add estimated exhaustion date and stale-inventory reporting.
- Register opt-in native GLPI notification events for threshold escalations (85/90/95%).

## [1.1.1]

- Direct reporting against existing GLPI tables using exact column-level SELECT grants, no new database or views.
- Built-in templates use inline CTE projections in direct mode. Legacy view mode remains compatible.
- Verify approved columns, reject excess grants and test direct access in GLPI/browser CI.

## [1.1.0]

- Web setup wizard: test and save restricted reporting account, display health, manage approved views.
- Five built-in dashboard templates: disks, computers, inventory freshness, printer counters, tickets.
- Versioned JSON import/export; imports create copies and validate definitions transactionally.
- Preserve 1.0.1 security boundaries and fail-closed grant checks.
- Add Russian setup translations, DBA provisioning SQL and browser-level template and import/export regression tests.
- Distinguish empty tables from query errors and include computer lifecycle status counts.

## [1.0.1]

- Isolate reporting SQL in a dedicated local read-only database connection; no privileged fallback.
- Fail closed for non-global administrators, add explicit AJAX CSRF and source access checks.
- Limit result size, enforce server timeout, audit query hashes, and deduplicate within a request.
- Restrict visual editor metadata to approved reporting views and slow automatic refresh.
- Refuse excessive reporting grants and validate chart URLs and stored options.
- Add database isolation integration checks against MariaDB 11.4 in CI.
- Add Russian localization including new security messages.
- Stop seeding unrestricted demo queries; provide reporting-view examples for disk and printer statistics.
- Add actual GLPI 12.0.3 installation, activation, browser preview and access checks.

# Changelog

Toutes les évolutions notables du plugin sont listées ici.
Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le plugin utilise
le [versionnage sémantique](https://semver.org/lang/fr/).

## [Unreleased]

## [1.0.0] - 2026-11-14

### Ajouté

- Compatibilité GLPI 12.0.
- Sources de données (menu *Configuration*) :
  - requêtes SQL `SELECT` (ou `WITH … SELECT`) exécutées en lecture seule avec des
    garde-fous : une seule instruction, pas de commentaires, motifs interdits, délai
    d'exécution (`max_statement_time` MariaDB / `max_execution_time` MySQL) et nombre de
    lignes limités ;
  - éditeur de requête visuel en étapes (données, colonnes, filtres, tri) : tables
    nommées d'après l'objet GLPI, type SQL de chaque colonne, agrégations
    `COUNT/SUM/AVG/MIN/MAX` et `COUNT DISTINCT`, regroupement par période (jour, semaine,
    mois, année), filtres adaptés à l'opérateur (liste, bornes, dates relatives :
    aujourd'hui, il y a 7 jours…), tri sur les colonnes du résultat, SQL généré mis à
    jour en direct ;
  - aperçu des résultats avant l'enregistrement ;
  - formulaire standard de GLPI (gabarit Twig) avec une alerte si le script du plugin ne
    se charge pas.
- Tableaux de bord (menu *Outils*) :
  - grille GridStack de 12 colonnes et de lignes de 80 px : glisser-déposer,
    redimensionnement et sauvegarde automatique des positions ; cartes empilées sur une
    colonne sur les écrans étroits ;
  - page de visualisation dédiée et rafraîchissement automatique optionnel de chaque carte.
- Cartes : 17 types de widgets du cœur de GLPI (courbes, aires, multi-séries, barres,
  barres empilées, secteurs, anneaux, grands nombres, nombres multiples, tableau,
  Markdown), correspondance des colonnes automatique ou manuelle, options de graphique
  (palette, légende, valeurs, points, dégradé…), aperçu en direct à la taille réelle de la
  carte.
- Intégration aux tableaux de bord natifs : chaque source active est proposée dans le
  sélecteur de cartes de GLPI (groupe « Advanced dashboards »), en version simple et
  multi-séries.
- Droit dédié « Advanced Dashboards » (Lecture / Mise à jour) avec cloisonnement par
  entité, réglable dans un onglet des profils.
- JS et CSS servis par `front/asset.php` : le plugin fonctionne même si le serveur web
  répond lui-même aux fichiers statiques.
- Contenu de démonstration à l'installation : 2 sources et 1 tableau de bord d'exemple.
- Traductions anglaise et française.

[Unreleased]: https://github.com/loonaire/glpi-advanceddashboard/compare/1.0.0...HEAD
[1.0.0]: https://github.com/loonaire/glpi-advanceddashboard/releases/tag/1.0.0

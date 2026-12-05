<?php

/**
 * -------------------------------------------------------------------------
 * Advanced Dashboards plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Advanced Dashboards.
 *
 * Advanced Dashboards is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * Advanced Dashboards is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Advanced Dashboards. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @license   GPLv2+ https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/loonaire/glpi-advanceddashboard
 * -------------------------------------------------------------------------
 */

/**
 * Serves the static files of the plugin (public/js/advdash.js and
 * public/css/advdash.css).
 *
 * GLPI serves "/plugins/<key>/js/x.js" from the "public/" directory of the
 * plugin through its PHP router only: a web server configured to answer the
 * .js/.css files itself (static location of nginx, Apache rule...) answers a
 * 404 for them, and the plugin pages do not work at all. A PHP script of the
 * "front/" directory is always handed to GLPI, whatever the server setup.
 *
 * The URL carries the modification time of the file (see setup.php): the
 * answer can be cached for a long time.
 */

use Symfony\Component\HttpFoundation\Response;

$files = [
    'native-dashboards.js' => ['public/js/native-dashboards.js', 'application/javascript; charset=UTF-8'],
    'native-dashboards.css' => ['public/css/native-dashboards.css', 'text/css; charset=UTF-8'],
    'advdash.js'  => ['public/js/advdash.js', 'application/javascript; charset=UTF-8'],
    'advdash.css' => ['public/css/advdash.css', 'text/css; charset=UTF-8'],
];

$name = (string) ($_GET['file'] ?? '');
if (!isset($files[$name])) {
    return new Response('', 404);
}

[$relative_path, $content_type] = $files[$name];
$path = dirname(__DIR__) . '/' . $relative_path;
if (!is_file($path) || !is_readable($path)) {
    return new Response('', 404);
}

$etag = '"' . md5((string) filemtime($path) . '-' . (string) filesize($path)) . '"';
$headers = [
    'Content-Type'  => $content_type,
    'Cache-Control' => 'private, max-age=31536000',
    'ETag'          => $etag,
];

if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    return new Response('', 304, $headers);
}

return new Response((string) file_get_contents($path), 200, $headers);

<?php

/*
| public_html/index.php on Hostinger shared hosting.
|
| Layout (§18-8):  ~/domains/<domain>/dokanprint/   the Laravel app (not web-reachable)
|                  ~/domains/<domain>/public_html/  only the contents of public/
*/

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = __DIR__.'/../dokanprint';

if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';

// public_html is the public folder: Vite's manifest and the signal files live here.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());

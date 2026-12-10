<?php

// Vercel's PHP runtime runs this one function for every request that is not a static file.
// It copies public/index.php, which stays off Vercel (.vercelignore): there it would be served as plain text at "/".

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());

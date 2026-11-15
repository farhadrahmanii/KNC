<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// PHP prints deprecations while framework config loads, before Laravel turns
// display_errors off. That HTML is prepended to /livewire/livewire.js, so
// login falls through to a POST this route does not allow.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
(require_once __DIR__.'/../bootstrap/app.php')
    ->handleRequest(Request::capture());

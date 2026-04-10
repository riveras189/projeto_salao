<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use App\Http\Router;

$router = new Router();
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');

<?php

declare(strict_types=1);

namespace App\Http;

use Throwable;

final class Router
{
    public function dispatch(string $method, string $uri): void
    {
        $path = rtrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/');
        $path = $path === '' ? '/' : $path;
        $api = new Api();

        try {
            if ($path === '/api/health' && $method === 'GET') {
                $api->health();
            }

            if ($path === '/api/auth/login' && $method === 'POST') {
                $api->login();
            }

            if ($path === '/api/auth/me' && $method === 'GET') {
                $api->me();
            }

            if ($path === '/api/dashboard' && $method === 'GET') {
                $api->dashboard();
            }

            if ($path === '/api/modules' && $method === 'GET') {
                $api->modules();
            }

            if ($path === '/api/reports' && $method === 'GET') {
                $api->reports();
            }

            if ($path === '/api/audit-logs' && $method === 'GET') {
                $api->auditLogs();
            }

            if (preg_match('#^/api/tabs/(\d+)/details$#', $path, $matches) === 1 && $method === 'GET') {
                $api->tabDetails((int) $matches[1]);
            }

            if (preg_match('#^/api/tabs/(\d+)/items$#', $path, $matches) === 1 && $method === 'POST') {
                $api->addTabItem((int) $matches[1]);
            }

            if (preg_match('#^/api/tabs/(\d+)/checkout$#', $path, $matches) === 1 && $method === 'POST') {
                $api->checkoutTab((int) $matches[1]);
            }

            if ($path === '/api/validate/client' && $method === 'POST') {
                $api->validateClient();
            }

            if ($path === '/api/validate/professional' && $method === 'POST') {
                $api->validateProfessional();
            }

            if (preg_match('#^/api/([a-z\-]+)/(\d+)$#', $path, $matches) === 1) {
                $resource = $matches[1];
                $id = (int) $matches[2];

                if ($method === 'GET') {
                    $api->show($resource, $id);
                }

                if ($method === 'PUT' || $method === 'PATCH') {
                    $api->update($resource, $id);
                }

                if ($method === 'DELETE') {
                    $api->delete($resource, $id);
                }
            }

            if (preg_match('#^/api/([a-z\-]+)$#', $path, $matches) === 1) {
                $resource = $matches[1];

                if ($method === 'GET') {
                    $api->list($resource);
                }

                if ($method === 'POST') {
                    $api->create($resource);
                }
            }
        } catch (Throwable $exception) {
            $api->handleException($exception);
        }

        \App\Support\Response::json(['message' => 'Rota nao encontrada.'], 404);
    }
}

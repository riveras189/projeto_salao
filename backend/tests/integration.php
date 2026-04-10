<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use App\Config\Database;

function assertIntegration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function jsonRequest(string $method, string $url, ?array $payload = null, array $headers = []): array
{
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
            'content' => $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : '',
            'ignore_errors' => true,
        ],
    ]);

    $raw = file_get_contents($url, false, $context);
    if ($raw === false) {
        throw new RuntimeException('Falha na requisicao HTTP de integracao.');
    }

    return json_decode($raw, true) ?? [];
}

function uniqueSuffix(): string
{
    return date('His') . random_int(100, 999);
}

try {
    Database::connection();
} catch (Throwable $exception) {
    echo "Integration tests skipped: database unavailable\n";
    exit(0);
}

$health = jsonRequest('GET', 'http://localhost:8080/api/health');
assertIntegration(($health['status'] ?? null) === 'ok', 'Health endpoint should return ok.');

$login = jsonRequest('POST', 'http://localhost:8080/api/auth/login', [
    'email' => 'admin@salaoflow.local',
    'password' => 'admin123',
]);

$token = $login['token'] ?? null;
assertIntegration(is_string($token) && $token !== '', 'Login should return token.');

$dashboard = jsonRequest('GET', 'http://localhost:8080/api/dashboard', null, ['Authorization: Bearer ' . $token]);
assertIntegration(isset($dashboard['summary']), 'Dashboard should return summary.');

$suffix = uniqueSuffix();
$createdClient = jsonRequest('POST', 'http://localhost:8080/api/clients', [
    'name' => 'Cliente Integracao ' . $suffix,
    'phone' => '(11) 99999-12' . substr($suffix, -2),
    'cpf' => '123.456.7' . substr($suffix, -3) . '-00',
], ['Authorization: Bearer ' . $token]);
assertIntegration(isset($createdClient['data']['id']), 'Client creation should return id.');

$clients = jsonRequest('GET', 'http://localhost:8080/api/clients?search=Integracao', null, ['Authorization: Bearer ' . $token]);
assertIntegration(isset($clients['data']) && is_array($clients['data']) && count($clients['data']) > 0, 'Client list should include created client.');

$tabItemsBefore = jsonRequest('GET', 'http://localhost:8080/api/tabs/1/details', null, ['Authorization: Bearer ' . $token]);
$countBefore = count($tabItemsBefore['data']['items'] ?? []);

$addedItem = jsonRequest('POST', 'http://localhost:8080/api/tabs/1/items', [
    'item_type' => 'service',
    'reference_id' => 1,
    'quantity' => 1,
], ['Authorization: Bearer ' . $token]);
assertIntegration(isset($addedItem['data']['items']) && count($addedItem['data']['items']) === $countBefore + 1, 'Tab should receive one more item.');

$auditLogs = jsonRequest('GET', 'http://localhost:8080/api/audit-logs?resource=auth&action=login', null, ['Authorization: Bearer ' . $token]);
assertIntegration(isset($auditLogs['data']) && is_array($auditLogs['data']), 'Audit logs should return filtered data.');

$clientAudit = jsonRequest('GET', 'http://localhost:8080/api/audit-logs?resource=clients&action=create', null, ['Authorization: Bearer ' . $token]);
assertIntegration(isset($clientAudit['data'][0]), 'Audit logs should include client creation events.');

echo "Backend integration tests passed\n";

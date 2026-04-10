<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/Config/Settings.php';
require_once __DIR__ . '/../src/Support/Auth.php';
require_once __DIR__ . '/../src/Support/Validator.php';

use App\Config\Settings;
use App\Support\Auth;
use App\Support\Validator;

function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected: ' . var_export($expected, true) . ' Actual: ' . var_export($actual, true));
    }
}

$clientErrors = Validator::validate([
    'name' => 'Teste',
    'phone' => '(11) 99999-9999',
    'cpf' => '123.456.789-00',
], [
    'name' => ['required'],
    'phone' => ['required', 'phone'],
    'cpf' => ['required', 'cpf'],
]);

assertSameValue([], $clientErrors, 'Validator should accept valid client payload.');
assertSameValue('salaoflow-local-secret-key', Settings::get('app.key'), 'Config should load app key.');

$token = Auth::issueToken(['id' => 1, 'name' => 'Admin', 'role' => 'admin']);
$user = Auth::userFromToken($token);

assertSameValue(1, $user['sub'] ?? null, 'Token should decode user id.');
assertSameValue('Admin', $user['name'] ?? null, 'Token should decode user name.');

echo "Backend tests passed\n";

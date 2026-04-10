<?php

declare(strict_types=1);

namespace App\Support;

use App\Config\Database;

final class Audit
{
    public static function log(?array $user, string $action, string $resource, ?int $resourceId = null, array $details = []): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO audit_logs (user_id, user_name, user_role, action, resource, resource_id, details)
            VALUES (:user_id, :user_name, :user_role, :action, :resource, :resource_id, :details)'
        );

        $statement->execute([
            'user_id' => $user['sub'] ?? $user['id'] ?? null,
            'user_name' => $user['name'] ?? null,
            'user_role' => $user['role'] ?? null,
            'action' => $action,
            'resource' => $resource,
            'resource_id' => $resourceId,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    }
}

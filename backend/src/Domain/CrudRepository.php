<?php

declare(strict_types=1);

namespace App\Domain;

use App\Config\Database;
use PDO;

final class CrudRepository
{
    public function __construct(
        private readonly string $table,
        private readonly array $fillable,
        private readonly array $searchable = ['name']
    ) {
    }

    public function all(?string $search = null): array
    {
        $pdo = Database::connection();
        $sql = "SELECT * FROM {$this->table}";
        $params = [];

        if ($search !== null && $search !== '') {
            $clauses = [];
            foreach ($this->searchable as $index => $column) {
                $param = ':search_' . $index;
                $clauses[] = sprintf('%s LIKE %s', $column, $param);
                $params[$param] = '%' . $search . '%';
            }
            $sql .= ' WHERE ' . implode(' OR ', $clauses);
        }

        $sql .= ' ORDER BY id DESC';
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function find(int $id): ?array
    {
        $statement = Database::connection()->prepare("SELECT * FROM {$this->table} WHERE id = :id LIMIT 1");
        $statement->execute(['id' => $id]);
        $result = $statement->fetch();

        return $result !== false ? $result : null;
    }

    public function create(array $data): array
    {
        $payload = $this->filterFillable($data);
        $columns = array_keys($payload);
        $params = array_map(static fn (string $column): string => ':' . $column, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->table,
            implode(', ', $columns),
            implode(', ', $params)
        );

        $statement = Database::connection()->prepare($sql);
        $statement->execute($payload);
        return $this->find((int) Database::connection()->lastInsertId()) ?? $payload;
    }

    public function update(int $id, array $data): ?array
    {
        $payload = $this->filterFillable($data);
        if ($payload === []) {
            return $this->find($id);
        }

        $sets = [];
        foreach (array_keys($payload) as $column) {
            $sets[] = $column . ' = :' . $column;
        }
        $payload['id'] = $id;

        $sql = sprintf('UPDATE %s SET %s WHERE id = :id', $this->table, implode(', ', $sets));
        $statement = Database::connection()->prepare($sql);
        $statement->execute($payload);

        return $this->find($id);
    }

    public function delete(int $id): bool
    {
        $statement = Database::connection()->prepare("DELETE FROM {$this->table} WHERE id = :id");
        return $statement->execute(['id' => $id]);
    }

    private function filterFillable(array $data): array
    {
        $payload = [];
        foreach ($this->fillable as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }

        return $payload;
    }
}

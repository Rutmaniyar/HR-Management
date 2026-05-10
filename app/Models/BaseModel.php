<?php

namespace App\Models;

use App\Core\Database;

abstract class BaseModel
{
    protected string $table;

    public function find(int $id): ?array
    {
        return Database::fetch("SELECT * FROM {$this->table} WHERE id = ? LIMIT 1", [$id]);
    }

    public function all(string $orderBy = 'id DESC'): array
    {
        if (!preg_match('/^[A-Za-z0-9_., ]+( ASC| DESC)?$/i', $orderBy)) {
            $orderBy = 'id DESC';
        }
        return Database::fetchAll("SELECT * FROM {$this->table} ORDER BY {$orderBy}");
    }
}

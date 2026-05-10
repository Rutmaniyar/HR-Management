<?php

namespace App\Services;

use App\Core\Database;

final class PerformanceService
{
    public static function createCycle(array $data): int
    {
        return Database::transaction(function () use ($data): int {
            $cycleId = Database::insert(
                'INSERT INTO appraisal_cycles (name, start_date, end_date, status, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())',
                [$data['name'] ?? null, $data['start_date'] ?? null, $data['end_date'] ?? null, $data['status'] ?? 'open']
            );

            ActivityLogger::log(null, 'appraisal_cycle_created', 'appraisal_cycle_id', null, $cycleId, $data['name'] ?? null);

            return $cycleId;
        });
    }
}

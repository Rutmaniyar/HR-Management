<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

final class PerformanceService
{
    public static function createCycle(array $data): int
    {
        $name = is_scalar($data['name'] ?? null) ? trim((string) $data['name']) : '';
        $start = is_scalar($data['start_date'] ?? null) ? trim((string) $data['start_date']) : '';
        $end = is_scalar($data['end_date'] ?? null) ? trim((string) $data['end_date']) : '';
        $status = in_array($data['status'] ?? null, ['draft', 'open', 'review', 'closed'], true) ? (string) $data['status'] : 'open';
        if ($name === '' || mb_strlen($name) > 190) {
            throw new \InvalidArgumentException('Name is required and must be 190 characters or fewer.');
        }
        if (!Validator::date($start) || !Validator::date($end) || $end < $start) {
            throw new \InvalidArgumentException('Enter valid cycle dates with the end date on or after the start date.');
        }

        return Database::transaction(function () use ($name, $start, $end, $status): int {
            $cycleId = Database::insert(
                'INSERT INTO appraisal_cycles (name, start_date, end_date, status, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())',
                [$name, $start, $end, $status]
            );

            ActivityLogger::log(null, 'appraisal_cycle_created', 'appraisal_cycle_id', null, $cycleId, $name);

            return $cycleId;
        });
    }
}

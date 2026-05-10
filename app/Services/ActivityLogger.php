<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;

final class ActivityLogger
{
    public static function log(?int $employeeId, string $action, ?string $field = null, mixed $old = null, mixed $new = null, ?string $note = null): void
    {
        $user = Auth::user();
        Database::query(
            'INSERT INTO activity_logs
             (employee_id, user_id, action_type, field_name, old_value, new_value, note, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $employeeId,
                $user['id'] ?? null,
                $action,
                $field,
                is_scalar($old) || $old === null ? $old : json_encode($old),
                is_scalar($new) || $new === null ? $new : json_encode($new),
                $note,
                Request::ip(),
            ]
        );
    }
}

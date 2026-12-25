<?php

namespace App\Controllers;

use App\Core\Database;

final class ApiController
{
    public function me(): void
    {
        $user = \App\Core\Auth::user();
        if (!$user) {
            $this->respond(['error' => 'Sign in required.'], 401);
        }
        $this->respond([
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'employee_id' => $user['employee_id'] ? (int)$user['employee_id'] : null,
            'timezone' => date_default_timezone_get(),
            'license_allows_changes' => \App\Services\LicenseService::writable(),
        ]);
    }

    public function employees(): void
    {
        $this->authorise('employees:read');
        $this->feed('e.employee_number, e.legal_name, e.work_email, e.employment_type, e.employment_status, e.joining_date',
            'employees e', 'e', 'legal_name', 'ASC', 500);
    }

    public function attendance(): void
    {
        $this->authorise('attendance:read');
        $this->feed('e.employee_number, e.legal_name, ar.attendance_date, ar.clock_in_at, ar.clock_out_at, ar.total_minutes, ar.late_arrival, ar.early_leaving',
            'attendance_records ar JOIN employees e ON e.id=ar.employee_id', 'ar', 'attendance_date', 'DESC', 1000);
    }

    public function leave(): void
    {
        $this->authorise('leave:read');
        $this->feed('e.employee_number, e.legal_name, lt.name AS leave_type, lr.start_date, lr.end_date, lr.total_days, lr.status',
            'leave_requests lr JOIN employees e ON e.id=lr.employee_id JOIN leave_types lt ON lt.id=lr.leave_type_id',
            'lr', 'start_date', 'DESC', 1000);
    }

    // Query structure is exclusively supplied by the three methods above.
    private function feed(string $fields, string $from, string $alias, string $column, string $direction, int $cap): never
    {
        $paged = isset($_GET['limit']) || isset($_GET['cursor']);
        $size = filter_var($_GET['limit'] ?? $cap, FILTER_VALIDATE_INT, ['options' => ['min_range'=>1, 'max_range'=>$cap]]);
        $cursor = filter_var($_GET['cursor'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if (!$size || $cursor === false) {
            $this->respond(['error' => 'Invalid cursor or page size. Maximum size is ' . $cap . '.'], 400);
        }
        $sort = "$alias.$column";
        $where = "$alias.deleted_at IS NULL AND e.deleted_at IS NULL";
        $args = [];
        if ($cursor) {
            $anchor = Database::fetch("SELECT $sort AS sort_key FROM $from WHERE $where AND $alias.id=?", [$cursor]);
            if (!$anchor) {
                $this->respond(['error' => 'Cursor no longer exists. Restart the list.'], 400);
            }
            $op = $direction === 'ASC' ? '>' : '<';
            $where .= " AND ($sort $op ? OR ($sort = ? AND $alias.id $op ?))";
            $args = [$anchor['sort_key'], $anchor['sort_key'], $cursor];
        }
        $rows = Database::fetchAll("SELECT $fields, $alias.id AS page_id FROM $from WHERE $where ORDER BY $sort $direction, $alias.id $direction LIMIT " . ($size + 1), $args);
        $more = count($rows) > $size;
        if ($more) {
            array_pop($rows);
        }
        $next = $more ? (int) end($rows)['page_id'] : null;
        foreach ($rows as &$row) {
            unset($row['page_id']);
        }
        unset($row);
        $this->respond(['data'=>$rows] + ($paged ? ['next_cursor'=>$next] : []));
    }

    private function authorise(string $requiredScope): void
    {
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (!preg_match('/^Bearer\s+(openhr_[a-f0-9]{48})$/i', trim($header), $matches)) {
            $this->respond(['error' => 'A valid Bearer token is required.'], 401);
        }
        $token = Database::fetch(
            'SELECT t.id, t.scopes, t.created_by FROM api_tokens t INNER JOIN users u ON u.id = t.created_by
             WHERE t.token_hash = ? AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > NOW())
             AND u.status = "active" AND u.deleted_at IS NULL
             AND EXISTS (
                 SELECT 1 FROM user_roles ur
                 INNER JOIN roles r ON r.id = ur.role_id
                 LEFT JOIN role_permissions rp ON rp.role_id = r.id
                 LEFT JOIN permissions p ON p.id = rp.permission_id
                 WHERE ur.user_id = u.id AND (r.slug = "company_admin" OR p.slug = "manage_settings")
             ) LIMIT 1',
            [hash('sha256', $matches[1])]
        );
        if (!$token) {
            $this->respond(['error' => 'Token is invalid, expired, or revoked.'], 401);
        }
        if (!in_array($requiredScope, explode(',', $token['scopes']), true)) {
            $this->respond(['error' => 'Token does not include the required scope.'], 403);
        }
        [$feature, $permission] = match ($requiredScope) {
            'employees:read' => ['people', 'manage_employees'],
            'attendance:read' => ['attendance', 'correct_attendance'],
            'leave:read' => ['leave', 'manage_leave'],
        };
        if (!\App\Support\FeatureRegistry::enabled($feature) || !Database::fetch(
            'SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
             LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id
             WHERE ur.user_id=? AND (r.slug="company_admin" OR p.slug=?) LIMIT 1', [$token['created_by'], $permission])) {
            $this->respond(['error'=>'Resource is disabled or no longer authorised.'], 403);
        }
        Database::query('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?', [$token['id']]);
    }

    private function respond(array $payload, int $status = 200): never
    {
        header('X-Request-ID: ' . bin2hex(random_bytes(12)));
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }
}

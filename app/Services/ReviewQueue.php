<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use DomainException;

/** Owners of private reviews must retain HR access. Assignments never grant new permissions. */
final class ReviewQueue
{
    private const PEOPLE = [
        'task' => ['employee_tasks', 'assigned_to', 'due_date', 'status IN ("pending","in_progress")', null],
        'return' => ['sickness_records', 'review_owner', 'review_due', 'return_to_work_completed = 0', null],
        'field' => ['employee_custom_field_values', 'review_owner', 'review_due', 'review_due IS NOT NULL', 'review_due = NULL, review_owner = NULL'],
    ];

    private const SAFETY = [
        'risk' => ['risk_assessments', 'owner_employee_id', 'review_date', 'status IN ("open","review_due")', 'status = "closed"'],
        'event' => ['safety_events', 'followup_owner', 'followup_due', 'status <> "closed"', 'status = "closed"'],
        'check' => ['safety_checks', 'assigned_to_employee_id', 'due_date', 'status IN ("pending","overdue")', null],
        'certificate' => ['safety_certifications', 'renewal_owner', null, 'review_completed_at IS NULL AND expiry_date IS NOT NULL', 'review_completed_at = NOW()'],
    ];

    public static function owners(bool $safety): array
    {
        if ($safety) {
            return Database::fetchAll('SELECT id, CONCAT(legal_name, " · ", employee_number) AS name FROM employees
                WHERE deleted_at IS NULL AND employment_status IN ("active","onboarding","probation") ORDER BY name,id');
        }
        return Database::fetchAll('SELECT DISTINCT u.id,u.name FROM users u
            JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            LEFT JOIN role_permissions rp ON rp.role_id = r.id LEFT JOIN permissions p ON p.id = rp.permission_id
            LEFT JOIN employees e ON e.user_id = u.id
            WHERE u.deleted_at IS NULL AND u.status = "active" AND (r.slug = "company_admin" OR p.slug = "manage_employees")
            AND (e.id IS NULL OR (e.deleted_at IS NULL AND e.employment_status IN ("active","onboarding","probation")))
            ORDER BY u.name,u.id');
    }

    public static function page(bool $safety, int $page): array
    {
        $query = $safety
            ? 'SELECT "check" AS kind,id,0 AS employee_id,title,due_date,assigned_to_employee_id AS owner_id
                 FROM safety_checks WHERE status IN ("pending","overdue")
               UNION ALL SELECT "risk",id,0,title,review_date,owner_employee_id
                 FROM risk_assessments WHERE status IN ("open","review_due")
               UNION ALL SELECT "event",id,0,CONCAT(REPLACE(event_type,"_"," ")," #",id," · ",severity),followup_due,followup_owner
                 FROM safety_events WHERE status <> "closed"
               UNION ALL SELECT "certificate",c.id,0,CONCAT(c.title," · ",e.legal_name),c.expiry_date,c.renewal_owner
                 FROM safety_certifications c JOIN employees e ON e.id = c.employee_id
                 WHERE c.review_completed_at IS NULL AND c.expiry_date <= DATE_ADD(?, INTERVAL 60 DAY)'
            : 'SELECT "task" AS kind,t.id,t.employee_id,CONCAT(t.title," · ",e.legal_name) AS title,t.due_date,t.assigned_to AS owner_id
                 FROM employee_tasks t JOIN employees e ON e.id=t.employee_id WHERE t.status IN ("pending","in_progress")
               UNION ALL SELECT "return",s.id,s.employee_id,CONCAT("Return to work · ",e.legal_name),s.review_due,s.review_owner
                 FROM sickness_records s JOIN employees e ON e.id=s.employee_id WHERE s.return_to_work_completed=0
               UNION ALL SELECT "field",v.custom_field_id,v.employee_id,CONCAT(f.name," · ",e.legal_name),v.review_due,v.review_owner
                 FROM employee_custom_field_values v JOIN employees e ON e.id=v.employee_id
                 JOIN custom_field_definitions f ON f.id=v.custom_field_id WHERE v.review_due IS NOT NULL';
        $offset = (max(1, $page) - 1) * 10;
        return Database::fetchAll($query . ' ORDER BY due_date,kind,id,employee_id LIMIT 11 OFFSET ' . $offset, $safety ? [date('Y-m-d')] : []);
    }

    public static function update(bool $safety, array $data): void
    {
        $kind = $data['kind'] ?? '';
        $types = $safety ? self::SAFETY : self::PEOPLE;
        if (!is_string($kind) || !isset($types[$kind])) {
            throw new DomainException('Select a valid review.');
        }
        [$table, $owner, $due, $open, $close] = $types[$kind];
        $id = (int) ($data['id'] ?? 0);
        $newOwner = (int) ($data['owner'] ?? 0);
        $deadline = $data['due'] ?? '';
        $closing = ($data['action'] ?? '') === 'close';
        $condition = $kind === 'field' ? 'custom_field_id = ? AND employee_id = ?' : 'id = ?';
        $params = $kind === 'field' ? [$id, (int) ($data['employee_id'] ?? 0)] : [$id];
        if ($closing) {
            if (!$close) {
                throw new DomainException('Complete this item using its original form.');
            }
            $set = $close;
            $changes = [];
        } else {
            if (!in_array($newOwner, array_map('intval', array_column(self::owners($safety), 'id')), true)
                || ($due && (!is_string($deadline) || !Validator::date($deadline)))) {
                throw new DomainException('Select an active owner and a valid review date.');
            }
            $set = "$owner = ?" . ($due ? ", $due = ?" : '');
            $changes = $due ? [$newOwner, $deadline] : [$newOwner];
        }

        Database::transaction(static function () use ($kind, $id, $table, $set, $condition, $open, $params, $changes, $closing, $owner, $data): void {
            $before = Database::fetch("SELECT $owner AS owner_id FROM $table WHERE $condition AND $open FOR UPDATE", $params);
            if (!$before || (int) $before['owner_id'] !== (int) ($data['previous_owner'] ?? 0)) {
                throw new DomainException('This review changed. Reload the list before trying again.');
            }
            Database::query("UPDATE $table SET $set WHERE $condition", [...$changes, ...$params]);
            ActivityLogger::log(null, $closing ? 'review_closed' : 'review_assigned', $kind . '_id', null, $id);
        });
    }

    /** Called in the same transaction as the departure or account deactivation. */
    public static function handover(int $employeeId, ?int $userId): void
    {
        $actor = Auth::user();
        $backup = (int) ($actor['employee_id'] ?? 0);
        if (!$backup || $backup === $employeeId || !Database::fetch(
            'SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL AND employment_status IN ("active","onboarding","probation")', [$backup]
        )) {
            $backup = null;
        }
        $count = 0;
        if ($userId) {
            $hr = $userId !== (int) $actor['id'] && Auth::can('manage_employees') ? (int) $actor['id'] : null;
            foreach (self::PEOPLE as [$table, $owner, , $open]) {
                $count += Database::query("UPDATE $table SET $owner = ? WHERE $owner = ? AND $open", [$hr, $userId])->rowCount();
            }
        }
        foreach (self::SAFETY as [$table, $owner, , $open]) {
            $count += Database::query("UPDATE $table SET $owner = ? WHERE $owner = ? AND $open", [$backup, $employeeId])->rowCount();
        }
        if ($count) {
            ActivityLogger::log($employeeId, 'open_reviews_transferred', 'count', null, $count);
        }
    }
}

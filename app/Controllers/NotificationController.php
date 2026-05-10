<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;

final class NotificationController extends Controller
{
    public function index(): void
    {
        $this->requireLogin();
        $user = Auth::user();
        $items = Database::fetchAll(
            'SELECT * FROM notifications WHERE user_id = ? OR employee_id = ? ORDER BY created_at DESC LIMIT 100',
            [$user['id'], $user['employee_id']]
        );
        $expiryWhere = 'den.status != "resolved"';
        $expiryParams = [];
        if (!Auth::can('manage_notifications') && !Auth::can('manage_documents')) {
            $expiryWhere .= ' AND (den.employee_id = ? OR e.manager_id = ?)';
            $expiryParams[] = $user['employee_id'] ?: 0;
            $expiryParams[] = $user['employee_id'] ?: 0;
        }
        $expiry = Database::fetchAll(
            "SELECT den.*, e.legal_name, dt.name AS document_type
             FROM document_expiry_notifications den
             INNER JOIN employees e ON e.id = den.employee_id
             INNER JOIN document_types dt ON dt.id = den.document_type_id
             WHERE {$expiryWhere}
             ORDER BY den.created_at DESC LIMIT 100",
            $expiryParams
        );
        $this->render('dashboard/notifications', compact('items', 'expiry') + ['title' => 'Notifications']);
    }

    public function resolve(): void
    {
        $this->requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        $id = (int) Request::input('id');
        $type = Request::input('type', 'notification');

        if ($type === 'expiry' && Auth::can('manage_notifications')) {
            Database::query('UPDATE document_expiry_notifications SET status = "resolved", resolved_by = ?, resolved_at = NOW(), updated_at = NOW() WHERE id = ?', [$user['id'], $id]);
        } else {
            Database::query('UPDATE notifications SET resolved_at = NOW(), read_at = COALESCE(read_at, NOW()) WHERE id = ? AND (user_id = ? OR employee_id = ?)', [$id, $user['id'], $user['employee_id']]);
        }

        flash('success', 'Notification resolved.');
        redirect('notifications');
    }
}

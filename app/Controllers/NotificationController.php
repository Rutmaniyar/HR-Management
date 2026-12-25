<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Policies\DocumentPolicy;

final class NotificationController extends Controller
{
    public function index(): void
    {
        $this->requireLogin();
        $user = Auth::user();
        $page = max(1, min(100000, (int) Request::input('page', 1)));
        $offset = ($page - 1) * 25;
        $all = Request::input('show') === 'all';
        $items = Database::fetchAll(
            'SELECT * FROM notifications WHERE (user_id = ? OR employee_id = ?)' . ($all ? '' : ' AND resolved_at IS NULL') . ' ORDER BY created_at DESC, id DESC LIMIT 26 OFFSET ' . $offset,
            [$user['id'], $user['employee_id']]
        );
        [$visibilitySql, $expiryParams] = DocumentPolicy::visibilityFilterSql('d', 'e');
        $expiryWhere = 'den.status != "resolved" AND d.deleted_at IS NULL AND ' . $visibilitySql;
        $expiry = Database::fetchAll(
            "SELECT den.*, DATEDIFF(d.expiry_date, ?) AS remaining, e.legal_name, dt.name AS document_type
             FROM document_expiry_notifications den
             INNER JOIN employee_documents d ON d.id = den.employee_document_id
             INNER JOIN employees e ON e.id = den.employee_id
             INNER JOIN document_types dt ON dt.id = den.document_type_id
             WHERE {$expiryWhere}
             ORDER BY d.expiry_date ASC, den.id DESC LIMIT 26 OFFSET {$offset}",
            [date('Y-m-d'), ...$expiryParams]
        );
        $more = count($items) > 25 || count($expiry) > 25;
        $items = array_slice($items, 0, 25);
        $expiry = array_slice($expiry, 0, 25);
        $this->render('dashboard/notifications', compact('items', 'expiry', 'more', 'page', 'all') + ['title' => 'Notifications']);
    }

    public function resolve(): void
    {
        $this->requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        $id = (int) Request::input('id');
        $type = Request::input('type', 'notification');

        if ($type === 'expiry') {
            $this->requirePermission('manage_notifications');
            $document = Database::fetch('SELECT d.*, e.manager_id FROM document_expiry_notifications den INNER JOIN employee_documents d ON d.id = den.employee_document_id INNER JOIN employees e ON e.id = d.employee_id WHERE den.id = ? AND d.deleted_at IS NULL', [$id]);
            if (!$document || !DocumentPolicy::canView($document)) {
                $this->abort(403, 'You do not have access to this document reminder.');
            }
            Database::query('UPDATE document_expiry_notifications SET status = "resolved", resolved_by = ?, resolved_at = NOW(), updated_at = NOW() WHERE id = ?', [$user['id'], $id]);
        } else {
            Database::query('UPDATE notifications SET resolved_at = NOW(), read_at = COALESCE(read_at, NOW()) WHERE id = ? AND (user_id = ? OR employee_id = ?)', [$id, $user['id'], $user['employee_id']]);
        }

        flash('success', $type === 'expiry' ? 'Document expiry reminder marked as resolved.' : 'Notification marked as resolved.');
        redirect('notifications');
    }
}

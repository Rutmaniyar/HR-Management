<?php

namespace App\Controllers;

use App\Core\TimeStorage;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;
use App\Support\FeatureRegistry;

final class IntegrationController extends Controller
{
    private const SCOPES = [
        'employees:read' => 'Read employee directory',
        'attendance:read' => 'Read attendance records',
        'leave:read' => 'Read leave requests',
    ];

    public function index(): void
    {
        $this->requirePermission('manage_settings');
        $tokens = Database::fetchAll(
            'SELECT at.*, u.name AS creator_name FROM api_tokens at LEFT JOIN users u ON u.id = at.created_by ORDER BY at.created_at DESC'
        );
        $connectors = [
            ['name' => 'OpenHR API', 'description' => 'Use revocable, scoped tokens with JSON endpoints.', 'status' => FeatureRegistry::enabled('api') ? 'available' : 'disabled'],
            ['name' => 'CSV exports', 'description' => 'Use the report library for employee and payroll data transfers.', 'status' => 'available'],
            ['name' => 'Xero', 'description' => 'Payroll synchronisation is held until an approved Xero application and credentials are provided.', 'status' => 'setup_required'],
            ['name' => 'AI receipt extraction', 'description' => 'Receipt extraction is held until a processor and data-handling terms are approved.', 'status' => 'setup_required'],
        ];
        $tokenOnce = $_SESSION['_api_token_once'] ?? null;
        unset($_SESSION['_api_token_once']);
        $this->render('integrations/index', ['title' => 'Integrations', 'tokens' => $tokens, 'connectors' => $connectors, 'scopes' => self::SCOPES, 'tokenOnce' => $tokenOnce]);
    }

    public function createToken(): void
    {
        $this->requirePermission('manage_settings');
        $name = trim((string) Request::input('name'));
        $requestedScopes = array_values(array_unique(array_map('strval', array_filter((array) Request::input('scopes', []), 'is_scalar'))));
        $expires = trim((string) Request::input('expires_at'));
        if ($name === '' || mb_strlen($name) > 120 || !$requestedScopes || array_diff($requestedScopes, array_keys(self::SCOPES)) || ($expires !== '' && (!Validator::dateTime($expires) || strtotime($expires) <= time()))) {
            $this->fail('Enter a token name, at least one valid scope, and a valid expiry time.');
        }
        $plain = 'openhr_' . bin2hex(random_bytes(24));
        $expiresAt = $expires === '' ? TimeStorage::now(strtotime('+90 days')) : Validator::sqlDateTime($expires);
        Database::query(
            'INSERT INTO api_tokens (name, token_prefix, token_hash, scopes, expires_at, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [$name, substr($plain, 0, 14), hash('sha256', $plain), implode(',', $requestedScopes), $expiresAt, Auth::user()['id']]
        );
        $_SESSION['_api_token_once'] = $plain;
        ActivityLogger::log(null, 'api_token_created', 'name', null, $name);
        $this->success('API token created. Copy it now because it will not be shown again.');
    }

    public function revokeToken(): void
    {
        $this->requirePermission('manage_settings');
        $id = (int) Request::input('id');
        $token = Database::fetch('SELECT name FROM api_tokens WHERE id = ? AND revoked_at IS NULL', [$id]);
        if (!$token) {
            $this->fail('Active API token not found.');
        }
        Database::query('UPDATE api_tokens SET revoked_at = NOW() WHERE id = ?', [$id]);
        ActivityLogger::log(null, 'api_token_revoked', 'name', $token['name'], null);
        $this->success('API token revoked.');
    }

    private function fail(string $message): never
    {
        flash('error', $message);
        redirect('integrations');
    }

    private function success(string $message): never
    {
        flash('success', $message);
        redirect('integrations');
    }
}

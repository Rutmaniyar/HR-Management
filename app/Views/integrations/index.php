<?php partial('page_header', ['title' => 'Integrations', 'subtitle' => 'Connect approved systems through scoped API access and controlled data exports']); ?>

<?php if ($tokenOnce): ?>
    <div class="alert alert-warning" role="alert">
        <h2 class="h6">Copy this API token now</h2>
        <p>It is stored only as a one-way hash and cannot be displayed again.</p>
        <code class="user-select-all text-break"><?= e($tokenOnce) ?></code>
    </div>
<?php endif; ?>

<section class="panel mb-4">
    <h2 class="h5">Integration library</h2>
    <div class="feature-list">
        <?php foreach ($connectors as $connector): ?>
            <div class="feature-row px-0">
                <div class="feature-copy"><h3 class="h6 mb-0"><?= e($connector['name']) ?></h3><p class="mb-0"><?= e($connector['description']) ?></p></div>
                <?php if ($connector['status'] === 'available'): ?><span class="badge text-bg-success">Available</span><?php elseif ($connector['status'] === 'disabled'): ?><span class="badge text-bg-secondary">Disabled by feature control</span><?php else: ?><span class="badge text-bg-warning">Setup required</span><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Create API token</h2>
            <form method="post" action="<?= url('integrations/api-tokens') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="token-name">Token name</label><input class="form-control" id="token-name" name="name" maxlength="120" placeholder="Payroll export service" required></div>
                <fieldset><legend class="form-label">Scopes</legend><?php foreach ($scopes as $scope => $label): ?><div class="form-check"><input class="form-check-input" id="scope-<?= e(str_replace(':', '-', $scope)) ?>" type="checkbox" name="scopes[]" value="<?= e($scope) ?>"><label class="form-check-label" for="scope-<?= e(str_replace(':', '-', $scope)) ?>"><?= e($label) ?></label></div><?php endforeach; ?></fieldset>
                <div><label class="form-label" for="token-expiry">Expires at <span class="text-secondary">(defaults to 90 days)</span></label><input class="form-control" id="token-expiry" type="datetime-local" name="expires_at"><div class="form-text">Leave blank for 90 days. Replace the token before expiry, then revoke the old token.</div></div>
                <button class="btn btn-primary"><i class="bi bi-key" aria-hidden="true"></i> Create token</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel h-100">
            <h2 class="h5">API tokens</h2>
            <?php if (!$tokens): ?>
                <?php partial('empty_state', ['icon' => 'bi-key', 'title' => 'No API tokens', 'message' => 'Create a scoped token when an approved system needs access.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'API tokens',
                    'rows' => $tokens,
                    'columns' => [
                        ['label' => 'Name', 'render' => static fn ($row) => e($row['name']) . '<div class="small text-secondary"><code>' . e($row['token_prefix']) . '…</code></div>'],
                        ['label' => 'Scopes', 'render' => static fn ($row) => e(str_replace(',', ', ', $row['scopes']))],
                        ['label' => 'Expires', 'render' => static fn ($row) => e(!$row['expires_at'] ? 'Rotate legacy token' : $row['expires_at'] . (strtotime($row['expires_at']) <= time() ? ' · Expired' : (strtotime($row['expires_at']) < strtotime('+14 days') ? ' · Rotate soon' : '')))],
                        ['label' => 'Last used', 'render' => static fn ($row) => e($row['last_used_at'] ?: 'Never')],
                        ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge ' . ($row['revoked_at'] ? 'text-bg-secondary' : 'text-bg-success') . '">' . ($row['revoked_at'] ? 'Revoked' : 'Active') . '</span>'],
                        ['label' => '', 'srLabel' => 'Token actions', 'class' => 'text-end', 'render' => static function ($row) {
                            if ($row['revoked_at']) return '';
                            return '<form method="post" action="' . e(url('integrations/api-tokens/revoke')) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . e($row['id']) . '"><button class="btn btn-sm btn-outline-danger" data-confirm="Revoke API token ' . e($row['name']) . '? Connected systems will immediately lose access.">Revoke</button></form>';
                        }],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="panel">
    <h2 class="h5">Read-only API endpoints</h2>
    <p class="text-secondary">Send the token in an <code>Authorization: Bearer TOKEN</code> header. Responses are JSON and capped to protect shared-hosting resources.</p>
    <p>For full syncs, add <code>?limit=100</code>, then pass <code>&amp;cursor=</code> with the returned <code>next_cursor</code> until it is null. Maximum page sizes are 500 employees or 1,000 attendance or leave records.</p>
    <div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Read-only API endpoints</caption><thead><tr><th scope="col">Scope</th><th scope="col">Endpoint</th><th scope="col">Data</th></tr></thead><tbody><tr><td><code>employees:read</code></td><td><code><?= e(url('api/v1/employees')) ?></code></td><td>Employee directory</td></tr><tr><td><code>attendance:read</code></td><td><code><?= e(url('api/v1/attendance')) ?></code></td><td>Latest attendance records</td></tr><tr><td><code>leave:read</code></td><td><code><?= e(url('api/v1/leave')) ?></code></td><td>Latest leave requests</td></tr></tbody></table></div>
</section>

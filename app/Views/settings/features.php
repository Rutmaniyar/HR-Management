<?php
$actions = '<button class="btn btn-primary" type="submit" form="feature-control-form"><i class="bi bi-check2-circle" aria-hidden="true"></i> Save feature settings</button>';
partial('page_header', [
    'title' => 'Feature control',
    'subtitle' => 'Choose which OpenHR modules are available. Disabling a module hides it without deleting its data.',
    'actions' => $actions,
]);
?>

<div class="feature-summary panel" aria-label="Feature status summary">
    <div><strong><?= e((string) $counts['active']) ?></strong><span>Active</span></div>
    <div><strong><?= e((string) $counts['inactive']) ?></strong><span>Inactive</span></div>
    <div><strong><?= e((string) $counts['unavailable']) ?></strong><span>Setup required</span></div>
</div>

<form method="post" action="<?= url('feature-control') ?>" id="feature-control-form">
    <?= csrf_field() ?>
    <div class="alert alert-info" role="status" id="feature-preview" hidden></div>
    <?php foreach ($groups as $group => $features): ?>
        <section class="panel feature-group" aria-labelledby="feature-group-<?= e(strtolower(str_replace(' ', '-', $group))) ?>">
            <div class="panel-header">
                <h2 class="h5 mb-0" id="feature-group-<?= e(strtolower(str_replace(' ', '-', $group))) ?>"><?= e($group) ?></h2>
            </div>
            <div class="feature-list">
                <?php foreach ($features as $feature): ?>
                    <div class="feature-row" data-key="<?= e($feature['key']) ?>" data-label="<?= e($feature['label']) ?>" data-depends="<?= e(implode(',', $feature['depends'])) ?>" data-enabled="<?= (int) $feature['enabled'] ?>">
                        <div class="feature-copy">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <h3 class="h6 mb-0"><i class="bi <?= e($feature['icon']) ?>" aria-hidden="true"></i> <?= e($feature['label']) ?></h3>
                                <?php if ($feature['locked']): ?>
                                    <span class="badge text-bg-primary">Core</span>
                                <?php elseif (!$feature['available']): ?>
                                    <span class="badge text-bg-secondary"><?= e($feature['note'] ?? 'In progress') ?></span>
                                <?php elseif ($feature['enabled']): ?>
                                    <span class="badge text-bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge text-bg-light border text-dark">Inactive</span>
                                <?php endif; ?>
                            </div>
                            <p class="text-secondary mb-0"><?= e($feature['description']) ?></p>
                            <?php if ($feature['depends']): ?>
                                <small class="text-secondary">Requires <?= e(implode(', ', array_map(static fn (string $key): string => \App\Support\FeatureRegistry::definitions()[$key]['label'], $feature['depends']))) ?>.</small>
                            <?php endif; ?>
                            <?php if ($feature['locked']): ?>
                                <small class="text-secondary"><?= $feature['key'] === 'rtw' ? 'Manual evidence and check history remain available when automation is off.' : 'Other modules rely on these records.' ?></small>
                            <?php endif; ?>
                        </div>
                        <?php if ($feature['locked']): ?>
                            <span class="feature-state"><i class="bi bi-lock" aria-hidden="true"></i> Always on</span>
                        <?php elseif (!$feature['available']): ?>
                            <span class="feature-state"><i class="bi bi-dash-circle" aria-hidden="true"></i> Unavailable</span>
                        <?php else: ?>
                            <div class="form-check form-switch feature-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="feature-<?= e($feature['key']) ?>" name="features[]" value="<?= e($feature['key']) ?>" aria-describedby="impact-<?= e($feature['key']) ?>" <?= $feature['enabled'] ? 'checked' : '' ?>>
                                <label class="form-check-label" for="feature-<?= e($feature['key']) ?>">Enable <?= e($feature['label']) ?></label>
                                <div class="small" id="impact-<?= e($feature['key']) ?>"></div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <div class="alert alert-info" id="feature-review" hidden></div>
    <div class="d-flex justify-content-end gap-2">
        <button class="btn btn-outline-secondary" type="reset">Discard changes</button>
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i> Save feature settings</button>
    </div>
</form>
<script src="<?= asset('js/feature-preview.js') ?>" defer></script>

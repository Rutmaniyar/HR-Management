<?php partial('page_header', ['title' => 'Documents', 'subtitle' => 'Private employee files and expiry tracking']); ?>

<?php if (can('upload_documents')): ?>
<section class="panel mb-4">
    <h2 class="h5">Upload Document</h2>
    <form method="post" action="<?= url('documents') ?>" enctype="multipart/form-data" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-4"><label class="form-label">Employee</label><select class="form-select" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>" <?= (int)$employeeId === (int)$employee['id'] ? 'selected' : '' ?>><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Document type</label><select class="form-select" name="document_type_id" required><?php foreach ($documentTypes as $type): ?><option value="<?= e($type['id']) ?>"><?= e($type['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Visibility</label><select class="form-select" name="visibility"><?php foreach (($visibilityOptions ?? ['employee']) as $visibility): ?><option value="<?= e($visibility) ?>"><?= e(ucwords(str_replace('_', ' ', $visibility))) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Issue date</label><input class="form-control" type="date" name="issue_date"></div>
        <div class="col-md-3"><label class="form-label">Expiry date</label><input class="form-control" type="date" name="expiry_date"></div>
        <div class="col-md-6"><label class="form-label">File</label><input class="form-control" type="file" name="document" required></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-upload" aria-hidden="true"></i> Upload</button></div>
    </form>
</section>
<?php endif; ?>

<section class="panel">
    <?php partial('data_table', [
        'caption' => 'Employee documents',
        'rows' => $documents,
        'empty' => [
            'icon' => 'bi-file-earmark-lock',
            'title' => 'No documents uploaded',
            'message' => 'Upload required employee documents here, or seed demo data during installation to preview document workflows.',
        ],
        'columns' => [
            ['label' => 'Employee', 'render' => fn ($doc) => e($doc['legal_name']) . '<div class="small text-secondary">' . e($doc['employee_number']) . '</div>'],
            ['label' => 'Type', 'key' => 'document_type'],
            ['label' => 'File', 'key' => 'original_file_name'],
            ['label' => 'Size', 'render' => fn ($doc) => e(number_format(((int) $doc['file_size']) / 1024, 1)) . ' KB'],
            ['label' => 'Expiry', 'render' => function ($doc) {
                $badge = '';
                if ($doc['expiry_date'] && $doc['expiry_date'] < date('Y-m-d')) {
                    $badge = ' <span class="badge text-bg-danger">Expired</span>';
                } elseif ($doc['expiry_date'] && $doc['expiry_date'] <= date('Y-m-d', strtotime('+30 days'))) {
                    $badge = ' <span class="badge text-bg-warning">Soon</span>';
                }
                return e($doc['expiry_date']) . $badge;
            }],
            ['label' => 'Visibility', 'key' => 'visibility'],
            ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => function ($doc) {
                $html = '<div class="d-inline-flex gap-1"><a class="btn btn-sm btn-outline-primary" aria-label="Download document" href="' . e(url('documents/download?id=' . $doc['id'])) . '"><i class="bi bi-download" aria-hidden="true"></i></a>';
                if (can('manage_documents')) {
                    $html .= '<form method="post" action="' . e(url('documents/delete')) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . e($doc['id']) . '"><input type="hidden" name="reason" value="Deleted from documents page"><button class="btn btn-sm btn-outline-danger" aria-label="Delete document"><i class="bi bi-trash" aria-hidden="true"></i></button></form>';
                }
                return $html . '</div>';
            }],
        ],
    ]); ?>
</section>

<?php
// admin/documents.php

declare(strict_types=1);

/**
 * Admin: resume and CV documents.
 *   documents.php          the list
 *   documents.php?new=1    upload a new document
 *   documents.php?id=2     edit (and optionally replace the PDF)
 * Visitors view and download published documents through download.php.
 * Every change is a POST with a CSRF token; GET never changes anything.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];
$self    = 'admin/documents.php';

$defaults = ['doc_type' => 'resume', 'title' => '', 'description' => '', 'version_label' => '', 'status' => 'published'];
$form     = $defaults;
$errors   = [];
$formId   = max(0, (int) ($_GET['id'] ?? 0));
$showForm = isset($_GET['new']) || $formId > 0;
$current  = null;

if ($formId > 0) {
    $current = DocumentsAdmin::find($formId);
    if ($current === null) {
        Session::flash('error', 'That document was not found. It may have been deleted.');
        Auth::redirect($self);
    }
    foreach (array_keys($defaults) as $key) {
        $form[$key] = $current[$key] ?? $defaults[$key];
    }
}

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $redirect = null;

    if (Uploader::postTooLarge()) {
        $errors['_form'] = 'The file is bigger than this server accepts in one go (limit ' . (string) ini_get('post_max_size') . '). Choose a smaller PDF.';
        $showForm = true;
    } elseif (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    } else {
        $action  = (string) ($_POST['action'] ?? '');
        $id      = (int) ($_POST['id'] ?? 0);
        $targets = ['publish' => 'published', 'unpublish' => 'draft', 'archive' => 'archived', 'restore' => 'draft'];
        $verbs   = ['publish' => 'published', 'unpublish' => 'unpublished (it is a draft now)', 'archive' => 'archived', 'restore' => 'restored as a draft'];

        try {
            if ($action === 'save') {
                $editing  = $id > 0 ? $id : null;
                $existing = $editing !== null ? DocumentsAdmin::find($editing) : null;

                if ($editing !== null && $existing === null) {
                    Session::flash('error', 'That document no longer exists.');
                    $redirect = $self;
                } else {
                    $validated = DocumentsAdmin::validate($_POST);
                    $errors    = $validated['errors'];
                    $form      = array_merge($form, $validated['fields']);
                    $current   = $existing;
                    $formId    = $editing ?? 0;
                    $showForm  = true;

                    $files   = Uploader::normalize($_FILES['file'] ?? null);
                    $hasFile = $existing !== null && $existing['file_ok'];

                    if ($errors === [] && $files === [] && !$hasFile) {
                        $errors['file'] = $form['status'] === 'published' || $existing === null
                            ? 'Choose a PDF file to upload.'
                            : 'Choose a PDF file to upload.';
                    }

                    if ($errors === []) {
                        $mediaId = null;   // a media row created in this request
                        $created = null;

                        if ($files !== []) {
                            if ($existing !== null && !empty($existing['media_id']) && !empty($existing['stored_name'])) {
                                $problem = MediaLibrary::replace((int) $existing['media_id'], $files[0]);   // same media id, new content
                                if ($problem !== null) {
                                    $errors['file'] = $problem;
                                }
                            } else {
                                $result = Uploader::pdf($files[0], 'documents', true, $adminId);   // private: only download.php serves it
                                if ($result['ok']) {
                                    $mediaId = (int) $result['media_id'];
                                    $created = $mediaId;
                                } else {
                                    $errors['file'] = $result['error'];
                                }
                            }
                        }

                        if ($errors === []) {
                            try {
                                $savedId = DocumentsAdmin::save($editing, $form, $mediaId);
                                Session::flash('notice', 'Document “' . $form['title'] . '” saved.');
                                Activity::log($editing === null ? 'document_created' : 'document_updated', 'document', $savedId, ($editing === null ? 'Added' : 'Updated') . ' document “' . $form['title'] . '”');
                                $redirect = $self;
                            } catch (Throwable $e) {
                                error_log('admin/documents save: ' . $e->getMessage());
                                $errors['_form'] = 'The document could not be saved, so nothing was changed. Please try again.';
                                if ($created !== null) {
                                    try {
                                        Uploader::discard($created);
                                    } catch (Throwable) {
                                        // best effort
                                    }
                                }
                            }
                        }
                    }
                }
            } elseif (isset($targets[$action])) {
                $result = DocumentsAdmin::setStatus($id, $targets[$action]);
                if ($result['ok']) {
                    Session::flash('notice', '“' . $result['title'] . '” was ' . $verbs[$action] . '.');
                    Activity::log('document_' . $action, 'document', $id, ucfirst($action) . ' document “' . $result['title'] . '”');
                } else {
                    Session::flash('error', $result['error']);
                }
                $redirect = $self;
            } elseif ($action === 'move_up' || $action === 'move_down') {
                if (!DocumentsAdmin::move($id, $action === 'move_up' ? 'up' : 'down')) {
                    Session::flash('error', 'That document cannot be moved any further.');
                }
                $redirect = $self;
            } elseif ($action === 'delete') {
                $title = DocumentsAdmin::softDelete($id, $adminId);
                if ($title !== null) {
                    Session::flash('notice', '“' . $title . '” was moved to the recycle bin. It can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                    Activity::log('document_delete', 'document', $id, 'Deleted document “' . $title . '” (recycle bin)');
                } else {
                    Session::flash('error', 'That document no longer exists.');
                }
                $redirect = $self;
            } else {
                Session::flash('error', 'Unknown action.');
                $redirect = $self;
            }
        } catch (Throwable $e) {
            error_log('admin/documents: ' . $e->getMessage());
            Session::flash('error', 'That action could not be completed.');
            $redirect = $self;
        }
    }

    if ($redirect !== null) {
        Auth::redirect($redirect);
    }
}

$val  = static fn (string $key): string => (string) ($form[$key] ?? '');
$err  = static fn (string $key): string => isset($errors[$key]) ? '<div class="field-error" id="err-' . e($key) . '" role="alert">' . e($errors[$key]) . '</div>' : '';
$aria = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

$size = static fn (int $bytes): string => $bytes >= 1048576
    ? number_format($bytes / 1048576, 1) . ' MB'
    : max(1, (int) round($bytes / 1024)) . ' KB';

// =====================================================================
// The form
// =====================================================================
if ($showForm) {
    AdminLayout::begin($admin, $formId > 0 ? 'Edit document' : 'New document', 'documents.php');
    AdminLayout::heading(
        'Resume & CV',
        $formId > 0 ? 'Edit <em>document</em>' : 'New <em>document</em>',
        '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e(url($self)) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> All documents</a>'
    );
    ?>

<?php if ($errors !== []): ?>
    <div class="alert-pf alert-pf--error" role="alert">
        <strong><?= isset($errors['_form']) ? e($errors['_form']) : 'Please fix the highlighted fields.' ?></strong>
        <?php if (isset($errors['file'])): ?><br>The selected file was not kept, so please choose it again.<?php endif; ?>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" action="<?= e(url($self . ($formId > 0 ? '?id=' . $formId : '?new=1'))) ?>" class="pe-form" id="documentForm">
    <?= Session::csrfField() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $formId ?>">

    <div class="pe-layout">
        <div class="pe-main">
            <section class="card-pf pe-card" aria-labelledby="dc-basics">
                <h2 id="dc-basics" class="pe-card__title">Document <em>details</em></h2>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="field-label" for="dc-type">Type</label>
                        <select class="input-pf" id="dc-type" name="doc_type"<?= $aria('doc_type') ?>>
                            <?php foreach (DocumentsAdmin::TYPES as $key => $label): ?>
                                <option value="<?= e($key) ?>"<?= $val('doc_type') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $err('doc_type') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="dc-version">Version label <span class="field-hint">(optional, e.g. “2026”)</span></label>
                        <input class="input-pf" type="text" id="dc-version" name="version_label" value="<?= e($val('version_label')) ?>" maxlength="60"<?= $aria('version_label') ?>>
                        <?= $err('version_label') ?>
                    </div>
                </div>

                <div class="form-field">
                    <label class="field-label" for="dc-title">Title <span class="field-req">required</span></label>
                    <input class="input-pf" type="text" id="dc-title" name="title" value="<?= e($val('title')) ?>" maxlength="200" required<?= $aria('title') ?>>
                    <?= $err('title') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="dc-desc">Description <span class="field-hint">(optional, shown on the card)</span></label>
                    <input class="input-pf" type="text" id="dc-desc" name="description" value="<?= e($val('description')) ?>" maxlength="500"<?= $aria('description') ?>>
                    <?= $err('description') ?>
                </div>
            </section>

            <section class="card-pf pe-card" aria-labelledby="dc-file">
                <h2 id="dc-file" class="pe-card__title">PDF <em>file</em></h2>

                <?php if ($current !== null && !empty($current['stored_name'])): ?>
                    <p class="doc-file">
                        <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                        <strong><?= e((string) $current['original_name']) ?></strong>
                        <span class="text-muted-pf"><?= e($size((int) $current['file_size'])) ?></span>
                        <?php if ($current['file_ok']): ?>
                            <a href="<?= e(url('admin/media-file.php') . '?id=' . (int) $current['media_id']) ?>" target="_blank" rel="noopener"><i class="bi bi-eye" aria-hidden="true"></i> Preview</a>
                        <?php else: ?>
                            <span class="chip chip--sm chip--warn">File missing on the server</span>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>

                <div class="form-field">
                    <label class="field-label" for="dc-file-input"><?= $current !== null && !empty($current['stored_name']) ? 'Replace the PDF' : 'Upload the PDF' ?><?= $current === null ? ' <span class="field-req">required</span>' : '' ?></label>
                    <input class="input-pf" type="file" id="dc-file-input" name="file" accept="application/pdf"<?= $aria('file') ?>>
                    <p class="field-help">PDF only, up to 10 MB. Plain PDFs only: files that contain scripts or launch actions are rejected. A replaced file keeps the same public address.</p>
                    <?= $err('file') ?>
                </div>
            </section>
        </div>

        <aside class="pe-aside">
            <section class="card-pf pe-card" aria-labelledby="dc-pub">
                <h2 id="dc-pub" class="pe-card__title">Publishing</h2>
                <div class="form-field">
                    <label class="field-label" for="dc-status">Status</label>
                    <select class="input-pf" id="dc-status" name="status"<?= $aria('status') ?>>
                        <option value="published"<?= $val('status') === 'published' ? ' selected' : '' ?>>Published (visible, downloadable)</option>
                        <option value="draft"<?= $val('status') === 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                        <option value="archived"<?= $val('status') === 'archived' ? ' selected' : '' ?>>Archived (hidden)</option>
                    </select>
                    <?= $err('status') ?>
                </div>
                <p class="field-help">Published documents get a View and a Download button on your website. Anyone can use them.</p>
            </section>
        </aside>
    </div>

    <div class="pe-savebar">
        <button type="submit" class="btn-pf btn-pf-primary"><i class="bi bi-check2" aria-hidden="true"></i> Save</button>
        <a class="btn-pf btn-pf-outline" href="<?= e(url($self)) ?>">Cancel</a>
    </div>
</form>

    <?php
    AdminLayout::end();
    return;
}

// =====================================================================
// The list
// =====================================================================
$rows = DocumentsAdmin::all();

$groups = [];
foreach ($rows as $row) {
    $groups[(string) $row['doc_type']][] = (int) $row['id'];
}
$edge = static function (array $row) use ($groups): array {
    $ids = $groups[(string) $row['doc_type']] ?? [];
    return ['first' => ($ids[0] ?? 0) === (int) $row['id'], 'last' => ($ids !== [] ? end($ids) : 0) === (int) $row['id']];
};

/** One small POST form with an icon button. */
$btn = static function (string $action, int $id, string $icon, string $label, array $opts = []) use ($self): string {
    $confirm = (string) ($opts['confirm'] ?? '');
    return '<form method="post" action="' . e(url($self)) . '" class="act-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . Session::csrfField()
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($action) . '">'
        . '<button type="submit" class="act-btn ' . e((string) ($opts['class'] ?? '')) . '" title="' . e($label) . '" aria-label="' . e($label) . '"'
        . (!empty($opts['disabled']) ? ' disabled' : '') . '><i class="bi ' . e($icon) . '" aria-hidden="true"></i></button></form>';
};

AdminLayout::begin($admin, 'Resume & CV', 'documents.php');
AdminLayout::heading(
    'Content',
    'Resume &amp; <em>CV</em>',
    '<a class="btn-pf btn-pf-primary" href="' . e(url($self . '?new=1')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> New document</a>'
);

if ($rows === []) {
    echo '<div class="adm-emptybox card-pf"><i class="bi bi-file-earmark-person" aria-hidden="true"></i><p class="lead">No documents yet.</p>'
        . '<a class="btn-pf btn-pf-primary" href="' . e(url($self . '?new=1')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> Upload your resume</a></div>';
} else {
    ?>
<div class="adm-table-wrap card-pf">
    <table class="adm-table">
        <thead>
            <tr>
                <th scope="col">Document</th>
                <th scope="col">File</th>
                <th scope="col">Status</th>
                <th scope="col">Downloads</th>
                <th scope="col">Updated</th>
                <th scope="col"><span class="visually-hidden">Actions</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <?php
            $id        = (int) $row['id'];
            $rowStat   = (string) $row['status'];
            $editLink  = url($self) . '?id=' . $id;
            $e         = $edge($row);
            $updatedTs = strtotime((string) $row['updated_at']);
            $publicUrl = url('download.php') . '?id=' . $id;
            ?>
            <tr>
                <td data-label="Document">
                    <a class="proj-cell__title" href="<?= e($editLink) ?>"><?= e((string) $row['title']) ?></a>
                    <span class="chip chip--sm"><?= e(DocumentsAdmin::TYPES[(string) $row['doc_type']] ?? 'Document') ?></span>
                    <?php if (!empty($row['version_label'])): ?><small class="sk-note"><?= e((string) $row['version_label']) ?></small><?php endif; ?>
                </td>
                <td data-label="File" class="adm-nowrap">
                    <?php if ($row['file_ok']): ?>
                        <a href="<?= e(url('admin/media-file.php') . '?id=' . (int) $row['media_id']) ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Preview</a>
                        <small class="sk-note"><?= e($size((int) $row['file_size'])) ?></small>
                    <?php else: ?>
                        <span class="chip chip--sm chip--warn">No file</span>
                    <?php endif; ?>
                </td>
                <td data-label="Status"><span class="badge-status badge-status--<?= e($rowStat) ?>"><?= e(ucfirst($rowStat)) ?></span></td>
                <td data-label="Downloads" class="adm-nowrap"><i class="bi bi-download" aria-hidden="true"></i> <?= e((int) $row['download_count']) ?></td>
                <td data-label="Updated" class="adm-nowrap"><?= $updatedTs ? e(date('M j, Y', $updatedTs)) : '—' ?></td>
                <td data-label="Actions">
                    <div class="adm-actions">
                        <a class="act-btn" href="<?= e($editLink) ?>" title="Edit or replace the PDF" aria-label="Edit <?= e((string) $row['title']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                        <?php if ($rowStat === 'published' && $row['file_ok']): ?>
                            <a class="act-btn" href="<?= e($publicUrl) ?>" target="_blank" rel="noopener" title="Open the public link" aria-label="Open the public link of <?= e((string) $row['title']) ?>"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                        <?php endif; ?>
                        <?= $btn('move_up', $id, 'bi-arrow-up', 'Move up', ['disabled' => $e['first']]) ?>
                        <?= $btn('move_down', $id, 'bi-arrow-down', 'Move down', ['disabled' => $e['last']]) ?>
                        <?php if ($rowStat === 'draft'): ?>
                            <?= $btn('publish', $id, 'bi-eye', 'Publish') ?>
                        <?php elseif ($rowStat === 'published'): ?>
                            <?= $btn('unpublish', $id, 'bi-eye-slash', 'Unpublish (make a draft)') ?>
                        <?php else: ?>
                            <?= $btn('restore', $id, 'bi-arrow-counterclockwise', 'Restore as a draft') ?>
                        <?php endif; ?>
                        <?php if ($rowStat !== 'archived'): ?><?= $btn('archive', $id, 'bi-archive', 'Archive') ?><?php endif; ?>
                        <?= $btn('delete', $id, 'bi-trash3', 'Delete', ['class' => 'is-danger', 'confirm' => 'Delete “' . $row['title'] . '”? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.']) ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Visitors see published documents only (the Resume first) and can view or download them from the Resume &amp; CV section. Downloads are counted when someone presses Download.</p>
    <?php
}

AdminLayout::end();
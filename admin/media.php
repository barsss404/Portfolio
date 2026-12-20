<?php
// admin/media.php

declare(strict_types=1);

/**
 * Admin: media library. Upload images and PDFs, search and filter, edit alt text,
 * move between folders, replace a file, and delete unused files (30-day recycle bin).
 * Every change is a POST with a CSRF token.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

// ---------- Filters ----------
$q      = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$folder = isset($_GET['folder']) && $_GET['folder'] !== '' ? Uploader::folder((string) $_GET['folder']) : '';
$type   = in_array((string) ($_GET['type'] ?? ''), ['image', 'pdf'], true) ? (string) $_GET['type'] : '';
$usage  = in_array((string) ($_GET['usage'] ?? ''), ['used', 'unused'], true) ? (string) $_GET['usage'] : '';
$page   = max(1, (int) ($_GET['page'] ?? 1));

$buildQuery = static function (array $extra = []) use ($q, $folder, $type, $usage, $page): string {
    $params = array_filter(
        array_merge(['q' => $q, 'folder' => $folder, 'type' => $type, 'usage' => $usage, 'page' => $page > 1 ? (string) $page : ''], $extra),
        static fn (string $value): bool => $value !== ''
    );
    return $params !== [] ? '?' . http_build_query($params) : '';
};
$self = 'admin/media.php' . $buildQuery();

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (Uploader::postTooLarge()) {
        Session::flash('error', 'The files are bigger than this server accepts in one go (limit ' . (string) ini_get('post_max_size') . '). Upload fewer or smaller files.');
        Auth::redirect($self);
    }
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);

    try {
        if ($action === 'upload') {
            $files = Uploader::normalize($_FILES['files'] ?? null);
            if ($files === []) {
                Session::flash('error', 'Choose at least one file to upload.');
            } else {
                $choice  = (string) ($_POST['folder_choice'] ?? 'general');
                $target  = Uploader::folder($choice === '__new' ? (string) ($_POST['folder_new'] ?? '') : $choice);
                $private = (($_POST['visibility'] ?? 'public') === 'private');
                $result  = MediaLibrary::upload($files, $target, $private, $adminId);

                if ($result['done'] > 0) {
                    Session::flash('notice', $result['done'] . ' file' . ($result['done'] === 1 ? '' : 's') . ' uploaded to “' . $target . '”.');
                    Activity::log('media_upload', 'media', null, 'Uploaded ' . $result['done'] . ' file(s) to “' . $target . '”');
                }
                if ($result['errors'] !== []) {
                    $shown = array_slice($result['errors'], 0, 3);
                    $more  = count($result['errors']) - count($shown);
                    Session::flash('error', implode(' · ', $shown) . ($more > 0 ? ' · and ' . $more . ' more problem' . ($more === 1 ? '' : 's') . '.' : ''));
                }
            }
        } elseif ($action === 'alt') {
            MediaLibrary::updateAlt($id, (string) ($_POST['alt'] ?? ''));
            Session::flash('notice', 'Alt text saved.');
            Activity::log('media_alt', 'media', $id, 'Updated alt text');
        } elseif ($action === 'move') {
            $problem = MediaLibrary::move($id, (string) ($_POST['folder'] ?? ''));
            if ($problem === null) {
                Session::flash('notice', 'File moved.');
                Activity::log('media_move', 'media', $id, 'Moved to another folder');
            } else {
                Session::flash('error', $problem);
            }
        } elseif ($action === 'replace') {
            $files = Uploader::normalize($_FILES['file'] ?? null);
            if ($files === []) {
                Session::flash('error', 'Choose the new file first.');
            } else {
                $problem = MediaLibrary::replace($id, $files[0]);
                if ($problem === null) {
                    Session::flash('notice', 'File replaced. Everything that uses it now shows the new version.');
                    Activity::log('media_replace', 'media', $id, 'Replaced the file');
                } else {
                    Session::flash('error', $problem);
                }
            }
        } elseif ($action === 'delete') {
            $problem = MediaLibrary::softDelete($id, $adminId);
            if ($problem === null) {
                Session::flash('notice', 'File moved to the recycle bin. It can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                Activity::log('media_delete', 'media', $id, 'Deleted a file (recycle bin)');
            } else {
                Session::flash('error', $problem);
            }
        } else {
            Session::flash('error', 'Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('admin/media: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
    }

    Auth::redirect($self);
}

// ---------- Data ----------
$result  = MediaLibrary::search($q, $folder, $type, $usage, $page);
$rows    = $result['rows'];
$folders = MediaLibrary::folders();
$filtered = ($q !== '' || $folder !== '' || $type !== '' || $usage !== '');

$size = static fn (int $bytes): string => $bytes >= 1048576
    ? number_format($bytes / 1048576, 1) . ' MB'
    : max(1, (int) round($bytes / 1024)) . ' KB';

$formStart = static fn (string $action, int $id, string $extra = ''): string =>
    '<form method="post" action="' . e(url($self)) . '" class="media-form"' . $extra . '>' . Session::csrfField()
    . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id" value="' . $id . '">';

AdminLayout::begin($admin, 'Media library', 'media.php');
AdminLayout::heading('Content', 'Media <em>library</em>');
?>

<section class="card-pf media-upload" aria-labelledby="mu-title">
    <h2 id="mu-title" class="pe-card__title">Upload <em>files</em></h2>
    <form method="post" enctype="multipart/form-data" action="<?= e(url($self)) ?>" class="media-upload__form" data-media-upload>
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="upload">

        <div class="form-field media-upload__files">
            <label class="field-label" for="mu-files">Files</label>
            <input class="input-pf" type="file" id="mu-files" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" required>
            <p class="field-help"><?= e(Uploader::limitsHint()) ?> Up to <?= e(MediaLibrary::MAX_PER_BATCH) ?> files at once.</p>
            <ul class="file-names" id="muNames" aria-live="polite"></ul>
        </div>

        <div class="form-field">
            <label class="field-label" for="mu-folder">Folder</label>
            <select class="input-pf" id="mu-folder" name="folder_choice">
                <?php foreach ($folders as $name): ?>
                    <option value="<?= e($name) ?>"<?= $name === 'general' ? ' selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
                <option value="__new">+ New folder…</option>
            </select>
            <input class="input-pf media-upload__new" type="text" id="mu-new" name="folder_new" maxlength="40" placeholder="new-folder-name" aria-label="New folder name" hidden>
        </div>

        <fieldset class="form-field media-upload__vis">
            <legend class="field-label">PDF visibility</legend>
            <label class="check-inline"><input type="radio" name="visibility" value="public" checked> Public (certificates, shown on the site)</label>
            <label class="check-inline"><input type="radio" name="visibility" value="private"> Private (resume/CV: only served through the download page)</label>
            <p class="field-help">Images are always public.</p>
        </fieldset>

        <div><button type="submit" class="btn-pf btn-pf-primary"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i> Upload</button></div>
    </form>
</section>

<form class="adm-toolbar" method="get" action="<?= e(url('admin/media.php')) ?>">
    <div class="adm-toolbar__search">
        <label class="visually-hidden" for="mq">Search files</label>
        <input class="input-pf" type="search" id="mq" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Search file name or alt text">
    </div>
    <div>
        <label class="visually-hidden" for="mfolder">Folder</label>
        <select class="input-pf" id="mfolder" name="folder">
            <option value="">All folders</option>
            <?php foreach ($folders as $name): ?>
                <option value="<?= e($name) ?>"<?= $name === $folder ? ' selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="visually-hidden" for="mtype">Type</label>
        <select class="input-pf" id="mtype" name="type">
            <option value="">Images &amp; PDFs</option>
            <option value="image"<?= $type === 'image' ? ' selected' : '' ?>>Images only</option>
            <option value="pdf"<?= $type === 'pdf' ? ' selected' : '' ?>>PDFs only</option>
        </select>
    </div>
    <div>
        <label class="visually-hidden" for="musage">Usage</label>
        <select class="input-pf" id="musage" name="usage">
            <option value="">Used &amp; unused</option>
            <option value="used"<?= $usage === 'used' ? ' selected' : '' ?>>Used</option>
            <option value="unused"<?= $usage === 'unused' ? ' selected' : '' ?>>Unused</option>
        </select>
    </div>
    <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-search" aria-hidden="true"></i> Filter</button>
    <?php if ($filtered): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('admin/media.php')) ?>">Clear</a><?php endif; ?>
</form>

<p class="adm-note"><?= e($result['total']) ?> file<?= $result['total'] === 1 ? '' : 's' ?><?= $filtered ? ' match' : '' ?>. A file that is used anywhere cannot be deleted. Unused files can be deleted safely.</p>

<?php if ($rows === []): ?>
    <div class="adm-emptybox card-pf">
        <i class="bi bi-images" aria-hidden="true"></i>
        <p class="lead"><?= $filtered ? 'No files match these filters.' : 'Your library is empty. Upload your first file above.' ?></p>
    </div>
<?php else: ?>
    <ul class="media-grid">
        <?php foreach ($rows as $row): ?>
            <?php
            $id        = (int) $row['id'];
            $isImage   = str_starts_with((string) $row['mime_type'], 'image/');
            $isPrivate = $row['visibility'] === 'private';
            $exists    = Uploader::path($row) !== null;
            $used      = (int) $row['used_count'];
            $viewUrl   = !$exists ? null : ($isPrivate ? url('admin/media-file.php') . '?id=' . $id : Media::url($row));
            $publicUrl = (!$isPrivate && $viewUrl !== null) ? $viewUrl : null;
            ?>
            <li class="card-pf media-card">
                <div class="media-card__preview">
                    <?php if ($isImage && $viewUrl !== null): ?>
                        <a href="<?= e($viewUrl) ?>" target="_blank" rel="noopener" aria-label="Open <?= e((string) $row['original_name']) ?> in a new tab">
                            <img src="<?= e($viewUrl) ?>" alt="<?= e((string) ($row['alt_text'] ?? '')) ?>" loading="lazy">
                        </a>
                    <?php elseif (!$isImage && $viewUrl !== null): ?>
                        <a class="media-card__pdf" href="<?= e($viewUrl) ?>" target="_blank" rel="noopener" aria-label="Open <?= e((string) $row['original_name']) ?>">
                            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><span>PDF</span>
                        </a>
                    <?php else: ?>
                        <span class="media-card__missing"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> File missing on the server</span>
                    <?php endif; ?>
                </div>

                <div class="media-card__body">
                    <p class="media-card__name" title="<?= e((string) $row['original_name']) ?>"><?= e((string) $row['original_name']) ?></p>
                    <p class="media-card__meta">
                        <?= e($size((int) $row['file_size'])) ?>
                        <?php if ($row['width'] !== null): ?> · <?= e((int) $row['width']) ?>×<?= e((int) $row['height']) ?><?php endif; ?>
                    </p>
                    <p class="media-card__badges">
                        <span class="chip chip--sm"><i class="bi bi-folder2" aria-hidden="true"></i> <?= e((string) $row['folder']) ?></span>
                        <span class="chip chip--sm"><i class="bi <?= $isPrivate ? 'bi-lock' : 'bi-globe2' ?>" aria-hidden="true"></i> <?= $isPrivate ? 'Private' : 'Public' ?></span>
                        <?php if ($used > 0): ?>
                            <span class="chip chip--sm chip--solid">Used in <?= e($used) ?></span>
                        <?php else: ?>
                            <span class="chip chip--sm">Unused</span>
                        <?php endif; ?>
                    </p>

                    <details class="media-manage">
                        <summary>Manage</summary>
                        <div class="media-manage__body">
                            <?php if ($publicUrl !== null): ?>
                                <label class="field-label" for="url-<?= $id ?>">Public address</label>
                                <input class="input-pf" type="text" id="url-<?= $id ?>" value="<?= e($publicUrl) ?>" readonly data-select>
                            <?php endif; ?>

                            <?php $usageList = $used > 0 ? MediaLibrary::usage($id) : []; ?>
                            <?php if ($usageList !== []): ?>
                                <p class="field-label">Used in</p>
                                <ul class="media-usage">
                                    <?php foreach ($usageList as $place): ?>
                                        <?php $pageUrl = AdminLayout::pageUrl((string) strtok($place['page'], '?')); ?>
                                        <li><?php if ($pageUrl !== null): ?><a href="<?= e(url('admin/' . $place['page'])) ?>"><?= e($place['label']) ?></a><?php else: ?><?= e($place['label']) ?><?php endif; ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>

                            <?php if ($isImage): ?>
                                <?= $formStart('alt', $id) ?>
                                    <label class="field-label" for="alt-<?= $id ?>">Alt text <span class="field-hint">(describes the picture for screen readers)</span></label>
                                    <input class="input-pf" type="text" id="alt-<?= $id ?>" name="alt" value="<?= e((string) ($row['alt_text'] ?? '')) ?>" maxlength="255">
                                    <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Save alt text</button>
                                </form>
                            <?php endif; ?>

                            <?= $formStart('move', $id) ?>
                                <label class="field-label" for="mv-<?= $id ?>">Move to folder</label>
                                <input class="input-pf" type="text" id="mv-<?= $id ?>" name="folder" value="<?= e((string) $row['folder']) ?>" list="folderList" maxlength="40" required>
                                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Move</button>
                            </form>

                            <form method="post" enctype="multipart/form-data" action="<?= e(url($self)) ?>" class="media-form">
                                <?= Session::csrfField() ?>
                                <input type="hidden" name="action" value="replace"><input type="hidden" name="id" value="<?= $id ?>">
                                <label class="field-label" for="rp-<?= $id ?>">Replace the file <span class="field-hint">(same address, new content)</span></label>
                                <input class="input-pf" type="file" id="rp-<?= $id ?>" name="file" accept="<?= $isImage ? 'image/jpeg,image/png,image/webp' : 'application/pdf' ?>" required>
                                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Replace</button>
                            </form>

                            <?= $formStart('delete', $id, ' data-confirm="Delete this file? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days."') ?>
                                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm media-delete"<?= $used > 0 ? ' disabled' : '' ?>><i class="bi bi-trash3" aria-hidden="true"></i> Delete</button>
                                <?php if ($used > 0): ?><span class="field-help">Still in use, so it cannot be deleted.</span><?php endif; ?>
                            </form>
                        </div>
                    </details>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>

    <datalist id="folderList">
        <?php foreach ($folders as $name): ?><option value="<?= e($name) ?>"></option><?php endforeach; ?>
    </datalist>

    <?php if ($result['pages'] > 1): ?>
        <nav class="adm-pager" aria-label="Pages">
            <?php if ($result['page'] > 1): ?>
                <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('admin/media.php') . $buildQuery(['page' => (string) ($result['page'] - 1)])) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Newer</a>
            <?php endif; ?>
            <span class="adm-pager__info">Page <?= e($result['page']) ?> of <?= e($result['pages']) ?></span>
            <?php if ($result['page'] < $result['pages']): ?>
                <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('admin/media.php') . $buildQuery(['page' => (string) ($result['page'] + 1)])) ?>">Older <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php
AdminLayout::end(['js/admin-media.js']);
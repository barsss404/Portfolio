<?php
// includes/section-resume.php

declare(strict_types=1);

/**
 * Resume & CV Center. Loaded by index.php (variables are prefixed "res").
 */

if (!defined('BASE_PATH')) {
    exit;
}

$resBlock   = Content::block('resume');
$resEyebrow = (string) ($resBlock['subtitle'] ?? '') !== '' ? (string) $resBlock['subtitle'] : 'Resume & CV';
$resTitle   = Content::heading((string) ($resBlock['title'] ?? 'Resume & *CV*'));
$resIntro   = (string) ($resBlock['body'] ?? '');

$resTypes = ['resume' => 'Resume', 'cv' => 'Curriculum Vitae'];
$resDocs  = [];

try {
    $resRows = Database::fetchAll(
        "SELECT d.id, d.doc_type, d.title, d.description, d.version_label, d.updated_at, m.stored_name
           FROM documents d
           JOIN media m ON m.id = d.media_id
          WHERE d.status = 'published' AND d.deleted_at IS NULL AND m.deleted_at IS NULL
          ORDER BY (d.doc_type = 'resume') DESC, d.sort_order, d.id"
    );
    foreach ($resRows as $resRow) {
        $resPath = BASE_PATH . '/storage/private/documents/' . basename((string) $resRow['stored_name']);
        if (!is_file($resPath)) {
            continue;   // published but the file is missing: never show a broken button
        }
        $resBytes = (int) filesize($resPath);
        $resRow['size_label'] = $resBytes >= 1048576
            ? number_format($resBytes / 1048576, 1) . ' MB'
            : max(1, (int) round($resBytes / 1024)) . ' KB';

        $resRow['updated_label'] = '';
        if (!empty($resRow['updated_at'])) {
            try {
                $resRow['updated_label'] = (new DateTimeImmutable((string) $resRow['updated_at']))->format('F Y');
            } catch (Throwable) {
                $resRow['updated_label'] = '';
            }
        }
        $resDocs[] = $resRow;
    }
} catch (Throwable) {
    $resDocs = [];
}
?>
<section id="resume" class="section resume" aria-labelledby="resume-title">
    <div class="wrap">
        <div class="section-head reveal">
            <span class="eyebrow"><?= e($resEyebrow) ?></span>
            <h2 id="resume-title"><?= $resTitle ?></h2>
            <?php if ($resIntro !== ''): ?>
                <p class="lead"><?= e($resIntro) ?></p>
            <?php endif; ?>
        </div>

        <?php if ($resDocs): ?>
            <div class="doc-grid">
                <?php foreach ($resDocs as $resDoc): ?>
                    <?php
                    $resViewUrl = url('download.php') . '?id=' . (int) $resDoc['id'];
                    $resSaveUrl = $resViewUrl . '&download=1';
                    $resMeta    = array_filter([
                        'PDF',
                        (string) $resDoc['size_label'],
                        $resDoc['updated_label'] !== '' ? 'Updated ' . $resDoc['updated_label'] : '',
                        (string) ($resDoc['version_label'] ?? ''),
                    ], static fn (string $part): bool => $part !== '');
                    ?>
                    <article class="card-pf doc-card reveal">
                        <span class="doc-card__icon" aria-hidden="true"><i class="bi bi-file-earmark-pdf"></i></span>
                        <div class="doc-card__body">
                            <span class="chip"><?= e($resTypes[(string) $resDoc['doc_type']] ?? 'Document') ?></span>
                            <h3><?= e((string) $resDoc['title']) ?></h3>
                            <?php if (!empty($resDoc['description'])): ?>
                                <p class="text-muted-pf"><?= e((string) $resDoc['description']) ?></p>
                            <?php endif; ?>
                            <p class="doc-card__meta"><?= e(implode(' · ', $resMeta)) ?></p>
                            <div class="doc-card__actions">
                                <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($resViewUrl) ?>" target="_blank" rel="noopener">
                                    <i class="bi bi-eye" aria-hidden="true"></i> View
                                </a>
                                <a class="btn-pf btn-pf-primary btn-pf-sm" href="<?= e($resSaveUrl) ?>">
                                    <i class="bi bi-download" aria-hidden="true"></i> Download
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="proj-empty reveal">
                <i class="bi bi-file-earmark-person" aria-hidden="true"></i>
                <p class="lead mb-0">My resume and CV will be available here soon.</p>
                <?php if (Site::sectionAvailable('contact')): ?>
                    <a class="btn-pf btn-pf-outline btn-pf-sm" href="#contact">Contact me in the meantime</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
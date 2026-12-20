<?php
// includes/section-experience.php

declare(strict_types=1);

/**
 * Experience: employment timeline (first 4 roles, the rest behind a button) + freelance cards.
 * No built-in texts: headings come only from Settings -> Homepage text; empty fields are simply not shown.
 */

if (!defined('BASE_PATH')) {
    exit;
}

$expBlock   = Content::block('experience');
$expEyebrow = trim((string) ($expBlock['subtitle'] ?? ''));
$expTitle   = trim((string) ($expBlock['title'] ?? '')) !== '' ? Content::heading((string) $expBlock['title']) : '';
$expIntro   = trim((string) ($expBlock['body'] ?? ''));

$expFreeBlock = Content::block('freelance');
$expFreeTitle = trim((string) ($expFreeBlock['title'] ?? '')) !== '' ? Content::heading((string) $expFreeBlock['title']) : '';

$expEmployment = [];
$expFreelance  = [];

try {
    $expRows = Database::fetchAll(
        "SELECT id, entry_type, position_title, organization, employment_type, location, date_label, is_current, summary
           FROM experiences
          WHERE status = 'published' AND deleted_at IS NULL
          ORDER BY sort_order, id"
    );

    $expHighlights = [];
    foreach (Database::fetchAll(
        "SELECT h.experience_id, h.body
           FROM experience_highlights h
           JOIN experiences x ON x.id = h.experience_id
          WHERE x.status = 'published' AND x.deleted_at IS NULL
          ORDER BY h.sort_order, h.id"
    ) as $expHl) {
        $expHighlights[(int) $expHl['experience_id']][] = (string) $expHl['body'];
    }

    foreach ($expRows as $expRow) {
        $expRow['highlights'] = $expHighlights[(int) $expRow['id']] ?? [];
        if ($expRow['entry_type'] === 'freelance') {
            $expFreelance[] = $expRow;
        } else {
            $expEmployment[] = $expRow;
        }
    }
} catch (Throwable) {
    $expEmployment = [];
    $expFreelance  = [];
}

if (!$expEmployment && !$expFreelance && !is_debug()) {
    return;
}

$expLimit = 4;   // roles shown before "Show earlier roles"

/** The summary + bullets of an entry, limited in height with a "See more" button (empty string if there is nothing). */
$expBody = static function (array $item): string {
    $html = '';
    if (trim((string) ($item['summary'] ?? '')) !== '') {
        $html .= '<p class="tl-summary">' . nl2br(e((string) $item['summary']), false) . '</p>';
    }
    if ($item['highlights']) {
        $html .= '<ul class="tl-list">';
        foreach ($item['highlights'] as $point) {
            $html .= '<li>' . e($point) . '</li>';
        }
        $html .= '</ul>';
    }
    if ($html === '') {
        return '';
    }
    return '<div class="clamp" data-clamp><div class="clamp__body">' . $html . '</div>'
        . '<button type="button" class="clamp__btn" hidden aria-expanded="false">See more</button></div>';
};
?>
<section id="experience" class="section experience" aria-label="Experience">
    <div class="wrap">
        <?php if ($expEyebrow !== '' || $expTitle !== '' || $expIntro !== ''): ?>
            <div class="section-head reveal">
                <?php if ($expEyebrow !== ''): ?><span class="eyebrow"><?= e($expEyebrow) ?></span><?php endif; ?>
                <?php if ($expTitle !== ''): ?><h2><?= $expTitle ?></h2><?php endif; ?>
                <?php if ($expIntro !== ''): ?><p class="lead"><?= e($expIntro) ?></p><?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($expEmployment): ?>
            <ol class="timeline">
                <?php foreach ($expEmployment as $expIndex => $expItem): ?>
                    <?php $expCurrent = (int) $expItem['is_current'] === 1; $expHidden = $expIndex >= $expLimit; ?>
                    <li class="tl-item<?= $expCurrent ? ' is-current' : '' ?> reveal"<?= $expHidden ? ' data-more-role hidden' : '' ?>>
                        <div class="tl-when">
                            <?php if ($expCurrent): ?>
                                <span class="tl-current"><span class="status-dot" aria-hidden="true"></span> Current</span>
                            <?php endif; ?>
                            <?php if (!empty($expItem['date_label'])): ?>
                                <span class="tl-date"><?= e((string) $expItem['date_label']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="tl-node" aria-hidden="true"></div>

                        <div class="tl-card card-pf">
                            <h3><?= e((string) $expItem['position_title']) ?></h3>
                            <?php if (!empty($expItem['organization'])): ?>
                                <p class="tl-org"><?= e((string) $expItem['organization']) ?></p>
                            <?php endif; ?>

                            <?php if (!empty($expItem['employment_type']) || !empty($expItem['location'])): ?>
                                <div class="tl-meta">
                                    <?php if (!empty($expItem['employment_type'])): ?>
                                        <span class="chip"><?= e((string) $expItem['employment_type']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($expItem['location'])): ?>
                                        <span class="chip"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e((string) $expItem['location']) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?= $expBody($expItem) ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>

            <?php if (count($expEmployment) > $expLimit): ?>
                <?php $expExtra = count($expEmployment) - $expLimit; ?>
                <div class="tl-more">
                    <button type="button" class="btn-pf btn-pf-outline btn-pf-sm" data-roles-more aria-expanded="false">
                        Show <?= e($expExtra) ?> earlier role<?= $expExtra === 1 ? '' : 's' ?>
                    </button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($expFreelance): ?>
            <div class="free">
                <?php if ($expFreeTitle !== '' || Site::sectionAvailable('projects')): ?>
                    <div class="free__head reveal">
                        <?php if ($expFreeTitle !== ''): ?><h3><?= $expFreeTitle ?></h3><?php endif; ?>
                        <?php if (Site::sectionAvailable('projects')): ?>
                            <a class="btn-pf btn-pf-outline btn-pf-sm" href="#projects">See projects <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="free__grid">
                    <?php foreach ($expFreelance as $expFree): ?>
                        <article class="free-card card-pf reveal">
                            <span class="free-card__icon" aria-hidden="true"><i class="bi bi-code-slash"></i></span>
                            <h4><?= e((string) $expFree['position_title']) ?></h4>
                            <?php if (!empty($expFree['employment_type']) || !empty($expFree['date_label']) || !empty($expFree['organization'])): ?>
                                <div class="tl-meta">
                                    <?php if (!empty($expFree['employment_type'])): ?><span class="chip"><?= e((string) $expFree['employment_type']) ?></span><?php endif; ?>
                                    <?php if (!empty($expFree['date_label'])): ?><span class="chip"><?= e((string) $expFree['date_label']) ?></span><?php endif; ?>
                                    <?php if (!empty($expFree['organization'])): ?><span class="chip"><?= e((string) $expFree['organization']) ?></span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?= $expBody($expFree) ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
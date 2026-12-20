<?php
// includes/section-achievements.php

declare(strict_types=1);

/**
 * Achievements: up to 2 featured "spotlight" cards, then a slider (auto-scrolls, pauses on touch)
 * whose cards open a details window. No built-in texts, no "to be added" notes.
 */

if (!defined('BASE_PATH')) {
    exit;
}

$achBlock   = Content::block('achievements');
$achEyebrow = trim((string) ($achBlock['subtitle'] ?? ''));
$achTitle   = trim((string) ($achBlock['title'] ?? '')) !== '' ? Content::heading((string) $achBlock['title']) : '';
$achIntro   = trim((string) ($achBlock['body'] ?? ''));

$achRows   = [];
$achAttach = [];

try {
    $achRows = Database::fetchAll(
        "SELECT a.id, a.title, a.award_label, a.organizer, a.event_name, a.location, a.description,
                a.date_received, a.date_label, a.verification_url, a.is_featured,
                c.name AS cat_name, c.slug AS cat_slug
           FROM achievements a
           LEFT JOIN achievement_categories c ON c.id = a.category_id
          WHERE a.status = 'published' AND a.deleted_at IS NULL
          ORDER BY a.is_featured DESC, a.sort_order, a.id"
    );
    foreach (Database::fetchAll(
        "SELECT t.achievement_id, t.attachment_type, t.caption,
                m.stored_name, m.folder, m.visibility, m.mime_type, m.alt_text
           FROM achievement_attachments t
           JOIN media m ON m.id = t.media_id
           JOIN achievements x ON x.id = t.achievement_id
          WHERE t.is_public = 1 AND m.deleted_at IS NULL AND m.visibility = 'public'
            AND x.status = 'published' AND x.deleted_at IS NULL
          ORDER BY t.sort_order, t.id"
    ) as $achAttRow) {
        $achAttach[(int) $achAttRow['achievement_id']][] = $achAttRow;
    }
} catch (Throwable) {
    $achRows = [];
}

if (!$achRows && !is_debug()) {
    return;
}

$achFormatDate = static function (?string $date, ?string $label): string {
    if ($label !== null && $label !== '') {
        return $label;
    }
    if ($date !== null && $date !== '') {
        $d = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $d ? $d->format('F j, Y') : '';
    }
    return '';
};

/** Main certificate image, extra photos, documents and the shown date of one achievement. */
$achBuild = static function (array $item) use ($achAttach, $achFormatDate): array {
    $id     = (int) $item['id'];
    $images = [];
    $docs   = [];

    foreach ($achAttach[$id] ?? [] as $att) {
        $attUrl = Media::url($att);
        if ($attUrl === null) {
            continue;
        }
        $att['url'] = $attUrl;
        if (Media::isImage($att)) {
            $images[] = $att;
        } else {
            $docs[] = $att;
        }
    }

    $main = null;
    foreach ($images as $i => $img) {
        if ($img['attachment_type'] === 'certificate_image') {
            $main = $img;
            unset($images[$i]);
            break;
        }
    }
    if ($main === null && $images) {
        $main = array_shift($images);
    }
    $gallery = array_values($images);

    if ($main === null) {
        $manualCert = Media::manual('achievement-' . $id . '-certificate');
        if ($manualCert !== null) {
            $main = ['url' => $manualCert, 'caption' => '', 'alt_text' => ''];
        }
    }
    $manualPhoto = Media::manual('achievement-' . $id . '-photo');
    if ($manualPhoto !== null) {
        $gallery[] = ['url' => $manualPhoto, 'caption' => '', 'alt_text' => ''];
    }

    $verify = (string) ($item['verification_url'] ?? '');
    return [
        'main'    => $main,
        'gallery' => $gallery,
        'docs'    => $docs,
        'date'    => $achFormatDate((string) $item['date_received'], (string) $item['date_label']),
        'verify'  => preg_match('#^https?://#i', $verify) === 1 ? $verify : '',
    ];
};

$achTags = static function (array $item): string {
    $html = '<div class="ach__tags">';
    if (!empty($item['cat_name'])) {
        $html .= '<span class="chip">' . e((string) $item['cat_name']) . '</span>';
    }
    if (!empty($item['award_label'])) {
        $html .= '<span class="chip chip--solid"><i class="bi bi-trophy-fill" aria-hidden="true"></i> ' . e((string) $item['award_label']) . '</span>';
    }
    return $html . '</div>';
};

$achMeta = static function (array $item, string $date): string {
    $rows = [
        'Event'     => (string) ($item['event_name'] ?? ''),
        'Organizer' => (string) ($item['organizer'] ?? ''),
        'Venue'     => (string) ($item['location'] ?? ''),
        'Date'      => $date,
    ];
    $html = '';
    foreach ($rows as $label => $value) {
        if ($value !== '') {
            $html .= '<div><dt>' . e($label) . '</dt><dd>' . e($value) . '</dd></div>';
        }
    }
    return $html === '' ? '' : '<dl class="ach__meta">' . $html . '</dl>';
};

$achActions = static function (array $b): string {
    $html = '';
    foreach ($b['docs'] as $doc) {
        $label = (string) ($doc['caption'] ?: ($doc['attachment_type'] === 'certificate_pdf' ? 'Certificate (PDF)' : 'Supporting document'));
        $html .= '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e((string) $doc['url']) . '" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' . e($label) . '</a>';
    }
    if ($b['verify'] !== '') {
        $html .= '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e($b['verify']) . '" target="_blank" rel="noopener noreferrer"><i class="bi bi-patch-check" aria-hidden="true"></i> Verify</a>';
    }
    return $html === '' ? '' : '<div class="ach__actions">' . $html . '</div>';
};

/** Everything about one achievement, shown in the details window. */
$achDetail = static function (array $item, array $b) use ($achTags, $achMeta, $achActions): string {
    $html = '';
    if ($b['main'] !== null) {
        $alt   = (string) ($b['main']['alt_text'] ?: 'Certificate for ' . $item['title']);
        $html .= '<a class="ach-detail__img" href="' . e((string) $b['main']['url']) . '" target="_blank" rel="noopener"><img class="img-fluid" src="' . e((string) $b['main']['url']) . '" alt="' . e($alt) . '"></a>';
    }
    $html .= '<div class="ach-detail__body">' . $achTags($item) . '<h3>' . e((string) $item['title']) . '</h3>' . $achMeta($item, $b['date']);
    if (!empty($item['description'])) {
        $html .= '<p class="text-muted-pf">' . nl2br(e((string) $item['description']), false) . '</p>';
    }
    if ($b['gallery']) {
        $html .= '<div class="ach-detail__thumbs">';
        foreach ($b['gallery'] as $photo) {
            $html .= '<a href="' . e((string) $photo['url']) . '" target="_blank" rel="noopener"><img class="ach-detail__thumb" src="' . e((string) $photo['url']) . '" alt="' . e((string) ($photo['caption'] ?: $item['title'])) . '" loading="lazy"></a>';
        }
        $html .= '</div>';
    }
    return $html . $achActions($b) . '</div>';
};

// Spotlight = the first 2 featured; everything else goes into the slider
$achSpot = [];
$achRest = [];
foreach ($achRows as $achRow) {
    if ((int) $achRow['is_featured'] === 1 && count($achSpot) < 2) {
        $achSpot[] = $achRow;
    } else {
        $achRest[] = $achRow;
    }
}
?>
<section id="achievements" class="section achievements" aria-label="Achievements">
    <div class="wrap">
        <?php if ($achEyebrow !== '' || $achTitle !== '' || $achIntro !== ''): ?>
            <div class="section-head reveal">
                <?php if ($achEyebrow !== ''): ?><span class="eyebrow"><?= e($achEyebrow) ?></span><?php endif; ?>
                <?php if ($achTitle !== ''): ?><h2><?= $achTitle ?></h2><?php endif; ?>
                <?php if ($achIntro !== ''): ?><p class="lead"><?= e($achIntro) ?></p><?php endif; ?>
            </div>
        <?php endif; ?>

        <?php foreach ($achSpot as $achItem): ?>
            <?php
            $achB     = $achBuild($achItem);
            $achGroup = 'ach-' . (int) $achItem['id'];
            $achHasMedia = $achB['main'] !== null || $achB['gallery'];
            ?>
            <article class="card-pf ach ach--wide ach--featured<?= $achHasMedia ? '' : ' ach--nomedia' ?> ach-spot reveal">
                <?php if ($achHasMedia): ?>
                    <div class="ach__media">
                        <?php if ($achB['main'] !== null): ?>
                            <button type="button" class="ach__image" data-lightbox="<?= e((string) $achB['main']['url']) ?>"
                                    data-lightbox-group="<?= e($achGroup) ?>" data-caption="<?= e((string) ($achB['main']['caption'] ?: $achItem['title'])) ?>"
                                    aria-label="View certificate image: <?= e((string) $achItem['title']) ?>">
                                <img src="<?= e((string) $achB['main']['url']) ?>" alt="<?= e((string) ($achB['main']['alt_text'] ?: 'Certificate for ' . $achItem['title'])) ?>" loading="lazy">
                                <span class="ach__zoom" aria-hidden="true"><i class="bi bi-arrows-fullscreen"></i></span>
                            </button>
                        <?php endif; ?>
                        <?php if ($achB['gallery']): ?>
                            <div class="ach__thumbs">
                                <?php foreach ($achB['gallery'] as $achThumb): ?>
                                    <button type="button" class="ach__thumb" data-lightbox="<?= e((string) $achThumb['url']) ?>"
                                            data-lightbox-group="<?= e($achGroup) ?>" data-caption="<?= e((string) ($achThumb['caption'] ?: $achItem['title'])) ?>"
                                            aria-label="View photo: <?= e((string) $achItem['title']) ?>">
                                        <img src="<?= e((string) $achThumb['url']) ?>" alt="" loading="lazy">
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="ach__body">
                    <?= $achTags($achItem) ?>
                    <h3><?= e((string) $achItem['title']) ?></h3>
                    <?= $achMeta($achItem, $achB['date']) ?>
                    <?php if (!empty($achItem['description'])): ?>
                        <div class="clamp" data-clamp>
                            <div class="clamp__body"><p class="text-muted-pf mb-0"><?= nl2br(e((string) $achItem['description']), false) ?></p></div>
                            <button type="button" class="clamp__btn" hidden aria-expanded="false">See more</button>
                        </div>
                    <?php endif; ?>
                    <?= $achActions($achB) ?>
                </div>
            </article>
        <?php endforeach; ?>

        <?php if ($achRest): ?>
            <div class="acar reveal" data-acar role="region" aria-label="More achievements">
                <div class="acar__bar">
                    <button type="button" class="icon-btn" data-acar-prev aria-label="Previous"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                    <button type="button" class="icon-btn" data-acar-next aria-label="Next"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                </div>
                <div class="acar__viewport">
                    <div class="acar__track">
                        <?php foreach ($achRest as $achItem): ?>
                            <?php $achB = $achBuild($achItem); ?>
                            <article class="acard" data-ach-open tabindex="0" role="button" aria-label="View details: <?= e((string) $achItem['title']) ?>">
                                <?php if ($achB['main'] !== null): ?>
                                    <div class="acard__img"><img src="<?= e((string) $achB['main']['url']) ?>" alt="" loading="lazy" draggable="false"></div>
                                <?php else: ?>
                                    <div class="acard__img acard__img--empty" aria-hidden="true"><i class="bi bi-award"></i></div>
                                <?php endif; ?>
                                <div class="acard__body">
                                    <?php if (!empty($achItem['cat_name'])): ?><span class="chip chip--sm"><?= e((string) $achItem['cat_name']) ?></span><?php endif; ?>
                                    <h3><?= e((string) $achItem['title']) ?></h3>
                                    <?php
                                    $achLine = array_filter([(string) ($achItem['organizer'] ?? ''), $achB['date']], static fn (string $v): bool => $v !== '');
                                    ?>
                                    <?php if ($achLine): ?><p class="acard__meta"><?= e(implode(' · ', $achLine)) ?></p><?php endif; ?>
                                    <span class="acard__more">View details <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                                </div>
                                <div class="ach-detail" hidden><?= $achDetail($achItem, $achB) ?></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
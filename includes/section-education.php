<?php
// includes/section-education.php

declare(strict_types=1);

/**
 * Education & Certifications section. Loaded by index.php (variables are prefixed "edu").
 */

if (!defined('BASE_PATH')) {
    exit;
}

$eduBlock   = Content::block('education');
$eduEyebrow = (string) ($eduBlock['subtitle'] ?? '') !== '' ? (string) $eduBlock['subtitle'] : 'Education';
$eduTitle   = Content::heading((string) ($eduBlock['title'] ?? 'Education & *certifications*'));
$eduIntro   = (string) ($eduBlock['body'] ?? '');
$eduShowPlaceholders = Site::setting('show_missing_placeholders', '1') === '1';

$eduRows  = [];
$eduCerts = [];

try {
    $eduRows = Database::fetchAll(
        "SELECT institution, program, level, location, start_label, end_label, status_label, description
           FROM education
          WHERE status = 'published' AND deleted_at IS NULL
          ORDER BY sort_order, id"
    );
    $eduCerts = Database::fetchAll(
        "SELECT a.title, a.organizer, a.date_received, a.date_label
           FROM achievements a
           JOIN achievement_categories c ON c.id = a.category_id
          WHERE a.status = 'published' AND a.deleted_at IS NULL
            AND c.slug IN ('certification', 'technical-training')
          ORDER BY a.sort_order, a.id"
    );
} catch (Throwable) {
    $eduRows  = [];
    $eduCerts = [];
}

if (!$eduRows && !$eduCerts && !is_debug()) {
    return;
}

$eduFormatDate = static function (?string $date, ?string $label): string {
    if ($label !== null && $label !== '') {
        return $label;
    }
    if ($date !== null && $date !== '') {
        $d = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $d ? $d->format('F j, Y') : '';
    }
    return '';
};
?>
<section id="education" class="section section-alt education" aria-labelledby="education-title">
    <div class="wrap edu__grid">

        <header class="edu__head">
            <span class="eyebrow reveal"><?= e($eduEyebrow) ?></span>
            <h2 id="education-title" class="reveal" data-reveal-delay="0.05s"><?= $eduTitle ?></h2>
            <?php if ($eduIntro !== ''): ?>
                <p class="lead reveal" data-reveal-delay="0.1s"><?= e($eduIntro) ?></p>
            <?php endif; ?>
        </header>

        <div class="edu__list">
            <?php foreach ($eduRows as $eduRow): ?>
                <?php
                $eduYears = trim((string) $eduRow['start_label'] . ((string) $eduRow['start_label'] !== '' && (string) $eduRow['end_label'] !== '' ? ' – ' : '') . (string) $eduRow['end_label']);
                ?>
                <article class="card-pf edu-card reveal">
                    <div class="edu-card__tags">
                        <?php if (!empty($eduRow['level'])): ?>
                            <span class="chip"><?= e((string) $eduRow['level']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($eduRow['status_label'])): ?>
                            <span class="chip chip--solid"><?= e((string) $eduRow['status_label']) ?></span>
                        <?php endif; ?>
                    </div>

                    <h3><?= e((string) $eduRow['institution']) ?></h3>
                    <?php if (!empty($eduRow['program'])): ?>
                        <p class="edu-card__program"><?= e((string) $eduRow['program']) ?></p>
                    <?php endif; ?>

                    <p class="edu-card__meta">
                        <?php if (!empty($eduRow['location'])): ?>
                            <span><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e((string) $eduRow['location']) ?></span>
                        <?php endif; ?>
                        <?php if ($eduYears !== ''): ?>
                            <span><i class="bi bi-calendar3" aria-hidden="true"></i> <?= e($eduYears) ?></span>
                        <?php endif; ?>
                    </p>

                    <?php if (!empty($eduRow['description'])): ?>
                        <p class="text-muted-pf mb-0"><?= e((string) $eduRow['description']) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>

            <?php if ($eduCerts): ?>
                <div class="cert-block reveal">
                    <p class="footer-heading">Certifications &amp; training</p>
                    <ul class="cert-list">
                        <?php foreach ($eduCerts as $eduCert): ?>
                            <?php $eduCertDate = $eduFormatDate((string) $eduCert['date_received'], (string) $eduCert['date_label']); ?>
                            <li>
                                <i class="bi bi-patch-check" aria-hidden="true"></i>
                                <div>
                                    <strong><?= e((string) $eduCert['title']) ?></strong>
                                    <?php if (!empty($eduCert['organizer']) || $eduCertDate !== ''): ?>
                                        <small>
                                            <?= e((string) $eduCert['organizer']) ?>
                                            <?php if (!empty($eduCert['organizer']) && $eduCertDate !== ''): ?> · <?php endif; ?>
                                            <?= e($eduCertDate) ?>
                                        </small>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (Site::sectionAvailable('achievements')): ?>
                        <a class="btn-pf btn-pf-outline btn-pf-sm" href="#achievements">View all achievements <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>
</section>
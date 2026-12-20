<?php
// includes/section-about.php

declare(strict_types=1);

/**
 * About Me section. Loaded by index.php (variables are prefixed "about").
 * The quick facts come from a text box in Settings (site_content.extra), NOT from the
 * experience or education tables, so deleting a job or school never changes this section.
 */

if (!defined('BASE_PATH')) {
    exit;
}

$aboutBlock = Content::block('about');
if ($aboutBlock === null) {
    return;
}

$aboutEyebrow   = (string) ($aboutBlock['subtitle'] ?? '') !== '' ? (string) $aboutBlock['subtitle'] : 'About';
$aboutTitleHtml = Content::heading((string) ($aboutBlock['title'] ?? '') !== '' ? (string) $aboutBlock['title'] : 'About me');
$aboutParas     = Content::paragraphs((string) ($aboutBlock['body'] ?? ''));
$aboutNow       = Content::block('currently');

// Quick facts: one per line, "Label | Value" (up to 8)
$aboutFacts = [];
foreach (preg_split('/\R/', (string) ($aboutBlock['extra'] ?? '')) ?: [] as $aboutLine) {
    $aboutPair = explode('|', $aboutLine, 2);
    if (count($aboutPair) !== 2) {
        continue;
    }
    $aboutLabel = trim($aboutPair[0]);
    $aboutValue = trim($aboutPair[1]);
    if ($aboutLabel === '' || $aboutValue === '') {
        continue;
    }
    $aboutFacts[] = [$aboutLabel, $aboutValue];
    if (count($aboutFacts) >= 8) {
        break;
    }
}

// Counters: only things that exist, and none that depend on the experience list
$aboutStats = [];
try {
    $aboutCounts = [
        'Technologies' => "SELECT COUNT(*) FROM skills WHERE status = 'published' AND deleted_at IS NULL",
        'Projects'     => "SELECT COUNT(*) FROM projects WHERE status = 'published' AND deleted_at IS NULL",
        'Achievements' => "SELECT COUNT(*) FROM achievements WHERE status = 'published' AND deleted_at IS NULL",
    ];
    foreach ($aboutCounts as $aboutLabel => $aboutSql) {
        $aboutN = (int) Database::fetchValue($aboutSql);
        if ($aboutN > 0) {
            $aboutStats[] = ['n' => $aboutN, 'label' => $aboutLabel];
        }
    }
} catch (Throwable) {
    // Counters are optional; the story still renders.
}
?>
<section id="about" class="section about" aria-labelledby="about-title">
    <div class="wrap about__grid">

        <header class="about__head">
            <span class="eyebrow reveal"><?= e($aboutEyebrow) ?></span>
            <h2 id="about-title" class="about__title reveal" data-reveal-delay="0.05s"><?= $aboutTitleHtml ?></h2>

            <?php if ($aboutFacts): ?>
                <ul class="facts reveal" data-reveal-delay="0.1s">
                    <?php foreach ($aboutFacts as [$aboutFactLabel, $aboutFactValue]): ?>
                        <li>
                            <span class="facts__label"><?= e($aboutFactLabel) ?></span>
                            <span class="facts__value"><?= e($aboutFactValue) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </header>

        <div class="about__body">
            <?php foreach ($aboutParas as $aboutIndex => $aboutHtml): ?>
                <p class="<?= $aboutIndex === 0 ? 'about__lead' : 'about__p' ?> reveal"
                   data-reveal-delay="<?= e(number_format(0.05 * $aboutIndex, 2)) ?>s"><?= $aboutHtml ?></p>
            <?php endforeach; ?>

            <?php if ($aboutNow && trim((string) ($aboutNow['body'] ?? '')) !== ''): ?>
                <aside class="currently reveal">
                    <span class="eyebrow"><?= e((string) (($aboutNow['title'] ?? '') !== '' ? $aboutNow['title'] : 'Currently')) ?></span>
                    <p class="mb-0"><?= e((string) $aboutNow['body']) ?></p>
                </aside>
            <?php endif; ?>

            <?php if ($aboutStats): ?>
                <div class="stat-row about__stats reveal">
                    <?php foreach ($aboutStats as $aboutStat): ?>
                        <div>
                            <span class="stat-num" data-count="<?= e($aboutStat['n']) ?>"><?= e($aboutStat['n']) ?></span>
                            <span class="stat-label"><?= e($aboutStat['label']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>
</section>
<?php
// includes/section-hero.php

declare(strict_types=1);

/**
 * Hero section. Loaded by index.php (variables $key, $meta and $file belong to
 * index.php's loop, so everything here is prefixed with "hero").
 */

if (!defined('BASE_PATH')) {
    exit;
}

// ---------- Content (editable in Website Settings) ----------
$heroName      = Site::setting('full_name', 'Your Name');
$heroRole      = Site::setting('professional_title', 'Full-Stack Developer');
$heroSpec      = Site::setting('hero_specialization');
$heroStatement = Site::setting('hero_statement');
$heroAccent    = Site::setting('hero_accent_word');
$heroAvailText = Site::setting('availability_text');
$heroAway      = Site::setting('availability_status', 'available') !== 'available';
$heroStyle     = Site::setting('hero_style', 'wind') === 'blob' ? 'blob' : 'wind';

// Name: the last word becomes the italic accent
$heroNameParts = preg_split('/\s+/', trim($heroName)) ?: [$heroName];
$heroLast      = count($heroNameParts) > 1 ? (string) array_pop($heroNameParts) : '';
$heroNameHtml  = e(implode(' ', $heroNameParts)) . ($heroLast !== '' ? ' <em>' . e($heroLast) . '</em>' : '');

// Statement: wrap the first occurrence of the accent word in <em> (both sides escaped first)
$heroStatementHtml = e($heroStatement);
if ($heroAccent !== '' && $heroStatementHtml !== '') {
    $heroNeedle = e($heroAccent);
    $heroPos    = mb_stripos($heroStatementHtml, $heroNeedle);
    if ($heroPos !== false) {
        $heroLen = mb_strlen($heroNeedle);
        $heroStatementHtml = mb_substr($heroStatementHtml, 0, $heroPos)
            . '<em class="accent-italic">' . mb_substr($heroStatementHtml, $heroPos, $heroLen) . '</em>'
            . mb_substr($heroStatementHtml, $heroPos + $heroLen);
    }
}

$heroInitials = mb_strtoupper(
    mb_substr($heroNameParts[0] ?? 'P', 0, 1) . ($heroLast !== '' ? mb_substr($heroLast, 0, 1) : '')
);

// ---------- Photo: Images/model-me.png (falls back to Images/me.png) ----------
$heroModel = BASE_PATH . '/Images/model-me.png';
$heroOld   = BASE_PATH . '/Images/me.png';
$heroFile  = is_file($heroModel) ? $heroModel : (is_file($heroOld) ? $heroOld : null);
$heroImgUrl = null;
$heroImgW   = 0;
$heroImgH   = 0;
if ($heroFile !== null) {
    $heroImgUrl = url('Images/' . basename($heroFile)) . '?v=' . (int) @filemtime($heroFile);
    $heroSize   = @getimagesize($heroFile);
    if (is_array($heroSize)) {
        $heroImgW = (int) $heroSize[0];
        $heroImgH = (int) $heroSize[1];
    }
}

// ---------- Technologies for the marquee ----------
$heroSkills = [];
try {
    $heroSkills = Database::fetchAll(
        'SELECT s.name, s.icon_class, ' . SkillIcon::SELECT . "
           FROM skills s
           JOIN skill_categories c ON c.id = s.category_id
           " . SkillIcon::JOIN . "
          WHERE s.status = 'published' AND s.deleted_at IS NULL AND c.is_published = 1 AND s.in_marquee = 1
          ORDER BY c.sort_order, c.id, s.sort_order, s.id
          LIMIT 40"
    );
} catch (Throwable) {
    // Database unavailable (or the Batch 26 SQL was not run): the hero still renders without the marquee.
}

// The group is repeated enough times to fill a wide screen, then printed twice for a seamless loop
$heroGroup = '';
if ($heroSkills) {
    $heroReps = max(1, (int) ceil(14 / count($heroSkills)));
    for ($heroR = 0; $heroR < $heroReps; $heroR++) {
        foreach ($heroSkills as $heroSkill) {
            $heroGroup .= '<span class="tech-item">' . SkillIcon::html($heroSkill) . '<span>' . e((string) $heroSkill['name']) . '</span></span>';
        }
    }
}

// Wind streaks for the "wind" background: [path, line width, seconds for one pass, delay]
$heroWind = [
    ['M-30 590 C 100 500, 230 630, 370 530 S 560 430, 650 480', 2.4, 11, 0],
    ['M-30 500 C 110 420, 240 540, 380 450 S 550 360, 650 400', 3.2, 9, -3],
    ['M-30 410 C 130 340, 230 440, 360 360 S 530 280, 650 320', 2.0, 13, -6],
    ['M-30 320 C 120 250, 240 350, 370 280 S 520 200, 650 240', 3.6, 10, -2],
    ['M-30 230 C 140 170, 230 260, 360 200 S 510 130, 650 160', 2.2, 12, -8],
    ['M-30 140 C 120 90, 250 170, 380 110 S 530 50, 650 80', 2.8, 14, -5],
    ['M-30 660 C 150 600, 260 690, 400 620 S 560 560, 650 590', 2.0, 15, -9],
];
?>
<section id="hero" class="hero hero--<?= e($heroStyle) ?>" aria-labelledby="hero-title">
    <div class="hero__bg" aria-hidden="true"><span class="hero__dots"></span></div>

    <div class="hero__main">

        <!-- ===== RIGHT: large photo with the background effect ===== -->
        <div class="hero__visual">
            <div class="hero-stage reveal" data-reveal-delay="0.15s">
                <?php if ($heroStyle === 'wind'): ?>
                    <span class="hero-glow" aria-hidden="true"></span>
                    <svg class="hero-wind" viewBox="0 0 600 700" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
                        <?php foreach ($heroWind as [$heroD, $heroW, $heroDur, $heroDelay]): ?>
                            <path class="wind-base" d="<?= e($heroD) ?>" stroke-width="<?= e($heroW) ?>"/>
                            <path class="wind-flow" d="<?= e($heroD) ?>" pathLength="1000" stroke-width="<?= e($heroW + 0.8) ?>" style="--dur:<?= e($heroDur) ?>s;--delay:<?= e($heroDelay) ?>s"/>
                        <?php endforeach; ?>
                    </svg>
                    <?php for ($heroI = 1; $heroI <= 7; $heroI++): ?>
                        <span class="hero-air hero-air--<?= e($heroI) ?>" aria-hidden="true"></span>
                    <?php endfor; ?>
                <?php else: ?>
                    <span class="hero-blob hero-blob--main" aria-hidden="true"></span>
                    <span class="hero-blob hero-blob--small" aria-hidden="true"></span>
                    <span class="hero-ring" aria-hidden="true"></span>
                <?php endif; ?>

                <?php if ($heroImgUrl !== null): ?>
                    <img class="hero-model" src="<?= e($heroImgUrl) ?>" alt="Portrait of <?= e($heroName) ?>"
                         <?= $heroImgW > 0 ? 'width="' . $heroImgW . '" height="' . $heroImgH . '"' : '' ?>
                         decoding="async" fetchpriority="high">
                <?php else: ?>
                    <div class="hero-model hero-model--empty" role="img" aria-label="Portrait placeholder"><span><?= e($heroInitials) ?></span></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ===== LEFT: introduction ===== -->
        <div class="wrap hero__grid">
            <div class="hero__copy">
                <?php if ($heroAvailText !== ''): ?>
                    <div class="avail reveal<?= $heroAway ? ' is-away' : '' ?>">
                        <span class="status-dot" aria-hidden="true"></span>
                        <?= e($heroAvailText) ?>
                    </div>
                <?php endif; ?>

                <p class="hero__hello reveal" data-reveal-delay="0.05s">Hello, I’m</p>

                <h1 id="hero-title" class="hero__name reveal" data-reveal-delay="0.1s"><?= $heroNameHtml ?></h1>

                <p class="hero__role reveal" data-reveal-delay="0.15s"><?= e($heroRole) ?></p>

                <?php if ($heroSpec !== ''): ?>
                    <p class="hero__spec reveal" data-reveal-delay="0.2s"><?= e($heroSpec) ?></p>
                <?php endif; ?>

                <?php if ($heroStatementHtml !== ''): ?>
                    <p class="lead hero__statement reveal" data-reveal-delay="0.25s"><?= $heroStatementHtml ?></p>
                <?php endif; ?>

                <div class="hero__actions btn-stack-sm reveal" data-reveal-delay="0.3s">
                    <?php if (Site::sectionAvailable('projects')): ?>
                        <a class="btn-pf btn-pf-primary" href="#projects">View Projects <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                    <?php if (Site::sectionAvailable('resume')): ?>
                        <a class="btn-pf btn-pf-outline" href="#resume"><i class="bi bi-download" aria-hidden="true"></i> Download Resume</a>
                    <?php endif; ?>
                </div>

                <?php if (Site::socialLinks()): ?>
                    <div class="hero__socials reveal" data-reveal-delay="0.35s">
                        <span class="hero__socials-label">Find me on</span>
                        <div class="social-row">
                            <?php foreach (Site::socialLinks() as $heroSocial): ?>
                                <a class="icon-btn" href="<?= e((string) $heroSocial['url']) ?>" target="_blank"
                                   rel="noopener noreferrer" aria-label="<?= e((string) $heroSocial['label']) ?>">
                                    <i class="<?= e((string) $heroSocial['icon_class']) ?>" aria-hidden="true"></i>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($heroGroup !== ''): ?>
        <div class="tech-marquee" role="region" aria-label="Technologies I work with">
            <div class="tech-marquee__viewport">
                <div class="tech-marquee__track">
                    <div class="tech-marquee__group"><?= $heroGroup ?></div>
                    <div class="tech-marquee__group" aria-hidden="true"><?= $heroGroup ?></div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</section>
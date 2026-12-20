<?php
// project.php

declare(strict_types=1);

/**
 * Project detail (case-study) page:  project.php?slug=my-project
 */

require __DIR__ . '/includes/bootstrap.php';

$isHome  = false;
$slug    = strtolower(trim((string) ($_GET['slug'] ?? '')));
$project = preg_match('/^[a-z0-9-]{1,220}$/', $slug) === 1 ? Project::find($slug) : null;

// ---------- 404 ----------
if ($project === null) {
    http_response_code(404);
    $pageTitle     = 'Project not found';
    $canonicalPath = 'project.php';
    require BASE_PATH . '/includes/header.php';
    ?>
<main id="main">
    <section class="section">
        <div class="wrap not-found">
            <span class="eyebrow">Error 404</span>
            <h1>Project <em>not found</em></h1>
            <p class="lead">This project doesn’t exist, or it isn’t published.</p>
            <a class="btn-pf btn-pf-primary" href="<?= e(url('/') . '#projects') ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to projects</a>
        </div>
    </section>
</main>
    <?php
    require BASE_PATH . '/includes/footer.php';
    exit;
}

// ---------- Page data ----------
$pTitle = (string) $project['title'];

$pDesc = trim((string) ($project['summary'] ?? ''));
if ($pDesc === '') {
    $pDesc = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) ($project['overview'] ?? ''))), 0, 160);
}

$pImages = $project['images'];
$pHero   = $project['thumb_url'] ?? ($pImages[0]['url'] ?? null);
$pGallery = array_values(array_filter($pImages, static fn (array $img): bool => $img['url'] !== $pHero));

// Values read by includes/header.php
$pageTitle       = $pTitle;
$pageDescription = $pDesc !== '' ? $pDesc : null;
$canonicalPath   = 'project/' . rawurlencode($slug);
$pageOgImage     = $pHero;

$pWords = preg_split('/\s+/', trim($pTitle)) ?: [$pTitle];
$pLast  = count($pWords) > 1 ? (string) array_pop($pWords) : '';
$pTitleHtml = e(implode(' ', $pWords)) . ($pLast !== '' ? ' <em>' . e($pLast) . '</em>' : '');

$pConfidential = (int) $project['is_confidential'] === 1;
$pGroup        = 'proj-' . (int) $project['id'];

$pFacts = [];
if (!empty($project['type_name']))   { $pFacts['Category']  = (string) $project['type_name']; }
if (!empty($project['origin_name'])) { $pFacts['Origin']    = (string) $project['origin_name']; }
if (!empty($project['platform']))    { $pFacts['Platform']  = (string) $project['platform']; }
$pFacts['Status'] = Project::statusLabel((string) $project['progress_status']);
if (!empty($project['project_date_label'])) { $pFacts['Timeframe'] = (string) $project['project_date_label']; }
if (!$pConfidential && !empty($project['client_name'])) { $pFacts['Client'] = (string) $project['client_name']; }

$pSections = [
    'overview'            => 'Overview',
    'problem'             => 'The problem',
    'solution'            => 'The solution',
    'responsibilities'    => 'My responsibilities',
    'development_process' => 'Development process',
    'outcomes'            => 'Outcomes',
];

$pLinkIcons = [
    'live' => 'bi-box-arrow-up-right', 'github' => 'bi-github', 'download' => 'bi-download',
    'demo' => 'bi-play-circle', 'docs' => 'bi-book', 'other' => 'bi-link-45deg',
];

$pRelated = Project::related((int) $project['id'], (string) ($project['type_slug'] ?? ''));
$pHasContent = false;
foreach (array_keys($pSections) as $pKey) {
    if (trim((string) ($project[$pKey] ?? '')) !== '') {
        $pHasContent = true;
        break;
    }
}

require BASE_PATH . '/includes/header.php';
?>

<main id="main">
    <article class="section case">
        <div class="wrap">

            <nav class="crumbs" aria-label="Breadcrumb">
                <a href="<?= e(url('/')) ?>">Home</a>
                <span aria-hidden="true">/</span>
                <a href="<?= e(url('/') . '#projects') ?>">Projects</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page"><?= e($pTitle) ?></span>
            </nav>

            <header class="case-head">
                <div class="project-card__tags reveal">
                    <?php if (!empty($project['type_name'])): ?><span class="chip"><?= e((string) $project['type_name']) ?></span><?php endif; ?>
                    <?php if (!empty($project['origin_name'])): ?><span class="chip"><?= e((string) $project['origin_name']) ?></span><?php endif; ?>
                    <span class="chip chip--solid"><?= e(Project::statusLabel((string) $project['progress_status'])) ?></span>
                    <?php if ($pConfidential): ?><span class="chip"><i class="bi bi-lock" aria-hidden="true"></i> Confidential</span><?php endif; ?>
                </div>

                <h1 class="case-title reveal" data-reveal-delay="0.05s"><?= $pTitleHtml ?></h1>

                <?php if (!empty($project['summary'])): ?>
                    <p class="lead reveal" data-reveal-delay="0.1s"><?= e((string) $project['summary']) ?></p>
                <?php endif; ?>

                <?php if ($project['links']): ?>
                    <div class="case-actions btn-stack-sm reveal" data-reveal-delay="0.15s">
                        <?php foreach ($project['links'] as $pIdx => $pLink): ?>
                            <a class="btn-pf <?= $pIdx === 0 ? 'btn-pf-primary' : 'btn-pf-outline' ?>"
                               href="<?= e((string) $pLink['url']) ?>" target="_blank" rel="noopener noreferrer">
                                <i class="bi <?= e($pLinkIcons[$pLink['type']] ?? 'bi-link-45deg') ?>" aria-hidden="true"></i>
                                <?= e((string) $pLink['label']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </header>

            <?php if ($pHero !== null): ?>
                <button type="button" class="case-hero reveal" data-lightbox="<?= e((string) $pHero) ?>"
                        data-lightbox-group="<?= e($pGroup) ?>" data-caption="<?= e($pTitle) ?>"
                        aria-label="View larger image of <?= e($pTitle) ?>">
                    <img src="<?= e((string) $pHero) ?>" alt="<?= e((string) ($project['thumb_alt'] ?: 'Screenshot of ' . $pTitle)) ?>" decoding="async">
                </button>
            <?php endif; ?>

            <div class="case-layout">
                <div class="case-main">
                    <?php $pNo = 0; ?>
                    <?php foreach ($pSections as $pKey => $pLabel): ?>
                        <?php if (trim((string) ($project[$pKey] ?? '')) === '') { continue; } ?>
                        <?php $pNo++; ?>
                        <section class="case-block reveal">
                            <h2 class="case-block__title"><span class="case-block__no"><?= e(str_pad((string) $pNo, 2, '0', STR_PAD_LEFT)) ?></span> <?= e($pLabel) ?></h2>
                            <div class="case-block__body"><?= Project::richText((string) $project[$pKey]) ?></div>
                        </section>
                    <?php endforeach; ?>

                    <?php if (!$pHasContent): ?>
                        <p class="text-muted-pf">The case study for this project is still being written.</p>
                    <?php endif; ?>

                    <?php if ($pGallery): ?>
                        <section class="case-block reveal">
                            <h2 class="case-block__title">Screenshots</h2>
                            <div class="gallery">
                                <?php foreach ($pGallery as $pShot): ?>
                                    <button type="button" class="gallery__item" data-lightbox="<?= e((string) $pShot['url']) ?>"
                                            data-lightbox-group="<?= e($pGroup) ?>" data-caption="<?= e((string) ($pShot['caption'] ?: $pTitle)) ?>"
                                            aria-label="View screenshot: <?= e((string) ($pShot['caption'] ?: $pTitle)) ?>">
                                        <img src="<?= e((string) $pShot['url']) ?>" alt="<?= e((string) ($pShot['alt'] ?: ($pShot['caption'] ?: 'Screenshot of ' . $pTitle))) ?>" loading="lazy">
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                </div>

                <aside class="case-aside" aria-label="Project details">
                    <div class="card-pf">
                        <p class="footer-heading">At a glance</p>
                        <dl class="case-facts">
                            <?php foreach ($pFacts as $pFactLabel => $pFactValue): ?>
                                <div><dt><?= e($pFactLabel) ?></dt><dd><?= e($pFactValue) ?></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    </div>

                    <?php if ($project['skills']): ?>
                        <div class="card-pf">
                            <p class="footer-heading">Technologies</p>
                            <ul class="project-card__tech">
                                <?php foreach ($project['skills'] as $pSkill): ?>
                                    <li>
                                        <a class="chip" href="<?= e(url('/') . '?tech=' . rawurlencode((string) $pSkill['slug']) . '#projects') ?>">
                                            <?= SkillIcon::html($pSkill, '', false) ?>
                                            <?= e((string) $pSkill['name']) ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($pConfidential): ?>
                        <p class="small-pf text-muted-pf"><i class="bi bi-lock" aria-hidden="true"></i> This is a confidential project, so some details are intentionally limited.</p>
                    <?php endif; ?>

                    <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('/') . '#projects') ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> All projects</a>
                </aside>
            </div>

            <?php if ($pRelated): ?>
                <section class="case-related">
                    <h2 class="case-related__title">More <em>projects</em></h2>
                    <div class="project-grid">
                        <?php foreach ($pRelated as $projectCard): ?>
                            <?php $projectFilterable = false; include BASE_PATH . '/includes/project-card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

        </div>
    </article>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>
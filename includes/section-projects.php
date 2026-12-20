<?php
// includes/section-projects.php

declare(strict_types=1);

/**
 * Projects section (homepage). Loaded by index.php (variables are prefixed "proj").
 */

if (!defined('BASE_PATH')) {
    exit;
}

$projBlock   = Content::block('projects');
$projEyebrow = (string) ($projBlock['subtitle'] ?? '') !== '' ? (string) $projBlock['subtitle'] : 'Projects';
$projTitle   = Content::heading((string) ($projBlock['title'] ?? 'Selected *projects*'));
$projIntro   = (string) ($projBlock['body'] ?? '');

$projectsList = Project::published();

// Filter options: only values that at least one published project actually uses
$projTypes   = [];
$projOrigins = [];
$projTechs   = [];
foreach ($projectsList as $projRow) {
    if (!empty($projRow['type_slug'])) {
        $projTypes[(string) $projRow['type_slug']] = (string) $projRow['type_name'];
    }
    if (!empty($projRow['origin_slug'])) {
        $projOrigins[(string) $projRow['origin_slug']] = (string) $projRow['origin_name'];
    }
    foreach ($projRow['skills'] as $projSkill) {
        $projTechs[(string) $projSkill['slug']] = (string) $projSkill['name'];
    }
}
asort($projTechs, SORT_NATURAL | SORT_FLAG_CASE);

$projShowTypes   = count($projTypes) > 1;
$projShowOrigins = count($projOrigins) > 1;
$projShowTechs   = count($projTechs) > 1;
$projHasFilters  = $projShowTypes || $projShowOrigins || $projShowTechs;
$projTotal       = count($projectsList);
?>
<section id="projects" class="section section-alt projects" aria-labelledby="projects-title">
    <div class="wrap">
        <div class="section-head reveal">
            <span class="eyebrow"><?= e($projEyebrow) ?></span>
            <h2 id="projects-title"><?= $projTitle ?></h2>
            <?php if ($projIntro !== ''): ?>
                <p class="lead"><?= e($projIntro) ?></p>
            <?php endif; ?>
        </div>

        <?php if ($projectsList): ?>

            <?php if ($projHasFilters): ?>
                <div class="proj-filters reveal">
                    <?php if ($projShowTypes): ?>
                        <div class="proj-filters__chips" role="group" aria-label="Filter by project type">
                            <button type="button" class="filter-chip is-active" data-proj-type="all" aria-pressed="true">All</button>
                            <?php foreach ($projTypes as $projSlug => $projName): ?>
                                <button type="button" class="filter-chip" data-proj-type="<?= e($projSlug) ?>" aria-pressed="false"><?= e($projName) ?></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="proj-filters__selects">
                        <?php if ($projShowOrigins): ?>
                            <div>
                                <label class="field-label" for="projOrigin">Origin</label>
                                <select id="projOrigin" class="input-pf input-pf--sm">
                                    <option value="all">All origins</option>
                                    <?php foreach ($projOrigins as $projSlug => $projName): ?>
                                        <option value="<?= e($projSlug) ?>"><?= e($projName) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <?php if ($projShowTechs): ?>
                            <div>
                                <label class="field-label" for="projTech">Technology</label>
                                <select id="projTech" class="input-pf input-pf--sm">
                                    <option value="all">All technologies</option>
                                    <?php foreach ($projTechs as $projSlug => $projName): ?>
                                        <option value="<?= e($projSlug) ?>"><?= e($projName) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <p class="proj-count" id="projCount" aria-live="polite"><?= e($projTotal) ?> project<?= $projTotal === 1 ? '' : 's' ?></p>

            <div class="project-grid" id="projGrid">
                <?php foreach ($projectsList as $projectCard): ?>
                    <?php $projectFilterable = true; include BASE_PATH . '/includes/project-card.php'; ?>
                <?php endforeach; ?>
            </div>

            <div class="proj-more"><button type="button" class="btn-pf btn-pf-outline" id="projMore" aria-expanded="false" hidden>View all projects</button></div>

            <div class="proj-empty" id="projEmpty" hidden>
                <p class="lead mb-3">No projects match these filters.</p>
                <button type="button" class="btn-pf btn-pf-outline btn-pf-sm" id="projReset">Reset filters</button>
            </div>

        <?php else: ?>
            <div class="proj-empty reveal">
                <i class="bi bi-folder2-open" aria-hidden="true"></i>
                <p class="lead mb-0">Projects are being added. Please check back soon.</p>
            </div>
        <?php endif; ?>
    </div>
</section>
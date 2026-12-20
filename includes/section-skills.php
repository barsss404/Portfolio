<?php
// includes/section-skills.php

declare(strict_types=1);

/**
 * Technical Skills section: category filter + a compact grid of skill tiles.
 * Loaded by index.php (variables are prefixed "skills").
 */

if (!defined('BASE_PATH')) {
    exit;
}

$skillsBlock   = Content::block('skills');
$skillsEyebrow = (string) ($skillsBlock['subtitle'] ?? '') !== '' ? (string) $skillsBlock['subtitle'] : 'Technical skills';
$skillsTitle   = Content::heading((string) ($skillsBlock['title'] ?? '') !== '' ? (string) $skillsBlock['title'] : 'Tools I *build* with');
$skillsIntro   = (string) ($skillsBlock['body'] ?? '');

$skillsCats  = [];   // slug => name
$skillsItems = [];

try {
    $skillsItems = Database::fetchAll(
        "SELECT c.name AS cat_name, c.slug AS cat_slug, s.name, s.icon_class, s.description, s.proficiency_note,
                (SELECT COUNT(*)
                   FROM project_skills ps
                   JOIN projects p ON p.id = ps.project_id
                  WHERE ps.skill_id = s.id AND p.status = 'published' AND p.deleted_at IS NULL) AS project_count,
                " . SkillIcon::SELECT . "
           FROM skills s
           JOIN skill_categories c ON c.id = s.category_id
           " . SkillIcon::JOIN . "
          WHERE s.status = 'published' AND s.deleted_at IS NULL AND c.is_published = 1
          ORDER BY c.sort_order, c.id, s.sort_order, s.id"
    );
    foreach ($skillsItems as $skillsRow) {
        $skillsCats[(string) $skillsRow['cat_slug']] = (string) $skillsRow['cat_name'];
    }
} catch (Throwable) {
    $skillsItems = [];
}

if (!$skillsItems && !is_debug()) {
    return;
}

$skillsTotal = count($skillsItems);
?>
<section id="skills" class="section section-alt skills" aria-labelledby="skills-title">
    <div class="wrap">
        <div class="skills-top reveal">
            <div class="section-head">
                <span class="eyebrow"><?= e($skillsEyebrow) ?></span>
                <h2 id="skills-title"><?= $skillsTitle ?></h2>
                <?php if ($skillsIntro !== ''): ?>
                    <p class="lead"><?= e($skillsIntro) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($skillsTotal > 0): ?>
                <p class="skills-count" aria-label="<?= e($skillsTotal) ?> technologies">
                    <strong><?= e($skillsTotal) ?></strong>
                    <span>technologies</span>
                </p>
            <?php endif; ?>
        </div>

        <?php if ($skillsItems): ?>
            <?php if (count($skillsCats) > 1): ?>
                <div class="skills-filters reveal" role="group" aria-label="Filter skills by category">
                    <button type="button" class="filter-chip is-active" data-skill-filter="all" aria-pressed="true">All</button>
                    <?php foreach ($skillsCats as $skillsSlug => $skillsName): ?>
                        <button type="button" class="filter-chip" data-skill-filter="<?= e($skillsSlug) ?>" aria-pressed="false"><?= e($skillsName) ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <ul class="skills-board reveal" id="skillsBoard">
                <?php foreach ($skillsItems as $skillsItem): ?>
                    <?php $skillsCount = (int) $skillsItem['project_count']; ?>
                    <li class="skill-tile" data-cat="<?= e((string) $skillsItem['cat_slug']) ?>"<?= !empty($skillsItem['description']) ? ' title="' . e((string) $skillsItem['description']) . '"' : '' ?>>
                        <span class="skill-tile__icon"><?= SkillIcon::html($skillsItem) ?></span>
                        <span class="skill-tile__name"><?= e((string) $skillsItem['name']) ?></span>
                        <span class="skill-tile__cat"><?= e((string) $skillsItem['cat_name']) ?></span>
                        <?php if (!empty($skillsItem['proficiency_note'])): ?>
                            <span class="skill-tile__note"><?= e((string) $skillsItem['proficiency_note']) ?></span>
                        <?php endif; ?>
                        <?php if ($skillsCount > 0): ?>
                            <span class="skill-tile__meta">Used in <?= e($skillsCount) ?> project<?= $skillsCount === 1 ? '' : 's' ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="skills-more">
                <button type="button" class="btn-pf btn-pf-outline btn-pf-sm" data-skills-more aria-expanded="false" hidden></button>
            </div>
        <?php else: ?>
            <p class="text-muted-pf">No skills published yet.</p>
        <?php endif; ?>
    </div>
</section>
<?php
// includes/project-card.php

declare(strict_types=1);

/**
 * One project card.
 * Expects: $projectCard (array from Project), optional $projectFilterable (bool, default false).
 */

if (!defined('BASE_PATH')) {
    exit;
}

/** @var array<string,mixed> $projectCard */
$projectFilterable = $projectFilterable ?? false;

$pcUrl     = project_url((string) $projectCard['slug']);
$pcSkills  = $projectCard['skills'] ?? [];
$pcLive    = Project::safeUrl($projectCard['live_url'] ?? null);
$pcGit     = Project::safeUrl($projectCard['github_url'] ?? null);
$pcInitial = mb_strtoupper(mb_substr(trim((string) $projectCard['title']), 0, 1));
$pcStatus  = (string) ($projectCard['progress_status'] ?? '');
$pcMax     = 4;
?>
<article class="project-card card-pf reveal"
    <?php if ($projectFilterable): ?>
         data-project
         data-type="<?= e((string) ($projectCard['type_slug'] ?? '')) ?>"
         data-origin="<?= e((string) ($projectCard['origin_slug'] ?? '')) ?>"
         data-tech="<?= e(implode(' ', array_column($pcSkills, 'slug'))) ?>"
    <?php endif; ?>>

    <a class="project-card__thumb" href="<?= e($pcUrl) ?>" tabindex="-1" aria-hidden="true">
        <?php if (!empty($projectCard['thumb_url'])): ?>
            <img src="<?= e((string) $projectCard['thumb_url']) ?>"
                 alt="<?= e((string) ($projectCard['thumb_alt'] ?: 'Screenshot of ' . $projectCard['title'])) ?>" loading="lazy">
        <?php else: ?>
            <span class="project-card__empty"><span><?= e($pcInitial) ?></span></span>
        <?php endif; ?>
        <?php if ((int) ($projectCard['is_featured'] ?? 0) === 1): ?>
            <span class="chip chip--solid project-card__badge"><i class="bi bi-star-fill" aria-hidden="true"></i> Featured</span>
        <?php endif; ?>
    </a>

    <div class="project-card__body">
        <div class="project-card__tags">
            <?php if (!empty($projectCard['type_name'])): ?>
                <span class="chip"><?= e((string) $projectCard['type_name']) ?></span>
            <?php endif; ?>
            <?php if ($pcStatus !== ''): ?>
                <span class="chip"><?= e(Project::statusLabel($pcStatus)) ?></span>
            <?php endif; ?>
            <?php if ((int) ($projectCard['is_confidential'] ?? 0) === 1): ?>
                <span class="chip"><i class="bi bi-lock" aria-hidden="true"></i> Confidential</span>
            <?php endif; ?>
        </div>

        <h3 class="project-card__title"><a href="<?= e($pcUrl) ?>"><?= e((string) $projectCard['title']) ?></a></h3>

        <?php if (!empty($projectCard['summary'])): ?>
            <p class="project-card__summary"><?= e((string) $projectCard['summary']) ?></p>
        <?php endif; ?>

        <?php if ($pcSkills): ?>
            <ul class="project-card__tech" aria-label="Technologies">
                <?php foreach (array_slice($pcSkills, 0, $pcMax) as $pcSkill): ?>
                    <li class="chip chip--sm">
                        <?= SkillIcon::html($pcSkill, '', false) ?>
                        <?= e((string) $pcSkill['name']) ?>
                    </li>
                <?php endforeach; ?>
                <?php if (count($pcSkills) > $pcMax): ?>
                    <li class="chip chip--sm">+<?= e(count($pcSkills) - $pcMax) ?></li>
                <?php endif; ?>
            </ul>
        <?php endif; ?>

        <div class="project-card__foot">
            <span class="project-card__more">View details <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
            <span class="project-card__links">
                <?php if ($pcLive !== null): ?>
                    <a class="icon-btn" href="<?= e($pcLive) ?>" target="_blank" rel="noopener noreferrer" aria-label="Live demo of <?= e((string) $projectCard['title']) ?>"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                <?php endif; ?>
                <?php if ($pcGit !== null): ?>
                    <a class="icon-btn" href="<?= e($pcGit) ?>" target="_blank" rel="noopener noreferrer" aria-label="Source code of <?= e((string) $projectCard['title']) ?>"><i class="bi bi-github" aria-hidden="true"></i></a>
                <?php endif; ?>
            </span>
        </div>
    </div>
</article>
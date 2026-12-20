<?php
// index.php

declare(strict_types=1);

/**
 * Public homepage. Sections are loaded from includes/section-{name}.php.
 * Sections that are not built yet appear as placeholders (debug mode only).
 */

require __DIR__ . '/includes/bootstrap.php';

$isHome = true;

require BASE_PATH . '/includes/header.php';
?>

<main id="main">
<?php foreach (Site::sections() as $key => $meta): ?>
    <?php
    $file = Site::sectionFile($key);

    if (is_file($file)) {
        require $file;
        continue;
    }

    if (!is_debug()) {
        continue;
    }
    ?>
    <section id="<?= e($key) ?>" class="placeholder-section">
        <div class="wrap reveal">
            <span class="eyebrow">Placeholder · built in Batch <?= e($meta['batch']) ?></span>
            <h2><?= e($meta['label']) ?> <em>section</em></h2>
            <p class="lead">This block is replaced automatically when <code>includes/section-<?= e($key) ?>.php</code> is added.</p>
        </div>
    </section>
<?php endforeach; ?>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>
<?php
// sitemap.php

declare(strict_types=1);

/** XML sitemap: the homepage plus every published project page. */

require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
echo '  <url><loc>' . e(url('/')) . '</loc></url>' . "\n";

foreach (Project::published() as $project) {
    echo '  <url><loc>' . e(project_url((string) $project['slug'])) . '</loc></url>' . "\n";
}

echo '</urlset>' . "\n";
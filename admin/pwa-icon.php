<?php
// admin/pwa-icon.php

declare(strict_types=1);

/**
 * Draws the app icon (indigo square with an orbit ring) as a PNG with GD, so no image file is needed.
 *   pwa-icon.php?size=192   (allowed: 180, 192, 512)
 * Public on purpose: the browser and the push service fetch it without cookies.
 */

$size = (int) ($_GET['size'] ?? 192);
if (!in_array($size, [180, 192, 512], true) || !extension_loaded('gd')) {
    http_response_code(404);
    exit;
}

$scale = 2;                      // draw at 2x, then shrink for smooth edges
$big   = $size * $scale;
$img   = imagecreatetruecolor($big, $big);

$indigo = imagecolorallocate($img, 79, 70, 229);
$white  = imagecolorallocate($img, 255, 255, 255);
$mint   = imagecolorallocate($img, 94, 234, 212);

imagefilledrectangle($img, 0, 0, $big, $big, $indigo);

$c = intdiv($big, 2);
imagefilledellipse($img, $c, $c, (int) ($big * 0.58), (int) ($big * 0.58), $white);   // outer ring
imagefilledellipse($img, $c, $c, (int) ($big * 0.46), (int) ($big * 0.46), $indigo);
imagefilledellipse($img, $c, $c, (int) ($big * 0.22), (int) ($big * 0.22), $white);   // core

$angle = deg2rad(-40);                                                                // small planet on the ring
$px    = (int) ($c + cos($angle) * $big * 0.29);
$py    = (int) ($c + sin($angle) * $big * 0.29);
imagefilledellipse($img, $px, $py, (int) ($big * 0.1), (int) ($big * 0.1), $mint);

$out = imagecreatetruecolor($size, $size);
imagecopyresampled($out, $img, 0, 0, 0, 0, $size, $size, $big, $big);

header('Content-Type: image/png');
header('Cache-Control: public, max-age=86400');
imagepng($out, null, 6);
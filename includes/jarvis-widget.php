<?php
// includes/jarvis-widget.php

declare(strict_types=1);

/**
 * The Jarvis launcher + panel. Included by includes/footer.php when Jarvis is switched on and configured.
 */

if (!defined('BASE_PATH')) {
    exit;
}

try {
    $jvToken = FormGuard::token('jarvis');
} catch (Throwable) {
    if (is_debug()) {
        echo "\n<!-- Jarvis hidden: APP_KEY is missing or shorter than 32 characters in .env -->\n";
    }
    return;
}

$jvFirst    = Jarvis::ownerFirst();
$jvGreeting = Jarvis::greeting();
$jvStarters = Jarvis::starters();
?>
<div class="jv" id="jv" data-api="<?= e(url('api/jarvis.php')) ?>" data-token="<?= e($jvToken) ?>">

    <p class="jv-teaser" hidden>
        <button type="button" class="jv-teaser__x" aria-label="Dismiss"><i class="bi bi-x" aria-hidden="true"></i></button>
        <span class="jv-teaser__text"><strong>Jarvis online.</strong> Ask me anything about <?= e($jvFirst) ?>.</span>
    </p>

    <button type="button" class="jv-launcher" aria-label="Open Jarvis, the virtual assistant" aria-expanded="false">
        <?= Jarvis::logoSvg() ?>
    </button>

    <section class="jv-panel" role="dialog" aria-label="Jarvis" hidden>
        <span class="jv-corner jv-corner--tl" aria-hidden="true"></span>
        <span class="jv-corner jv-corner--tr" aria-hidden="true"></span>
        <span class="jv-corner jv-corner--bl" aria-hidden="true"></span>
        <span class="jv-corner jv-corner--br" aria-hidden="true"></span>
        <span class="jv-scan" aria-hidden="true"></span>

        <header class="jv-head">
            <span class="jv-head__logo"><?= Jarvis::logoSvg() ?></span>
            <div class="jv-head__text">
                <strong class="jv-head__name">JARVIS</strong>
                <span class="jv-head__status"><i class="jv-dot" aria-hidden="true"></i> Online · virtual assistant</span>
            </div>
            <div class="jv-head__tools">
                <button type="button" class="jv-tool" data-jv-new title="New conversation" aria-label="Start a new conversation"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
                <button type="button" class="jv-tool" data-jv-full title="Full screen" aria-label="Full screen"><i class="bi bi-arrows-fullscreen" aria-hidden="true"></i></button>
                <button type="button" class="jv-tool" data-jv-close title="Close" aria-label="Close Jarvis"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
        </header>

        <div class="jv-boot" hidden aria-hidden="true">
            <?= Jarvis::logoSvg('jv-logo--big') ?>
            <span class="jv-boot__text">Initializing J.A.R.V.I.S.</span>
            <span class="jv-boot__bar"></span>
        </div>

        <div class="jv-body" role="log" aria-live="polite">
            <div class="jv-welcome">
                <?= Jarvis::logoSvg('jv-logo--big') ?>
                <h2 class="jv-welcome__title">At your service.</h2>
                <p class="jv-welcome__text"><?= e($jvGreeting) ?></p>
                <div class="jv-starters">
                    <?php foreach ($jvStarters as $jvStarter): ?>
                        <button type="button" class="jv-chip" data-q="<?= e($jvStarter) ?>"><i class="bi bi-chevron-right" aria-hidden="true"></i> <?= e($jvStarter) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="jv-suggest" hidden></div>

        <form class="jv-form" autocomplete="off">
            <label class="visually-hidden" for="jvInput">Your message to Jarvis</label>
            <textarea class="jv-input" id="jvInput" rows="1" maxlength="<?= e(Jarvis::MAX_INPUT) ?>" placeholder="Ask Jarvis anything…"></textarea>
            <button type="submit" class="jv-send" aria-label="Send message" disabled><i class="bi bi-send-fill" aria-hidden="true"></i></button>
        </form>
        <p class="jv-note">Jarvis is an automated assistant and can make mistakes. For anything important, please contact <?= e($jvFirst) ?> directly. <span class="jv-count" aria-hidden="true"></span></p>
    </section>

    <template id="jvLogoTpl"><?= Jarvis::logoSvg() ?></template>
</div>
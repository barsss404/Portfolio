<?php
// includes/section-contact.php

declare(strict_types=1);

/**
 * Contact section: details + message form. Loaded by index.php (variables are prefixed "ct").
 */

if (!defined('BASE_PATH')) {
    exit;
}

$ctBlock   = Content::block('contact');
$ctEyebrow = (string) ($ctBlock['subtitle'] ?? '') !== '' ? (string) $ctBlock['subtitle'] : 'Contact';
$ctTitle   = Content::heading((string) ($ctBlock['title'] ?? "Let's build something *together*"));
$ctIntro   = (string) ($ctBlock['body'] ?? '');

$ctEmail    = Site::setting('public_email');
$ctPhones   = Site::phones();
$ctLocation = Site::setting('location_text');
$ctAvail    = Site::setting('availability_text');
$ctAway     = Site::setting('availability_status', 'available') !== 'available';
$ctSocial   = Site::socialLinks();

$ctToken     = '';
$ctFormError = null;
try {
    $ctToken = FormGuard::token('contact');
} catch (Throwable $ctEx) {
    $ctFormError = is_debug() ? $ctEx->getMessage() : 'The contact form is temporarily unavailable.';
}

$ctTypes = [
    'general'       => 'General question',
    'freelance'     => 'Freelance project',
    'job'           => 'Job opportunity',
    'collaboration' => 'Collaboration',
    'other'         => 'Something else',
];
?>
<section id="contact" class="section contact" aria-labelledby="contact-title">
    <div class="wrap contact__grid">

        <div class="contact__info">
            <span class="eyebrow reveal"><?= e($ctEyebrow) ?></span>
            <h2 id="contact-title" class="contact__title reveal" data-reveal-delay="0.05s"><?= $ctTitle ?></h2>
            <?php if ($ctIntro !== ''): ?>
                <p class="lead reveal" data-reveal-delay="0.1s"><?= e($ctIntro) ?></p>
            <?php endif; ?>

            <?php if ($ctAvail !== ''): ?>
                <div class="avail reveal<?= $ctAway ? ' is-away' : '' ?>" data-reveal-delay="0.12s">
                    <span class="status-dot" aria-hidden="true"></span> <?= e($ctAvail) ?>
                </div>
            <?php endif; ?>

            <ul class="contact-list reveal" data-reveal-delay="0.15s">
                <?php if ($ctEmail !== ''): ?>
                    <li>
                        <span class="contact-list__icon" aria-hidden="true"><i class="bi bi-envelope"></i></span>
                        <div><span class="contact-list__label">Email</span><a href="mailto:<?= e($ctEmail) ?>"><?= e($ctEmail) ?></a></div>
                    </li>
                <?php endif; ?>
                <?php foreach ($ctPhones as $ctPhone): ?>
                    <li>
                        <span class="contact-list__icon" aria-hidden="true"><i class="bi bi-telephone"></i></span>
                        <div><span class="contact-list__label">Phone</span><a href="tel:<?= e((string) preg_replace('/[^0-9+]/', '', $ctPhone)) ?>"><?= e($ctPhone) ?></a></div>
                    </li>
                <?php endforeach; ?>
                <?php if ($ctLocation !== ''): ?>
                    <li>
                        <span class="contact-list__icon" aria-hidden="true"><i class="bi bi-geo-alt"></i></span>
                        <div><span class="contact-list__label">Location</span><span><?= e($ctLocation) ?></span></div>
                    </li>
                <?php endif; ?>
            </ul>

            <?php if ($ctSocial): ?>
                <div class="social-row reveal" data-reveal-delay="0.2s">
                    <?php foreach ($ctSocial as $ctLink): ?>
                        <a class="icon-btn" href="<?= e((string) $ctLink['url']) ?>" target="_blank" rel="noopener noreferrer"
                           aria-label="<?= e((string) $ctLink['label']) ?>"><i class="<?= e((string) $ctLink['icon_class']) ?>" aria-hidden="true"></i></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card-pf contact-form-card reveal" data-reveal-delay="0.1s">
            <h3>Send a <em>message</em></h3>

            <?php if ($ctFormError !== null): ?>
                <p class="form-status is-error" role="alert"><?= e($ctFormError) ?></p>
            <?php else: ?>
                <form class="form" id="contactForm" method="post" action="<?= e(url('api/contact.php')) ?>"
                      data-ajax-form data-fallback-email="<?= e($ctEmail) ?>" novalidate>
                    <input type="hidden" name="form_token" value="<?= e($ctToken) ?>">
                    <div class="hp-field" aria-hidden="true">
                        <label for="ct-homepage">Leave this field empty</label>
                        <input type="text" id="ct-homepage" name="homepage_url" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="form-grid">
                        <div class="form-field">
                            <label class="field-label" for="ct-name">Full name</label>
                            <input class="input-pf" type="text" id="ct-name" name="full_name" required minlength="2" maxlength="80" autocomplete="name" aria-describedby="ct-name-error">
                            <div class="field-error" id="ct-name-error"></div>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="ct-email">Email</label>
                            <input class="input-pf" type="email" id="ct-email" name="email" required maxlength="190" autocomplete="email" aria-describedby="ct-email-error">
                            <div class="field-error" id="ct-email-error"></div>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="ct-type">I’m reaching out about</label>
                            <select class="input-pf" id="ct-type" name="inquiry_type" required aria-describedby="ct-type-error">
                                <?php foreach ($ctTypes as $ctValue => $ctLabel): ?>
                                    <option value="<?= e($ctValue) ?>"><?= e($ctLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="field-error" id="ct-type-error"></div>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="ct-subject">Subject</label>
                            <input class="input-pf" type="text" id="ct-subject" name="subject" required minlength="3" maxlength="120" aria-describedby="ct-subject-error">
                            <div class="field-error" id="ct-subject-error"></div>
                        </div>

                        <div class="form-field form-field--full">
                            <label class="field-label" for="ct-message">Message</label>
                            <textarea class="input-pf" id="ct-message" name="message" required minlength="10" maxlength="2000" aria-describedby="ct-message-error"></textarea>
                            <div class="form-field__foot">
                                <div class="field-error" id="ct-message-error"></div>
                                <span class="char-count" data-counter-for="ct-message"></span>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn-pf btn-pf-primary"><span data-label>Send message</span> <i class="bi bi-send" aria-hidden="true"></i></button>
                    <p class="form-status" role="status" aria-live="polite"></p>
                </form>
            <?php endif; ?>
        </div>

    </div>
</section>
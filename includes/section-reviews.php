<?php
// includes/section-reviews.php

declare(strict_types=1);

/**
 * Client feedback: summary, a board with the 3 latest approved reviews ("See all" opens a window),
 * and the submit form (with a confirmation pop-up). Board and form have the same height.
 * Loaded by index.php (variables are prefixed "rev").
 */

if (!defined('BASE_PATH')) {
    exit;
}

$revBlock   = Content::block('reviews');
$revEyebrow = (string) ($revBlock['subtitle'] ?? '') !== '' ? (string) $revBlock['subtitle'] : 'Reviews';
$revTitle   = Content::heading((string) ($revBlock['title'] ?? '') !== '' ? (string) $revBlock['title'] : 'Client reviews & *feedback*');
$revIntro   = (string) ($revBlock['body'] ?? '');
$revOwner   = Site::setting('full_name', 'the developer');
$revEmail   = Site::setting('public_email');

$revRows  = [];
$revTotal = 0;
$revAvg   = 0.0;
$revDist  = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

try {
    $revRows = Database::fetchAll(
        "SELECT reviewer_name, reviewer_email, rating, comment, admin_response, COALESCE(approved_at, created_at) AS shown_at
           FROM reviews
          WHERE status = 'approved' AND deleted_at IS NULL
          ORDER BY shown_at DESC, id DESC
          LIMIT 100"
    );
    $revStats = Database::fetchOne(
        "SELECT COUNT(*) AS n, AVG(rating) AS avg_rating
           FROM reviews WHERE status = 'approved' AND deleted_at IS NULL"
    );
    $revTotal = (int) ($revStats['n'] ?? 0);
    $revAvg   = (float) ($revStats['avg_rating'] ?? 0);

    foreach (Database::fetchAll(
        "SELECT rating, COUNT(*) AS n FROM reviews
          WHERE status = 'approved' AND deleted_at IS NULL GROUP BY rating"
    ) as $revDistRow) {
        $revDist[(int) $revDistRow['rating']] = (int) $revDistRow['n'];
    }
} catch (Throwable) {
    $revRows  = [];
    $revTotal = 0;
}

// Form token (needs APP_KEY in .env)
$revToken     = '';
$revFormError = null;
try {
    $revToken = FormGuard::token('review');
} catch (Throwable $revEx) {
    $revFormError = is_debug() ? $revEx->getMessage() : 'The review form is temporarily unavailable.';
}

$revStars = static function (int $n): string {
    $html = '';
    for ($i = 1; $i <= 5; $i++) {
        $html .= '<i class="bi bi-star-fill' . ($i <= $n ? '' : ' is-off') . '" aria-hidden="true"></i>';
    }
    return '<span class="stars" role="img" aria-label="Rated ' . $n . ' out of 5">' . $html . '</span>';
};

$revDate = static function (?string $value): string {
    if ($value === null || $value === '') {
        return '';
    }
    try {
        return (new DateTimeImmutable($value))->format('M j, Y');
    } catch (Throwable) {
        return '';
    }
};

/** jo***@gmail.com : the address is partly hidden. */
$revMask = static function (string $email): string {
    $at = strrpos($email, '@');
    if ($at === false || $at < 1) {
        return '';
    }
    $local = substr($email, 0, $at);
    return mb_substr($local, 0, mb_strlen($local) > 2 ? 2 : 1) . '***' . substr($email, $at);
};

/** One review (safe HTML). */
$revItem = static function (array $row) use ($revStars, $revDate, $revMask, $revOwner): string {
    $mask  = $revMask((string) $row['reviewer_email']);
    $shown = $revDate((string) $row['shown_at']);

    $html  = '<header class="rev-card__head"><span class="rev-card__avatar" aria-hidden="true">' . e(mb_strtoupper(mb_substr(trim((string) $row['reviewer_name']), 0, 1))) . '</span>';
    $html .= '<div><strong class="rev-card__name">' . e((string) $row['reviewer_name']) . '</strong>';
    if ($mask !== '') {
        $html .= '<span class="rev-card__mail">' . e($mask) . '</span>';
    }
    if ($shown !== '') {
        $html .= '<span class="rev-card__date">' . e($shown) . '</span>';
    }
    $html .= '</div>' . $revStars((int) $row['rating']) . '</header>';

    $html .= '<div class="clamp" data-clamp style="--clamp-h:5.5rem"><div class="clamp__body"><p class="rev-card__text mb-0">'
        . nl2br(e((string) $row['comment']), false) . '</p>';
    if (!empty($row['admin_response'])) {
        $html .= '<div class="rev-reply"><span class="rev-reply__label"><i class="bi bi-reply-fill" aria-hidden="true"></i> Response from ' . e($revOwner)
            . '</span><p class="mb-0">' . nl2br(e((string) $row['admin_response']), false) . '</p></div>';
    }
    return $html . '</div><button type="button" class="clamp__btn" hidden aria-expanded="false">See more</button></div>';
};

$revVisible = 3;
?>
<section id="reviews" class="section section-alt reviews" aria-labelledby="reviews-title">
    <div class="wrap">
        <div class="section-head reveal">
            <span class="eyebrow"><?= e($revEyebrow) ?></span>
            <h2 id="reviews-title"><?= $revTitle ?></h2>
            <?php if ($revIntro !== ''): ?>
                <p class="lead"><?= e($revIntro) ?></p>
            <?php endif; ?>
        </div>

        <?php if ($revTotal > 0): ?>
            <div class="card-pf rev-summary reveal">
                <div class="rev-summary__score">
                    <span class="rev-summary__num"><?= e(number_format($revAvg, 1)) ?></span>
                    <?= $revStars((int) round($revAvg)) ?>
                    <span class="rev-summary__count"><?= e($revTotal) ?> review<?= $revTotal === 1 ? '' : 's' ?></span>
                </div>
                <ul class="dist" aria-label="Rating breakdown">
                    <?php foreach ([5, 4, 3, 2, 1] as $revStar): ?>
                        <li>
                            <span class="dist__label"><?= e($revStar) ?> <i class="bi bi-star-fill" aria-hidden="true"></i></span>
                            <progress class="dist__bar" max="100" value="<?= e((int) round(($revDist[$revStar] / $revTotal) * 100)) ?>"
                                      aria-label="<?= e($revStar) ?> star reviews"></progress>
                            <span class="dist__n"><?= e($revDist[$revStar]) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="rev-layout">
            <div class="card-pf rev-board reveal">
                <?php if ($revRows): ?>
                    <ul class="rev-list">
                        <?php foreach (array_slice($revRows, 0, $revVisible) as $revRow): ?>
                            <li class="rev-item"><?= $revItem($revRow) ?></li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if (count($revRows) > $revVisible): ?>
                        <button type="button" class="btn-pf btn-pf-outline btn-pf-sm rev-all" data-rev-all data-title="All feedback (<?= e(count($revRows)) ?>)">
                            See all <?= e(count($revRows)) ?> feedbacks <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </button>
                        <template id="revAllTpl">
                            <ul class="rev-list rev-list--dialog">
                                <?php foreach ($revRows as $revRow): ?>
                                    <li class="rev-item"><?= $revItem($revRow) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </template>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="proj-empty">
                        <i class="bi bi-chat-heart" aria-hidden="true"></i>
                        <p class="lead mb-0">No reviews yet. Be the first to share your feedback.</p>
                    </div>
                <?php endif; ?>
            </div>

            <aside class="card-pf rev-form-card reveal" aria-labelledby="review-form-title">
                <h3 id="review-form-title">Leave a <em>review</em></h3>
                <p class="text-muted-pf">Your feedback is checked before it appears here. Your email is never shown in full.</p>

                <?php if ($revFormError !== null): ?>
                    <p class="form-status is-error" role="alert"><?= e($revFormError) ?></p>
                <?php else: ?>
                    <form class="form" id="reviewForm" method="post" action="<?= e(url('api/review.php')) ?>"
                          data-ajax-form data-confirm-submit data-fallback-email="<?= e($revEmail) ?>" novalidate>
                        <input type="hidden" name="form_token" value="<?= e($revToken) ?>">
                        <div class="hp-field" aria-hidden="true">
                            <label for="rv-homepage">Leave this field empty</label>
                            <input type="text" id="rv-homepage" name="homepage_url" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="rv-name">Your name</label>
                            <input class="input-pf" type="text" id="rv-name" name="reviewer_name" required minlength="2" maxlength="80" autocomplete="name" aria-describedby="rv-name-error">
                            <div class="field-error" id="rv-name-error"></div>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="rv-email">Email <span class="field-hint">(partly hidden publicly)</span></label>
                            <input class="input-pf" type="email" id="rv-email" name="reviewer_email" required maxlength="190" autocomplete="email" aria-describedby="rv-email-error">
                            <div class="field-error" id="rv-email-error"></div>
                        </div>

                        <fieldset class="form-field rating-input" data-rating-group data-error-id="rv-rating-error">
                            <legend class="field-label">Your rating</legend>
                            <div class="rating-input__stars">
                                <?php for ($revI = 5; $revI >= 1; $revI--): ?>
                                    <input type="radio" name="rating" id="rv-star-<?= e($revI) ?>" value="<?= e($revI) ?>">
                                    <label for="rv-star-<?= e($revI) ?>" title="<?= e($revI) ?> out of 5">
                                        <i class="bi bi-star-fill" aria-hidden="true"></i>
                                        <span class="visually-hidden"><?= e($revI) ?> out of 5</span>
                                    </label>
                                <?php endfor; ?>
                            </div>
                            <div class="field-error" id="rv-rating-error"></div>
                        </fieldset>

                        <div class="form-field">
                            <label class="field-label" for="rv-comment">Your feedback</label>
                            <textarea class="input-pf" id="rv-comment" name="comment" required minlength="10" maxlength="1000" aria-describedby="rv-comment-error"></textarea>
                            <div class="form-field__foot">
                                <div class="field-error" id="rv-comment-error"></div>
                                <span class="char-count" data-counter-for="rv-comment"></span>
                            </div>
                        </div>

                        <button type="submit" class="btn-pf btn-pf-primary"><span data-label>Submit review</span> <i class="bi bi-send" aria-hidden="true"></i></button>
                        <p class="form-status" role="status" aria-live="polite"></p>
                    </form>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</section>
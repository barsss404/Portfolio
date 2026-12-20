<?php
// includes/review-detail.php

declare(strict_types=1);

/**
 * One review: the comment, moderation actions, the public response form and reviewer details.
 * Included by admin/reviews.php, which prepares:
 *   $review, $backUrl, $formUrl, $responseForm, $responseError
 */

if (!defined('BASE_PATH')) {
    exit;
}

/**
 * @var array<string,mixed> $review
 * @var string              $backUrl
 * @var string              $formUrl
 * @var string              $responseForm
 * @var string              $responseError
 */

$fmt = static function (?string $value): string {
    $time = strtotime((string) $value);
    return $time ? date('M j, Y g:i A', $time) : '';
};

$reviewId     = (int) $review['id'];
$status       = (string) $review['status'];
$isUnverified = $status === 'unverified';
$isApproved   = $status === 'approved';
$hasResponse  = trim((string) ($review['admin_response'] ?? '')) !== '';
$mailto       = 'mailto:' . (string) $review['reviewer_email'];

/** A small POST form with a text button. */
$postButton = static function (string $action, string $label, string $icon, string $class = '', string $confirm = '') use ($formUrl, $reviewId): string {
    return '<form method="post" action="' . e($formUrl) . '" class="msg-action"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . Session::csrfField()
        . '<input type="hidden" name="id" value="' . $reviewId . '"><input type="hidden" name="action" value="' . e($action) . '">'
        . '<button type="submit" class="btn-pf btn-pf-outline btn-pf-sm ' . e($class) . '"><i class="bi ' . e($icon) . '" aria-hidden="true"></i> ' . e($label) . '</button></form>';
};

$buttons = '';
if (!$isUnverified) {
    if (!$isApproved) {
        $buttons .= $postButton('approve', 'Approve & publish', 'bi-patch-check');
    }
    if ($status === 'pending' || $isApproved) {
        $buttons .= $postButton('reject', 'Reject', 'bi-x-circle');
    }
    if ($status !== 'archived') {
        $buttons .= $postButton('archive', 'Archive', 'bi-archive');
    }
    if ($status === 'rejected' || $status === 'archived') {
        $buttons .= $postButton('restore', 'Move to pending', 'bi-arrow-counterclockwise');
    }
}
?>

<div class="msg-layout">
    <div class="msg-main">

        <article class="card-pf msg-card" aria-label="Review">
            <header class="msg-card__head">
                <span class="msg-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim((string) $review['reviewer_name']), 0, 1))) ?></span>
                <div class="msg-card__who">
                    <strong><?= e((string) $review['reviewer_name']) ?></strong>
                    <a href="<?= e($mailto) ?>"><?= e((string) $review['reviewer_email']) ?></a>
                </div>
                <span class="badge-status badge-status--<?= e($status) ?>"><?= e(ucfirst($status)) ?></span>
            </header>

            <p class="rv-rating">
                <?= ReviewsAdmin::stars((int) $review['rating']) ?>
                <strong><?= e((int) $review['rating']) ?> / 5</strong>
                <span class="msg-card__when"><?= e($fmt((string) $review['created_at'])) ?></span>
            </p>

            <div class="msg-body"><?= nl2br(e((string) $review['comment']), false) ?></div>
        </article>

        <?php if ($isUnverified): ?>
            <p class="alert-pf"><i class="bi bi-info-circle" aria-hidden="true"></i> The reviewer has not confirmed their email address yet, so this review cannot be moderated or answered. If they never confirm it, you can delete it.</p>
        <?php elseif ($isApproved): ?>
            <p class="alert-pf alert-pf--ok"><i class="bi bi-eye" aria-hidden="true"></i> This review is visible on your website.</p>
        <?php else: ?>
            <p class="alert-pf"><i class="bi bi-eye-slash" aria-hidden="true"></i> This review is <strong>not</strong> visible on your website. Approve it to publish it.</p>
        <?php endif; ?>

        <?php if (!$isUnverified): ?>
            <section class="card-pf msg-reply" aria-labelledby="resp-title">
                <h2 id="resp-title" class="pe-card__title">Your public <em>response</em></h2>
                <p class="field-help">Shown under the review on your website while the review is approved. Visitors can read it, and no email is sent to the reviewer.</p>

                <?php if ($responseError !== ''): ?>
                    <p class="alert-pf alert-pf--error" role="alert"><?= e($responseError) ?></p>
                <?php endif; ?>

                <form method="post" action="<?= e($formUrl) ?>" class="form" id="responseForm">
                    <?= Session::csrfField() ?>
                    <input type="hidden" name="action" value="respond">
                    <input type="hidden" name="id" value="<?= $reviewId ?>">

                    <div class="form-field">
                        <label class="field-label" for="response-body">Response</label>
                        <textarea class="input-pf" id="response-body" name="response" rows="6" maxlength="<?= e(ReviewsAdmin::RESPONSE_MAX) ?>" required<?= $responseError !== '' ? ' aria-invalid="true"' : '' ?>><?= e($responseForm) ?></textarea>
                        <div class="form-field__foot"><span></span><span class="char-count" data-counter-for="response-body"></span></div>
                    </div>

                    <div><button type="submit" class="btn-pf btn-pf-primary"><i class="bi bi-reply-fill" aria-hidden="true"></i> <?= $hasResponse ? 'Update response' : 'Publish response' ?></button></div>
                </form>

                <?php if ($hasResponse): ?>
                    <div class="rv-remove">
                        <?= $postButton('remove_response', 'Remove response', 'bi-x-lg', 'media-delete', 'Remove your response from this review?') ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>

    <aside class="msg-aside" aria-label="Review details">
        <section class="card-pf pe-card">
            <p class="footer-heading">Moderation</p>
            <div class="msg-actions">
                <?= $buttons ?>
                <?= $postButton('delete', 'Delete', 'bi-trash3', 'media-delete', 'Delete this review? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.') ?>
            </div>
            <?php if ($isUnverified): ?><p class="field-help">Moderation buttons appear once the reviewer confirms their email.</p><?php endif; ?>
        </section>

        <section class="card-pf pe-card">
            <p class="footer-heading">Details</p>
            <dl class="case-facts">
                <div><dt>Name</dt><dd><?= e((string) $review['reviewer_name']) ?></dd></div>
                <div><dt>Email</dt><dd><a href="<?= e($mailto) ?>"><?= e((string) $review['reviewer_email']) ?></a></dd></div>
                <div><dt>Rating</dt><dd><?= e((int) $review['rating']) ?> out of 5</dd></div>
                <div><dt>Submitted</dt><dd><?= e($fmt((string) $review['created_at'])) ?></dd></div>
                <?php if (!empty($review['approved_at'])): ?><div><dt>Approved</dt><dd><?= e($fmt((string) $review['approved_at'])) ?></dd></div><?php endif; ?>
                <?php if (!empty($review['responded_at'])): ?><div><dt>Responded</dt><dd><?= e($fmt((string) $review['responded_at'])) ?></dd></div><?php endif; ?>
                <?php if (!empty($review['ip_address'])): ?><div><dt>IP address</dt><dd><?= e((string) $review['ip_address']) ?></dd></div><?php endif; ?>
            </dl>
        </section>
    </aside>
</div>
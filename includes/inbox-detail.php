<?php
// includes/inbox-detail.php

declare(strict_types=1);

/**
 * One message: conversation, reply form, sender details and actions.
 * Included by admin/messages.php, which prepares:
 *   $message, $history, $mailReady, $backUrl, $formUrl, $replyForm, $replyErrors, $replyNote
 */

if (!defined('BASE_PATH')) {
    exit;
}

/**
 * @var array<string,mixed>               $message
 * @var array<int,array<string,mixed>>    $history
 * @var bool                              $mailReady
 * @var string                            $backUrl
 * @var string                            $formUrl
 * @var array{subject:string,body:string} $replyForm
 * @var array<string,string>              $replyErrors
 * @var string                            $replyNote
 */

$fmt = static function (?string $value): string {
    $time = strtotime((string) $value);
    return $time ? date('M j, Y g:i A', $time) : '';
};

$messageId = (int) $message['id'];
$status    = (string) $message['status'];
$topic     = Inbox::TOPICS[(string) $message['inquiry_type']] ?? ucfirst((string) $message['inquiry_type']);
$isSpam    = $status === 'spam';
$mailto    = 'mailto:' . (string) $message['email'];

/** A small POST form with a text button. */
$postButton = static function (string $action, string $label, string $icon, string $class = '', string $confirm = '') use ($formUrl, $messageId): string {
    return '<form method="post" action="' . e($formUrl) . '" class="msg-action"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . Session::csrfField()
        . '<input type="hidden" name="id" value="' . $messageId . '"><input type="hidden" name="action" value="' . e($action) . '">'
        . '<button type="submit" class="btn-pf btn-pf-outline btn-pf-sm ' . e($class) . '"><i class="bi ' . e($icon) . '" aria-hidden="true"></i> ' . e($label) . '</button></form>';
};
?>

<div class="msg-layout">
    <div class="msg-main">

        <article class="card-pf msg-card" aria-labelledby="msg-subject">
            <header class="msg-card__head">
                <span class="msg-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim((string) $message['full_name']), 0, 1))) ?></span>
                <div class="msg-card__who">
                    <strong><?= e((string) $message['full_name']) ?></strong>
                    <a href="<?= e($mailto) ?>"><?= e((string) $message['email']) ?></a>
                </div>
                <span class="badge-status badge-status--<?= e($status) ?>"><?= e(ucfirst($status)) ?></span>
            </header>
            <h2 id="msg-subject" class="msg-card__subject"><?= e((string) $message['subject']) ?></h2>
            <p class="msg-card__meta"><span class="chip chip--sm"><?= e($topic) ?></span> <?= e($fmt((string) $message['created_at'])) ?></p>
            <div class="msg-body"><?= nl2br(e((string) $message['message']), false) ?></div>
        </article>

        <?php foreach ($message['replies'] as $reply): ?>
            <?php $delivery = (string) $reply['delivery_status']; ?>
            <article class="card-pf msg-card msg-card--reply" aria-label="Your reply">
                <header class="msg-card__head">
                    <span class="msg-avatar msg-avatar--you" aria-hidden="true"><i class="bi bi-reply-fill"></i></span>
                    <div class="msg-card__who">
                        <strong><?= e((string) ($reply['display_name'] ?: 'You')) ?> <span class="text-muted-pf">replied</span></strong>
                        <span class="msg-card__when"><?= e($fmt((string) ($reply['sent_at'] ?: $reply['created_at']))) ?></span>
                    </div>
                    <span class="badge-status badge-status--<?= $delivery === 'sent' ? 'sent' : ($delivery === 'failed' ? 'spam' : 'read') ?>">
                        <?= $delivery === 'sent' ? 'Delivered' : ($delivery === 'failed' ? 'Not delivered' : 'Pending') ?>
                    </span>
                </header>
                <p class="msg-card__subject msg-card__subject--sm"><?= e((string) $reply['subject']) ?></p>
                <div class="msg-body"><?= nl2br(e((string) $reply['body']), false) ?></div>

                <?php if ($delivery !== 'sent'): ?>
                    <div class="msg-fail">
                        <?php if (!empty($reply['error_message'])): ?>
                            <p class="mb-2"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> <?= e((string) $reply['error_message']) ?></p>
                        <?php endif; ?>
                        <form method="post" action="<?= e($formUrl) ?>" class="msg-action">
                            <?= Session::csrfField() ?>
                            <input type="hidden" name="action" value="resend">
                            <input type="hidden" name="reply_id" value="<?= (int) $reply['id'] ?>">
                            <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Resend</button>
                        </form>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>

        <section class="card-pf msg-reply" aria-labelledby="reply-title">
            <h2 id="reply-title" class="pe-card__title">Write a <em>reply</em></h2>

            <?php if ($isSpam): ?>
                <p class="alert-pf alert-pf--info">This message is marked as spam, so replying is switched off. If it is a real person, press <strong>Not spam</strong> on the right.</p>
            <?php else: ?>
                <?php if (!$mailReady): ?>
                    <p class="alert-pf alert-pf--info"><i class="bi bi-info-circle" aria-hidden="true"></i> Email is not set up yet. A reply will be saved here and you can press <strong>Resend</strong> once the <code>MAIL_*</code> values in <code>.env</code> are filled in.</p>
                <?php endif; ?>
                <?php if ($replyNote !== ''): ?>
                    <p class="alert-pf alert-pf--error" role="alert"><?= e($replyNote) ?></p>
                <?php endif; ?>

                <p class="field-help">Sent to <strong><?= e((string) $message['email']) ?></strong> from your configured email account. The visitor's original message is quoted below your text.</p>

                <form method="post" action="<?= e($formUrl) ?>" class="form" id="replyForm">
                    <?= Session::csrfField() ?>
                    <input type="hidden" name="action" value="reply">

                    <div class="form-field">
                        <label class="field-label" for="reply-subject">Subject</label>
                        <input class="input-pf" type="text" id="reply-subject" name="subject" value="<?= e($replyForm['subject']) ?>" maxlength="200" required<?= isset($replyErrors['subject']) ? ' aria-invalid="true"' : '' ?>>
                        <?php if (isset($replyErrors['subject'])): ?><div class="field-error" role="alert"><?= e($replyErrors['subject']) ?></div><?php endif; ?>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="reply-body">Your reply</label>
                        <textarea class="input-pf" id="reply-body" name="body" rows="9" maxlength="5000" required<?= isset($replyErrors['body']) ? ' aria-invalid="true"' : '' ?>><?= e($replyForm['body']) ?></textarea>
                        <div class="form-field__foot">
                            <?php if (isset($replyErrors['body'])): ?><div class="field-error" role="alert"><?= e($replyErrors['body']) ?></div><?php else: ?><span></span><?php endif; ?>
                            <span class="char-count" data-counter-for="reply-body"></span>
                        </div>
                    </div>

                    <div><button type="submit" class="btn-pf btn-pf-primary" id="replySend"><span data-label>Send reply</span> <i class="bi bi-send" aria-hidden="true"></i></button></div>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <aside class="msg-aside" aria-label="Message details">
        <section class="card-pf pe-card">
            <p class="footer-heading">Sender</p>
            <dl class="case-facts">
                <div><dt>Name</dt><dd><?= e((string) $message['full_name']) ?></dd></div>
                <div><dt>Email</dt><dd><a href="<?= e($mailto) ?>"><?= e((string) $message['email']) ?></a></dd></div>
                <div><dt>Topic</dt><dd><?= e($topic) ?></dd></div>
                <div><dt>Received</dt><dd><?= e($fmt((string) $message['created_at'])) ?></dd></div>
                <?php if (!empty($message['ip_address'])): ?><div><dt>IP address</dt><dd><?= e((string) $message['ip_address']) ?></dd></div><?php endif; ?>
                <?php if (!empty($message['replied_at'])): ?><div><dt>Last reply</dt><dd><?= e($fmt((string) $message['replied_at'])) ?></dd></div><?php endif; ?>
            </dl>
        </section>

        <section class="card-pf pe-card">
            <p class="footer-heading">Actions</p>
            <div class="msg-actions">
                <?php if ($status === 'archived' || $isSpam): ?>
                    <?= $postButton('restore', $isSpam ? 'Not spam' : 'Move to inbox', 'bi-inbox') ?>
                <?php else: ?>
                    <?= $postButton('mark_unread', 'Mark as unread', 'bi-envelope') ?>
                    <?= $postButton('archive', 'Archive', 'bi-archive') ?>
                    <?= $postButton('spam', 'Mark as spam', 'bi-shield-exclamation') ?>
                <?php endif; ?>
                <?= $postButton('delete', 'Delete', 'bi-trash3', 'media-delete', 'Delete this message? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.') ?>
            </div>
        </section>

        <?php if ($history !== []): ?>
            <section class="card-pf pe-card">
                <p class="footer-heading">Earlier conversation with this sender</p>
                <ul class="msg-history">
                    <?php foreach ($history as $other): ?>
                        <li>
                            <a href="<?= e(url('admin/messages.php?id=' . (int) $other['id'])) ?>"><?= e((string) $other['subject']) ?></a>
                            <small><?= e($fmt((string) $other['created_at'])) ?> · <?= e(ucfirst((string) $other['status'])) ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </aside>
</div>
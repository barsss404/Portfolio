<?php
// api/review.php

declare(strict_types=1);

/**
 * POST endpoint for the review form. Saves the review as PENDING (waiting for your approval),
 * notifies you at once, and replies with JSON. No email confirmation and no per-email limit.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

FormApi::guard('review');

try {
    $name    = FormApi::line('reviewer_name');
    $email   = strtolower(FormApi::line('reviewer_email'));
    $comment = FormApi::multiline('comment');
    $rating  = filter_var($_POST['rating'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);

    // ---------- Validation ----------
    $errors = [];
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
        $errors['reviewer_name'] = 'Please enter your name (2 to 80 characters).';
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
        $errors['reviewer_email'] = 'Enter a valid email address.';
    }
    if ($rating === false) {
        $errors['rating'] = 'Please choose a star rating.';
    }
    if (mb_strlen($comment) < 10 || mb_strlen($comment) > 1000) {
        $errors['comment'] = 'Your feedback should be 10 to 1000 characters.';
    } elseif (preg_match_all('~https?://|www\.~i', $comment) > 2) {
        $errors['comment'] = 'Please include no more than 2 links.';
    }

    if ($errors !== []) {
        FormApi::respond(false, 'Please check the highlighted fields.', $errors, 422);
    }

    // ---------- Flood protection (generous: only stops bots) ----------
    $ip = FormApi::ip();
    if (!RateLimiter::allow('review_ip', $ip, 20, 3600)) {
        FormApi::respond(false, 'Too many submissions from this connection. Please try again in a while.', [], 429);
    }

    // ---------- Double-click protection: the exact same feedback within an hour ----------
    $duplicate = Database::fetchValue(
        'SELECT id FROM reviews WHERE reviewer_email = ? AND comment = ? AND created_at > (NOW() - INTERVAL 1 HOUR) AND deleted_at IS NULL LIMIT 1',
        [$email, $comment]
    );
    if ($duplicate !== null) {
        FormApi::respond(true, 'Thank you! I already received this feedback.');
    }

    // ---------- Save (waits for your approval) ----------
    $reviewId = Database::insert(
        "INSERT INTO reviews (reviewer_name, reviewer_email, rating, comment, status, ip_address)
         VALUES (?, ?, ?, ?, 'pending', ?)",
        [$name, $email, (int) $rating, $comment, $ip]
    );

    // ---------- Notify the owner (never blocks the visitor) ----------
    Notifier::notify(
        'review',
        'New review awaiting moderation',
        $name . ' left a ' . (int) $rating . '-star review.',
        'admin/reviews.php?id=' . $reviewId,
        ['Name' => $name, 'Email' => $email, 'Rating' => (int) $rating . ' / 5'],
        $comment,
        ['reply_to' => $email, 'reply_name' => $name, 'related_type' => 'review', 'related_id' => $reviewId]
    );

    FormApi::respond(true, 'Thank you! Your feedback was sent and will appear on the site after it has been checked.');
} catch (Throwable $e) {
    error_log('api/review: ' . $e->getMessage());
    FormApi::respond(false, 'Sorry, your feedback could not be saved right now. Please try again later.', [], 500);
}
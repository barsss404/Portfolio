<?php
// api/contact.php

declare(strict_types=1);

/**
 * POST endpoint for the contact form. Replies with JSON.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

FormApi::guard('contact');

$typeLabels = [
    'general'       => 'General question',
    'freelance'     => 'Freelance project',
    'job'           => 'Job opportunity',
    'collaboration' => 'Collaboration',
    'other'         => 'Something else',
];

try {
    $name    = FormApi::line('full_name');
    $email   = strtolower(FormApi::line('email'));
    $type    = FormApi::line('inquiry_type');
    $subject = FormApi::line('subject');
    $message = FormApi::multiline('message');

    // ---------- Validation ----------
    $errors = [];
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
        $errors['full_name'] = 'Please enter your name (2 to 80 characters).';
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (!isset($typeLabels[$type])) {
        $errors['inquiry_type'] = 'Please choose a topic.';
    }
    if (mb_strlen($subject) < 3 || mb_strlen($subject) > 120) {
        $errors['subject'] = 'Please enter a subject (3 to 120 characters).';
    }
    if (mb_strlen($message) < 10 || mb_strlen($message) > 2000) {
        $errors['message'] = 'Your message should be 10 to 2000 characters.';
    } elseif (preg_match_all('~https?://|www\.~i', $message) > 3) {
        $errors['message'] = 'Please include no more than 3 links.';
    }

    if ($errors !== []) {
        FormApi::respond(false, 'Please check the highlighted fields.', $errors, 422);
    }

    // ---------- Rate limits ----------
    $ip = FormApi::ip();
    if (!RateLimiter::allow('contact_ip', $ip, 5, 3600) || !RateLimiter::allow('contact_email', $email, 3, 86400)) {
        FormApi::respond(false, 'You have sent several messages recently. Please try again later.', [], 429);
    }

    // ---------- Duplicate protection (same sender + same text within an hour) ----------
    $duplicate = Database::fetchValue(
        'SELECT id FROM contact_messages
          WHERE email = ? AND message = ? AND created_at > (NOW() - INTERVAL 1 HOUR) LIMIT 1',
        [$email, $message]
    );
    if ($duplicate !== null) {
        FormApi::respond(true, 'Thank you! I already received this message and will get back to you soon.');
    }

    // ---------- Save ----------
    $id = Database::insert(
        'INSERT INTO contact_messages (full_name, email, subject, message, inquiry_type, status, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$name, $email, $subject, $message, $type, 'unread', $ip, FormApi::userAgent()]
    );

    // ---------- Notify the owner (never blocks the visitor) ----------
    Notifier::notify(
        'message',
        'New message from ' . $name,
        $name . ' wrote: ' . $subject,
        'admin/messages.php?id=' . $id,
        [
            'From'    => $name,
            'Email'   => $email,
            'Topic'   => $typeLabels[$type],
            'Subject' => $subject,
        ],
        $message,
        ['reply_to' => $email, 'reply_name' => $name, 'related_type' => 'contact_message', 'related_id' => $id]
    );

    FormApi::respond(true, 'Thank you! Your message has been sent. I will get back to you soon.');
} catch (Throwable $e) {
    error_log('api/contact: ' . $e->getMessage());
    FormApi::respond(
        false,
        'Sorry, your message could not be saved right now. Please email me directly at ' . Site::setting('public_email') . '.',
        [],
        500
    );
}
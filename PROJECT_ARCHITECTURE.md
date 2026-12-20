# Architecture

## Pattern

Plain PHP, no framework. Every page starts with `includes/bootstrap.php` (autoloader: class Foo => includes/Foo.php,
.env loader, error handling, timezone). Pages are thin: they validate, call a class, render. Classes hold the logic.

## Folders

- `/` public pages: index.php, project.php, download.php, verify-review.php, sitemap.php
- `admin/` dashboard pages (all call `Auth::require()`), plus sw.js, manifest.php, pwa-icon.php, push-api.php
- `api/` JSON form endpoints (contact.php, review.php)
- `includes/` classes (Database, Auth, Session, Uploader, Mailer, Push, Trash, _Admin data classes) and section-_.php
- `assets/css`, `assets/js`: section-_.css/js and admin-_.css/js are loaded automatically by glob
- `uploads/` public images · `storage/private/` private PDFs · `storage/logs/` error log · `cli/` command-line tools

## Data flow (admin write)

POST -> CSRF check -> `XAdmin::validate()` -> `XAdmin::save()` (one transaction) -> Activity::log -> flash -> redirect.
Deletes are soft: `deleted_at = NOW()` + a `recycle_bin` row (purge_after = +30 days). `Trash::autoPurge()` runs once a day
when the admin is opened and deletes only expired items.

## Database (34 tables)

Content: projects, project_categories, project_images, project_links, project_skills, skills, skill_categories,
experiences, experience_highlights, education, achievements, achievement_categories, achievement_attachments,
documents, media, site_content, settings, social_links, themes.
Engagement: contact_messages, message_replies, reviews, review_verifications, notifications, notification_preferences,
push_subscriptions, push_deliveries, mail_log.
System: admins, password_resets, login_attempts, rate_limits, activity_logs, recycle_bin.
Key relations: projects -> categories (type, origin), media (thumbnail); project_skills (many-to-many);
achievement_attachments -> achievements + media; documents -> media; message_replies -> contact_messages;
review_verifications -> reviews; push_deliveries -> notifications + push_subscriptions.

## Workflows

- Review: submit -> unverified -> email link -> pending -> approve (public) / reject / archive; owner response shown while approved.
- Message: unread -> read -> replied (only after the email is delivered) / archived / spam.
- Password reset: hashed single-use token (30 min); completing it signs out all sessions.
- Push: browser subscribes (VAPID public key) -> push_subscriptions; Notifier -> Push::sendToAll (encrypted, RFC 8291).

# ===== Jarvis =====

JARVIS_KEY=gsk_PASTE_YOUR_KEY_HERE
JARVIS_URL=https://api.groq.com/openai/v1/chat/completions
JARVIS_MODEL=llama-3.3-70b-versatile
JARVIS_FALLBACK=llama-3.1-8b-instant

# Project Requirements: Jony Mar S. Barrete Portfolio

Dynamic portfolio website (public) plus a private admin dashboard (sole administrator, no registration).
Stack: HTML5, CSS3, Bootstrap 5, vanilla JavaScript, PHP 8.1+, MySQL/MariaDB (PDO), PHPMailer.
Principles: no invented personal data, security over convenience, free tools only.

## Public site

Hero (portrait, orbit chips, availability, socials) · About · Skills · Experience · Education
Achievements (certificates, lightbox) · Projects (filters, case-study pages) · Resume & CV (view + download)
Reviews (email-verified, moderated, owner replies) · Contact · Footer · 5 themes (persistent, OS-aware).

## Admin modules

Dashboard · Projects · Experience · Skills · Education · Achievements (attachments) · Resume & CV
Media library · Categories · Messages (reply by email) · Reviews (moderate + public reply)
Notifications (history, preferences, Web Push) · Appearance · Website settings · Recycle bin (30 days)
Activity log · Security (password change/reset).

## Security requirements

password_hash, session regeneration/expiry, login rate limiting, CSRF on every POST, PDO prepared statements,
output escaping, MIME-validated re-encoded uploads, private PDFs served by download.php, protected folders, no secrets in logs.

## Notifications

Email (PHPMailer, Gmail SMTP 587/STARTTLS) as backup; phone via Web Push (VAPID, no paid service); per-event preferences.

## Hosting target

Local: XAMPP on Windows. Production: InfinityFree (PHP 8.3, MariaDB, free SSL on subdomains).

# Jony Mar S. Barrete | Full-Stack Developer Portfolio

A complete portfolio **website with a private admin dashboard**, built from scratch with plain PHP, MySQL, Bootstrap 5 and vanilla JavaScript (no framework). Every piece of public content is managed from the dashboard.

**Live site:** https://jnmr-portfolio.site.je

## Features

### Public website

- Hero with portrait, animated background and a scrolling technology strip
- About, Skills (filterable, with uploaded icons), Experience timeline, Education
- Achievements with certificates (featured cards + auto-sliding carousel)
- Projects with filters (type, origin, technology) and case-study pages
- Resume and CV center (view and download PDFs)
- Client reviews with star ratings, moderation and owner replies
- Contact form saved to the database and sent by email
- 5 switchable themes (separate choice for visitors and for the dashboard)
- **Jarvis**, a virtual assistant that answers questions about the owner, offers link buttons and follow-up questions (Groq API)
- SEO: meta tags, Open Graph, sitemap, robots.txt, clean URLs

### Admin dashboard

- Secure sign-in (rate limiting, password reset by email), dashboard with real statistics and charts
- Manage projects, skills, experience, education, achievements (with attachments), resume/CV, media library
- Messages inbox with email replies, reviews moderation with public replies
- Notifications by email and **phone/desktop push notifications** (Web Push, VAPID, no paid service)
- Recycle bin (restore for 30 days, automatic cleanup), activity log
- Website settings, homepage texts, social links, themes, Jarvis settings

## Tech stack

PHP 8.1+ (no framework) · MySQL / MariaDB (PDO) · Bootstrap 5 · Bootstrap Icons · Devicon · Chart.js · Vanilla JavaScript · PHPMailer · Groq API

## Security

Password hashing, session regeneration and timeouts, CSRF tokens, prepared statements, output escaping, validated and re-encoded uploads, private PDFs served through a script, login and form rate limiting, signed form tokens and honeypot, protected folders through `.htaccess`.

## Requirements

- PHP 8.1 or newer with: `pdo_mysql`, `mbstring`, `gd`, `fileinfo`, `curl`, `openssl` (`exif` recommended)
- MySQL 5.7+ or MariaDB 10.4+
- Apache with `mod_rewrite` and `.htaccess` support (XAMPP works)

## Local installation (XAMPP on Windows)

1. Copy the project to `C:\xampp\htdocs\portfolio` (or clone it there).
2. In phpMyAdmin create a database `portfolio_db` (utf8mb4_unicode_ci) and a user for it.
3. Import `database/schema.sql`, then `database/seed.sql`.
4. Copy `.env.example` to `.env` and fill in the values (database, `APP_KEY`, mail, etc.).
5. Create your admin account: `php cli/create-admin.php`
6. Open `http://localhost/portfolio/` and sign in at `http://localhost/portfolio/admin/`.
7. In the dashboard open **Website settings** and **Jarvis** to add your own details.

Optional: add a Gmail app password for email, generate the push keys in **Admin > Notifications**, and put a Groq API key in `.env` to turn on Jarvis.

## Project structure

```
admin/      dashboard pages          api/        form and Jarvis endpoints
includes/   classes and page parts   assets/     CSS and JavaScript
cli/        command-line tools       database/   schema.sql and seed.sql
storage/    private files and logs   uploads/    public uploads (not in the repo)
```

## Deployment

It runs on free shared hosting (InfinityFree): upload the files over FTP, import the database, create the production `.env`, and turn on HTTPS. Outgoing email works through Gmail on port 587.

## Credits

Bootstrap, Bootstrap Icons, Devicon, Chart.js, PHPMailer, Google Fonts (Playfair Display, Manrope, JetBrains Mono, Chewy).

## License

Copyright (c) 2026 Jony Mar S. Barrete. All rights reserved. The source is shared for reference; please ask before reusing it. Personal content (name, photos, texts, certificates) is not included.
"# Portfolio" 

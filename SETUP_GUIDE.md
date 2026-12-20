# Setup Guide

## Local (XAMPP, Windows)

1. Copy the project to `D:\xampp\htdocs\portfolio`. Start Apache + MySQL.
2. phpMyAdmin: create `portfolio_db` (utf8mb4_unicode_ci), create a user, grant it only that database, import `portfolio_db.sql`.
3. Copy `.env.example` to `.env` and fill it in (APP_URL=http://localhost/portfolio).
4. Enable in php.ini: gd, mbstring, openssl, curl, fileinfo, pdo_mysql, exif. Restart Apache.
5. Admin account exists in the SQL dump. To create/reset: `php cli/create-admin.php [--reset-password]`.
6. Gmail: enable 2-step verification, create an App Password, put it in MAIL_PASSWORD.

## InfinityFree

See the deployment section of the Batch 25 message (database host/name, .env values, upload order, SSL, checks).

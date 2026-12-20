# Progress

Batches 1-25 delivered:
1-15 foundation, theme, public sections, auth, dashboard, projects, media, categories (as built earlier)
16 Messages inbox + email replies · 17 Reviews moderation · 18 Recycle bin + auto purge
19 Skills + Experience · 20 Education + Achievements · 21 Resume/CV documents
22 Settings, Appearance, Activity log · 23 PWA + Web Push engine · 24 Notifications center
25 Hardening, SEO files, docs, deployment guide

## Not verified by automated tests

All behavior was checked by manual testing only. Push delivery depends on the host's outbound HTTPS.

## Known limitations

- Theme colors are in assets/css/theme.css (not editable in the admin).
- Admin display name/email cannot be changed in the UI (use cli/create-admin.php --reset-password for password only).
- No CSP header (inline scripts are used).
- Permanent deletion of a media file is refused while anything uses it.

## Before launch checklist

Rotate secrets · delete foundation-check.php · set APP_DEBUG=false · clean test data · turn off "to be added" notes
· fill in real hackathon details · upload resume/CV · enable HTTPS redirect in .htaccess · set robots.txt domain.

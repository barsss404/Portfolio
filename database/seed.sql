-- Starter data without personal information. Import AFTER schema.sql.
SET NAMES utf8mb4;

INSERT INTO `themes` (`slug`, `name`, `color_scheme`, `tokens`, `is_default`, `is_active`, `sort_order`) VALUES
('porcelain-light', 'Porcelain Light', 'light', '{"bg":"#FAF8F4","surface":"#FFFFFF","text":"#0F1530","muted":"#5B607A","accent":"#4F46E5","accent2":"#1B2250","border":"#E6E1D6","on_accent":"#FFFFFF"}', 1, 1, 1),
('midnight-dark', 'Midnight Dark', 'dark', '{"bg":"#0B1120","surface":"#121A2E","text":"#EEF2F7","muted":"#9AA6BD","accent":"#5EEAD4","accent2":"#A7F3D0","border":"#1F2A44","on_accent":"#0B1120"}', 0, 1, 2),
('lavender-dream', 'Lavender Dream', 'light', '{"bg":"#F4F0FB","surface":"#FFFFFF","text":"#2A1F4D","muted":"#6B5F8F","accent":"#7C3AED","accent2":"#A78BFA","border":"#E2D9F3","on_accent":"#FFFFFF"}', 0, 1, 3),
('ocean-blue', 'Ocean Blue', 'light', '{"bg":"#EAF4FC","surface":"#FFFFFF","text":"#0A2A4A","muted":"#4B6A88","accent":"#0369A1","accent2":"#0EA5E9","border":"#CFE3F3","on_accent":"#FFFFFF"}', 0, 1, 4),
('warm-sand', 'Warm Sand', 'light', '{"bg":"#F6EFE4","surface":"#FFFBF5","text":"#3E2F23","muted":"#7A6652","accent":"#8A5A33","accent2":"#C29A6B","border":"#E5D8C3","on_accent":"#FFFFFF"}', 0, 1, 5);

INSERT INTO `project_categories` (`kind`, `name`, `slug`, `sort_order`) VALUES
('type', 'Web Application', 'web-application', 10),
('type', 'Mobile Application', 'mobile-application', 20),
('type', 'Desktop Application', 'desktop-application', 30),
('type', 'Management System', 'management-system', 40),
('origin', 'Client Project', 'client-project', 1),
('origin', 'Academic Project', 'academic-project', 2),
('origin', 'Personal Project', 'personal-project', 3);

INSERT INTO `skill_categories` (`name`, `slug`, `sort_order`) VALUES
('Frontend Development', 'frontend-development', 1),
('Backend Development', 'backend-development', 2),
('Application Development', 'application-development', 3),
('Markup & Data Formats', 'markup-data-formats', 4),
('Databases & Backend Services', 'databases-backend-services', 5),
('Content Management', 'content-management', 6),
('Development Tools & Environments', 'development-tools', 7);

INSERT INTO `achievement_categories` (`name`, `slug`, `sort_order`) VALUES
('Hackathon', 'hackathon', 1),
('Competition Award', 'competition-award', 2),
('Certification', 'certification', 3),
('Technical Training', 'technical-training', 4),
('Academic Recognition', 'academic-recognition', 5),
('Other', 'other', 6);

INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('full_name', 'Your Name', 'hero'),
('professional_title', 'Full-Stack Developer', 'hero'),
('hero_specialization', 'Specializing in Web Development · Frontend & Backend', 'hero'),
('hero_statement', 'Building functional, responsive, and user-focused digital experiences through modern web technologies.', 'hero'),
('hero_accent_word', 'functional', 'hero'),
('hero_style', 'wind', 'hero'),
('brand_text', 'ME', 'general'),
('copyright_name', 'Your Name', 'general'),
('site_title', 'Your Name | Full-Stack Developer', 'general'),
('meta_description', 'Portfolio of a Full-Stack Developer. Explore projects, skills, experience, and achievements.', 'seo'),
('og_title', 'Your Name | Full-Stack Developer', 'seo'),
('og_description', 'Building functional, responsive, and user-focused digital experiences.', 'seo'),
('public_email', 'you@example.com', 'contact'),
('location_text', 'City, Country', 'contact'),
('show_phone_publicly', '0', 'contact'),
('show_missing_placeholders', '0', 'general'),
('availability_status', 'available', 'availability'),
('availability_text', 'Available for freelance projects', 'availability'),
('default_theme', 'porcelain-light', 'theme'),
('follow_os_theme', '1', 'theme'),
('jarvis_enabled', '1', 'jarvis'),
('jarvis_greeting', 'Good day. I am Jarvis. Ask me anything about skills, projects or experience.', 'jarvis'),
('jarvis_facts', 'Add facts about yourself here.', 'jarvis');

INSERT INTO `site_content` (`content_key`, `title`, `subtitle`, `body`, `extra`, `is_published`) VALUES
('about', 'Building for the web, *front to back*.', 'About me', 'Write a short story about yourself in the dashboard (Website settings > Homepage text).', 'Based in | Your city', 1),
('currently', 'Currently', NULL, 'What you are doing right now.', NULL, 1),
('skills', 'Tools I *build* with', 'Technical skills', 'The languages, frameworks and tools I work with.', NULL, 1),
('experience', 'My *experience*', 'Professional experience', NULL, NULL, 1),
('freelance', 'Freelance *work*', 'Independent work', NULL, NULL, 1),
('education', 'Education & *certifications*', 'Education', NULL, NULL, 1),
('achievements', 'Achievements & *recognition*', 'Achievements', NULL, NULL, 1),
('projects', 'Selected *projects*', 'Projects', 'Websites, applications and systems I have built.', NULL, 1),
('resume', 'Resume & *CV*', 'Resume & CV', 'View or download my resume and curriculum vitae as PDF files.', NULL, 1),
('reviews', 'Client reviews & *feedback*', 'Reviews', 'Worked with me? Share your rating and feedback below.', NULL, 1),
('contact', 'Let''s build something *together*', 'Contact', 'Have a project in mind? Send me a message.', NULL, 1);
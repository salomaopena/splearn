<?php
/**
 * Application settings.
 * Change these values to reuse the platform in another project.
 * What is different in each installation (addresses, names, passwords) is read from .env: see .env.example.
 */
require_once dirname(__DIR__) . '/includes/env.php';
return [
    'name'          => 'SP.learn',
    'version'       => '0.11.0',        // core version: plugins declare the one they need (plugin.json "requires.core")

    // AGPL-3.0 §13: if you run a modified version for others, link to its source code here
    // (e.g. 'https://example.org/splearn'). The footer shows a "Source code" link when set.
    'source_url'    => null,

    // Public address of the platform, e.g. 'https://escola.ao/ead': printed on certificates for verification.
    // null = the address used to open the page (fine locally; set it in production).
    'public_url'    => env('SP_PUBLIC_URL'),

    // Breadcrumb: institution / current course.
    'institution'     => env('SP_INSTITUTION', 'splearn'),
    'institution_url' => env('SP_INSTITUTION_URL', 'https://salomaopena.github.io/'),

    // Courses are folders in courses/<slug>/ (docs/COURSES.md). This one opens first.
    'default_course' => 'programacao-web',

    // Default visual theme: a folder in themes/ (docs/THEMES.md). Administrators change it in Admin → Appearance.
    'default_theme'  => 'sp-cyber',

    // Menu items marked 'placeholder' in config/menus.php (sections not built yet) are hidden.
    // true shows them, with an empty page: useful while designing a new section.
    'show_placeholders' => false,

    // Languages: code => button label. A file lang/<code>.json must exist for each one.
    'languages'     => ['pt' => 'PT', 'en' => 'EN'],
    'default_lang'  => 'pt',
    'fallback_lang' => 'en',

    // Largest video a teacher can upload in the course editor, in MB (0 = uploads off). It is sent in small pieces,
    // so it does not depend on PHP's upload_max_filesize. Mind the disk space of your hosting.
    'video_max_mb' => 500,

    // Accounts
    'allow_registration' => true,     // false: only an admin creates accounts
    'reset_minutes'      => 60,       // how long a password reset link works
    'welcome_days'       => 7,        // how long the "choose your password" link of an imported account works
    // CSV import in Participants: who may create accounts for e-mails not registered yet.
    // false: only admins (teachers only enrol existing accounts); true: teachers too.
    'teachers_create_accounts' => false,

    // E-mail (docs/MAIL.md). 'log' writes messages to storage/mail.log (development).
    // 'mail' uses PHP mail(); 'smtp' uses the built-in SMTP client below.
    // Set it in .env (SP_MAIL_*, SP_SMTP_*). The password never goes here.
    'mail' => [
        'driver'    => env('SP_MAIL_DRIVER', 'log'),
        'from'      => env('SP_MAIL_FROM', 'no-reply@splearn.local'),
        'from_name' => env('SP_MAIL_FROM_NAME', 'SP.learn'),
        'smtp'      => [
            'host'       => '',            // e.g. smtp.gmail.com, smtp.office365.com, mail.your-domain.ao
            'port'       => 587,           // 587 with 'tls' (STARTTLS), 465 with 'ssl'
            'encryption' => 'tls',         // tls, ssl or none
            'user'       => '',
        ],
    ],
];

<?php

return [
    /*
    | Owner accounts: always HQ admin. Nobody can change their role,
    | not in the User roles screen and not from code (tinker, seeders).
    | Comma-separated in .env as ADMIN_OWNER_EMAILS.
    */
    'owners' => array_values(array_filter(array_map(
        fn ($e) => strtolower(trim($e)),
        explode(',', env('ADMIN_OWNER_EMAILS', 'admin@example.com'))
    ))),

    // Times typed in the admin (file visibility windows) are New York time
    'timezone' => env('ADMIN_TIMEZONE', 'America/New_York'),

    // The Resources site's address; "Open site" fills in addresses like {site_url}#/campaign
    'site_url' => env('RESOURCES_SITE_URL', 'https://tzivoshashem.com/resources/site/'),

    // Secret the live site's server sends (Authorization: Bearer ...) to read page data from /api/...
    // Empty = no token access; then only signed-in HQ admin / HQ staff can read it.
    // The public site never sees this. Mashpia's siteApi.php reads it from its own config file.
    'api_token' => env('RESOURCES_API_TOKEN', ''),

    // Where the public site asks for a page, a search, or a file. Same folder as checkAuth.php.
    'site_api' => env('RESOURCES_SITE_API', '/resources/siteApi.php'),

    // Biur Tefillah grade PDFs. The public site opens pirush-hamilos/<slug>.pdf from the built dist.
    // Empty uses public/pirush-hamilos next to this admin (Vite copies that folder into dist on build).
    // The dist folder is updated too when it already exists, so a replacement is what the live site serves.
    // Set the dist value to "0" to leave dist alone.
    'biur_tefillah_dir' => env('BIUR_TEFILLAH_DIR') ?: null,
    'biur_tefillah_dist_dir' => env('BIUR_TEFILLAH_DIST_DIR'),

    // Library "For which demographic". False greys the choice out and the server refuses changes.
    // Set this to true when staff should tick these again. Stored ticks are kept either way.
    'campaign_demographics_editable' => false,

    // Upload Full Hachayols: the PDF tools on this server (poppler-utils). Full paths work too,
    // e.g. C:\poppler\Library\bin\pdftotext.exe on Windows. ImageMagick is only used when pdftoppm is missing.
    'pdftotext' => env('PDFTOTEXT_PATH', 'pdftotext'),
    'pdftoppm' => env('PDFTOPPM_PATH', 'pdftoppm'),
    'magick' => env('MAGICK_PATH', 'magick'),
];

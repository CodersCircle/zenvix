<?php
/**
 * Zenvix Web Configuration Template
 * 
 * Copy this file to includes/config.php and update with your database and admin credentials.
 */
return [
    // Database Driver: 'mysql' for MySQL/MariaDB (recommended for production) or 'sqlite'
    'db_driver'      => 'mysql',
    
    // MySQL Connection Settings
    'db_host'        => '127.0.0.1',
    'db_port'        => 3306,
    'db_name'        => 'zenvixweb',
    'db_user'        => 'zenvix_user',
    'db_pass'        => 'your_strong_db_password',

    // Public address of the website (no trailing slash). REQUIRED when the admin panel is served from its own
    // domain or subdomain (e.g. admin.example.com), so logos and links point to the website.
    // Leave empty when the admin is simply the /admin folder of the website.
    // 'site_url' => 'https://www.example.com',

    // Initial Admin Setup (Used to seed the first administrator account if no admin exists)
    'admin_email'    => 'admin@zenvix.com',
    'admin_password' => 'ChangeThisPassword123!',
];


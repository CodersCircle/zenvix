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

    // Initial Admin Setup (Used to seed the first administrator account if no admin exists)
    'admin_email'    => 'admin@zenvix.com',
    'admin_password' => 'ChangeThisPassword123!',
];


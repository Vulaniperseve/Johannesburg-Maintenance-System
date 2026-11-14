<?php
// Copy this file to config.php and fill in your own values.
// config.php is ignored by Git, so your passwords are never uploaded.

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASSWORD', '');          // your MySQL password
define('DB_NAME', 'jims_db');       // created by sql/schema.sql

// Admin login. This hash is for the demo password "jims-demo-2026".
// Make your own with:  php -r "echo password_hash('your-password', PASSWORD_DEFAULT);"
define('ADMIN_PASSWORD_HASH', '$2y$10$9LVM8OX.sTW.1xPm5bJuZeqZzqvqS1oOBZHv/DEuRGwsjRMb3da7i');

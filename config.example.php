<?php
// Copy to config.php (outside public docroot) and fill real MySQL values.
// Without config.php the app runs a labeled SQLite DEMO with fictional data.
return [
    'driver'   => 'mysql',
    'host'     => 'localhost',
    'port'     => 3306,
    'dbname'   => 'your_database',
    'username' => 'your_db_user',
    'password' => 'CHANGE_ME',
    'demo'     => false,
];

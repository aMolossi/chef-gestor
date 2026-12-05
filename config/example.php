<?php
declare(strict_types=1);

return [
    'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=hld_marmitaria;charset=utf8mb4',
    'username' => 'hld',
    'password' => '',
    'demo' => getenv('HLD_DEMO') === '1',
    'integration_token' => '',
];

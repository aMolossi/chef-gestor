<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$db = db();
$db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB');
foreach (glob(__DIR__ . '/*.sql') as $file) {
    $version = basename($file);
    $query = $db->prepare('SELECT version FROM schema_migrations WHERE version = ?');
    $query->execute([$version]);
    if ($query->fetch()) {
        echo "Já aplicada: $version
";
        continue;
    }

    $db->exec(file_get_contents($file));
    $query = $db->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)');
    $query->execute([$version, date('Y-m-d H:i:s')]);
    echo "Aplicada: $version
";
}

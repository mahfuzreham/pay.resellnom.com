<?php
declare(strict_types=1);

$dsn = getenv('TEST_DB_DSN') ?: 'mysql:host=127.0.0.1;dbname=hostmarketer_test;charset=utf8mb4';
$user = getenv('TEST_DB_USER') ?: 'root';
$password = getenv('TEST_DB_PASSWORD') ?: '';

$db = new PDO($dsn, $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Minimal parent tables required by platform_schema.sql foreign keys.
$db->exec('CREATE TABLE users (id BIGINT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
$db->exec('CREATE TABLE tenants (id BIGINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB');
$db->exec('CREATE TABLE billing_invoices (id BIGINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB');

$schemaPath = __DIR__ . '/../database/platform_schema.sql';
$schema = file_get_contents($schemaPath);
if ($schema === false) {
    throw new RuntimeException('Unable to read database/platform_schema.sql');
}

foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
    $db->exec($statement);
}

$required = [
    'platform_admins',
    'platform_payment_gateways',
    'platform_payment_attempts',
    'platform_payment_events',
    'platform_security_events',
    'platform_rate_limits',
    'platform_audit_log',
];

$check = $db->prepare(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
);

foreach ($required as $table) {
    $check->execute([$table]);
    if ((int) $check->fetchColumn() !== 1) {
        throw new RuntimeException("Expected platform table was not created: {$table}");
    }
    echo "{$table}: OK\n";
}

echo "Platform schema smoke test passed.\n";

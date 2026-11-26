<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

[$script, $installation, $backup] = $argv;

try {
    require $installation.'/vendor/autoload.php';
    $app = require $installation.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $database = DB::connection();
    $config = $database->getConfig();
    $driver = $database->getDriverName();

    if ($driver === 'sqlite') {
        $pdo = $database->getPdo();
        $pdo->exec('VACUUM INTO '.$pdo->quote($backup.'/database.sqlite'));
    } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
        dumpMySql($config, $backup);
    } else {
        throw new RuntimeException('Automatic backup is available for SQLite, MySQL and MariaDB.');
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "Database backup failed. Check the database connection, disk space and dump client configuration.\n");
    exit(1);
}

function dumpMySql(array $config, string $backup): void
{
    $binary = getenv('WORKFLOWCRAFT_MYSQL_DUMP_BIN') ?: 'mysqldump';
    $file = $backup.'/mysql-options.cnf';
    $settings = ['user' => $config['username'], 'password' => $config['password']];
    if (! empty($config['unix_socket'])) {
        $settings['socket'] = $config['unix_socket'];
    } else {
        $settings['host'] = $config['host'];
        $settings['port'] = $config['port'];
    }
    if (! empty($config['options'][PDO::MYSQL_ATTR_SSL_CA])) {
        $settings['ssl-ca'] = $config['options'][PDO::MYSQL_ATTR_SSL_CA];
    }
    $options = "[client]\n";
    foreach ($settings as $name => $value) {
        $value = strtr((string) $value, ["\\" => "\\\\", '"' => '\\"', "\r" => '\\r', "\n" => '\\n', "\t" => '\\t']);
        $options .= $name.'="'.$value."\"\n";
    }
    if (file_put_contents($file, $options) === false) {
        throw new RuntimeException('Could not write database options.');
    }

    try {
        $process = proc_open(
            [$binary, '--defaults-file='.$file, '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces', '--', $config['database']],
            [0 => ['pipe', 'r'], 1 => ['file', $backup.'/database.sql', 'w'], 2 => STDERR],
            $pipes,
        );
        if (! is_resource($process)) {
            throw new RuntimeException('Could not run the database dump client.');
        }
        fclose($pipes[0]);
        if (proc_close($process) !== 0 || ! filesize($backup.'/database.sql')) {
            throw new RuntimeException('Database dump did not complete.');
        }
    } finally {
        unlink($file);
    }
}

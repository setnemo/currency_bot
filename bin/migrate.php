#!/usr/bin/env php
<?php

declare(strict_types=1);

use CurrencyUaBot\Database\EnvLoader;
use CurrencyUaBot\Database\Migrator;

$projectRoot = dirname(__DIR__);
$autoloadPath = $projectRoot . '/vendor/autoload.php';

if (is_file($autoloadPath)) {
    require $autoloadPath;
} else {
    spl_autoload_register(static function (string $class) use ($projectRoot): void {
        $prefix = 'CurrencyUaBot\\';
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = $projectRoot . '/app/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require $file;
        }
    });
}

EnvLoader::load($projectRoot);

$args = array_slice($argv, 1);
if (empty($args) || in_array($args[0], ['-h', '--help', 'help'], true)) {
    if (!empty($args) && in_array($args[0], ['-h', '--help', 'help'], true)) {
        printUsage();
        exit(0);
    }
    $command = 'migrate';
} else {
    $command = array_shift($args);
}

$steps = 1;
$all = false;
$positional = [];

foreach ($args as $arg) {
    if ($arg === '-h' || $arg === '--help') {
        printUsage();
        exit(0);
    }
    if ($arg === '--all') {
        $all = true;
        continue;
    }
    if (strncmp($arg, '--steps=', 8) === 0) {
        $steps = (int) substr($arg, 8);
        continue;
    }
    $positional[] = $arg;
}

$migrator = new Migrator(
    static function (): PDO {
        return EnvLoader::createPdo();
    },
    $projectRoot . '/migrations'
);

try {
    switch ($command) {
        case 'migrate':
        case 'up':
            $applied = $migrator->migrate();
            if (empty($applied)) {
                echo "Nothing to migrate.\n";
            } else {
                foreach ($applied as $name) {
                    echo "Migrated: {$name}\n";
                }
            }
            break;

        case 'rollback':
        case 'down':
            $rolledBack = $migrator->rollback($steps, $all);
            if (empty($rolledBack)) {
                echo "Nothing to roll back.\n";
            } else {
                foreach ($rolledBack as $name) {
                    echo "Rolled back: {$name}\n";
                }
            }
            break;

        case 'fresh':
            $result = $migrator->fresh();
            foreach ($result['rolled_back'] as $name) {
                echo "Rolled back: {$name}\n";
            }
            foreach ($result['migrated'] as $name) {
                echo "Migrated: {$name}\n";
            }
            if (empty($result['rolled_back']) && empty($result['migrated'])) {
                echo "No migrations found.\n";
            }
            break;

        case 'status':
            $rows = $migrator->status();
            if (empty($rows)) {
                echo "No migrations found.\n";
                break;
            }
            printf("%-45s %-15s %-8s %s\n", 'Migration', 'Status', 'Batch', 'Applied At');
            echo str_repeat('-', 95) . "\n";
            foreach ($rows as $row) {
                printf(
                    "%-45s %-15s %-8s %s\n",
                    $row['migration'],
                    $row['status'],
                    $row['batch'] !== null ? (string) $row['batch'] : '-',
                    $row['applied_at'] ?? '-'
                );
            }
            break;

        case 'create':
            $name = $positional[0] ?? '';
            if ($name === '') {
                fwrite(STDERR, "Usage: php bin/migrate.php create <migration_name>\n");
                exit(1);
            }
            $createdPath = $migrator->create($name);
            echo "Created: {$createdPath}\n";
            break;

        default:
            fwrite(STDERR, "Unknown command: {$command}\n\n");
            printUsage();
            exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Error: {$e->getMessage()}\n");
    exit(1);
}

function printUsage(): void
{
    echo <<<'TXT'
Usage: php bin/migrate.php <command> [options]

Commands:
  migrate, up               Run all pending migrations (default)
  rollback, down            Roll back the last migration batch
    --steps=N               Number of batches to roll back (default: 1)
    --all                   Roll back all applied migrations
  fresh                     Roll back all migrations and re-run them
  status                    Show the status of all migrations
  create <name>             Generate a new migration file
  help                      Show this help message

TXT;
}

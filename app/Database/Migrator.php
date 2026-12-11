<?php

declare(strict_types=1);

namespace CurrencyUaBot\Database;

use PDO;
use RuntimeException;

class Migrator
{
    /** @var callable */
    private $pdoFactory;

    /** @var string */
    private $migrationsPath;

    /** @var PDO|null */
    private $pdo = null;

    /**
     * @param callable(): PDO $pdoFactory
     */
    public function __construct(callable $pdoFactory, string $migrationsPath)
    {
        $this->pdoFactory = $pdoFactory;
        $this->migrationsPath = rtrim($migrationsPath, DIRECTORY_SEPARATOR);
    }

    /**
     * Apply all pending migrations.
     *
     * @return string[] Names of applied migrations
     */
    public function migrate(): array
    {
        $pdo = $this->getPdo();
        $this->ensureMigrationsTable($pdo);

        $applied = $this->getAppliedMap($pdo);
        $files = $this->discoverMigrations();
        $batch = $this->getLastBatch($pdo) + 1;
        $executed = [];

        foreach ($files as $name => $path) {
            if (isset($applied[$name])) {
                continue;
            }

            $migration = $this->loadMigration($path);
            $migration->up($pdo);

            $stmt = $pdo->prepare('INSERT INTO migrations (migration, batch) VALUES (:migration, :batch)');
            $stmt->execute([
                ':migration' => $name,
                ':batch' => $batch,
            ]);

            $executed[] = $name;
        }

        return $executed;
    }

    /**
     * Roll back applied migrations (by batch count or all).
     *
     * @return string[] Names of rolled back migrations
     */
    public function rollback(int $steps = 1, bool $all = false): array
    {
        if ($steps < 1 && !$all) {
            throw new RuntimeException('Rollback steps must be >= 1.');
        }

        $pdo = $this->getPdo();
        $this->ensureMigrationsTable($pdo);

        $applied = $this->getAppliedRecords($pdo);
        if (empty($applied)) {
            return [];
        }

        $targetBatches = null;
        if (!$all) {
            $batches = array_values(array_unique(array_column($applied, 'batch')));
            rsort($batches, SORT_NUMERIC);
            $targetBatches = array_slice($batches, 0, $steps);
        }

        $files = $this->discoverMigrations();
        $rolledBack = [];

        foreach ($applied as $record) {
            $name = $record['migration'];
            $batch = (int) $record['batch'];

            if ($targetBatches !== null && !in_array($batch, $targetBatches, true)) {
                continue;
            }

            if (!isset($files[$name])) {
                throw new RuntimeException("Migration file for applied migration '{$name}' was not found.");
            }

            $migration = $this->loadMigration($files[$name]);
            $migration->down($pdo);

            $stmt = $pdo->prepare('DELETE FROM migrations WHERE migration = :migration');
            $stmt->execute([':migration' => $name]);

            $rolledBack[] = $name;
        }

        return $rolledBack;
    }

    /**
     * Roll back all migrations and re-run them from scratch.
     *
     * @return array{rolled_back: string[], migrated: string[]}
     */
    public function fresh(): array
    {
        $rolledBack = $this->rollback(1, true);
        $migrated = $this->migrate();

        return [
            'rolled_back' => $rolledBack,
            'migrated' => $migrated,
        ];
    }

    /**
     * Get migration status for all discovered and applied migrations.
     *
     * @return array<int, array{migration: string, status: string, batch: ?int, applied_at: ?string}>
     */
    public function status(): array
    {
        $pdo = $this->getPdo();
        $this->ensureMigrationsTable($pdo);

        $applied = $this->getAppliedMap($pdo);
        $files = $this->discoverMigrations();
        $rows = [];

        foreach (array_keys($files) as $name) {
            if (isset($applied[$name])) {
                $rows[] = [
                    'migration' => $name,
                    'status' => 'Applied',
                    'batch' => (int) $applied[$name]['batch'],
                    'applied_at' => (string) $applied[$name]['applied_at'],
                ];
            } else {
                $rows[] = [
                    'migration' => $name,
                    'status' => 'Pending',
                    'batch' => null,
                    'applied_at' => null,
                ];
            }
        }

        foreach ($applied as $name => $record) {
            if (!isset($files[$name])) {
                $rows[] = [
                    'migration' => $name,
                    'status' => 'Missing file',
                    'batch' => (int) $record['batch'],
                    'applied_at' => (string) $record['applied_at'],
                ];
            }
        }

        return $rows;
    }

    /**
     * Generate a new sequential migration file.
     */
    public function create(string $rawName): string
    {
        $slug = strtolower(trim($rawName));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '_', $slug);
        $slug = trim($slug, '_');

        if ($slug === '') {
            throw new RuntimeException('Migration name must contain alphanumeric characters.');
        }

        if (!is_dir($this->migrationsPath) && !mkdir($this->migrationsPath, 0775, true) && !is_dir($this->migrationsPath)) {
            throw new RuntimeException("Unable to create migrations directory: {$this->migrationsPath}");
        }

        $nextNumber = $this->getNextSequenceNumber();
        $fileName = sprintf('%04d_%s.php', $nextNumber, $slug);
        $filePath = $this->migrationsPath . DIRECTORY_SEPARATOR . $fileName;

        $template = <<<'PHP'
<?php

declare(strict_types=1);

use CurrencyUaBot\Database\MigrationInterface;

return new class implements MigrationInterface {
    public function up(PDO $pdo): void
    {
        // TODO: Implement migration
    }

    public function down(PDO $pdo): void
    {
        // TODO: Revert migration
    }
};

PHP;

        if (file_put_contents($filePath, $template) === false) {
            throw new RuntimeException("Failed to write migration file: {$filePath}");
        }

        return $filePath;
    }

    private function getPdo(): PDO
    {
        if ($this->pdo === null) {
            $factory = $this->pdoFactory;
            $this->pdo = $factory();
        }

        return $this->pdo;
    }

    private function ensureMigrationsTable(PDO $pdo): void
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'sqlite') {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS migrations (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    migration VARCHAR(255) NOT NULL UNIQUE,
                    batch INTEGER NOT NULL,
                    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                )'
            );
            return;
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `migrations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `migration` VARCHAR(255) NOT NULL,
                `batch` INT UNSIGNED NOT NULL,
                `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_migrations_migration` (`migration`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /**
     * @return array<string, string> Map of migration name => absolute file path
     */
    private function discoverMigrations(): array
    {
        if (!is_dir($this->migrationsPath)) {
            return [];
        }

        $paths = glob($this->migrationsPath . DIRECTORY_SEPARATOR . '*.php');
        if ($paths === false) {
            return [];
        }

        sort($paths, SORT_NATURAL);

        $migrations = [];
        foreach ($paths as $path) {
            $name = basename($path, '.php');
            $migrations[$name] = $path;
        }

        return $migrations;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getAppliedRecords(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT migration, batch, applied_at FROM migrations ORDER BY id DESC');
        if ($stmt === false) {
            return [];
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getAppliedMap(PDO $pdo): array
    {
        $map = [];
        foreach ($this->getAppliedRecords($pdo) as $row) {
            $map[(string) $row['migration']] = $row;
        }

        return $map;
    }

    private function getLastBatch(PDO $pdo): int
    {
        $stmt = $pdo->query('SELECT MAX(batch) FROM migrations');
        if ($stmt === false) {
            return 0;
        }

        $value = $stmt->fetchColumn();
        return $value === false || $value === null ? 0 : (int) $value;
    }

    private function loadMigration(string $path): MigrationInterface
    {
        $migration = require $path;
        if (!$migration instanceof MigrationInterface) {
            throw new RuntimeException("Migration '{$path}' must return an instance of " . MigrationInterface::class);
        }

        return $migration;
    }

    private function getNextSequenceNumber(): int
    {
        $max = 0;
        foreach (array_keys($this->discoverMigrations()) as $name) {
            if (preg_match('/^(\d+)_/', $name, $matches)) {
                $num = (int) $matches[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        return $max + 1;
    }
}

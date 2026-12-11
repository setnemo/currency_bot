<?php

declare(strict_types=1);

namespace CurrencyUaBot\Database;

use PDO;

interface MigrationInterface
{
    /**
     * Apply the migration.
     */
    public function up(PDO $pdo): void;

    /**
     * Revert the migration.
     */
    public function down(PDO $pdo): void;
}

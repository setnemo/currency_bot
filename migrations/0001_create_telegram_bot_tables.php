<?php

declare(strict_types=1);

use CurrencyUaBot\Database\MigrationInterface;
use CurrencyUaBot\Database\SqlSplitter;

return new class implements MigrationInterface {
    public function up(PDO $pdo): void
    {
        $sql = $this->readStructureSql();
        foreach (SqlSplitter::split($sql) as $statement) {
            $pdo->exec($statement);
        }
    }

    public function down(PDO $pdo): void
    {
        $sql = $this->readStructureSql();
        $tables = array_reverse(SqlSplitter::extractCreatedTables($sql));

        if (empty($tables)) {
            return;
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    private function readStructureSql(): string
    {
        $structurePath = dirname(__DIR__) . '/vendor/longman/telegram-bot/structure.sql';
        if (!is_file($structurePath)) {
            throw new RuntimeException(
                "Missing '{$structurePath}'. Run 'composer install' before running telegram-bot migrations."
            );
        }

        $sql = file_get_contents($structurePath);
        if ($sql === false) {
            throw new RuntimeException("Failed to read '{$structurePath}'.");
        }

        return $sql;
    }
};

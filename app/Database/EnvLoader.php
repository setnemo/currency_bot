<?php

declare(strict_types=1);

namespace CurrencyUaBot\Database;

use Dotenv\Dotenv;
use PDO;
use RuntimeException;

class EnvLoader
{
    /**
     * Load environment variables from .env if present.
     */
    public static function load(string $projectRoot): void
    {
        $envPath = rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.env';
        if (!is_file($envPath)) {
            return;
        }

        if (class_exists(Dotenv::class)) {
            Dotenv::createImmutable($projectRoot)->load();
            return;
        }

        // Fallback parser when vendor/autoload.php has not been installed yet.
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#') {
                continue;
            }

            if (strncmp($trimmed, 'export ', 7) === 0) {
                $trimmed = trim(substr($trimmed, 7));
            }

            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }

            $name = trim(substr($trimmed, 0, $pos));
            $value = trim(substr($trimmed, $pos + 1));

            if ($value !== '' && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
                $value = substr($value, 1, -1);
            }

            if (getenv($name) === false) {
                putenv("{$name}={$value}");
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }
        }
    }

    /**
     * Create a PDO instance from environment variables.
     */
    public static function createPdo(): PDO
    {
        $host = self::requireEnv('DB_HOST');
        $dbName = self::requireEnv('DB_NAME');
        $username = self::requireEnv('DB_USERNAME');
        $password = self::getEnv('DB_PASSWORD', '');
        $port = self::getEnv('DB_PORT', '3306');
        $charset = self::getEnv('DB_CHARSET', 'utf8mb4');

        if ($port === '') {
            $port = '3306';
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset={$charset}";

        return new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    private static function requireEnv(string $name): string
    {
        $value = self::getEnv($name, '');
        if ($value === '') {
            throw new RuntimeException("Environment variable '{$name}' is required for database migrations.");
        }

        return $value;
    }

    private static function getEnv(string $name, string $default): string
    {
        $value = getenv($name);
        if ($value === false) {
            return $default;
        }

        return (string) $value;
    }
}

<?php

declare(strict_types=1);

namespace CurrencyUaBot\Database;

class SqlSplitter
{
    /**
     * Split a multi-statement SQL script into individual executable statements.
     *
     * @return string[]
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);

        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = ($i + 1 < $length) ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($char === "\n") {
                    $inLineComment = false;
                    $buffer .= $char;
                }
                continue;
            }

            if ($inBlockComment) {
                if ($char === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if (!$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
                if ($char === '#') {
                    $inLineComment = true;
                    continue;
                }

                if ($char === '-' && $next === '-') {
                    $afterDash = ($i + 2 < $length) ? $sql[$i + 2] : '';
                    if ($afterDash === '' || $afterDash === ' ' || $afterDash === "\t" || $afterDash === "\r" || $afterDash === "\n") {
                        $inLineComment = true;
                        $i++;
                        continue;
                    }
                }

                if ($char === '/' && $next === '*') {
                    // Keep MySQL conditional comments (/*! ... */) as executable SQL.
                    $afterStar = ($i + 2 < $length) ? $sql[$i + 2] : '';
                    if ($afterStar !== '!') {
                        $inBlockComment = true;
                        $i++;
                        continue;
                    }
                }
            }

            if ($char === '\\' && ($inSingleQuote || $inDoubleQuote)) {
                $buffer .= $char;
                if ($next !== '') {
                    $buffer .= $next;
                    $i++;
                }
                continue;
            }

            if ($char === "'" && !$inDoubleQuote && !$inBacktick) {
                if ($inSingleQuote && $next === "'") {
                    $buffer .= "''";
                    $i++;
                    continue;
                }
                $inSingleQuote = !$inSingleQuote;
            } elseif ($char === '"' && !$inSingleQuote && !$inBacktick) {
                if ($inDoubleQuote && $next === '"') {
                    $buffer .= '""';
                    $i++;
                    continue;
                }
                $inDoubleQuote = !$inDoubleQuote;
            } elseif ($char === '`' && !$inSingleQuote && !$inDoubleQuote) {
                $inBacktick = !$inBacktick;
            } elseif ($char === ';' && !$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $char;
        }

        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }

    /**
     * Extract table names from CREATE TABLE statements in declaration order.
     *
     * @return string[]
     */
    public static function extractCreatedTables(string $sql): array
    {
        $tables = [];
        foreach (self::split($sql) as $statement) {
            if (preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $statement, $matches)) {
                $tables[] = $matches[1];
            }
        }

        return $tables;
    }
}

<?php

namespace App\Core;

final class Logger
{
    private const LOG_FILE = 'application.log';

    public static function error(string $message, array $context = []): void
    {
        $entry = [
            'time' => date('c'),
            'level' => 'ERROR',
            'message' => $message,
            'context' => $context,
        ];

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        @file_put_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . self::LOG_FILE, $line, FILE_APPEND | LOCK_EX);
    }
}

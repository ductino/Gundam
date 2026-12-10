<?php
/**
 * Nạp biến môi trường từ file .env ở thư mục gốc (không ghi đè biến đã có sẵn).
 */
if (!function_exists('loadEnvFile')) {
    function loadEnvFile($path) {
        static $loaded = false;
        if ($loaded || !is_readable($path)) return;
        $loaded = true;

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            [$name, $value] = array_map('trim', explode('=', $line, 2));
            $value = trim($value, "\"'");
            if ($name === '' || getenv($name) !== false) continue;
            putenv("$name=$value");
            $_ENV[$name] = $value;
        }
    }
}
loadEnvFile(__DIR__ . '/../.env');

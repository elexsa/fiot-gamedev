<?php

declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Content-Type: application/json; charset=utf-8');

// 1. Дозволяємо лише POST-запити
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    denyAccess();
}

// 2. Визначаємо шляхи проєкту
$docroot = __DIR__;
$appRoot = realpath($docroot . '/../private') ?: ($docroot . '/../private');
$artisan = $appRoot . '/artisan';

if (! is_file($artisan)) {
    $appRoot = realpath($docroot . '/..') ?: ($docroot . '/..');
    $artisan = $appRoot . '/artisan';
}

if (! is_file($artisan)) {
    error_log("Deploy error: artisan not found in {$artisan}");
    denyAccess();
}

// 3. Отримуємо токен із системного оточення АБО напряму з .env файлу Laravel
$rawExpected = $_SERVER['DEPLOY_HOOK_TOKEN']
    ?? $_ENV['DEPLOY_HOOK_TOKEN']
    ?? getenv('DEPLOY_HOOK_TOKEN')
    ?: readEnvValue($appRoot . '/.env', 'DEPLOY_HOOK_TOKEN');

$expectedToken = is_string($rawExpected) ? trim($rawExpected) : '';

// Перевірка надійності токена (мінімум 32 символи, не плейсхолдер)
if (
    strlen($expectedToken) < 32
    || str_contains($expectedToken, 'CHANGE-ME')
    || str_contains($expectedToken, 'DEPLOY_TOKEN')
) {
    error_log('Deploy hook misconfiguration: DEPLOY_HOOK_TOKEN is missing or too weak in .env.');
    denyAccess();
}

// 4. Перевірка Bearer-токена (тільки із заголовка Authorization)
$providedToken = extractBearerToken();
if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
    denyAccess();
}

// 5. Ping-режим (?ping=1) для перевірки доступності без запуску деплою
if (($_GET['ping'] ?? '') === '1') {
    http_response_code(204);
    exit;
}

// 6. Захист від паралельного запуску (Race Condition)
$lockFile = sys_get_temp_dir() . '/laravel_deploy_' . md5($appRoot) . '.lock';
$lockFp = fopen($lockFile, 'c');
if ($lockFp === false || ! flock($lockFp, LOCK_EX | LOCK_NB)) {
    failResponse('Another deployment is currently in progress.', 409);
}

register_shutdown_function(static function () use ($lockFp): void {
    if (is_resource($lockFp)) {
        flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }
});

@set_time_limit(0);
ignore_user_abort(true);

// 7. Безпечне розпакування ZIP-архівів
$unpackResults = [];
$pendingDir = $appRoot . '/deploy-pending';

foreach (['app' => $appRoot, 'docroot' => $docroot] as $name => $target) {
    $zipPath = $pendingDir . '/' . $name . '.zip';
    if (! is_file($zipPath)) {
        continue;
    }
    if (! class_exists('ZipArchive')) {
        failResponse('ZipArchive extension is not available.');
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        failResponse("Cannot open {$name}.zip.");
    }

    $skipPrefixes = ['storage/app/public/'];
    $entries = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = (string) $zip->getNameIndex($i);
        $normalized = str_replace('\\', '/', $entry);

        // Захист від Path Traversal (Zip Slip)
        if ($normalized === '' || $normalized[0] === '/' || str_contains($normalized, '../') || $normalized === '..') {
            $zip->close();
            error_log("Unsafe path in {$name}.zip: {$entry}");
            failResponse("Security violation in {$name}.zip.");
        }

        // Захист від Symlink-атак
        $opsys = 0;
        $attr = 0;
        if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
            $mode = ($attr >> 16) & 0170000;
            if ($mode === 0120000) {
                $zip->close();
                error_log("Symlink detected in {$name}.zip: {$entry}");
                failResponse("Symlinks are not allowed in {$name}.zip.");
            }
        }

        $skipped = false;
        foreach ($skipPrefixes as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                $skipped = true;
                break;
            }
        }

        if (! $skipped) {
            $entries[] = $entry;
        }
    }

    $extracted = $entries === [] ? true : $zip->extractTo($target, $entries);
    $count = count($entries);
    $zip->close();

    if (! $extracted) {
        error_log("Failed to extract {$name}.zip to {$target}");
        failResponse("Failed to extract {$name}.zip.");
    }

    @unlink($zipPath);
    $unpackResults[$name] = ['files' => $count];
}

// 8. Ініціалізуємо Laravel ОДИН раз перед виконанням команд
$autoloadPath = $appRoot . '/vendor/autoload.php';
$bootstrapPath = $appRoot . '/bootstrap/app.php';

if (! is_file($autoloadPath) || ! is_file($bootstrapPath)) {
    failResponse('Laravel bootstrap files not found.');
}

try {
    require_once $autoloadPath;
    $app = require $bootstrapPath;

    if (! is_object($app) || ! method_exists($app, 'make')) {
        failResponse('Invalid Laravel application instance.');
    }

    /** @var \Illuminate\Contracts\Console\Kernel $kernel */
    $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
} catch (\Throwable $e) {
    error_log('Laravel bootstrap failed: ' . $e->getMessage());
    failResponse('Bootstrap error: ' . $e->getMessage());
}

$steps = [
    'config:clear' => 'config:clear',
    'route:clear'  => 'route:clear',
    'view:clear'   => 'view:clear',
    'migrate'      => 'migrate --force',
];

$results = [];
$failed = false;

foreach ($steps as $name => $command) {
    try {
        $input = new \Symfony\Component\Console\Input\StringInput($command);
        $output = new \Symfony\Component\Console\Output\BufferedOutput();

        $exitCode = $kernel->handle($input, $output);
        $content = $output->fetch();

        if (method_exists($kernel, 'terminate')) {
            $kernel->terminate($input, $exitCode);
        }

        $results[$name] = [
            'exit_code' => $exitCode,
            'output'    => $content,
        ];

        if ($exitCode !== 0) {
            $failed = true;
            break;
        }
    } catch (\Throwable $e) {
        $results[$name] = [
            'exit_code' => 1,
            'output'    => 'Exception: ' . $e->getMessage(),
        ];
        $failed = true;
        break;
    }
}

// 9. Перевірка або створення симлінку storage
$storageLink = $docroot . '/storage';
$storageTarget = $appRoot . '/storage/app/public';

if (! is_link($storageLink) && ! is_file($storageLink)) {
    if (is_dir($storageLink)) {
        $results['storage_link'] = ['status' => 'skipped: web/storage is a real directory'];
    } elseif (@symlink($storageTarget, $storageLink)) {
        $results['storage_link'] = ['status' => 'created'];
    } else {
        $results['storage_link'] = ['status' => 'failed: cannot symlink web/storage'];
    }
} else {
    $results['storage_link'] = ['status' => 'exists'];
}

http_response_code($failed ? 500 : 200);
echo json_encode([
    'ok'       => ! $failed,
    'php'      => PHP_VERSION,
    'unpacked' => $unpackResults,
    'results'  => $results,
], JSON_THROW_ON_ERROR);

// --- Допоміжні функції ---

/**
 * Безпечно зчитує конкретний ключ із .env без завантаження всього фреймворку.
 */
function readEnvValue(string $envPath, string $targetKey): ?string
{
    if (! is_file($envPath) || ! is_readable($envPath)) {
        return null;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return null;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || $trimmed[0] === '#' || ! str_contains($trimmed, '=')) {
            continue;
        }

        // Підтримка формату "export KEY=value"
        if (str_starts_with($trimmed, 'export ')) {
            $trimmed = trim(substr($trimmed, 7));
        }

        [$key, $val] = explode('=', $trimmed, 2);
        if (trim($key) !== $targetKey) {
            continue;
        }

        $val = trim($val);
        $len = strlen($val);

        // Знімаємо подвійні або одинарні лапки, якщо значення в них загорнуте
        if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {
            $val = substr($val, 1, -1);
        } elseif (($commentPos = strpos($val, ' #')) !== false) {
            // Відрізаємо inline-коментарі для значень без лапок
            $val = trim(substr($val, 0, $commentPos));
        }

        return $val;
    }

    return null;
}

function extractBearerToken(): string
{
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    if (is_string($authHeader) && preg_match('/^Bearer\s+(\S+)$/i', trim($authHeader), $matches)) {
        return $matches[1];
    }

    return '';
}

function denyAccess(): never
{
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Not found.'], JSON_THROW_ON_ERROR);
    exit;
}

function failResponse(string $message, int $code = 500): never
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $message], JSON_THROW_ON_ERROR);
    exit;
}

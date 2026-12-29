<?php



declare(strict_types=1);



header('X-Content-Type-Options: nosniff');

header('Cache-Control: no-store, no-cache, must-revalidate');

header('Content-Type: application/json; charset=utf-8');



if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    denyAccess();
}



$docroot = __DIR__;

$appRoot = resolveAppRoot($docroot);



if (! is_file($appRoot . '/artisan')) {

    error_log("Deploy error: artisan not found in {$appRoot}");

    denyAccess();
}



$expectedToken = resolveDeployToken($appRoot . '/.env');

if (! isStrongToken($expectedToken)) {

    error_log('Deploy hook misconfiguration: DEPLOY_HOOK_TOKEN is missing or too weak.');

    denyAccess();
}



$providedToken = extractBearerToken();

if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {

    denyAccess();
}



if (($_GET['ping'] ?? '') === '1') {

    http_response_code(204);

    exit;
}



$lockHandle = acquireDeployLock($appRoot);

if ($lockHandle === null) {

    failResponse('Another deployment is currently in progress.', 409);
}



register_shutdown_function(static function () use ($lockHandle): void {

    @flock($lockHandle, LOCK_UN);

    @fclose($lockHandle);
});



@set_time_limit(0);

ignore_user_abort(true);



$unpackResults = unpackPendingArchives($appRoot, $docroot);

$opcacheReset = function_exists('opcache_reset') ? @opcache_reset() : false;



[$results, $failed] = runLaravelDeploySteps($appRoot);

$results['storage_link'] = ensureStorageLink($docroot, $appRoot);



http_response_code($failed ? 500 : 200);

echo json_encode([

    'ok'            => ! $failed,

    'php'           => PHP_VERSION,

    'opcache_reset' => $opcacheReset,

    'unpacked'      => $unpackResults,

    'results'       => $results,

], JSON_THROW_ON_ERROR);



// --- Р†РЅС–С†С–Р°Р»С–Р·Р°С†С–СЏ С‚Р° Р±РµР·РїРµРєР° ---



function resolveAppRoot(string $docroot): string

{

    foreach ([$docroot . '/../private', $docroot . '/..'] as $candidate) {

        $resolved = realpath($candidate) ?: $candidate;

        if (is_file($resolved . '/artisan')) {

            return $resolved;
        }
    }



    return realpath($docroot . '/../private') ?: ($docroot . '/../private');
}



function resolveDeployToken(string $envPath): string

{

    $raw = $_SERVER['DEPLOY_HOOK_TOKEN']

        ?? $_ENV['DEPLOY_HOOK_TOKEN']

        ?? getenv('DEPLOY_HOOK_TOKEN')

        ?: readEnvValue($envPath, 'DEPLOY_HOOK_TOKEN');



    return is_string($raw) ? trim($raw) : '';
}



function isStrongToken(string $token): bool

{

    if (strlen($token) < 32) {

        return false;
    }



    foreach (['CHANGE-ME', 'DEPLOY_TOKEN'] as $forbidden) {

        if (str_contains($token, $forbidden)) {

            return false;
        }
    }



    return true;
}



function extractBearerToken(): string

{

    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';



    if (is_string($header) && preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches)) {

        return $matches[1];
    }



    return '';
}



function acquireDeployLock(string $appRoot)

{

    $lockPath = sys_get_temp_dir() . '/laravel_deploy_' . md5($appRoot) . '.lock';

    $handle = @fopen($lockPath, 'c');



    if ($handle === false || ! @flock($handle, LOCK_EX | LOCK_NB)) {

        if (is_resource($handle)) {

            @fclose($handle);
        }



        return null;
    }



    return $handle;
}



// --- Р РѕР·РїР°РєСѓРІР°РЅРЅСЏ Р°СЂС…С–РІС–РІ ---



function unpackPendingArchives(string $appRoot, string $docroot): array

{

    $pendingDir = $appRoot . '/deploy-pending';

    $targets = ['app' => $appRoot, 'docroot' => $docroot];

    $skipPrefixes = ['storage/app/public/', '.env', 'deploy-pending/'];

    $maxEntries = 50000;

    $maxUncompressedBytes = 512 * 1024 * 1024;

    $summary = [];



    foreach ($targets as $name => $targetDir) {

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



        if ($zip->numFiles > $maxEntries) {

            $zip->close();

            failResponse("Too many files in {$name}.zip.");
        }



        $entries = [];

        $totalBytes = 0;



        for ($i = 0; $i < $zip->numFiles; $i++) {

            $stat = $zip->statIndex($i);

            if ($stat === false) {

                $zip->close();

                failResponse("Cannot inspect entry #{$i} in {$name}.zip.");
            }



            $entry = (string) $stat['name'];

            $normalized = str_replace('\\', '/', $entry);



            if (! isSafeZipEntryPath($normalized)) {

                $zip->close();

                error_log("Unsafe path in {$name}.zip: {$entry}");

                failResponse("Security violation in {$name}.zip.");
            }



            if (isZipSymlink($zip, $i)) {

                $zip->close();

                error_log("Symlink detected in {$name}.zip: {$entry}");

                failResponse("Symlinks are not allowed in {$name}.zip.");
            }



            $size = (int) ($stat['size'] ?? 0);

            if ($size < 0) {

                $zip->close();

                failResponse("Invalid entry size in {$name}.zip.");
            }



            $totalBytes += $size;

            if ($totalBytes > $maxUncompressedBytes) {

                $zip->close();

                failResponse("Archive {$name}.zip exceeds uncompressed size limit.");
            }



            if (! hasAnyPrefix($normalized, $skipPrefixes)) {

                $entries[] = $entry;
            }
        }



        $extracted = $entries === [] ? true : $zip->extractTo($targetDir, $entries);

        $zip->close();



        if (! $extracted) {

            error_log("Failed to extract {$name}.zip to {$targetDir}");

            failResponse("Failed to extract {$name}.zip.");
        }



        @unlink($zipPath);

        $summary[$name] = ['files' => count($entries), 'bytes' => $totalBytes];
    }



    return $summary;
}



function isSafeZipEntryPath(string $normalized): bool

{

    if ($normalized === '' || $normalized[0] === '/' || str_contains($normalized, "\0")) {

        return false;
    }



    foreach (explode('/', $normalized) as $segment) {

        if ($segment === '..') {

            return false;
        }
    }



    return true;
}



function isZipSymlink(ZipArchive $zip, int $index): bool

{

    $opsys = 0;

    $attr = 0;



    if (! $zip->getExternalAttributesIndex($index, $opsys, $attr)) {

        return false;
    }



    return $opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000);
}



function hasAnyPrefix(string $value, array $prefixes): bool

{

    foreach ($prefixes as $prefix) {

        if (str_starts_with($value, $prefix)) {

            return true;
        }
    }



    return false;
}



// --- Р’РёРєРѕРЅР°РЅРЅСЏ Laravel-РєСЂРѕРєС–РІ ---



function runLaravelDeploySteps(string $appRoot): array

{

    $autoloadPath = $appRoot . '/vendor/autoload.php';

    $bootstrapPath = $appRoot . '/bootstrap/app.php';



    if (! is_file($autoloadPath) || ! is_file($bootstrapPath)) {

        failResponse('Laravel bootstrap files not found.');
    }



    $steps = [

        'config:clear'   => 'config:clear',

        'route:clear'    => 'route:clear',

        'view:clear'     => 'view:clear',

        'filament:clear' => 'filament:clear-cached-components',

        'cache:clear'    => 'cache:clear',

        'migrate'        => 'migrate --force',

        'config:cache'   => 'config:cache',

        'route:cache'    => 'route:cache',

        'view:cache'     => 'view:cache',

    ];



    $results = [];

    $failed = false;



    try {

        require_once $autoloadPath;

        $app = require $bootstrapPath;



        if (! is_object($app) || ! method_exists($app, 'make')) {

            failResponse('Invalid Laravel application instance.');
        }



        /** @var \Illuminate\Contracts\Console\Kernel $kernel */

        $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);



        foreach ($steps as $name => $command) {

            try {

                $input = new \Symfony\Component\Console\Input\StringInput($command);

                $output = new \Symfony\Component\Console\Output\BufferedOutput();

                $exitCode = $kernel->handle($input, $output);



                if (method_exists($kernel, 'terminate')) {

                    $kernel->terminate($input, $exitCode);
                }



                $results[$name] = [

                    'exit_code' => $exitCode,

                    'output'    => trim($output->fetch()),

                ];



                if ($exitCode !== 0) {

                    $failed = true;

                    break;
                }
            } catch (\Throwable $e) {

                error_log("Deploy step [{$name}] failed: " . $e->getMessage());

                $results[$name] = [

                    'exit_code' => 1,

                    'output'    => 'Command execution failed.',

                ];

                $failed = true;

                break;
            }
        }
    } catch (\Throwable $e) {

        error_log('Laravel bootstrap failed: ' . $e->getMessage());

        failResponse('Bootstrap error.');
    }



    return [$results, $failed];
}



function ensureStorageLink(string $docroot, string $appRoot): array

{

    $linkPath = $docroot . '/storage';

    $targetPath = $appRoot . '/storage/app/public';



    if (is_link($linkPath)) {

        return ['status' => file_exists($linkPath) ? 'exists' : 'broken_symlink'];
    }



    if (is_dir($linkPath)) {

        return ['status' => 'skipped: docroot/storage is a real directory'];
    }



    if (is_file($linkPath)) {

        return ['status' => 'skipped: docroot/storage is a file'];
    }



    return ['status' => @symlink($targetPath, $linkPath) ? 'created' : 'failed'];
}



// --- Р”РѕРїРѕРјС–Р¶РЅС– СѓС‚РёР»С–С‚Рё ---



function readEnvValue(string $envPath, string $targetKey): ?string

{

    if (! is_file($envPath) || ! is_readable($envPath)) {

        return null;
    }



    $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    if ($lines === false) {

        return null;
    }



    foreach ($lines as $line) {

        $trimmed = trim($line);

        if ($trimmed === '' || $trimmed[0] === '#' || ! str_contains($trimmed, '=')) {

            continue;
        }



        if (str_starts_with($trimmed, 'export ')) {

            $trimmed = trim(substr($trimmed, 7));
        }



        [$key, $val] = explode('=', $trimmed, 2);

        if (trim($key) !== $targetKey) {

            continue;
        }



        $val = trim($val);

        $len = strlen($val);



        if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {

            return substr($val, 1, -1);
        }



        $commentPos = strpos($val, ' #');

        return $commentPos !== false ? trim(substr($val, 0, $commentPos)) : $val;
    }



    return null;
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

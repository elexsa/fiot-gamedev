<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    cmsDeployDeny();
}

$docroot = defined('CMS_DEPLOY_DOCROOT') && is_string(CMS_DEPLOY_DOCROOT) && CMS_DEPLOY_DOCROOT !== ''
    ? (realpath(CMS_DEPLOY_DOCROOT) ?: CMS_DEPLOY_DOCROOT)
    : (realpath(__DIR__) ?: __DIR__);

$appRoot = defined('CMS_DEPLOY_APP_ROOT') && is_string(CMS_DEPLOY_APP_ROOT) && CMS_DEPLOY_APP_ROOT !== ''
    ? (realpath(CMS_DEPLOY_APP_ROOT) ?: CMS_DEPLOY_APP_ROOT)
    : cmsDeployResolveAppRoot($docroot);

if (! is_file($appRoot.'/artisan')) {
    error_log("Deploy error: artisan not found in {$appRoot}");
    cmsDeployDeny();
}

$envPath = $appRoot.'/.env';
$expectedToken = cmsDeployResolveToken($envPath);
if (! cmsDeployIsStrongToken($expectedToken)) {
    error_log('Deploy hook misconfiguration: DEPLOY_HOOK_TOKEN is missing or too weak.');
    cmsDeployDeny();
}

$providedToken = cmsDeployExtractBearerToken();
if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    error_log("Deploy hook unauthorized attempt from {$ip}");
    usleep(random_int(150_000, 400_000));
    cmsDeployDeny();
}

if (($_GET['ping'] ?? '') === '1') {
    http_response_code(204);
    exit;
}

$lockHandle = cmsDeployAcquireLock($appRoot);
if ($lockHandle === null) {
    cmsDeployFail('Another deployment is currently in progress.', 409);
}

register_shutdown_function(static function () use ($lockHandle): void {
    if (is_resource($lockHandle)) {
        @flock($lockHandle, LOCK_UN);
        @fclose($lockHandle);
    }
});

@set_time_limit(0);
ignore_user_abort(true);

$deployId = bin2hex(random_bytes(6));
$startedAt = microtime(true);
$backupDir = null;
$dbBackupFile = null;

cmsDeployPruneStaleTempDirs($appRoot, 86400);

try {
    [$unpackResults, $backupDir] = cmsDeployUnpackSafely($appRoot, $docroot, $deployId);

    $opcacheReset = function_exists('opcache_reset') ? @opcache_reset() : false;

    $dbBackupFile = cmsDeployBackupDatabasePdo($appRoot, $deployId);

    [$results, $failed] = cmsDeployRunArtisanSteps($appRoot);
    $results['db_backup'] = $dbBackupFile !== null
        ? ['status' => 'created', 'file' => $dbBackupFile]
        : ['status' => 'skipped'];
    $results['storage_link'] = cmsDeployEnsureStorageLink($docroot, $appRoot);

    if (! $failed && $backupDir !== null) {
        $healthOk = is_file($appRoot.'/vendor/autoload.php')
            && is_file($appRoot.'/bootstrap/cache/config.php');

        if ($healthOk) {
            cmsDeployCleanupDir($backupDir);
            $backupDir = null;
        } else {
            $results['rollback'] = cmsDeployRollback($backupDir, $appRoot, $docroot);
            $results['rollback_cache_clear'] = cmsDeployClearCachesOnly($appRoot);
            $backupDir = null;
            $failed = true;
        }
    } elseif ($failed && $backupDir !== null) {
        $results['rollback'] = cmsDeployRollback($backupDir, $appRoot, $docroot);
        $results['rollback_cache_clear'] = cmsDeployClearCachesOnly($appRoot);
        $backupDir = null;
    }

    http_response_code($failed ? 500 : 200);
    echo json_encode([
        'ok' => ! $failed,
        'deploy_id' => $deployId,
        'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        'php' => PHP_VERSION,
        'opcache_reset' => $opcacheReset,
        'db_backup' => $dbBackupFile,
        'unpacked' => $unpackResults,
        'results' => $results,
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log("Deploy [{$deployId}] fatal error: ".$e->getMessage());

    $rollback = null;
    if ($backupDir !== null) {
        try {
            $rollback = cmsDeployRollback($backupDir, $appRoot, $docroot);
            cmsDeployClearCachesOnly($appRoot);
        } catch (Throwable $rollbackError) {
            error_log("Deploy [{$deployId}] rollback error: ".$rollbackError->getMessage());
        }
    }

    cmsDeployFail(
        "Deployment failed ({$deployId}).",
        500,
        array_filter([
            'db_backup' => $dbBackupFile,
            'rollback' => $rollback,
        ], static fn ($v): bool => $v !== null)
    );
}

// --- Безпека та ініціалізація ---

function cmsDeployResolveAppRoot(string $docroot): string
{
    foreach ([$docroot.'/../private', $docroot.'/..'] as $candidate) {
        $resolved = realpath($candidate);
        if ($resolved !== false && is_file($resolved.'/artisan')) {
            return $resolved;
        }
    }

    return realpath($docroot.'/../private') ?: ($docroot.'/../private');
}

function cmsDeployTempScope(string $appRoot): string
{
    $canonical = realpath($appRoot) ?: $appRoot;

    return substr(hash('sha256', $canonical), 0, 12);
}

function cmsDeployTempRoot(string $appRoot): string
{
    $canonical = realpath($appRoot) ?: $appRoot;
    $tmpRoot = rtrim($canonical, '/').'/storage/framework/cms-deploy-tmp';

    cmsDeployEnsureDir($tmpRoot);
    cmsDeployEnsurePrivateHtaccess($tmpRoot);

    return realpath($tmpRoot) ?: $tmpRoot;
}

function cmsDeployEnsurePrivateHtaccess(string $dir): void
{
    $htaccess = rtrim($dir, '/').'/.htaccess';
    if (is_file($htaccess)) {
        return;
    }

    $rules = "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n";
    @file_put_contents($htaccess, $rules, LOCK_EX);
}

function cmsDeployResolveToken(string $envPath): string
{
    foreach ([
        $_SERVER['DEPLOY_HOOK_TOKEN'] ?? null,
        $_ENV['DEPLOY_HOOK_TOKEN'] ?? null,
        getenv('DEPLOY_HOOK_TOKEN'),
    ] as $raw) {
        if (is_string($raw) && trim($raw) !== '') {
            return trim($raw);
        }
    }

    $fromEnv = cmsDeployReadEnvValue($envPath, 'DEPLOY_HOOK_TOKEN');

    return is_string($fromEnv) ? trim($fromEnv) : '';
}

function cmsDeployIsStrongToken(string $token): bool
{
    if (strlen($token) < 32) {
        return false;
    }

    foreach (['CHANGE-ME', 'DEPLOY_TOKEN', 'REPLACE_ME'] as $forbidden) {
        if (stripos($token, $forbidden) !== false) {
            return false;
        }
    }

    return true;
}

function cmsDeployExtractBearerToken(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    if (is_string($header) && preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches) === 1) {
        return $matches[1];
    }

    return '';
}

function cmsDeployAcquireLock(string $appRoot)
{
    $tmpRoot = cmsDeployTempRoot($appRoot);
    $lockPath = $tmpRoot.'/deploy_'.cmsDeployTempScope($appRoot).'.lock';
    $handle = @fopen($lockPath, 'c');

    if ($handle === false || ! @flock($handle, LOCK_EX | LOCK_NB)) {
        if (is_resource($handle)) {
            @fclose($handle);
        }

        return null;
    }

    return $handle;
}

function cmsDeployAssertDiskSpace(string $targetDir, int $requiredBytes): void
{
    $free = @disk_free_space($targetDir);
    if ($free === false) {
        return;
    }

    $needed = (int) ceil($requiredBytes * 2.5) + (32 * 1024 * 1024);
    if ($free < $needed) {
        throw new RuntimeException('Insufficient disk space for safe deploy backup.');
    }
}

// --- Бекап БД через PDO (без exec) ---

function cmsDeployBackupDatabasePdo(string $appRoot, string $deployId, int $maxRowsPerTable = 50000): ?string
{
    $envPath = $appRoot.'/.env';
    $connection = strtolower((string) (cmsDeployReadEnvValue($envPath, 'DB_CONNECTION') ?: 'mysql'));

    if ($connection !== 'mysql' && $connection !== 'mariadb') {
        return null;
    }

    $host = cmsDeployReadEnvValue($envPath, 'DB_HOST') ?: '127.0.0.1';
    $port = cmsDeployReadEnvValue($envPath, 'DB_PORT') ?: '3306';
    $db = cmsDeployReadEnvValue($envPath, 'DB_DATABASE') ?: '';
    $user = cmsDeployReadEnvValue($envPath, 'DB_USERNAME') ?: '';
    $pass = cmsDeployReadEnvValue($envPath, 'DB_PASSWORD') ?: '';

    if ($db === '' || $user === '') {
        return null;
    }

    if (! class_exists(PDO::class) || ! function_exists('gzopen')) {
        throw new RuntimeException('PDO or zlib is not available for DB backup.');
    }

    $backupDir = $appRoot.'/storage/app/db-backups';
    cmsDeployEnsureDir($backupDir);
    cmsDeployEnsurePrivateHtaccess($backupDir);

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $db);
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $fileName = "db_{$deployId}.sql.gz";
    $filePath = $backupDir.'/'.$fileName;
    $gz = @gzopen($filePath, 'wb6');
    if ($gz === false) {
        throw new RuntimeException('Cannot create DB backup archive.');
    }

    try {
        gzwrite($gz, "-- Deploy DB backup {$deployId} (UTC ".gmdate('c').")\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll();
        foreach ($tables as $row) {
            $tableName = (string) array_values($row)[0];
            $quotedTable = '`'.str_replace('`', '``', $tableName).'`';

            $createRow = $pdo->query("SHOW CREATE TABLE {$quotedTable}")->fetch();
            $createSql = (string) ($createRow['Create Table'] ?? '');
            if ($createSql !== '') {
                gzwrite($gz, "DROP TABLE IF EXISTS {$quotedTable};\n{$createSql};\n\n");
            }

            $countStmt = $pdo->query("SELECT COUNT(*) AS cnt FROM {$quotedTable}");
            $totalRows = (int) ($countStmt->fetch()['cnt'] ?? 0);
            if ($totalRows === 0 || $totalRows > $maxRowsPerTable) {
                gzwrite($gz, "-- Skipped rows for {$quotedTable} (rows={$totalRows}, limit={$maxRowsPerTable})\n\n");

                continue;
            }

            $stmt = $pdo->query("SELECT * FROM {$quotedTable}");
            while ($record = $stmt->fetch()) {
                $cols = array_map(
                    static fn (string $col): string => '`'.str_replace('`', '``', $col).'`',
                    array_keys($record)
                );
                $vals = array_map(static function ($val) use ($pdo): string {
                    if ($val === null) {
                        return 'NULL';
                    }
                    if (is_int($val) || is_float($val)) {
                        return (string) $val;
                    }

                    return $pdo->quote((string) $val);
                }, array_values($record));

                gzwrite($gz, 'INSERT INTO '.$quotedTable.' ('.implode(', ', $cols).') VALUES ('.implode(', ', $vals).");\n");
            }
            gzwrite($gz, "\n");
        }

        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
    } catch (Throwable $e) {
        @gzclose($gz);
        @unlink($filePath);
        throw new RuntimeException('DB backup failed: '.$e->getMessage(), 0, $e);
    }

    $files = glob($backupDir.'/db_*.sql.gz') ?: [];
    rsort($files);
    foreach (array_slice($files, 2) as $old) {
        @unlink($old);
    }

    return $fileName;
}

// --- Розпакування з SHA-256, бекапом і відкатом ---

function cmsDeployUnpackSafely(string $appRoot, string $docroot, string $deployId): array
{
    $pendingDir = $appRoot.'/deploy-pending';
    $targets = ['app' => $appRoot, 'docroot' => $docroot];
    $skipPrefixes = [
        'storage/app/public/',
        'storage/framework/cms-deploy-tmp/',
        '.env',
        'deploy-pending/',
    ];
    $forbiddenAppPrefixes = ['bootstrap/cache/'];
    $maxEntries = 50000;
    $maxUncompressedBytes = 512 * 1024 * 1024;
    $summary = [];
    $backupRoot = null;
    $tmpRoot = cmsDeployTempRoot($appRoot);
    $scope = cmsDeployTempScope($appRoot);

    foreach ($targets as $name => $targetDir) {
        $zipPath = $pendingDir.'/'.$name.'.zip';
        if (! is_file($zipPath)) {
            continue;
        }

        if (! class_exists('ZipArchive')) {
            throw new RuntimeException('ZipArchive extension is not available.');
        }

        cmsDeployVerifySha256($zipPath);

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException("Cannot open {$name}.zip.");
        }

        if ($zip->numFiles > $maxEntries) {
            $zip->close();
            throw new RuntimeException("Too many files in {$name}.zip.");
        }

        $entries = [];
        $totalBytes = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                $zip->close();
                throw new RuntimeException("Cannot inspect entry #{$i} in {$name}.zip.");
            }

            $entry = (string) $stat['name'];
            $normalized = ltrim(str_replace('\\', '/', $entry), './');

            if (! cmsDeployIsSafeZipPath($normalized)) {
                $zip->close();
                throw new RuntimeException("Unsafe path in {$name}.zip: {$entry}");
            }

            if (cmsDeployIsZipSymlink($zip, $i)) {
                $zip->close();
                throw new RuntimeException("Symlink detected in {$name}.zip: {$entry}");
            }

            $size = (int) ($stat['size'] ?? 0);
            if ($size < 0) {
                $zip->close();
                throw new RuntimeException("Invalid entry size in {$name}.zip.");
            }

            $totalBytes += $size;
            if ($totalBytes > $maxUncompressedBytes) {
                $zip->close();
                throw new RuntimeException("Archive {$name}.zip exceeds size limit.");
            }

            if (cmsDeployHasAnyPrefix($normalized, $skipPrefixes)) {
                continue;
            }

            if ($name === 'app' && cmsDeployHasAnyPrefix($normalized, $forbiddenAppPrefixes)) {
                $zip->close();
                throw new RuntimeException("Forbidden target path in app.zip: {$entry}");
            }

            $entries[] = $entry;
        }

        cmsDeployAssertDiskSpace($targetDir, $totalBytes);

        $stagingDir = "{$tmpRoot}/stage_{$scope}_{$deployId}_{$name}";
        cmsDeployEnsureDir($stagingDir);

        if ($entries !== [] && ! $zip->extractTo($stagingDir, $entries)) {
            $zip->close();
            cmsDeployCleanupDir($stagingDir);
            throw new RuntimeException("Failed to extract {$name}.zip to staging.");
        }
        $zip->close();

        if ($backupRoot === null) {
            $backupRoot = "{$tmpRoot}/backup_{$scope}_{$deployId}";
            cmsDeployEnsureDir($backupRoot);
        }

        $copied = cmsDeployCopyWithManifest($stagingDir, $targetDir, $backupRoot.'/'.$name);
        cmsDeployCleanupDir($stagingDir);
        @unlink($zipPath);
        @unlink($zipPath.'.sha256');

        $summary[$name] = ['files' => $copied, 'bytes' => $totalBytes];
    }

    return [$summary, $backupRoot];
}

function cmsDeployVerifySha256(string $zipPath): void
{
    $shaPath = $zipPath.'.sha256';
    if (! is_file($shaPath)) {
        throw new RuntimeException('Missing required SHA-256 file: '.basename($shaPath));
    }

    $raw = strtolower(trim((string) @file_get_contents($shaPath)));
    $expected = preg_split('/\s+/', $raw)[0] ?? '';

    if (! preg_match('/^[a-f0-9]{64}$/', $expected)) {
        throw new RuntimeException('Invalid SHA-256 checksum file: '.basename($shaPath));
    }

    $actual = hash_file('sha256', $zipPath);
    if (! is_string($actual) || ! hash_equals($expected, $actual)) {
        throw new RuntimeException('SHA-256 checksum mismatch for: '.basename($zipPath));
    }
}

function cmsDeployCopyWithManifest(string $sourceDir, string $targetDir, string $backupDir): int
{
    $count = 0;
    $created = [];
    $createdDirs = [];
    cmsDeployEnsureDir($backupDir);

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        $relPath = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($sourceDir))), '/');
        if ($relPath === '' || ! cmsDeployIsSafeZipPath($relPath)) {
            continue;
        }

        $destPath = $targetDir.'/'.$relPath;
        if ($item->isLink()) {
            throw new RuntimeException("Symlink skipped in staging: {$relPath}");
        }

        if ($item->isDir()) {
            if (! is_dir($destPath)) {
                cmsDeployEnsureDir($destPath);
                $createdDirs[] = $relPath;
            }

            continue;
        }

        cmsDeployEnsureDir(dirname($destPath));

        if (is_file($destPath)) {
            $bakPath = $backupDir.'/files/'.$relPath;
            cmsDeployEnsureDir(dirname($bakPath));
            if (! @copy($destPath, $bakPath)) {
                throw new RuntimeException("Failed to backup {$relPath}.");
            }
        } else {
            $created[] = $relPath;
        }

        if (! @copy($item->getPathname(), $destPath)) {
            throw new RuntimeException("Failed to copy {$relPath} to target.");
        }

        $count++;
    }

    @file_put_contents($backupDir.'/created.json', json_encode($created, JSON_THROW_ON_ERROR));
    @file_put_contents($backupDir.'/created_dirs.json', json_encode($createdDirs, JSON_THROW_ON_ERROR));

    return $count;
}

function cmsDeployRollback(string $backupRoot, string $appRoot, string $docroot): array
{
    $restored = [];

    foreach (['app' => $appRoot, 'docroot' => $docroot] as $name => $targetDir) {
        $bakDir = $backupRoot.'/'.$name;
        if (! is_dir($bakDir)) {
            continue;
        }

        $restoredFiles = 0;
        $filesDir = $bakDir.'/files';
        if (is_dir($filesDir)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($filesDir, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $item) {
                if (! $item->isFile()) {
                    continue;
                }
                $relPath = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($filesDir))), '/');
                if (! cmsDeployIsSafeZipPath($relPath)) {
                    continue;
                }
                $destPath = $targetDir.'/'.$relPath;
                cmsDeployEnsureDir(dirname($destPath));
                if (@copy($item->getPathname(), $destPath)) {
                    $restoredFiles++;
                }
            }
        }

        $removedCreated = 0;
        $manifestPath = $bakDir.'/created.json';
        if (is_file($manifestPath)) {
            $created = json_decode((string) @file_get_contents($manifestPath), true);
            if (is_array($created)) {
                foreach ($created as $relPath) {
                    if (! is_string($relPath) || ! cmsDeployIsSafeZipPath($relPath)) {
                        continue;
                    }
                    $candidate = $targetDir.'/'.$relPath;
                    if (is_file($candidate) && @unlink($candidate)) {
                        $removedCreated++;
                    }
                }
            }
        }

        $dirsPath = $bakDir.'/created_dirs.json';
        if (is_file($dirsPath)) {
            $dirs = json_decode((string) @file_get_contents($dirsPath), true);
            if (is_array($dirs)) {
                rsort($dirs);
                foreach ($dirs as $relDir) {
                    if (! is_string($relDir) || ! cmsDeployIsSafeZipPath($relDir)) {
                        continue;
                    }
                    $candidate = $targetDir.'/'.$relDir;
                    if (is_dir($candidate) && ! is_link($candidate)) {
                        @rmdir($candidate);
                    }
                }
            }
        }

        $restored[$name] = [
            'restored_files' => $restoredFiles,
            'removed_created' => $removedCreated,
        ];
    }

    cmsDeployCleanupDir($backupRoot);

    return $restored;
}

function cmsDeployPruneStaleTempDirs(string $appRoot, int $maxAgeSeconds = 86400): void
{
    $tmpRoot = cmsDeployTempRoot($appRoot);
    $scope = cmsDeployTempScope($appRoot);

    foreach (["stage_{$scope}_*", "backup_{$scope}_*"] as $pattern) {
        $matches = glob($tmpRoot.'/'.$pattern, GLOB_NOSORT);
        if (! is_array($matches)) {
            continue;
        }

        foreach ($matches as $entry) {
            if (is_link($entry)) {
                if (! @unlink($entry)) {
                    error_log("Deploy cleanup: failed to remove symlink {$entry}");
                }

                continue;
            }

            if (! is_dir($entry)) {
                continue;
            }

            $mtime = @filemtime($entry);
            if ($mtime !== false && (time() - $mtime) > $maxAgeSeconds) {
                cmsDeployCleanupDir($entry);
            }
        }
    }
}

function cmsDeployEnsureDir(string $dir): void
{
    if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
        throw new RuntimeException("Cannot create directory: {$dir}");
    }
}

function cmsDeployCleanupDir(string $dir): void
{
    if (is_link($dir)) {
        if (! @unlink($dir)) {
            error_log("Deploy cleanup: failed to remove symlink {$dir}");
        }

        return;
    }

    if (! is_dir($dir)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $dir,
            FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO
        ),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($items as $item) {
        $path = $item->getPathname();
        if ($item->isLink()) {
            if (! @unlink($path)) {
                error_log("Deploy cleanup: failed to remove symlink {$path}");
            }

            continue;
        }

        if ($item->isDir()) {
            if (! @rmdir($path)) {
                error_log("Deploy cleanup: failed to remove dir {$path}");
            }
        } else {
            if (! @unlink($path)) {
                error_log("Deploy cleanup: failed to remove file {$path}");
            }
        }
    }

    if (! @rmdir($dir)) {
        error_log("Deploy cleanup: failed to remove root temp dir {$dir}");
    }
}

function cmsDeployIsSafeZipPath(string $normalized): bool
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

function cmsDeployIsZipSymlink(ZipArchive $zip, int $index): bool
{
    $opsys = 0;
    $attr = 0;

    if (! $zip->getExternalAttributesIndex($index, $opsys, $attr)) {
        return false;
    }

    return $opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000);
}

function cmsDeployHasAnyPrefix(string $value, array $prefixes): bool
{
    foreach ($prefixes as $prefix) {
        if (str_starts_with($value, $prefix)) {
            return true;
        }
    }

    return false;
}

// --- Виконання Laravel-кроків ---

function cmsDeployRunArtisanSteps(string $appRoot): array
{
    $steps = [
        'config:clear' => 'config:clear',
        'route:clear' => 'route:clear',
        'view:clear' => 'view:clear',
        'filament:clear' => 'filament:clear-cached-components',
        'cache:clear' => 'cache:clear',
        'migrate' => 'migrate --force',
        'config:cache' => 'config:cache',
        'route:cache' => 'route:cache',
        'view:cache' => 'view:cache',
    ];

    return cmsDeployExecuteCommands($appRoot, $steps);
}

function cmsDeployClearCachesOnly(string $appRoot): array
{
    $steps = [
        'config:clear' => 'config:clear',
        'route:clear' => 'route:clear',
        'view:clear' => 'view:clear',
        'filament:clear' => 'filament:clear-cached-components',
    ];

    [$results] = cmsDeployExecuteCommands($appRoot, $steps);

    return $results;
}

function cmsDeployExecuteCommands(string $appRoot, array $steps): array
{
    $autoloadPath = $appRoot.'/vendor/autoload.php';
    $bootstrapPath = $appRoot.'/bootstrap/app.php';

    if (! is_file($autoloadPath) || ! is_file($bootstrapPath)) {
        throw new RuntimeException('Laravel bootstrap files not found.');
    }

    require_once $autoloadPath;
    $app = require $bootstrapPath;

    if (! is_object($app) || ! method_exists($app, 'make')) {
        throw new RuntimeException('Invalid Laravel application instance.');
    }

    /** @var Kernel $kernel */
    $kernel = $app->make(Kernel::class);

    $results = [];
    $failed = false;

    foreach ($steps as $name => $command) {
        try {
            $input = new StringInput($command);
            $output = new BufferedOutput;
            $exitCode = $kernel->handle($input, $output);

            if (method_exists($kernel, 'terminate')) {
                $kernel->terminate($input, $exitCode);
            }

            $rawOut = trim($output->fetch());
            $results[$name] = [
                'exit_code' => $exitCode,
                'output' => mb_substr($rawOut, 0, 2000),
            ];

            if ($exitCode !== 0) {
                $failed = true;
                break;
            }
        } catch (Throwable $e) {
            error_log("Deploy step [{$name}] failed: ".$e->getMessage());
            $results[$name] = [
                'exit_code' => 1,
                'output' => 'Command execution failed.',
            ];
            $failed = true;
            break;
        }
    }

    return [$results, $failed];
}

function cmsDeployEnsureStorageLink(string $docroot, string $appRoot): array
{
    $linkPath = $docroot.'/storage';
    $targetPath = $appRoot.'/storage/app/public';

    if (! is_dir($targetPath)) {
        return ['status' => 'missing_target'];
    }

    if (is_link($linkPath)) {
        return ['status' => file_exists($linkPath) ? 'exists' : 'broken_symlink'];
    }

    if (file_exists($linkPath)) {
        return ['status' => 'skipped_existing_entry'];
    }

    return ['status' => @symlink($targetPath, $linkPath) ? 'created' : 'failed'];
}

// --- Допоміжні утиліти ---

function cmsDeployReadEnvValue(string $envPath, string $targetKey): ?string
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

function cmsDeployDeny(): never
{
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Not found.'], JSON_THROW_ON_ERROR);
    exit;
}

function cmsDeployFail(string $message, int $code = 500, array $extra = []): never
{
    http_response_code($code);
    echo json_encode(array_merge(['ok' => false, 'error' => $message], $extra), JSON_THROW_ON_ERROR);
    exit;
}

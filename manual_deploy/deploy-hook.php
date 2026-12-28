<?php

declare(strict_types=1);

$docroot = realpath(__DIR__) ?: __DIR__;
$appRoot = realpath($docroot.'/../private') ?: ($docroot.'/../private');
$hookFile = $appRoot.'/manual_deploy/hook-39a6c9ae.php';

if (! is_file($hookFile)) {
    http_response_code(404);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Not found.'], JSON_THROW_ON_ERROR);
    exit;
}

define('CMS_DEPLOY_DOCROOT', $docroot);
define('CMS_DEPLOY_APP_ROOT', $appRoot);

require $hookFile;

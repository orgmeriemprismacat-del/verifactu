<?php

$config = require dirname(__DIR__, 2) . '/config/sif.php';

echo json_encode([
    'env' => $config['env'] ?? null,
    'dsn' => $config['db']['dsn'] ?? null,
    'user' => $config['db']['user'] ?? null,
    'loaded' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
    'document_root' => $config['documents']['root'] ?? null,
], JSON_THROW_ON_ERROR), PHP_EOL;

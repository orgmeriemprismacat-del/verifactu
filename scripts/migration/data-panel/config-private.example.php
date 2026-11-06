<?php
// Copy to config-private.php; permissions 0600. Keep outside /htdocs/public.
return [
    'action' => 'prepare',
    'allow_writes' => false,
    'factures_writers_quiesced' => false,
    'python_binary' => '/usr/bin/python3',
    'document_root' => '/ABSOLUTE/htdocs/public',
    'originals_dir' => '/ABSOLUTE/Migracio-completa-C51/originals',
    'work_dir' => '/ABSOLUTE/dades-dev-work',
    'databases' => [
        'WEB' => ['HOST' => '', 'PORT' => 3306, 'USER' => '', 'PASSWORD' => '', 'SERVER_UUID' => ''],
        'GESTIO' => ['HOST' => '', 'PORT' => 3306, 'USER' => '', 'PASSWORD' => '', 'SERVER_UUID' => ''],
        'INTRA' => ['HOST' => '', 'PORT' => 3306, 'USER' => '', 'PASSWORD' => '', 'SERVER_UUID' => ''],
    ],
];

<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc111JasomStageWebDbBoundary.php');

/** Dedicated WEB connection for the staging/recovery CLI, never pooled. */
final class Uc111JasomStageWebConnection
{
    public static function open(string $environment,array $config): mysqli
    {
        // Validate the independent schema/host boundary BEFORE connecting.
        $expected=Uc111JasomStageWebDbBoundary::expectedSchema($environment,$config);
        $db=null;
        try {
            $db=new mysqli($config['host'],$config['user'],$config['password'],
                $config['name'],$config['port']);
            if ($db->connect_errno!==0 || !$db->set_charset('utf8mb4')) {
                throw new RuntimeException('Untrusted WEB connection');
            }
            $result=$db->query('SELECT DATABASE() AS selected_schema, @@session.autocommit AS autocommit_enabled');
            if (!is_object($result)) throw new RuntimeException('No WEB session');
            try {
                $row=$result->fetch_assoc();$next=$result->fetch_assoc();
            } finally { $result->free(); }
            if (!is_array($row)||$next!==null) throw new RuntimeException('Ambiguous WEB session');
            Uc111JasomStageWebDbBoundary::assertSelectedSession($row,$expected);
            return $db;
        } catch (Throwable $ignored) {
            if ($db instanceof mysqli) {
                try {$db->close();} catch(Throwable $closeFailure) {}
            }
            throw new RuntimeException('UC111_STAGE_WEB_CONNECTION_UNAVAILABLE',503);
        }
    }
}

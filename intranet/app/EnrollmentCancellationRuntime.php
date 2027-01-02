<?php

declare(strict_types=1);

require_once __DIR__ . '/EnrollmentCancellationAcademicService.php';
require_once __DIR__ . '/UsocMoodleCourseWithdrawal.php';

/** DEV transitional owner reuses the central connection bundles. Other environments retain their existing contract. */
final class EnrollmentCancellationRuntime
{
    /** One mode decision for the cancellation owner. When selected, the
     * historical direct-money entry must not coexist with the #2008 modal. */
    public static function environmentAllowed():bool
    {
        if (getenv('SIF_ENV')==='development') return true;
        require_once __DIR__.'/TransitionalBusinessRuntime.php';
        return getenv('SIF_ENV')==='preproduction'
            && TransitionalBusinessRuntime::enabled('PAYMENT_PROJECTION_FENCE')
            && TransitionalBusinessRuntime::enabled('PAYMENT_PROJECTION_FENCE_QUALIFIED');
    }

    public static function transitionalEnabled(): bool
    {
        return self::environmentAllowed() && getenv('SIF_ENROLLMENT_CANCELLATION_UI_ENABLED')==='1'
            && getenv('INTRA_CANCELLATION_2008_DEV')==='1';
    }

    public static function webForCancellation(): PDO
    {
        if (!self::environmentAllowed()) throw new RuntimeException('Entorn de baixa no habilitat',503);
        return self::connection('WEB');
    }

    public static function academic(): EnrollmentCancellationAcademicService
    {
        $web = self::connection('WEB');
        return new EnrollmentCancellationAcademicService($web,self::withdrawal($web));
    }

    /** Reuse the canonical UC006 campus owner for the FINAL M projection. */
    public static function finalCampusWithdrawal(PDO $web,string $shortname,string $username): array
    {
        if(getenv('SIF_ENV')!=='development'||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new RuntimeException('Final campus scope unavailable',503);
        return (self::withdrawal($web))($shortname,$username);
    }

    public static function withdrawal(PDO $web): Closure
    {
        $withdrawal = null;
        return static function (string $course, string $user) use (&$withdrawal, $web): array {
            $withdrawal ??= self::campuses($web);
            return $withdrawal->withdraw($course, $user);
        };
    }

    public static function inspectCampuses(PDO $web): void
    {
        self::campuses($web)->inspectSchema();
    }

    private static function campuses(PDO $web): UsocMoodleCourseWithdrawal
    {
        $current = self::connection('MOODLE'); $previous = self::connection('MOODLE_PREVIOUS');
        $seen = [];
        foreach ([$web, $current, $previous] as $db) {
            $identity = json_encode($db->query('SELECT @@server_uuid,DATABASE()')->fetch(PDO::FETCH_NUM), JSON_THROW_ON_ERROR);
            if (isset($seen[$identity])) { throw new RuntimeException('WEB i els dos campus han de ser bases diferents', 503); }
            $seen[$identity] = true;
        }
        return new UsocMoodleCourseWithdrawal($current, $previous);
    }

    private static function connection(string $name): PDO
    {
        $environment = (string) getenv('SIF_ENV');
        if (!in_array($environment, ['development', 'test', 'preproduction'], true)) { throw new RuntimeException('Circuit acadèmic UC006 preparat només per DEV/TEST/PRE', 503); }
        if ($environment==='development' && (self::transitionalEnabled()
            || ($name!=='WEB' && getenv('INTRA_COURSE_STATUS_EXECUTION_DEV')==='1'))) {
            require_once __DIR__.'/IntranetDevOwnerConnection.php';
            return IntranetDevOwnerConnection::open($name);
        }
        $prefix = 'SIF_ENROLLMENT_CANCELLATION_' . $name;
        $dsn = (string) getenv($prefix . '_DSN'); $user = (string) getenv($prefix . '_USER');
        $expected = (string) getenv($prefix . '_DATABASE'); $options = [];
        if ($environment==='preproduction' && in_array($name,['MOODLE','MOODLE_PREVIOUS'],true)) {
            $campus=$name==='MOODLE'?'CURRENT':'OLD';
            if ($expected==='' || $expected!==getenv('INTRA_MOODLE_'.$campus.'_PRE_DATABASE'))
                throw new RuntimeException('Cal verificar la base Moodle de PRE.',503);
        }
        if (!str_starts_with($dsn, 'mysql:') || $user === '' || $expected === '') { throw new RuntimeException('Connexió acadèmica UC006 no configurada', 503); }
        foreach (explode(';', substr($dsn, 6)) as $part) {
            if (!str_contains($part, '=')) { throw new RuntimeException('DSN acadèmic no vàlid', 503); }
            [$key, $value] = array_map('trim', explode('=', $part, 2));
            if (!in_array($key, ['host', 'port', 'dbname', 'charset'], true) || isset($options[$key]) || $value === '') { throw new RuntimeException('Opció DSN no vàlida', 503); }
            $options[$key] = $value;
        }
        if (($options['dbname'] ?? '') !== $expected || ($options['charset'] ?? '') !== 'utf8mb4' || empty($options['host'])
            || (isset($options['port']) && (!ctype_digit($options['port']) || (int) $options['port'] < 1 || (int) $options['port'] > 65535))) { throw new RuntimeException('La connexió no coincideix amb la base acadèmica fixada', 503); }
        if ($environment === 'test' && ($expected !== 'sif_test_uc006_' . strtolower($name)
            || !in_array($options['host'], ['127.0.0.1', 'localhost'], true))) { throw new RuntimeException('Cal una base acadèmica local de proves', 503); }
        if (in_array($environment, ['development', 'preproduction'], true) && (($name === 'WEB' && $expected !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) || (string) getenv($prefix . '_PASSWORD') === '')) { throw new RuntimeException('Compte acadèmic no configurat', 503); }
        if ($name === 'WEB') {
            foreach (['SIF_DB_USER', 'SIF_LEGACY_DB_USER', 'SIF_LEGACY_INTRANET_DB_USER'] as $other) {
                if (in_array($environment, ['development', 'preproduction'], true) && strcasecmp($user, (string) getenv($other)) === 0) { throw new RuntimeException('El writer acadèmic requereix compte independent', 503); }
            }
        }
        try {
            $db = new PDO($dsn, $user, (string) getenv($prefix . '_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
            if ($db->query('SELECT DATABASE()')->fetchColumn() !== $expected) { throw new RuntimeException('Identitat de base acadèmica incorrecta', 503); }
            $db->exec("SET time_zone='+00:00'");
            if ($name==='WEB') {
                require_once __DIR__.'/TransitionalDedicatedWebWriter.php';
                TransitionalDedicatedWebWriter::assertIndependent($user,(string)getenv($prefix.'_PASSWORD'),'CANCELLATION');
                TransitionalDedicatedWebWriter::assertPdo($db,'CANCELLATION',$environment==='preproduction' && self::transitionalEnabled());
            }
            return $db;
        } catch (PDOException $error) { throw new RuntimeException('No es pot connectar a la base acadèmica', 503, $error); }
    }
}


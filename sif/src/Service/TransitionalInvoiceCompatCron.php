<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Existing payment and document cron owners call this bounded side lane.
 * Failure is reported independently, never replays a payment or PDF job. */
final class TransitionalInvoiceCompatCron
{
    public static function enabled(): bool
    {
        return getenv('SIF_LEGACY_INVOICE_COMPAT_ENABLED') === '1'
            && TransitionalCronEnvironment::runtimeTransitional();
    }

    private const ELIGIBLE = "f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED')
         AND f.SOURCE_CHANNEL <> 'MIGRACIO' AND f.ESTAT_AEAT <> 'NO_VERIFACTU'";

    /** Read-only census, including invoices emitted before the new lane existed.
     * No queue claims, inserts, or GESTIO/WEB connection. */
    public static function preview(PDO $sif): array
    {
        $eligible = (int) $sif->query('SELECT COUNT(*) FROM factura f WHERE '.self::ELIGIBLE)->fetchColumn();
        $q = $sif->query("SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='legacy_invoice_compat_outbox'");
        if ((int) $q->fetchColumn() !== 1) {
            return ['status'=>'SCHEMA_PENDING','native_eligible'=>$eligible,'not_enqueued'=>$eligible,'states'=>[]];
        }
        $missing = (int) $sif->query('SELECT COUNT(*) FROM factura f LEFT JOIN legacy_invoice_compat_outbox q
             ON q.UUID_FACTURA=f.UUID_FACTURA WHERE q.UUID_FACTURA IS NULL AND '.self::ELIGIBLE)->fetchColumn();
        $states = $sif->query('SELECT STATUS,COUNT(*) AS n FROM legacy_invoice_compat_outbox GROUP BY STATUS')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $settlement = (int) $sif->query("SELECT COUNT(*) FROM legacy_invoice_compat_outbox q JOIN factura f
            ON f.UUID_FACTURA=q.UUID_FACTURA WHERE q.STATUS='DONE' AND q.PROJECTED_PAYMENT_DATE IS NULL
            AND f.DATA_PAGAMENT IS NOT NULL AND ".self::ELIGIBLE)->fetchColumn();
        return ['status'=>'PREVIEW_ONLY','native_eligible'=>$eligible,'not_enqueued'=>$missing,'settlements_pending'=>$settlement,
            'states'=>array_map('intval', $states)];
    }

    /** Bounded keyset by existing PK/ID; anti-join automatically resumes absent
     * invoices and ignores historical migrations, terminal review and DONE. */
    public static function seed(PDO $sif, WebInvoiceRelationOutbox $outbox, int $max = 50): int
    {
        $max = max(1, min(100, $max));
        if ($sif->inTransaction()) throw new \RuntimeException('COMPAT_SEED_ACTIVE_TRANSACTION');
        $rows = $sif->query('SELECT f.UUID_FACTURA FROM factura f
            LEFT JOIN legacy_invoice_compat_outbox q ON q.UUID_FACTURA=f.UUID_FACTURA
            WHERE q.UUID_FACTURA IS NULL AND '.self::ELIGIBLE.' ORDER BY f.ID LIMIT '.$max)->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $uuid) $outbox->enqueue($sif, (string) $uuid);
        return count($rows);
    }

    /** Called only by CLI after the original worker has a verified SIF session. */
    public static function runSafely(array $config, PDO $sif, int $max = 10): array
    {
        if (getenv('SIF_LEGACY_INVOICE_COMPAT_ENABLED') !== '1') return ['status'=>'DISABLED'];
        $stage = 'COMPAT_ENVIRONMENT';
        try {
            if (PHP_SAPI !== 'cli' || $sif->inTransaction()) throw new \RuntimeException('COMPAT_CLI_REQUIRED');
            $env = TransitionalCronEnvironment::environment($config);
            TransitionalCronEnvironment::assertTransitional($config);
            TransitionalCronEnvironment::assertConnectedSif($sif);
            $stage = 'COMPAT_DRAIN_REQUIRED';
            // Original legacy allocator uses MAX(factura_relacionada)+1
            // without this lock. Do not interleave with it, even in DEV.
            if (getenv('SIF_LEGACY_INVOICE_COMPAT_LEGACY_DRAIN_CONFIRMED') !== '1') {
                return ['status'=>'BLOCKED','reason'=>$stage];
            }
            $stage = 'COMPAT_DESTINATION';
            $webName = match ($env) {'development'=>'web_dev','preproduction'=>'web_pre','production'=>'web'};
            if (TransitionalBusinessRuntime::schema('web') !== $webName) {
                return ['status'=>'BLOCKED','reason'=>'COMPAT_WEB_CUTOVER_NOT_CONFIRMED'];
            }
            $gestioName = match ($env) {
                'development'=>'gestio_dev', 'production'=>'gestio',
                'preproduction'=>(string) getenv('SIF_LEGACY_INVOICE_COMPAT_PRE_GESTIO_DATABASE')
            };
            if ($env === 'preproduction' && !preg_match('/^gestio_(?:[a-z0-9]+_)*pre(?:_[a-z0-9]+)*$/D', $gestioName)) {
                return ['status'=>'BLOCKED','reason'=>'COMPAT_PRE_GESTIO_NOT_CONFIRMED'];
            }
            if ($env === 'preproduction' && preg_match('/(?:^|_)(?:dev|test|prod)(?:_|$)/', $gestioName)) {
                return ['status'=>'BLOCKED','reason'=>'COMPAT_PRE_GESTIO_NOT_CONFIRMED'];
            }
            $webSettings = self::settings('WEB_BRIDGE_WRITE', $webName);
            $gestioSettings = self::settings('SIF_LEGACY_INVOICE_COMPAT_GESTIO', $gestioName);
            foreach ([$config['db'] ?? [], $config['legacy_db'] ?? [], [
                'user'=>getenv('SIF_LEGACY_HISTORY_DB_USER'), 'password'=>getenv('SIF_LEGACY_HISTORY_DB_PASSWORD')
            ]] as $reader) {
                foreach ([$webSettings,$gestioSettings] as $writer) {
                    if (($reader['user'] ?? null) === $writer['user']
                        && ($reader['password'] ?? null) === $writer['password']) {
                        throw new \RuntimeException('COMPAT_DEDICATED_WRITER_REQUIRED');
                    }
                }
            }
            if ($webSettings['password'] === $gestioSettings['password']) {
                throw new \RuntimeException('COMPAT_SEPARATE_WRITERS_REQUIRED');
            }
            $web = self::connect($webSettings, $webName);
            $gestio = self::connect($gestioSettings, $gestioName);
            $web->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $gestio->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $stage = 'COMPAT_MAPPING';
            $methods = ['REDSYS'=>'TPV']; // original legacy TPV literal
            $raw = getenv('SIF_LEGACY_INVOICE_COMPAT_METHOD_MAP');
            if (is_string($raw) && $raw !== '') {
                $configured = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
                if (!is_array($configured)) throw new \RuntimeException('COMPAT_METHOD_MAP_REQUIRED');
                $methods = $configured + $methods;
            }
            $projection = new TransitionalInvoiceCompat(
                (string) getenv('SIF_LEGACY_INVOICE_COMPAT_ISSUER_NIF'),
                (string) getenv('SIF_LEGACY_INVOICE_COMPAT_ISSUER_ENTITY'), $methods);
            $stage = 'COMPAT_QUEUE';
            $outbox = new WebInvoiceRelationOutbox(true);
            $seeded = self::seed($sif, $outbox);
            // Existing before-payment invoices can later settle. Do not reopen
            // terminal REVIEW, only the previously DONE projection with a new
            // canonical first full-cash timestamp.
            $refresh = $sif->query("SELECT q.UUID_FACTURA FROM legacy_invoice_compat_outbox q JOIN factura f
                ON f.UUID_FACTURA=q.UUID_FACTURA WHERE q.STATUS='DONE' AND q.PROJECTED_PAYMENT_DATE IS NULL
                AND f.DATA_PAGAMENT IS NOT NULL AND ".self::ELIGIBLE." ORDER BY f.ID LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
            $reopen = $sif->prepare("UPDATE legacy_invoice_compat_outbox SET STATUS='PENDING',NEXT_ATTEMPT_AT=NOW(6)
                WHERE UUID_FACTURA=? AND STATUS='DONE' AND PROJECTED_PAYMENT_DATE IS NULL");
            foreach ($refresh as $uuid) $reopen->execute([$uuid]);
            $counts = ['DONE'=>0,'REVIEW_REQUIRED'=>0,'RETRY'=>0];
            $leaseLost = 0;
            $started = microtime(true);
            for ($i=0; $i<max(1,min(20,$max)) && ($i === 0 || microtime(true)-$started < 15.0); ++$i) {
                $claim = $outbox->claim($sif);
                if ($claim === null) break;
                $paymentDate = null;
                try {
                    $result = $projection->sync($sif, $web, $gestio, $claim['uuid']);
                    $code = $result['code'];
                    $paymentDate = $result['payment_date'];
                    $state = 'DONE';
                } catch (\DomainException $error) {
                    $state = 'REVIEW_REQUIRED';
                    $code = preg_match('/^[A-Z0-9_]{2,80}$/D', $error->getMessage())
                        ? $error->getMessage() : 'COMPAT_BUSINESS_CONFLICT';
                } catch (\Throwable $error) {
                    $state = 'RETRY';
                    $code = $error->getMessage() === 'ORIGINAL_COMPAT_GROUP_PENDING'
                        ? 'ORIGINAL_COMPAT_GROUP_PENDING' : 'COMPAT_PROJECTION_RETRY';
                    if ($code === 'ORIGINAL_COMPAT_GROUP_PENDING' && $claim['attempt'] >= 10) $state = 'REVIEW_REQUIRED';
                }
                if (!$outbox->finish($sif, $claim, $state, $code, $paymentDate)) {
                    ++$leaseLost;
                    continue;
                }
                ++$counts[$state];
            }
            return ['status'=>'PROCESSED','seeded'=>$seeded,'settlement_candidates'=>count($refresh),'states'=>$counts,'lease_lost'=>$leaseLost];
        } catch (\Throwable) {
            // Fixed stage only; never output SQL, private connections or billing.
            return ['status'=>'BLOCKED_OR_FAILED','reason'=>$stage];
        }
    }

    private static function settings(string $prefix, string $database): array
    {
        $dsn = (string) getenv($prefix.'_DSN');
        $user = (string) getenv($prefix.'_USER');
        $password = (string) getenv($prefix.'_PASSWORD');
        if (!str_starts_with($dsn, 'mysql:') || $user === '' || $password === '') {
            throw new \RuntimeException('COMPAT_WRITER_CONFIGURATION_REQUIRED');
        }
        $parts = [];
        foreach (explode(';', substr($dsn,6)) as $part) {
            if ($part === '') continue;
            $kv = explode('=', $part, 2);
            if (count($kv)!==2 || !in_array($kv[0], ['host','port','dbname','charset'], true)
                || isset($parts[$kv[0]]) || $kv[1]==='') throw new \RuntimeException('COMPAT_DSN_INVALID');
            $parts[$kv[0]]=$kv[1];
        }
        $port = $parts['port'] ?? '3306';
        if (($parts['dbname'] ?? null)!==$database || empty($parts['host']) || ($parts['charset'] ?? '')!=='utf8mb4'
            || !ctype_digit($port) || (int)$port<1 || (int)$port>65535) throw new \RuntimeException('COMPAT_DSN_INVALID');
        return ['dsn'=>$dsn,'user'=>$user,'password'=>$password];
    }

    private static function connect(array $settings, string $database): PDO
    {
        $db = new PDO($settings['dsn'], $settings['user'], $settings['password'], [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_PERSISTENT=>false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,
        ]);
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== $database) {
            throw new \RuntimeException('COMPAT_PHYSICAL_DB_MISMATCH');
        }
        return $db;
    }
}

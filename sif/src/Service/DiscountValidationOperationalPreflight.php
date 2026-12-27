<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use PDOStatement;
use Prisma\Sif\Database\ConnectionFactory;

/** PAY-DEV metadata/transport prerequisites only. Never claims work or sends mail. */
final class DiscountValidationOperationalPreflight
{
    private const TABLES = [
        'SIF' => [
            'discount_validation' => ['UUID_VALIDATION','UUID_OPERATION','STATUS'],
            'discount_evidence' => ['UUID_EVIDENCE','UUID_VALIDATION','CONTENT_HASH','STORAGE_REF','DELETE_AFTER'],
            'discount_evidence_access_grant' => ['UUID_VALIDATION','ACTOR_ID','ACTION_CODE','REVOKED_AT','EXPIRES_AT'],
            'discount_evidence_work' => ['UUID_VALIDATION','UUID_EVIDENCE','WORK_KIND','CASE_REVIEW_KEY'],
            'novice_secretary_decision_journal' => ['REQUEST_ID','ID_INSC'],
            'notification_outbox' => ['UUID_NOTIFICATION','RECIPIENT_TYPE','STATUS','PAYLOAD_JSON'],
            'notification_delivery_attempt' => ['UUID_DELIVERY_ATTEMPT','UUID_NOTIFICATION','STATUS'],
        ],
        'WEB' => [
            'inscripcions' => ['ID','IDPAG','VALID_DESC','TIPUS_DESC','USOC_PAYMENT_MODEL'],
            'recent_titulat' => ['ID_INSC','VALIDAT'],
            'usoc_affiliate_enrollment_price_snapshot' => ['ID_INSC'],
            'usoc_enrollment_contract_quote' => ['ID_INSC'],
            'usoc_secretary_denial_offer' => ['ID_INSC'],
            'params' => ['TIPUS','DATAI','DATAF','VALOR'],
        ],
        'INTRA' => [
            'apartats' => ['URL','ROLS_VISUALITZAR','ROLS_EDITAR'],
            'usuaris' => ['USUARI','ROLS','PASSWORD'],
        ],
    ];

    public static function inspect(array $config, string $root, ?callable $connect = null,
        ?callable $environment = null): array
    {
        $env = $environment ?? static fn(string $name): string|false => getenv($name);
        $report = [
            'diagnostic_version' => 'DISCOUNT_VALIDATION_PREFLIGHT_V1',
            'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'mode' => 'READ_ONLY', 'status' => 'REVIEW_REQUIRED',
            'checks_passed' => false, 'checks' => [], 'databases' => [],
            'smtp_profile' => ['source' => DiscountSecretaryLegacySmtpProfile::SOURCE,
                'ready' => false, 'transport_verified' => false, 'status_code' => 'NOT_INSPECTED'],
            // These require separate observation; a green metadata report is not a GO.
            'smtp_verified' => false, 'intra_runtime_verified' => false,
            'writer_privileges_verified' => false, 'case_grants_verified' => false,
            'http_roundtrip_verified' => false, 'validation_performed' => false,
        ];
        if (!in_array(($config['env'] ?? null), ['development', 'preproduction'], true)
            || ($config['env'] ?? null) !== $env('SIF_ENV')) {
            $report['status'] = 'DEV_ONLY';
            return $report;
        }
        $checks = [];
        foreach (['SIF_UC019_SECRETARIA_DEV_ENABLED','SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED',
            'SIF_UC116_SMTP_DEV_ENABLED','SIF_UC020B_INTAKE_DEV_ENABLED',
            'SIF_UC020B_PROJECTION_DEV_ENABLED','SIF_NOVICE_SECRETARY_DECISION_ENABLED',
            'SIF_UC111_SECRETARY_SMTP_ENABLED','SIF_NOTIFICATION_SMTP_ENABLED'] as $flag) {
            $checks[$flag] = $env($flag) === '1';
        }
        $qa = trim((string)$env('SIF_DEV_SMTP_TEST_RECIPIENT'));
        $checks['qa_recipient_valid'] = filter_var($qa, FILTER_VALIDATE_EMAIL) !== false
            && strpbrk($qa,"\r\n\0") === false;
        $checks['web_qa_compatible'] = CourseLegacyNoticePolicy::webRuntimeQaCompatible(
            $env('WEB_DEV_SMTP_MODE'), $env('WEB_DEV_SMTP_TEST_RECIPIENT'), $qa);
        $checks['hmac_configured'] = is_string($config['internal_api']['key_id'] ?? null)
            && trim($config['internal_api']['key_id']) !== ''
            && is_string($config['internal_api']['secret'] ?? null)
            && strlen($config['internal_api']['secret']) >= 32;
        foreach (['SIF_UC019_WEB_WRITE','SIF_UC020B_PROJECTION_WEB_WRITE'] as $prefix) {
            $dsn = $env($prefix.'_DSN');
            $checks[$prefix.'_configured'] = is_string($dsn) && str_starts_with($dsn,'mysql:')
                && preg_match('/(?:^|;)dbname=web_dev(?:;|$)/D',substr($dsn,6)) === 1
                && is_string($env($prefix.'_USER')) && trim($env($prefix.'_USER')) !== ''
                && is_string($env($prefix.'_PASSWORD'));
        }
        foreach (['SIF_UC116_PRIVATE_ROOT','SIF_NOVICE_EVIDENCE_PRIVATE_ROOT'] as $key) {
            $checks[$key.'_private_readable'] = self::privateDirectory((string)$env($key),$root.'/public');
        }
        $checks['novice_retention_configured'] = trim((string)$env('SIF_NOVICE_EVIDENCE_RETENTION_POLICY_CODE')) !== '';
        $checks['projection_hooks_present'] = self::regularFile($root.'/config/private/uc020b-projection-hooks.php');
        foreach (['Exception.php','PHPMailer.php','SMTP.php'] as $name) {
            $checks['phpmailer_'.strtolower(basename($name,'.php'))] = self::regularFile($root.'/vendor/phpmailer/src/'.$name);
        }
        foreach (['comvive-usoc-secretary-notifications.php','comvive-discount-evidence-notices.php',
            'comvive-novice-secretary-notifications.php'] as $worker) {
            $checks[$worker] = self::regularFile($root.'/scripts/'.$worker);
        }
        foreach (['enrollment.php','payment-instructions.php'] as $template) {
            $checks[$template] = self::regularFile($root.'/templates/mail/discount-validation/'.$template);
        }
        $connect ??= static fn(string $source): PDO => match ($source) {
            'SIF' => ConnectionFactory::make($config),
            'WEB' => ConnectionFactory::makeLegacy($config),
            'INTRA' => ConnectionFactory::makeLegacyIntranet($config),
        };
        foreach (['SIF'=>(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev'),'WEB'=>(getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev'),'INTRA'=>(getenv('SIF_ENV') === 'preproduction' ? 'intra_pre' : 'intra_dev')] as $source=>$expected) {
            try {
                $db = $connect($source);
                if (!$db instanceof PDO || $db->inTransaction()
                    || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
                    throw new \RuntimeException('READ_CONTEXT_REQUIRED');
                }
                $identity = self::rows($db,'SELECT DATABASE() AS schema_name');
                if (count($identity) !== 1 || ($identity[0]['schema_name'] ?? null) !== $expected) {
                    throw new \RuntimeException('DATABASE_TARGET_MISMATCH');
                }
                $schema = self::schema($db,$source);
                $report['databases'][$source] = ['status'=>'TARGET_VERIFIED','tables'=>$schema];
                $checks[$source.'_schema'] = !in_array(false,array_column($schema,'ready'),true);
                if ($source === 'WEB') {
                    $report['smtp_profile'] = (new DiscountSecretaryLegacySmtpProfile())->inspect($db,(string)getenv('SIF_ENV'));
                    $checks['smtp_profile'] = $report['smtp_profile']['ready'];
                }
                if ($source === 'SIF') {
                    $checks['migration_117_structure'] = ($schema['discount_evidence_work']['ready'] ?? false)
                        && self::migration117($db);
                }
                if ($source === 'INTRA') {
                    // Count only: no actor, role list or credential is written to the report.
                    $q = $db->prepare('SELECT COUNT(*) AS total FROM apartats WHERE BINARY URL = BINARY ?');
                    if (!$q instanceof PDOStatement || !$q->execute([DiscountSectionIntranetAcl::ROUTE])) {
                        throw new \RuntimeException('APARTAT_UNAVAILABLE');
                    }
                    $checks['canonical_apartat_unique'] = (string)$q->fetchColumn() === '1';
                }
            } catch (\Throwable) {
                $report['databases'][$source] = ['status'=>'CONNECTION_TARGET_OR_METADATA_UNAVAILABLE'];
                $checks[$source.'_schema'] = false;
            }
        }
        $report['checks'] = $checks;
        $report['checks_passed'] = !in_array(false,$checks,true)
            && ($checks['smtp_profile'] ?? false) && ($checks['migration_117_structure'] ?? false)
            && ($checks['canonical_apartat_unique'] ?? false);
        $report['status'] = $report['checks_passed'] ? 'PREREQUISITES_READY_NO_SEND' : 'REVIEW_REQUIRED';
        return $report;
    }

    private static function schema(PDO $db,string $source): array
    {
        $required = self::TABLES[$source];
        $names = "'".implode("','",array_keys($required))."'";
        // SHOW avoids installations that deny direct information_schema reads.
        $found = self::rows($db,'SHOW TABLE STATUS WHERE Name IN ('.$names.')');
        $engines = [];
        foreach ($found as $row) $engines[(string)($row['Name'] ?? '')] = strtoupper((string)($row['Engine'] ?? ''));
        $out = [];
        foreach ($required as $table=>$columns) {
            $entry = ['ready'=>false,'status'=>'MISSING','missing_columns'=>$columns];
            if (isset($engines[$table])) {
                $actual = self::rows($db,'SHOW COLUMNS FROM `'.$table.'`');
                $entry['missing_columns'] = array_values(array_diff($columns,array_column($actual,'Field')));
                // The two legacy INTRA ACL tables and params are read, never mutated here.
                $transactional = $source !== 'INTRA' && $table !== 'params';
                $entry['ready'] = $entry['missing_columns'] === [] && (!$transactional || $engines[$table] === 'INNODB');
                $entry['status'] = $entry['missing_columns'] !== [] ? 'MISSING_COLUMNS'
                    : ($transactional && $engines[$table] !== 'INNODB' ? 'INNODB_REQUIRED' : 'METADATA_READY');
            }
            $out[$table] = $entry;
        }
        return $out;
    }

    private static function migration117(PDO $db): bool
    {
        $columns = self::rows($db,'SHOW COLUMNS FROM `discount_evidence_work`');
        $byName = array_column($columns,null,'Field');
        if (($byName['UUID_EVIDENCE']['Null'] ?? null) !== 'YES'
            || !str_contains(strtoupper((string)($byName['CASE_REVIEW_KEY']['Extra'] ?? '')),'STORED GENERATED')) return false;
        $indexes = self::rows($db,'SHOW INDEX FROM `discount_evidence_work`');
        $unique = array_values(array_filter($indexes,static fn(array $r): bool => ($r['Key_name'] ?? null) === 'uq_uc116_case_review'));
        if (count($unique) !== 1 || (string)($unique[0]['Non_unique'] ?? '') !== '0'
            || ($unique[0]['Column_name'] ?? null) !== 'CASE_REVIEW_KEY') return false;
        $create = self::rows($db,'SHOW CREATE TABLE `discount_evidence_work`');
        $sql = (string)($create[0]['Create Table'] ?? '');
        if (preg_match('/`CASE_REVIEW_KEY`[^\n]*GENERATED ALWAYS AS\s*\((.*?)\)\s*STORED/is',$sql,$match) !== 1) return false;
        $normalize = static fn(string $s): string => (string)preg_replace('/[\s`()]+/','',strtolower((string)preg_replace('/_utf8mb4|_utf8|_ascii/i','',$s)));
        if ($normalize($match[1]) !== $normalize("CASE WHEN WORK_KIND IN ('REVIEW','PRICE_PROJECTION') THEN CONCAT(WORK_KIND,':',UUID_VALIDATION) ELSE NULL END")) return false;
        // Previously applied schemas keep the original FK name; fresh MySQL 8
        // migrations use the equivalent non-colliding name. Both must still
        // declare the exact evidence FK on the same column and target.
        $normalizedSql = $normalize($sql);
        $original = $normalize('CONSTRAINT fk_uc116_work_evidence FOREIGN KEY (UUID_EVIDENCE) REFERENCES discount_evidence (UUID_EVIDENCE)');
        $compatible = $normalize('CONSTRAINT fk_uc116_work_evidence_nullable FOREIGN KEY (UUID_EVIDENCE) REFERENCES discount_evidence (UUID_EVIDENCE)');
        if (!str_contains($normalizedSql, $original) && !str_contains($normalizedSql, $compatible)) return false;
        // Return a boolean only, never enrollment UUIDs or existing work contents.
        return self::rows($db,"SELECT 1 AS duplicate_found FROM discount_evidence_work
            WHERE WORK_KIND IN ('REVIEW','PRICE_PROJECTION')
            GROUP BY UUID_VALIDATION, WORK_KIND HAVING COUNT(*) > 1 LIMIT 1") === [];
    }

    private static function rows(PDO $db,string $sql): array
    {
        $q = $db->query($sql);
        if (!$q instanceof PDOStatement) throw new \RuntimeException('METADATA_READ_UNAVAILABLE');
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (!in_array($q->errorCode(),['00000','02000'],true)) throw new \RuntimeException('METADATA_READ_INCOMPLETE');
        return $rows;
    }

    private static function regularFile(string $path): bool
    { return is_file($path) && !is_link($path) && is_readable($path) && filesize($path) > 0; }

    private static function privateDirectory(string $path,string $public): bool
    {
        if ($path === '' || is_link($path)) return false;
        $dir = realpath($path);$doc = realpath($public);
        return $dir !== false && $doc !== false && is_dir($dir) && is_readable($dir)
            && $dir !== $doc && !str_starts_with($dir,$doc.DIRECTORY_SEPARATOR);
    }

    /** Writes only the diagnostic produced above; no exception text or runtime values. */
    public static function save(string $root,array $report): bool
    {
        $private = $root.'/private';$dir = $private.'/logs';
        if (!is_dir($private) || is_link($private) || realpath($private) !== $private
            || (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir))
            || is_link($dir) || realpath($dir) !== $dir) return false;
        $target = $dir.'/discount-validation-preflight-last.json';
        if (is_link($target)) return false;
        $temp = $dir.'/.discount-validation-preflight-'.bin2hex(random_bytes(8));
        try {
            $data = json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
            $file = @fopen($temp,'x');
            if ($file === false) return false;
            try {
                if (!@chmod($temp,0600)) return false;
                $written = 0;
                while ($written < strlen($data)) {
                    $n = @fwrite($file,substr($data,$written));
                    if (!is_int($n) || $n < 1) return false;
                    $written += $n;
                }
                if (!@fflush($file)) return false;
            } finally { fclose($file); }
            return @rename($temp,$target);
        } finally { if (is_file($temp)) @unlink($temp); }
    }
}

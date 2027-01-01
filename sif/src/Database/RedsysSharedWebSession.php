<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

use PDO;
use PDOStatement;

/** Application restriction for the two private Redsys sessions only.
 * Shared MySQL privileges remain unchanged. No general-purpose writer factory.
 */
final class RedsysSharedWebSession extends PDO
{
    private const PAYMENT = [
        "UPDATE inscripcions SET PAGAMENT = ?, `DATA PAG` = CASE WHEN CAST(? AS DECIMAL(12,2)) >= CAST(A_PAGAR AS DECIMAL(12,2)) AND `DATA PAG` IS NULL THEN ? ELSE `DATA PAG` END WHERE ID = ? AND TIPUS_INSC = 'G'",
        "UPDATE inscripcions SET `INSC CURS` = '1' WHERE IDPAG = ? AND TIPUS_INSC = 'G' AND `INSC CURS` = 'M'",
        "UPDATE inscripcions SET PAGAMENT = ?, `DATA PAG` = CASE WHEN `DATA PAG` IS NULL THEN ? ELSE `DATA PAG` END, `INSC CURS` = CASE WHEN `INSC CURS` = 'M' THEN '1' ELSE `INSC CURS` END WHERE ID = ? AND TIPUS_INSC = 'P' AND CAST(A_PAGAR AS DECIMAL(12,2)) = CAST(? AS DECIMAL(12,2)) AND CAST(PAGAMENT AS DECIMAL(12,2)) <= CAST(? AS DECIMAL(12,2))",
        "UPDATE inscripcions SET PAGAMENT = ?, `DATA PAG` = CASE WHEN ? = 1 THEN COALESCE(`DATA PAG`, ?) ELSE `DATA PAG` END, `INSC CURS` = CASE WHEN ? = 1 AND `INSC CURS` = 'M' THEN '1' ELSE `INSC CURS` END, OBSERVACIONS = CASE WHEN LOCATE(?, COALESCE(OBSERVACIONS, '')) > 0 THEN OBSERVACIONS ELSE CONCAT(COALESCE(OBSERVACIONS, ''), ' ', ?, ' ', ?, ' ', ?) END WHERE ID = ? AND IDPAG = ?",
        "UPDATE inscripcions SET PAGAMENT = ?, `DATA PAG` = CASE WHEN ? >= A_PAGAR THEN COALESCE(`DATA PAG`, ?) ELSE `DATA PAG` END, `INSC CURS` = CASE WHEN ? >= A_PAGAR AND `INSC CURS` = 'M' THEN '1' ELSE `INSC CURS` END WHERE ID = ?",
        "UPDATE inscripcions SET PAGAMENT=?,`DATA PAG`=? WHERE ID=? AND IDPAG=?",
        "UPDATE inscripcions SET PAGAMENT = ? WHERE ID = ? AND IDPAG = ?",
    ];
    private const SUMMARY = [
        "UPDATE inscripcions SET FACTURA_RELACIONADA = CASE WHEN FACTURA_RELACIONADA IS NULL OR FACTURA_RELACIONADA = 0 THEN COALESCE(?, FACTURA_RELACIONADA) ELSE FACTURA_RELACIONADA END, OBSERVACIONS = CASE WHEN LOCATE(?, COALESCE(OBSERVACIONS, '')) > 0 THEN OBSERVACIONS ELSE CONCAT(COALESCE(OBSERVACIONS, ''), ?) END WHERE ID = ?",
        "UPDATE regal SET OBSERVACIONS = CASE WHEN LOCATE(?, COALESCE(OBSERVACIONS, '')) > 0 THEN OBSERVACIONS ELSE CONCAT(COALESCE(OBSERVACIONS, ''), ?) END WHERE ID = ?",
        "INSERT INTO sif_legacy_summary_history (UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        "INSERT INTO sif_legacy_summary_state (UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        "UPDATE sif_legacy_summary_state SET VERSION_NO = ?, NUM_VISIBLE = ?, ESTAT_COBRAMENT = ?, SNAPSHOT_HASH = ?, PROJECTION_KEY = ?, UPDATED_AT = CURRENT_TIMESTAMP(6) WHERE UUID_FACTURA = ? AND SOURCE_TYPE = ? AND SOURCE_ID = ? AND VERSION_NO < ?",
    ];

    private function __construct(array $web, private readonly string $role)
    {
        parent::__construct($web['dsn'], $web['user'], $web['password'], [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_PERSISTENT=>false,
            PDO::ATTR_EMULATE_PREPARES=>false, (defined('Pdo\\Mysql::ATTR_MULTI_STATEMENTS')
                ? \Pdo\Mysql::ATTR_MULTI_STATEMENTS : PDO::MYSQL_ATTR_MULTI_STATEMENTS)=>false,
        ]);
        parent::exec('SET NAMES utf8mb4');
    }

    public static function openProjection(array $config, string $role): self
    {
        if (!self::roleRequested($role)
            || getenv('SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED') !== '1'
            || in_array(false, RedsysProductionWriters::checks($config), true)) {
            throw new \RuntimeException('REDSYS_SHARED_ACCOUNT_DISABLED');
        }
        try {
            $db = new self($config['legacy_db'], $role);
            if ($db->query('SELECT DATABASE()')->fetchColumn() !== \SifDatabaseCredentialBoundary::runtimeDatabase('legacy_db')) {
                throw new \RuntimeException('Unexpected WEB schema');
            }
            // Native PREPARE only. No DML is executed during admission.
            foreach (self::templates($role) as $sql) {
                if (!$db->prepare($sql)) throw new \RuntimeException('Invalid projection schema');
            }
            return $db;
        } catch (\Throwable) {
            throw new \RuntimeException('REDSYS_SHARED_SESSION_UNAVAILABLE');
        }
    }

    /** Separate lanes: never prepare versioned journal SQL when UC047 is OFF. */
    public static function roleRequested(string $role): bool
    {
        return match ($role) {
            'payment' => true,
            'summary' => getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1',
            'legacy_summary' => RedsysProductionWriters::legacySummaryRequested(),
            default => false,
        };
    }

    public function isLegacySummarySession(): bool
    {
        return $this->role === 'legacy_summary' && self::roleRequested($this->role);
    }

    private static function templates(string $role): array
    {
        return match ($role) {'payment'=>self::PAYMENT, 'summary'=>self::SUMMARY, 'legacy_summary'=>array_slice(self::SUMMARY,0,2), default=>[]};
    }

    public static function allows(string $role, string $sql): bool
    {
        if (!in_array($role,['payment','summary','legacy_summary'],true)) return false;
        $sql = trim((string)preg_replace('/\s+/', ' ', $sql));
        if (preg_match('/^SELECT /i', $sql)) {
            return !preg_match('~;|/\*|--|#|\bINTO\b~i', $sql);
        }
        if ($role === 'payment' && str_starts_with($sql, self::PAYMENT[1].' AND ID IN (')) {
            return preg_match('/^ AND ID IN \(\?(?:,\?)*\)$/D', substr($sql,strlen(self::PAYMENT[1]))) === 1;
        }
        return in_array($sql, self::templates($role), true);
    }

    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        if (!self::allows($this->role,$query)) throw new \LogicException('Unapproved WEB projection');
        return parent::prepare($query,$options);
    }

    public function query(string $query, ?int $fetchMode=null, mixed ...$args): PDOStatement|false
    {
        if (!preg_match('/^\s*SELECT\s/i',$query) || !self::allows($this->role,$query)) {
            throw new \LogicException('WEB query must be read only');
        }
        return parent::query($query,$fetchMode,...$args);
    }

    public function exec(string $statement): int|false
    {
        throw new \LogicException('Direct WEB statements are disabled');
    }
}

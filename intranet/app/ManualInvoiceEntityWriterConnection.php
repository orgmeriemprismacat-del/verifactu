<?php
declare(strict_types=1);

/** Restricted, private, DEV-only writer. Never use ConnexioIntranet SELECT credentials. */
final class ManualInvoiceEntityWriterConnection
{
    public static function open(bool $additional=false): PDO
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED') !== '1') {
            throw new RuntimeException('Manteniment d’entitats no habilitat',503);
        }
        $dsn = getenv('INTRA_MANUAL_ENTITY_WRITE_DSN');
        $user = getenv('INTRA_MANUAL_ENTITY_WRITE_USER');
        $password = getenv('INTRA_MANUAL_ENTITY_WRITE_PASSWORD');
        if (!is_string($dsn) || !is_string($user) || $user === ''
            || !is_string($password) || !str_starts_with($dsn, 'mysql:')) {
            throw new RuntimeException('Credencials d’escriptura d’entitats no disponibles',503);
        }
        $pairs=[];
        foreach (explode(';',substr($dsn,6)) as $chunk) {
            if ($chunk==='' || !str_contains($chunk,'=')) {
                throw new RuntimeException('DSN d’entitats no vàlid',503);
            }
            [$k,$v] = array_map('trim', explode('=',$chunk,2));
            if (isset($pairs[$k]) || !in_array($k,['host','port','dbname','charset'],true)) {
                throw new RuntimeException('DSN d’entitats no admès',503);
            }
            $pairs[$k]=$v;
        }
        $host=$pairs['host']??'';
        $port=$pairs['port']??'3306';
        if (($pairs['dbname']??null)!=='intra_dev' || $host===''
            || ($pairs['charset']??null)!=='utf8mb4'
            || !ctype_digit($port) || (int)$port<1 || (int)$port>65535) {
            throw new RuntimeException('BD d’entitats fora de frontera DEV',503);
        }
        $db = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES=>false,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        ]);
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'intra_dev') {
            throw new RuntimeException('La base de dades no és intra_dev',503);
        }
        $stmt=$db->query(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES "
            . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN "
            . "('entitats','entitats_resp','intra_manual_invoice_entity_fiscal',"
            . "'intra_manual_invoice_entity_audit')"
        );
        $rows=$stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($rows)!==4 || count(array_filter($rows,static fn($engine):bool =>
            strtoupper((string)$engine)!=='INNODB'))!==0) {
            throw new RuntimeException('Taules d’entitats/auditoria sense transaccions',503);
        }
        if($additional) {
            $check=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
                ."AND TABLE_NAME='intra_manual_invoice_entity_contact'")->fetchColumn();
            if(strtoupper((string)$check)!=='INNODB')
                throw new RuntimeException('Migració de responsables complementaris no aplicada',503);
            $db->query('SELECT ID_ENTITAT FROM intra_manual_invoice_entity_contact LIMIT 0');
        }
        return $db;
    }
}

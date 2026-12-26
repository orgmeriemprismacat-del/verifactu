<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetStudentNotesReader.php';
require_once __DIR__.'/IntranetRuntimeEnvironment.php';

/** DEV only, dedicated GESTIO account. Caller must already enforce WRITE + CSRF. */
final class IntranetStudentNotesWriter
{
    private static function connection(): PDO
    {
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('Observacions no disponibles',503);
        $dsn=getenv('INTRA_STUDENT_NOTES_WRITE_DSN');
        $user=getenv('INTRA_STUDENT_NOTES_WRITE_USER');
        $password=getenv('INTRA_STUDENT_NOTES_WRITE_PASSWORD');
        if (!is_string($dsn)||!str_starts_with($dsn,'mysql:')||!is_string($user)||trim($user)===''
            ||!is_string($password)||$password==='') throw new RuntimeException('Escriptor d’observacions no configurat',503);
        foreach (['GESTIO_ADMIN_DB_USER','SIF_LEGACY_HISTORY_DB_USER','SIF_LEGACY_DB_USER','INTRA_LEGACY_WEB_DB_USER','SIF_LEGACY_INTRANET_DB_USER','SIF_DB_USER','WEB_DB_USER'] as $name) {
            if ($user===getenv($name)) throw new RuntimeException('Cal un compte dedicat d’observacions',503);
        }
        $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::ATTR_TIMEOUT=>3]);
        $actual=$db->query('SELECT DATABASE() AS db,@@server_uuid AS server_uuid,@@GLOBAL.read_only AS ro,@@GLOBAL.super_read_only AS sro')->fetch(PDO::FETCH_ASSOC);
        if (($actual['db']??null)!=='gestio_dev' || (int)($actual['ro']??1)!==0 || (int)($actual['sro']??1)!==0)
            throw new RuntimeException('Escriptor GESTIÓ fora de l’autoritat DEV',503);
        $gestio=new ConnexioGestio();
        try {
            $gestio->connectarBD();
            $read=$gestio->connexio->query('SELECT DATABASE() AS db,@@server_uuid AS server_uuid')->fetch_assoc();
            if (($read['db']??null)!=='gestio_dev' || !is_string($actual['server_uuid']??null) || $actual['server_uuid']===''
                || ($read['server_uuid']??null)!==$actual['server_uuid'])
                throw new RuntimeException('Les connexions GESTIÓ no comparteixen autoritat',503);
        } finally { $gestio->desconectarBD(); }
        $db->exec("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')");
        return $db;
    }

    public static function add(string $dni,string $note,string $actor): void
    {
        IntranetStudentNotesReader::withStudent($dni,static function() use($dni,$note,$actor):void {
            $db=self::connection();
            $stmt=$db->prepare('INSERT INTO aobservacions (dni, observacio, data, qui, VISIBLE) VALUES (?, ?, CURRENT_DATE, ?, 1)');
            $stmt->execute([$dni,$note,$actor]);
            if ($stmt->rowCount()!==1) throw new RuntimeException('No es pot confirmar l’observació',503);
        },true);
    }

    public static function hide(int $id,string $dni): void
    {
        IntranetStudentNotesReader::withStudent($dni,static function() use($id,$dni):void {
            $db=self::connection();
            $stmt=$db->prepare('UPDATE aobservacions SET VISIBLE = 0 WHERE ID = ? AND BINARY DNI = BINARY ? AND VISIBLE = 1');
            $stmt->execute([$id,$dni]);
            if ($stmt->rowCount()!==1) throw new RuntimeException('Observació no trobada',404);
        },true);
    }
}

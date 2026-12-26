<?php
declare(strict_types=1);

/** UC071-owned independent autocommit session on the same legacy WEB DEV
 * server as the original command. Never use a cancellation/fiscal writer
 * or a caller-provided database. The live all-channel fence is still required. */
final class IntranetCourseChangeUnpaidNoticeRuntime
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new DomainException('REVIEW: unpaid course change notice connection unavailable');
    }

    /** The original legacy host can be a plain hostname or hostname:port.
     * Reject persistent/socket/DSN-like values rather than guessing a server. */
    public static function dsn(string $host,?int $configuredPort=null):string
    {
        self::check(preg_match('/^([a-zA-Z0-9][a-zA-Z0-9.-]{0,252})(?::([0-9]{1,5}))?$/D',$host,$m)===1);
        $embedded=isset($m[2])?(int)$m[2]:null;
        self::check($configuredPort===null||($configuredPort>0&&$configuredPort<=65535));
        self::check($embedded===null||$configuredPort===null||$embedded===$configuredPort);
        $port=$embedded??$configuredPort;
        self::check($port===null||($port>0&&$port<=65535));
        return 'mysql:host='.$m[1].($port===null?'':';port='.$port).';dbname=web_dev;charset=utf8mb4';
    }

    public static function assertLock(PDO $db,int $origin,string $server,string $connection):void
    {
        self::check(getenv('SIF_ENV')==='development'&&$origin>0&&!$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            &&$db->query("SELECT DATABASE()='web_dev' AND @@autocommit=1
                AND (FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)
                OR FIND_IN_SET('STRICT_TRANS_TABLES',@@SESSION.sql_mode))")->fetchColumn()==1
            &&$db->query('SELECT @@server_uuid')->fetchColumn()===$server
            &&(string)$db->query('SELECT CONNECTION_ID()')->fetchColumn()!==$connection);
        self::assertOwner($db,$origin,$server,$connection);
    }

    /** Can also be checked inside the terminal's short WEB transaction. */
    public static function assertOwner(PDO $db,int $origin,string $server,string $connection):void
    {
        self::check(getenv('SIF_ENV')==='development'&&$origin>0
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='web_dev'
            &&$db->query('SELECT @@server_uuid')->fetchColumn()===$server
            &&(string)$db->query('SELECT CONNECTION_ID()')->fetchColumn()!==$connection);
        $q=$db->prepare('SELECT IS_USED_LOCK(?)');
        self::check($q->execute(['intra-cc-command-2007:'.$origin])&&(string)$q->fetchColumn()===$connection);
    }

    public static function open(LegacyConnexioWeb $legacy,int $origin,string $server,string $connection):PDO
    {
        self::check(getenv('SIF_ENV')==='development'&&$legacy->nomBD==='web_dev'
            &&is_string($legacy->servidor)&&is_string($legacy->nomUsuari)&&$legacy->nomUsuari!==''
            &&is_string($legacy->password)
            &&preg_match('/^[a-f0-9-]{36}$/Di',$server)===1
            &&preg_match('/^[1-9][0-9]{0,19}$/D',$connection)===1);
        $db=new PDO(self::dsn($legacy->servidor,$legacy->port===null?null:(int)$legacy->port),$legacy->nomUsuari,$legacy->password,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        TransitionalDedicatedWebWriter::assertIndependent($legacy->nomUsuari,$legacy->password,'COURSE_CHANGE_INTRA');
        TransitionalDedicatedWebWriter::assertPdo($db,'COURSE_CHANGE_INTRA');
        self::assertLock($db,$origin,$server,$connection);
        return $db;
    }
}

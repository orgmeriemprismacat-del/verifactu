<?php
declare(strict_types=1);

/**
 * Owner-only template, NOT a runtime file. Copy only on the qualified
 * co-located host to intranet/private/config/course-status-runtime.php.
 * Fill the dedicated owner credentials and approved absolute SIF autoload
 * path directly in that private file, then review and pin its SHA-256.
 * Never install this example in DocumentRoot or copy SIF-wide credentials.
 */
return static function(Usuari $operator):CourseStatusRuntime {
    $autoload=''; // absolute path to the deployed canonical sif/src/autoload.php
    $sif=['dsn'=>'','user'=>'','password'=>'']; // dedicated SIF owner, sif_dev
    $web=['dsn'=>'','user'=>'','password'=>'']; // dedicated CUR010 owner, web_dev
    if ($autoload==='' || !is_readable($autoload) || realpath($autoload)!==$autoload)
        throw new RuntimeException('CUR010 private owner bootstrap unavailable',503);
    require_once $autoload;
    require_once dirname(__DIR__,2).'/app/CourseStatusPrivateFactory.php';
    $open=static function(array $c,string $schema):PDO {
        if (!str_starts_with($c['dsn'],'mysql:') || $c['user']==='' || $c['password']==='')
            throw new RuntimeException('CUR010 private owner account unavailable',503);
        $db=new PDO($c['dsn'],$c['user'],$c['password'],[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        if ($db->query('SELECT DATABASE()')->fetchColumn()!==$schema)
            throw new RuntimeException('CUR010 wrong private owner database',503);
        $db->exec("SET time_zone='+00:00'");
        return $db;
    };
    return CourseStatusPrivateFactory::build($operator,$open($sif,'sif_dev'),$open($web,'web_dev'));
};

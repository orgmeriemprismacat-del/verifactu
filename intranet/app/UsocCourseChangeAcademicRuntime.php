<?php
declare(strict_types=1);
require_once __DIR__ . '/UsocCourseChangeAcademicService.php';
require_once __DIR__ . '/UsocMoodleCourseWithdrawal.php';

final class UsocCourseChangeAcademicRuntime
{
    public static function assertAllowed(array $roles): void
    {
        if (getenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED') !== '1') throw new RuntimeException('USOC academic course change is disabled',503);
        $allowed=array_filter(array_map('strtoupper',array_map('trim',explode(',',(string)getenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES')))));
        $roles=array_map('strtoupper',array_map('trim',$roles));
        if ($allowed === [] || array_intersect($roles,$allowed) === []) throw new RuntimeException('USOC academic role is not authorized',403);
    }

    public static function create(SifInternalUsocClient $client): UsocCourseChangeAcademicService
    {
        $web=self::connection('WEB_WRITER','USOC_CHANGE');
        $allocator=self::connection('WEB_WRITER','INTRA_ALLOCATOR'); // Autocommit sequence reservation, as in the original.
        return new UsocCourseChangeAcademicService($web,$allocator,self::withdrawal($web),$client);
    }

    private static function withdrawal(PDO $web): UsocMoodleCourseWithdrawal
    {
        return new UsocMoodleCourseWithdrawal(static function () use ($web): array {
            $current=self::connection('MOODLE'); $previous=self::connection('MOODLE_PREVIOUS');
            $identities=[];
            foreach ([$web,$current,$previous] as $db) {
                $key=json_encode($db->query('SELECT @@server_uuid, DATABASE()')->fetch(PDO::FETCH_NUM),JSON_THROW_ON_ERROR);
                if (isset($identities[$key])) throw new RuntimeException('Academic databases must be distinct',503);
                $identities[$key]=true;
            }
            return [$current,$previous];
        });
    }

    public static function preflightCancellation(SifInternalUsocClient $client,array $roles,string $actor,int $id,int $pay,string $request):void
    {
        $service=self::createCancellation($client,$roles);
        $service->preflight($id,$pay);
        require_once __DIR__.'/UsocCancellationNotices.php';
        UsocCancellationNotices::remember($actor,$id,$pay,$request);
    }

    public static function createCancellation(SifInternalUsocClient $client,array $roles): UsocCancellationAcademicService
    {
        if (getenv('SIF_USOC_CANCELLATION_ACADEMIC_ENABLED')!=='1') throw new RuntimeException('USOC academic cancellation is disabled',503);
        $allowed=array_filter(array_map('strtoupper',array_map('trim',explode(',',(string)getenv('SIF_USOC_CANCELLATION_ACADEMIC_ROLES')))));
        if ($allowed===[] || array_intersect($allowed,array_map('strtoupper',$roles))===[]) throw new RuntimeException('Academic cancellation role unavailable',403);
        require_once __DIR__ . '/UsocCancellationAcademicService.php';
        $web=self::connection('WEB_WRITER','CANCELLATION');
        return new UsocCancellationAcademicService($web,self::withdrawal($web),$client);
    }

    private static function connection(string $name,?string $profile=null): PDO
    {
        $environment=(string)getenv('SIF_ENV');
        if (!in_array($environment,['development','test', 'preproduction'],true)) throw new RuntimeException('USOC academic adapter is restricted to DEV/TEST',503);
        $prefix='SIF_USOC_ACADEMIC_'.$name;
        $dsn=(string)getenv($prefix.'_DSN'); $user=(string)getenv($prefix.'_USER');
        $expected=(string)getenv($prefix.'_DATABASE');
        if (!str_starts_with($dsn,'mysql:') || $user === '' || $expected === '') throw new RuntimeException('Academic database account is not configured',503);
        if ($environment==='preproduction' && in_array($name,['MOODLE','MOODLE_PREVIOUS'],true)) {
            $campus=$name==='MOODLE'?'CURRENT':'OLD';
            if ($expected==='' || $expected!==getenv('INTRA_MOODLE_'.$campus.'_PRE_DATABASE'))
                throw new RuntimeException('Cal verificar la base Moodle de PRE.',503);
        }
        $options=[];
        foreach (explode(';',substr($dsn,6)) as $part) {
            if (!str_contains($part,'=')) throw new RuntimeException('Invalid academic DSN',503);
            [$key,$value]=array_map('trim',explode('=',$part,2));
            if (!in_array($key,['host','port','dbname','charset'],true) || isset($options[$key]) || $value==='') throw new RuntimeException('Invalid academic DSN option',503);
            $options[$key]=$value;
        }
        if (($options['dbname'] ?? '') !== $expected || ($options['charset'] ?? '') !== 'utf8mb4' || !isset($options['host'])) throw new RuntimeException('Academic database pin mismatch',503);
        if ($name === 'WEB_WRITER' && in_array($environment, ['development', 'preproduction'], true) && $expected !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) throw new RuntimeException('Academic writer must target WEB-DEV',503);
        $suffix=match ($name) { 'WEB_WRITER'=>'web', 'MOODLE'=>'moodle', 'MOODLE_PREVIOUS'=>'previous' };
        if ($environment === 'test' && ($expected !== 'sif_test_uc013_academic_'.$suffix
            || !in_array($options['host'],['127.0.0.1','localhost'],true))) throw new RuntimeException('Dedicated localhost academic fixture required',503);
        if (in_array($environment, ['development', 'preproduction'], true)) {
            if ((string)getenv($prefix.'_PASSWORD')==='') throw new RuntimeException('Academic writer password is not configured',503);
            if ($name === 'WEB_WRITER') foreach (['SIF_DB_USER','SIF_LEGACY_DB_USER'] as $other) {
                if ((string)getenv($other) !== '' && strcasecmp($user,(string)getenv($other))===0) throw new RuntimeException('Academic writer must use an independent account',503);
            }
        }
        $password=(string)getenv($prefix.'_PASSWORD');
        if ($profile!==null) {
            require_once __DIR__.'/TransitionalDedicatedWebWriter.php';
            $settings=TransitionalDedicatedWebWriter::settings($profile,['host'=>$options['host'],'name'=>$expected,'user'=>$user,'password'=>$password]);
            $user=$settings['user'];$password=$settings['password'];
        }
        try {
            $db=new PDO($dsn,$user,$password,[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
            $db->exec("SET time_zone = '+00:00'");
            if ($db->query('SELECT DATABASE()')->fetchColumn() !== $expected) throw new RuntimeException('Academic database differs from pin',503);
            if ($profile!==null) TransitionalDedicatedWebWriter::assertPdo($db,$profile);
            return $db;
        } catch (PDOException $error) { throw new RuntimeException('Academic database connection unavailable',503,$error); }
    }
}

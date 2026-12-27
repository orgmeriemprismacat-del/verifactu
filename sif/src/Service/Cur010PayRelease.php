<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Selectively generated private release of the original CUR010 business
 * classes. No INTRA path, credentials or runtime file is ever loaded. */
final class Cur010PayRelease
{
    public static function load():void
    {
        $root=dirname(__DIR__,2).'/src/cur010-release';
        $real=realpath($root);$public=realpath(dirname(__DIR__,2).'/public');
        if ($real===false||$public===false||$real===$public||str_starts_with($real,$public.'/')||is_link($root))
            throw new \RuntimeException('CUR010_PAY_RELEASE',503);
        $raw=@file_get_contents($real.'/release-manifest.json');
        $manifest=is_string($raw)?json_decode($raw,true):null;
        if (!is_array($manifest)||($manifest['version']??null)!==1||!is_array($manifest['files']??null)
            || count($manifest['files'])<20) throw new \RuntimeException('CUR010_PAY_RELEASE',503);
        foreach ($manifest['files'] as $name=>$digest) {
            if (!is_string($name)||!preg_match('~^(app|templates)/[A-Za-z0-9_/-]+\.php$~D',$name)
                ||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new \RuntimeException('CUR010_PAY_RELEASE',503);
            $path=$real.'/'.$name;
            if (realpath($path)!==$path||!is_file($path)||is_link($path)||hash_file('sha256',$path)!==$digest)
                throw new \RuntimeException('CUR010_PAY_RELEASE',503);
        }
        foreach (['Cur010RemoteProtocol','Text','Usuari','SifAuthenticatedActor','IntranetCourseStateCommand','CourseStatusEditionLease',
            'CourseCancellationDurableOwner','CourseCancellationPayFacts','CourseCancellationQaDelivery',
            'CourseCancellationWebAdmissionFence','CourseCancellationNativeProducer'] as $name) {
            $file='app/'.$name.'.php';
            if (!isset($manifest['files'][$file])) throw new \RuntimeException('CUR010_PAY_RELEASE',503);
            require_once $real.'/'.$file;
        }
    }
}

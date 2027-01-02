<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Locate the deployed native INTRA adapters from the private PAY CLI.
 * A private operator may point to the existing INTRA app on a shared
 * filesystem. No user/packet path, copied secrets, HTTP route or new gate.
 */
final class TransitionalCourseChangeNativeAdapters
{
    private const MODES=[
        'PREPARATION'=>'IntranetPaidCourseChangePreparation',
        'UNPAID'=>'IntranetEqualPriceCourseChange',
        'PREPARATION_PUBLISHER'=>'IntranetCourseChangePreparationEvidence',
        'ACADEMIC'=>'IntranetCourseChangeMoodle',
    ];

    /** Resolve code only. The existing INTRA runtime/legacy connector loads
     * its original private configuration; PAY never mirrors credentials. */
    public static function path(string $mode):string
    {
        if(PHP_SAPI!=='cli') throw new \RuntimeException('Native INTRA adapter unavailable');
        return self::resolve($mode);
    }

    private static function resolve(string $mode):string
    {
        if(getenv('SIF_ENV')!=='development'||!isset(self::MODES[$mode]))
            throw new \RuntimeException('Native INTRA adapter unavailable');
        $configured=getenv('SIF_DEV_UC071_INTRA_APP_ROOT');
        $root=$configured===false?dirname(__DIR__,3).'/intranet/app':$configured;
        $root=rtrim($root,'/');
        clearstatcache(true);
        if($root===''||$root[0]!=='/'||str_contains($root,"\0")||basename($root)!=='app'
            ||preg_match('~/(?:public|public_html|wwwroot)(?:/|$)~i',$root)
            ||realpath($root)!==$root||!is_dir($root)||(fileperms($root)&0022)!==0)
            throw new \RuntimeException('Native INTRA code root unavailable or unsafe');
        // Explicitly refuse aliased paths and links, including parent links.
        for($dir=$root;$dir!=='/';$dir=dirname($dir)){
            if(is_link($dir))throw new \RuntimeException('Native INTRA code root is aliased');
        }
        foreach([dirname(__DIR__,2).'/public',$_SERVER['DOCUMENT_ROOT']??''] as $candidate){
            if($candidate===''||!is_string($candidate))continue;
            $public=realpath($candidate);
            if($public!==false&&($root===$public||str_starts_with($root,rtrim($public,'/').'/')))
                throw new \RuntimeException('Native INTRA code root is public');
        }
        $file=$root.'/'.self::MODES[$mode].'.php';
        if(!is_file($file)||!is_readable($file)||is_link($file)||realpath($file)!==$file
            ||(fileperms($file)&0022)!==0)
            throw new \RuntimeException('Native INTRA adapter unavailable');
        return $file;
    }

    /** Called only inside the existing authenticated private worker. */
    public static function load(string $mode):void
    {
        $path=self::path($mode);
        require_once $path;
        if(!class_exists(self::MODES[$mode],false))
            throw new \RuntimeException('Native INTRA adapter class unavailable');
    }
    public static function unpaidRoot(TransitionalCourseChangeApprovedRuntime $runtime):string
    {
        $runtime->preparationObligation();
        if(!TransitionalCourseChangeNativeUnpaid::noDocumentApproval($runtime->approval()))
            throw new \DomainException('Native unpaid preparation unavailable');
        return dirname(self::resolve('UNPAID'));
    }

    public static function loadUnpaid(TransitionalCourseChangeApprovedRuntime $runtime):void
    {
        self::unpaidRoot($runtime);
        require_once self::resolve('UNPAID');
        if(!class_exists(self::MODES['UNPAID'],false))
            throw new \RuntimeException('Native INTRA unpaid adapter unavailable');
    }

    /** The only HTTP composition is inside a verified, leased PREPARE packet. */
    public static function loadPreparation(TransitionalCourseChangeApprovedRuntime $runtime):void
    {
        $runtime->preparationObligation();
        require_once self::resolve('PREPARATION');
        if(!class_exists(self::MODES['PREPARATION'],false))
            throw new \RuntimeException('Native INTRA preparation adapter unavailable');
    }
}


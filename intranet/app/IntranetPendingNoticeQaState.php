<?php
declare(strict_types=1);

/** Read-only projection of the two existing CUR012 SMTP claims.
 * Never writes a claim or changes correu_pendent_inici in WEB. */
final class IntranetPendingNoticeQaState
{
    /** Preserve the exact historical key written by PendingNoticeQa. */
    public static function key(array $draft): string
    {
        return hash('sha256',serialize(['development',$draft['course'],$draft['edition_year'],
            $draft['edition_month'],$draft['id_insc']]));
    }

    /** The caller supplies the same canonical edition data as the draft reader. */
    public static function read(array $draft, ?string $private = null): string
    {
        $private ??= rtrim(dirname(__DIR__),'/').'/private';
        $dir = $private.'/cur012';
        if (realpath($private)!==$private || !is_readable($private) || is_link($dir)) return 'UNAVAILABLE';
        if (!file_exists($dir)) return 'NOT_SENT';
        if (realpath($dir)!==$dir || !is_dir($dir) || !is_readable($dir)) return 'UNAVAILABLE';
        $key = self::key($draft);
        $notice = self::claim($dir.'/'.$key.'.notice.state');
        $copy = self::claim($dir.'/'.$key.'.copy.state');
        $marker=$dir.'/'.$key.'.copy-first';
        clearstatcache(true,$marker);
        $ordered=is_file($marker) && !is_link($marker) && @filesize($marker)===0;
        if (is_link($marker) || (file_exists($marker) && !$ordered) || $notice==='review' || $copy==='review') return 'REVIEW';
        if ($copy==='sent' && $notice!=='sent') return $ordered ? 'NOTICE_PENDING' : 'REVIEW';
        if ($notice==='sent') return $copy==='sent' ? 'SENT' : 'COPY_PENDING';
        return 'NOT_SENT';
    }

    /** Record the new order before any SMTP, without reinterpreting legacy claims. */
    public static function beginCopyFirst(string $dir,string $key): bool
    {
        $path=$dir.'/'.$key.'.copy-first';
        $handle=@fopen($path,'xb');
        if ($handle!==false) fclose($handle);
        clearstatcache(true,$path);
        return is_file($path) && !is_link($path) && @filesize($path)===0;
    }

    private static function claim(string $path): string
    {
        clearstatcache(true,$path);
        if (is_link($path)) return 'review';
        if (!file_exists($path)) return '';
        return is_file($path) && @file_get_contents($path,false,null,0,5)==='sent' ? 'sent' : 'review';
    }
}

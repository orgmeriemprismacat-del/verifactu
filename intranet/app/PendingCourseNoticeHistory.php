<?php
declare(strict_types=1);

/** Original CUR013 observation file format; strictly private, read-only.
 * Null means the historical source is ambiguous/unavailable, not "no reply".
 * No actual observation text leaves this reader. */
final class PendingCourseNoticeHistory
{
    public static function responses(array $course, ?string $private = null): ?array
    {
        return self::inspect($course,$private)['responses'];
    }

    /** Read the original archive once; distinguish absence from a valid empty file.
     * Only the presence of a reply per enrolment is retained, never its text. */
    public static function inspect(array $course, ?string $private = null): array
    {
        $private ??= rtrim(dirname(__DIR__),'/').'/private';
        $year = (string)($course['ANY']??'');
        $month = (string)($course['MES']??'');
        $code = (string)($course['CURS']??'');
        $result = static fn(string $status, ?array $responses = null): array => ['status'=>$status,'responses'=>$responses];
        if (!preg_match('/^20[0-9]{2}$/D',$year) || !preg_match('/^(0?[1-9]|1[0-2])$/D',$month)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D',$code)) return $result('invalid_edition');
        $dir = $private.'/fitxers';
        $path = $dir.'/observacions-cursos-pendents-'.$year.'-'.$month.'-'.$code.'.txt';
        if (realpath($private)!==$private || !is_dir($private) || !is_readable($private) || !is_executable($private) || is_link($dir)) return $result('unavailable');
        if (!file_exists($dir)) return $result('directory_missing',[]); // Original circuit treats absence as no reply.
        if (realpath($dir)!==$dir || !is_dir($dir) || !is_readable($dir) || !is_executable($dir)) return $result('unavailable');
        if (is_link($path)) return $result('unavailable');
        if (!file_exists($path)) return $result('file_missing',[]);
        if (realpath($path)!==$path || !is_file($path) || !is_readable($path)) return $result('unavailable');
        $content = @file_get_contents($path,false,null,0,1048577);
        if ($content===false) return $result('unavailable');
        if (strlen($content)>1048576) return $result('invalid');
        if ($content==='') return $result('valid',[]);
        $entries = explode('_||_',$content);
        if (array_pop($entries)!=='') return $result('invalid');
        $responses = [];
        foreach ($entries as $entry) {
            $parts = explode('_###_',$entry,2);
            if (count($parts)!==2 || !preg_match('/^[1-9][0-9]{0,9}$/D',$parts[0])) return $result('invalid');
            // Original lookup uses the first matching enrolment.
            $responses[(int)$parts[0]] ??= $parts[1]!=='';
        }
        return $result('valid',$responses);
    }
}

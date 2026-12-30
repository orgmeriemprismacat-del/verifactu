<?php
declare(strict_types=1);

/** Original CUR013 observation file format; strictly private, read-only.
 * Null means the historical source is ambiguous/unavailable, not "no reply".
 * No actual observation text leaves this reader. */
final class PendingCourseNoticeHistory
{
    public static function responses(array $course, ?string $private = null): ?array
    {
        $private ??= rtrim(dirname(__DIR__),'/').'/private';
        $year = (string)$course['ANY'];
        $month = (string)$course['MES'];
        $code = (string)$course['CURS'];
        if (!preg_match('/^20[0-9]{2}$/D',$year) || !preg_match('/^(0?[1-9]|1[0-2])$/D',$month)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D',$code)) return null;
        $dir = $private.'/fitxers';
        $path = $dir.'/observacions-cursos-pendents-'.$year.'-'.$month.'-'.$code.'.txt';
        if (realpath($private)!==$private || !is_readable($private) || is_link($dir)) return null;
        if (!file_exists($dir)) return []; // No historical file, as in the original circuit.
        if (realpath($dir)!==$dir || !is_dir($dir) || !is_readable($dir)) return null;
        if (is_link($path)) return null;
        if (!file_exists($path)) return [];
        if (realpath($path)!==$path || !is_file($path) || !is_readable($path)) return null;
        $content = @file_get_contents($path,false,null,0,1048577);
        if ($content===false || strlen($content)>1048576) return null;
        if ($content==='') return [];
        $entries = explode('_||_',$content);
        if (array_pop($entries)!=='') return null;
        $responses = [];
        foreach ($entries as $entry) {
            $parts = explode('_###_',$entry,2);
            if (count($parts)!==2 || !preg_match('/^[1-9][0-9]{0,9}$/D',$parts[0])) return null;
            // Original lookup uses the first matching enrolment.
            $responses[(int)$parts[0]] ??= $parts[1]!=='';
        }
        return $responses;
    }
}

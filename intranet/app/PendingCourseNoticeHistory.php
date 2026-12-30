<?php
declare(strict_types=1);

/** Original private response file plus the transitional append-only journal.
 * Historical bytes are never rewritten; CUR013 receives only a boolean. */
final class PendingCourseNoticeHistory
{
    private const LIMIT = 2097152;

    private static function edition(array $course): array
    {
        $year=(string)($course['ANY']??''); $month=(string)($course['MES']??''); $code=(string)($course['CURS']??'');
        if (!preg_match('/^20[0-9]{2}$/D',$year) || !preg_match('/^(0?[1-9]|1[0-2])$/D',$month)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D',$code) || str_contains($code,'0')) {
            throw new RuntimeException('RESPONSE_EDITION_INVALID',422);
        }
        return [$year,$month,$code];
    }

    private static function base(?string $private): string
    {
        $private ??= dirname(__DIR__).'/private';
        if (realpath($private)!==$private || !is_dir($private) || !is_readable($private) || !is_executable($private)) {
            throw new RuntimeException('RESPONSE_STORAGE',503);
        }
        return $private;
    }

    private static function directory(string $private,string $name,bool $create=false): string
    {
        $dir=$private.'/'.$name;
        clearstatcache(true,$dir);
        if (is_link($dir)) throw new RuntimeException('RESPONSE_STORAGE',503);
        if (!file_exists($dir) && $create && !@mkdir($dir,0700) && !is_dir($dir)) {
            throw new RuntimeException('RESPONSE_STORAGE',503);
        }
        if (file_exists($dir) && (realpath($dir)!==$dir || !is_dir($dir) || !is_readable($dir) || !is_executable($dir))) {
            throw new RuntimeException('RESPONSE_STORAGE',503);
        }
        if ($create && !is_writable($dir)) throw new RuntimeException('RESPONSE_STORAGE',503);
        return $dir;
    }

    /** null means absence, not an unreadable or damaged file. */
    private static function readFile(string $path,int $limit): ?string
    {
        clearstatcache(true,$path);
        if (is_link($path)) throw new RuntimeException('RESPONSE_STORAGE',503);
        if (!file_exists($path)) return null;
        if (realpath($path)!==$path || !is_file($path) || !is_readable($path)) throw new RuntimeException('RESPONSE_STORAGE',503);
        $raw=@file_get_contents($path,false,null,0,$limit+1);
        if (!is_string($raw)) throw new RuntimeException('RESPONSE_STORAGE',503);
        if (strlen($raw)>$limit) throw new RuntimeException('RESPONSE_FILE_LIMIT',503);
        return $raw;
    }

    private static function historical(array $edition,string $private,?string &$status=null,bool $latest=true): array
    {
        $dir=self::directory($private,'fitxers');
        // The archived files use two-digit months. Some database drivers
        // return MES as an unpadded integer. Read only the two spellings of
        // the same edition; do not change the existing journal identity.
        [$year,$month,$code]=$edition;
        $months=array_unique([str_pad($month,2,'0',STR_PAD_LEFT),(string)(int)$month]);
        $raw=null;
        foreach ($months as $spelling) {
            $candidate=self::readFile($dir.'/observacions-cursos-pendents-'.$year.'-'.$spelling.'-'.$code.'.txt',1048576);
            if ($candidate===null) continue;
            if ($raw!==null && $raw!==$candidate) throw new RuntimeException('RESPONSE_HISTORY_INVALID',503);
            $raw=$candidate;
        }
        $status=$raw!==null?'valid':(is_dir($dir)?'file_missing':'directory_missing');
        if ($raw===null || $raw==='') return [];
        $entries=explode('_||_',$raw);
        if (array_pop($entries)!=='') throw new RuntimeException('RESPONSE_HISTORY_INVALID',503);
        $result=[];
        foreach ($entries as $entry) {
            $parts=explode('_###_',$entry,2);
            if (count($parts)!==2 || !self::validId($parts[0])) {
                throw new RuntimeException('RESPONSE_HISTORY_INVALID',503);
            }
            // CUR012 displays the last matching note; CUR013 historically reads the first.
            $decoded=self::decodeHistoricalText($parts[1]);
            if ($latest) $result[(int)$parts[0]]=$decoded;
            else $result[(int)$parts[0]] ??= $decoded;
        }
        return $result;
    }

    /** Backups contain both UTF-8 and single-byte Latin/Windows-1252 notes,
     * even within the same file. Decode each record for display only. Do not
     * rewrite source bytes or substitute invalid/undefined control bytes. */
    private static function decodeHistoricalText(string $text): string
    {
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text)!==0) {
            throw new RuntimeException('RESPONSE_HISTORY_INVALID',503);
        }
        if (preg_match('//u',$text)===1) return $text;
        if (preg_match('/[\x81\x8D\x8F\x90\x9D]/',$text)!==0) {
            throw new RuntimeException('RESPONSE_HISTORY_INVALID',503);
        }
        // Map the defined Windows-1252 punctuation range explicitly. The
        // remainder of the high bytes matches ISO-8859-1. No optional PHP
        // extension or lossy replacement is required.
        $special=[0x80=>0x20AC,0x82=>0x201A,0x83=>0x0192,0x84=>0x201E,0x85=>0x2026,0x86=>0x2020,0x87=>0x2021,
            0x88=>0x02C6,0x89=>0x2030,0x8A=>0x0160,0x8B=>0x2039,0x8C=>0x0152,0x8E=>0x017D,
            0x91=>0x2018,0x92=>0x2019,0x93=>0x201C,0x94=>0x201D,0x95=>0x2022,0x96=>0x2013,0x97=>0x2014,
            0x98=>0x02DC,0x99=>0x2122,0x9A=>0x0161,0x9B=>0x203A,0x9C=>0x0153,0x9E=>0x017E,0x9F=>0x0178];
        $decoded=preg_replace_callback('/[\x80-\xFF]/',static function(array $match) use ($special): string {
            $byte=ord($match[0]); $cp=$special[$byte]??$byte;
            if ($cp<0x800) return chr(0xC0|($cp>>6)).chr(0x80|($cp&0x3F));
            return chr(0xE0|($cp>>12)).chr(0x80|(($cp>>6)&0x3F)).chr(0x80|($cp&0x3F));
        },$text);
        if (!is_string($decoded) || preg_match('//u',$decoded)!==1) throw new RuntimeException('RESPONSE_HISTORY_INVALID',503);
        return $decoded;
    }

    private static function validId(mixed $id): bool
    {
        return (is_string($id)||is_int($id)) && preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)===1 && (float)$id<=2147483647;
    }

    private static function hashValid(mixed $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/D',$hash)===1;
    }

    public static function validText(mixed $text): bool
    {
        return is_string($text) && trim($text)!=='' && strlen($text)<=16384
            && preg_match('//u',$text)===1 && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text)===0;
    }

    private static function journalPath(array $edition,string $private,bool $create=false): string
    {
        return self::directory($private,'cur012-responses',$create).'/'.hash('sha256',serialize($edition)).'.json';
    }

    private static function journal(string $path): array
    {
        $raw=self::readFile($path,self::LIMIT);
        if ($raw===null) return [];
        $data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($data) || !array_is_list($data)) throw new RuntimeException('RESPONSE_JOURNAL_INVALID',503);
        $seen=[]; $events=[];
        foreach ($data as $event) {
            if (!is_array($event) || !self::validId($event['id']??null) || !self::hashValid($event['version']??null)
                || !self::hashValid($event['previous']??null) || !self::hashValid($event['draft']??null)
                || !self::validText($event['text']??null) || !is_string($event['recorded_at']??null)
                || !is_string($event['actor']??null) || isset($seen[$event['version']])) {
                throw new RuntimeException('RESPONSE_JOURNAL_INVALID',503);
            }
            $id=(int)$event['id'];
            if (isset($events[$id]) && $event['previous']!==$events[$id]) throw new RuntimeException('RESPONSE_JOURNAL_CHAIN',503);
            $events[$id]=$event['version']; $seen[$event['version']]=true;
        }
        return $data;
    }

    private static function state(string $journal,array $event): string
    {
        // Once() only ever writes "sent" after confirmed acceptance. Empty
        // or irregular claims are never automatically removed or replayed.
        try {
            $copy=self::readFile(self::claim($journal,$event,'copy'),4);
            $notice=self::readFile(self::claim($journal,$event,'notice'),4);
        } catch (Throwable) { return 'REVIEW'; }
        if (($copy!==null && $copy!=='sent') || ($notice!==null && $notice!=='sent')
            || ($notice==='sent' && $copy!=='sent')) return 'REVIEW';
        if ($notice==='sent') return 'SENT';
        return $copy==='sent'?'NOTICE_PENDING':'PENDING';
    }

    public static function claim(string $journal,array $event,string $part): string
    {
        if (!self::hashValid($event['version']??null) || !in_array($part,['copy','notice'],true)) throw new RuntimeException('RESPONSE_CLAIM',503);
        return $journal.'.'.$event['version'].'.'.$part.'.state';
    }

    private static function view(string $journal,array $historical,array $events,int $id): array
    {
        $old=$historical[$id]??null;
        $version=hash('sha256',serialize(['legacy',$old]));
        $result=['text'=>$old??'','version'=>$version,'state'=>$old===null?'NONE':'LEGACY','history_count'=>$old===null?0:1];
        foreach ($events as $event) {
            if ((int)$event['id']!==$id) continue;
            $result=['text'=>$event['text'],'version'=>$event['version'],'state'=>self::state($journal,$event),
                'history_count'=>$result['history_count']+1];
        }
        return $result;
    }

    /** CUR012 staff READ only; never creates a directory/file. */
    public static function views(array $course,array $ids,?string $private=null): ?array
    {
        try {
            $edition=self::edition($course); $private=self::base($private);
            $historical=self::historical($edition,$private); $path=self::journalPath($edition,$private);
            $events=self::journal($path); $result=[];
            foreach ($ids as $id) $result[(int)$id]=self::view($path,$historical,$events,(int)$id);
            return $result;
        } catch (Throwable) { return null; }
    }

    /** CUR013 deliberately never exposes raw responses or actor information.
     * Preserve the existing diagnostic contract, including absence vs invalidity. */
    public static function responses(array $course,?string $private=null): ?array
    {
        return self::inspect($course,$private)['responses'];
    }

    public static function inspect(array $course,?string $private=null): array
    {
        $result=static fn(string $status,?array $responses=null):array=>['status'=>$status,'responses'=>$responses];
        try { $edition=self::edition($course); }
        catch (Throwable) { return $result('invalid_edition'); }
        try {
            $private=self::base($private); $status=null;
            $historical=self::historical($edition,$private,$status,false);
            $responses=array_map(static fn(string $text):bool=>$text!=='',$historical);
            $events=self::journal(self::journalPath($edition,$private));
            foreach ($events as $event) $responses[(int)$event['id']]=true;
            if ($events) $status='journal_'.$status;
            return $result($status,$responses);
        } catch (JsonException) { return $result('invalid'); }
        catch (Throwable $e) {
            return $result(in_array($e->getMessage(),['RESPONSE_HISTORY_INVALID','RESPONSE_JOURNAL_INVALID','RESPONSE_JOURNAL_CHAIN','RESPONSE_FILE_LIMIT'],true)?'invalid':'unavailable');
        }
    }

    /** Atomic append under a stable edition lock. The old note and prior
     * journal entries remain intact. No WEB mutation, no SMTP under lock. */
    public static function record(array $course,int $id,string $expected,string $text,string $draft,string $actor,
        ?string $private=null,?callable $stillCurrent=null): array
    {
        if (!self::validId($id) || !self::hashValid($expected) || !self::hashValid($draft) || !self::validText($text)
            || trim($actor)==='' || strlen($actor)>200 || preg_match('//u',$actor)!==1) throw new RuntimeException('RESPONSE_INPUT',422);
        $edition=self::edition($course); $private=self::base($private);
        $path=self::journalPath($edition,$private,true); $lock=$path.'.lock';
        if (is_link($lock) || (file_exists($lock) && !is_file($lock))) throw new RuntimeException('RESPONSE_STORAGE',503);
        $handle=@fopen($lock,'c');
        if (!$handle) throw new RuntimeException('RESPONSE_STORAGE',503);
        $tmp=null;
        try {
            if (!flock($handle,LOCK_EX)) throw new RuntimeException('RESPONSE_STORAGE',503);
            if ($stillCurrent!==null && !$stillCurrent()) throw new RuntimeException('RESPONSE_SCOPE_CHANGED',409);
            $history=self::historical($edition,$private); $events=self::journal($path);
            $current=self::view($path,$history,$events,$id);
            $last=null;
            foreach ($events as $event) if ((int)$event['id']===$id) $last=$event;
            if ($last && $last['text']===$text && ($expected===$current['version'] || $expected===$last['previous'])) {
                if ($last['draft']!==$draft || $current['state']==='REVIEW') throw new RuntimeException('RESPONSE_REVIEW',409);
                return ['event'=>$last,'journal'=>$path,'created'=>false];
            }
            if ($current['version']!==$expected) throw new RuntimeException('RESPONSE_CONFLICT',409);
            if (in_array($current['state'],['PENDING','NOTICE_PENDING','REVIEW'],true)
                || ($current['state']==='LEGACY' && $current['text']===$text)) throw new RuntimeException('RESPONSE_REVIEW',409);
            $event=['id'=>$id,'version'=>bin2hex(random_bytes(32)),'previous'=>$expected,'text'=>$text,
                'draft'=>$draft,'recorded_at'=>gmdate('c'),'actor'=>$actor];
            $events[]=$event;
            $raw=json_encode($events,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            if (strlen($raw)>self::LIMIT) throw new RuntimeException('RESPONSE_STORAGE_LIMIT',503);
            $tmp=$path.'.'.bin2hex(random_bytes(16)).'.tmp';
            $out=@fopen($tmp,'xb');
            if (!$out) throw new RuntimeException('RESPONSE_STORAGE',503);
            try {
                if (!chmod($tmp,0600) || fwrite($out,$raw)!==strlen($raw) || !fflush($out)
                    || (function_exists('fsync') && !fsync($out))) throw new RuntimeException('RESPONSE_STORAGE',503);
            } finally { fclose($out); }
            if (!@rename($tmp,$path)) throw new RuntimeException('RESPONSE_STORAGE',503);
            $tmp=null;
            return ['event'=>$event,'journal'=>$path,'created'=>true];
        } finally {
            if ($tmp!==null) @unlink($tmp);
            flock($handle,LOCK_UN);
            fclose($handle);
        }
    }

    public static function storageAvailable(?string $private=null): bool
    {
        try {
            $private=self::base($private); $dir=self::directory($private,'cur012-responses');
            return is_dir($dir)?is_writable($dir):is_writable($private);
        } catch (Throwable) { return false; }
    }
}

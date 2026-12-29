<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/**
 * Validates the custodian's actual deployed-writer test manifest, not just
 * its file hash. This is documentary verification; it never creates
 * operational evidence or claims that a synthetic lock probe tests a writer.
 */
final class Fac044WriterAccreditation
{
    private const GROUPS=[
        'ALUMNE'=>['ALUMNE'],'CRONS'=>['CRONS'],'CUR010'=>['INTRANET','PAY'],
        'EXTERNAL_SQL'=>['EXTERNAL_SQL'],'FAC044_REFUND'=>['INTRANET','PAY'],
        'FAC044_TRANSFER'=>['INTRANET','PAY'],'INTRANET_MONEY'=>['INTRANET'],
        'PAY_CALLBACKS'=>['PAY'],'TUTOR'=>['TUTOR'],'UC071'=>['INTRANET','PAY'],
        'WEB_PAYMENTS'=>['WEB','PAY'],
    ];
    private const REQUIRED_TESTED=['CUR010','FAC044_REFUND','FAC044_TRANSFER',
        'INTRANET_MONEY','PAY_CALLBACKS','UC071','WEB_PAYMENTS'];
    private static function sha(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private static function ref(mixed $v):bool
    {return is_string($v)&&preg_match('~^[A-Za-z0-9_.:/@#-]{3,240}$~D',$v)===1&&!str_contains($v,'..');}

    /** Each inventory declares the actual audited entry points, including
     * excluded paths. Every declared entry point needs one reviewed result.
     * The channel inventory is already hash-checked by Readiness. */
    public static function valid(array $proof,array $inventories,string $ndjson):bool
    {
        $expected=[];$seen=[];$coverage=[];$tested=[];
        foreach ($proof['channels']??[] as $channel=>$metadata) {
            $entries=$inventories[$channel]['fac044_writers']??null;
            if (!is_array($entries)||!array_is_list($entries)||$entries===[]||count($entries)>10000) return false;
            foreach ($entries as $entry) {
                if (!is_array($entry)||!is_string($entry['group']??null)||!self::ref($entry['entrypoint']??null)
                    ||!in_array($channel,self::GROUPS[$entry['group']]??[],true)) return false;
                $key=$channel.'|'.$entry['group'].'|'.$entry['entrypoint'];
                if (isset($expected[$key])) return false;
                $expected[$key]=[$channel,$entry['group'],$metadata['status']??null,$metadata['inventory_sha256']??null];
            }
        }
        foreach (explode("\n",trim($ndjson)) as $line) {
            if (trim($line)==='') continue;
            try {$case=json_decode($line,true,16,JSON_THROW_ON_ERROR);}
            catch (\JsonException) {return false;}
            if (!is_array($case)) return false;
            // Existing CUR010-only test records may share this file. They
            // neither qualify nor count towards FAC044.
            if (($case['scope']??null)!=='FAC044') continue;
            if (!is_string($case['channel']??null)||!is_string($case['group']??null)
                ||!self::ref($case['entrypoint']??null)) return false;
            $key=$case['channel'].'|'.$case['group'].'|'.$case['entrypoint'];
            if (isset($seen[$key])||!isset($expected[$key])) return false;
            [$channel,$group,$status,$inventory]=$expected[$key];
            if (!self::sha($inventory)||($case['inventory_sha256']??null)!==$inventory
                ||($case['server_uuid']??null)!==($proof['server_uuid']??null)
                ||($case['pay_release_sha256']??null)!==($proof['pay_release_sha256']??null)
                ||!self::sha($case['evidence_sha256']??null)||!self::ref($case['evidence_ref']??null)
                ||!is_int($case['observed_at']??null)||!is_int($proof['reviewed_at']??null)
                ||$case['observed_at']>$proof['reviewed_at']||$case['observed_at']<$proof['reviewed_at']-7*86400) return false;
            $result=$case['result']??null;
            if ($result==='CONTENTION_VERIFIED') {
                if ($status!=='CENTRALIZED'||!is_int($case['first_session']??null)||$case['first_session']<=0
                    ||!is_int($case['second_session']??null)||$case['second_session']<=0
                    ||$case['first_session']===$case['second_session']
                    ||($case['contender_blocked']??null)!==true||($case['contender_after_release']??null)!==true
                    ||($case['business_effects']??null)!==false
                    ||!in_array($case['lock_family']??null,['CURS','UC014','WEB_CANCEL'],true)
                    ||!self::ref($case['contender_request_ref']??null)) return false;
                $tested[$group]=true;
            } elseif ($result==='EXCLUDED') {
                // Evidence must document the actual exclusion, including
                // independently deployed or direct SQL paths, not a feature flag.
                if (!in_array($case['exclusion']??null,['READ_ONLY','DISABLED','REMOVED','ACCESS_REVOKED'],true)
                    ||($channel==='EXTERNAL_SQL'&&!in_array($case['exclusion'],['DISABLED','ACCESS_REVOKED'],true))) return false;
            } else return false;
            $coverage[$group][$channel]=true;$seen[$key]=true;
        }
        // Every relevant channel in each group must be explicitly tested
        // or excluded. A PAY-only observation cannot certify the separately
        // deployed WEB/INTRANET entry points just by covering the group name.
        foreach (self::GROUPS as $group=>$channels) {
            foreach ($channels as $channel) if (!isset($coverage[$group][$channel])) return false;
        }
        return $expected!==[]&&count($expected)===count($seen)
            &&array_diff(self::REQUIRED_TESTED,array_keys($tested))===[];
    }
}

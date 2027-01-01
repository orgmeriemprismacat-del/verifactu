<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Exact ID/number fingerprints from the approved D17 dossier. No PII,
 * invoice payloads, UUIDs or mutable fiscal sequence in the catalogue. */
final class HistoricalLegacyAliasPolicy
{
    const POLICY='DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01';
    const PENDING_KEY='179c14550591b199d8491140655f9b3edcd61d78e9eb46a1663992ae38efc2d2';
    const CASES=[
        '55b5e0832b93f465a7eff0aa3006f747cefc270c1e1d3a36af7a707ab6aa8526'=>['0195f528690e1c8c5c5565a611ba09d05d5026d5e8119460ce43ebbeded093ab','401dd066e19871c57447338a6405debf1655d349a932f9d4b5a1b7abb200ba15'],
        '10745331a91851d12df52e15dd67d039d4956e7fae532b3da31480a42d5cbf65'=>['83a4759ed375bc32bb0297dc7549e404c7d7d146eb8e7536885a39625d6aeb50','7e14d24778a584fdc89414df6ea003fabff33fc013ce5b388a3842967e874051'],
        'eb75121b1ec9c168451be0f69b445acb192a5a341b2b8bcbe9929ea05b7ab6ba'=>['7f2ca2b6b6e2916b55704a84a7905eaf5806b15871ae88d04b142994cb5ad0b8','6a3d69c84e46319d4cf75349749c5c77ef5e4d49212f38bb2325001671888eaf'],
        'df052d4074cd3412f1aea114dd8ba1a61fd5c5da8a6c2564793c5b14938d9b95'=>['ab236c11fe1065c1e70e26a4b9c6eb9a94b84f1b04c141090abf49e62e6175d3','ac0543d502f831e9aae038bd1593656b1efba199510560ceb776f1b14f7abbd6'],
        'ce1a3db5d6abcfbf22e98fe13aa511e94f6cda4a0252b42e7901dd96acb831df'=>['305721f58e9d980e7f26825bc2948ab72f54e63ceeb25ab3f8f3ac02edbd8e66','e5c3624d3fe986f2cb691991e7a174537c5fe7851d89d815ffeb7b00b40c5644'],
        '7cffd084a5513935a535bb46d8c1c9d7e9446b42f3cada033fb7265bf4a169b5'=>['891e169f8591d759b7bc6cc89cb4e044455a47903d8617848e9e88a34700842e','620f013c14eb926dc867f69b5eebf6440e8837eb915ad3bc52eb62079ed877bd'],
        'c27e4c89684abdac850de20476d37d211a085d478c474a6201c4f84ce8f02162'=>['2e73021e646d5b0d6280bea8f6d50d810ac0527fdde7368d34e52a79be4049f8','e810666a1cd9b39f9f5814d880cfbd39b44ae5403e2c568dd5b82b41eb61cfb2'],
        'adab98040bd9ec00c82921349a012e63d37132fdc17bf3ea0a14db30ceb6c9eb'=>['7731a39f01bfe6d7de7c903f970f10319c52b02d7595d0e0ea52ad34a778e3a9','252b249a45cf08de955640a90d36b7e4752e630c5dffa12b0b90bc8fb1e8bae9'],
        'e12cbd7b7351cbd309e0c9f9a684e2266863b4056bb6cdd90c208b747f366a23'=>['3a1dda92e27b5dac49770eaab173e250d0b8e80735cc66ba7c5100a963ab6b73','eeb0ddcc6b1e44846f934f3eacdde1e3506e3fa7387f64bae349fdc4d8474305'],
        'eea8c14b926d1437c0a16993e90862e836c6e90ced1451b699d2b17516b980f1'=>['83a0738fdff61d0beb8c86096d39d1ef9882e0145716a1b88ab5524ff66a1aa7','36d37e2f1b727fe48e6d3ef28d161c911617af80745f4baabda9a9d0897dd74e'],
        '076c9ce8295d84785268bb4e319a077664a19ffeca83791c6741fa723d5cd3a5'=>['eee41a90a03073fea6f4f42ec6baf810439bc7b340f2145be49c98ca187a58fe','12c8b565620bfb13a64abb9e6fc953944f2ef99fbde2f8dd2607276c94e9b76c'],
        '51919e3ba3f5bec19b737b980de414e9dcdab8705d6e311b768362eefafe020c'=>['1ef56911a3407a3bedfde84e6e43f4a5871140f63d3fc46b05ecceb0d460a1ea','199bcec8612adfc3c1ab6ae11020e7bebdadc86ceee3ad7c3309fcb95b03438f'],
        '3c336fdb33587b83eb2c4061f2b40eacc19146834f8b1401a1de5ed9d443b20e'=>['7bbb8b7ac618ef0ac7d9f529aadc7271377b8b7ca87425e92d9f653bd488db9a','f964212da67a5b43ad2d5b8c0a942baede2625e89a5a455b5593dee5dfc78bbc'],
        '666a1cbe26149e26a175196306ee361dae0cf257359df9b7c5a00269b36a2771'=>['a31821fe74bc72e5157c1efc0bafd6ab997c0ae31beac2d40d0de5e5c3fbc135','eafe16985d8efbcd78ea543112989b1f340444da43431c36638d996082bb9377'],
        '00032217c2dc12bf3a6c0ff8cfbe71ebfb5285b0caf43818e2034e8d5675ccc4'=>['5eb0c9359e29471f181273fe439ad350d16b7c033c3e277c4bceadc3fd34a1ad','e982ed4ccc071b905adf2149eebc17a677b5088f620546500a807bdb0c021648'],
        '6eb008973d38d66271adca7604e44d88367e887167a9b95a2adf01cabfd0fd46'=>['fca0a48abac0b266f4f701b1f70a367a8fbc24755da0c839647a43e47073d58a','71cf88bcb7c3c5ca597e96708c442a37821e025bab557288ee9744dfe281b18e'],
        '179c14550591b199d8491140655f9b3edcd61d78e9eb46a1663992ae38efc2d2'=>['1b59b28284e1364b7a8364ef65f65dcf4b04b3b0bbf8f1e288925ce583b5af53','74008e843206658a7ad28858ace8ac30e346bc754315079c20bcf018ee4bd023'],
    ];
    private static function key(int $id):string{return hash('sha256','D17|'.$id);}
    static function pending(int $id):bool{return self::key($id)===self::PENDING_KEY;}
    static function known(int $id):bool{return isset(self::CASES[self::key($id)]);}
    static function exactIds(array $ids):bool{
        if(!array_is_list($ids)||count($ids)!==count(self::CASES)||array_filter($ids,fn($id)=>!is_int($id)||$id<1))return false;
        $keys=array_map(self::key(...),$ids);sort($keys);$expected=array_keys(self::CASES);sort($expected);return $keys===$expected;
    }
    static function sourceState(int $id,mixed $num):?string{
        if(!self::known($id)||!is_string($num))return null;
        $h=hash('sha256','D17|'.$id.'|'.$num);$key=self::key($id);
        return hash_equals(self::CASES[$key][0],$h)?'ORIGINAL':(hash_equals(self::CASES[$key][1],$h)?'RENAMED':null);
    }
    static function target(int $id,mixed $num):bool{
        return !self::pending($id)&&self::sourceState($id,$num)==='RENAMED';
    }
    static function components(string $num):?array{
        if(!preg_match('~^D([0-9]{4})/([0-9]+)$~D',$num,$m)||(int)$m[2]<1)return null;
        return ['series'=>'D','year'=>(int)$m[1],'seq'=>(int)$m[2]];
    }
    static function metadata(array $src,array $f):?array{
        $id=(int)($src['id']??0);$old=$src['num']??null;$new=$f['NUM_VISIBLE']??null;
        $state=self::sourceState($id,$old);
        if($state===null||!self::target($id,$new))return null;
        $parts=self::components($new);
        if($parts===null||($f['TIPUS_SERIE']??null)!=='D'||(int)($f['ANY_FACT']??0)!==$parts['year']
            ||(int)($f['NUM_SEQ']??0)!==$parts['seq']||($f['TIPUS_FACTURA']??null)!=='F1'
            ||($f['ESTAT_FACTURA']??null)!=='HISTORICAL'||($f['ESTAT_AEAT']??null)!=='NO_VERIFACTU'
            ||($f['SOURCE_CHANNEL']??null)!=='MIGRACIO'||($f['IDEMPOTENCY_KEY']??null)!=='HISTORIC_WEB_FACTURES:'.$id
            ||substr((string)($src['data']??''),0,4)!==(string)$parts['year'])return null;
        if($state==='RENAMED'&&(($src['tipus']??null)!=='D'||(int)($src['any']??0)!==$parts['year']
            ||(int)($src['ordre']??0)!==$parts['seq']))return null;
        return ['policy'=>self::POLICY,'source_number'=>$old,'target_number'=>$new];
    }
    static function approved(int $id,mixed $a):bool{
        return is_array($a)&&count($a)===3&&($a['policy']??null)===self::POLICY
            &&self::sourceState($id,$a['source_number']??null)!==null&&self::target($id,$a['target_number']??null);
    }
    static function sourceMatches(array $src,mixed $a):bool{
        $id=(int)($src['id']??0);
        if(!self::approved($id,$a)||($src['num']??null)!==$a['source_number'])return false;
        $p=self::components($a['target_number']);
        return $p!==null&&substr((string)($src['data']??''),0,4)===(string)$p['year']
            &&(self::sourceState($id,$src['num'])!=='RENAMED'||(($src['tipus']??null)==='D'
                &&(int)($src['any']??0)===$p['year']&&(int)($src['ordre']??0)===$p['seq']));
    }
    static function payloadMatches(array $p):bool{
        $id=$p['legacy_id']??null;$a=$p['legacy_alias']??null;
        return is_int($id)&&self::approved($id,$a)&&($p['num_visible']??null)===$a['target_number']
            &&($p['idempotency_key']??null)==='HISTORIC_WEB_FACTURES:'.$id&&($p['type']??null)==='F1'
            &&!isset($p['document']);
    }
}

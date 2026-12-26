<?php
declare(strict_types=1);
// Run standalone. Exercise the real preview, Template.php and both recipients.
require_once dirname(__DIR__).'/app/IntranetCourseChangePreview.php';
final class LegacyConnexioWeb
{
    public static string $email='alumna@example.org';
    public int $num_rows=1;
    public function connectarBD(): void {}
    public function desconectarBD(): void {}
    public function prepare(string $sql): self { return $this; }
    public function bind_param(...$args): bool { return true; }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function bind_result(&$name,&$surname,&$email,&$phone): bool {
        $name='Laia'; $surname='Ferrer'; $email=self::$email; $phone='-';
        return true;
    }
    public function fetch(): bool { return true; }
    public function close(): void {}
}
$course=['start'=>'2099-01-08','end'=>'2099-02-05','title'=>'Origen','tutor'=>'Anna','legacy_debtor_alert'=>false];
$result=['source'=>['id'=>7,'state'=>'1','group'=>'A','original_context'=>$course],
    'target'=>['title'=>'Destí','course'=>'AC','month'=>'02','start'=>'2099-02-08','end'=>'2099-02-27'],
    'commercial_preview'=>['status'=>'ESTIMATE_ONLY','target_price_cents'=>8000,'origin_price_cents'=>8000,
        'origin_management_fee_cents'=>1500,'projected_difference_without_fee_cents'=>5000]];
$draft=['expected'=>[8000,1500,8000],'paid'=>3000,'kind'=>4,'reason'=>'Calendari','notes'=>'',
    'price'=>8000,'fee'=>1500,'why'=>'','partial'=>0,'choice'=>'KEEP','consent'=>false];
foreach ([[false,'1',['tutor-origen','alumne']],[true,'1',['tutor-origen']],[true,'0',[]],[false,'0',['alumne']]] as [$skip,$state,$roles]) {
    $result['source']['state']=$state;
    $out=IntranetCourseChangePreview::make($result,['skip'=>$skip]+$draft,'EXEMPLE');
    if ($out['notice'] || array_column($out['mail'],'role')!==$roles) throw new RuntimeException('Recipients');
    foreach ($out['mail'] as $mail) {
        if (str_contains($mail['html'],'65,00 €')!==($mail['role']==='alumne')) throw new RuntimeException('Amount');
    }
}
$result['source']['state']='0';
$commercial=$result['commercial_preview'];
$result['commercial_preview']=['origin_price_cents'=>9500,'origin_course_price_cents'=>8000,
    'origin_accumulated_fee_cents'=>1500,'origin_fee_history_sha256'=>str_repeat('a',64),
    'projected_difference_without_fee_cents'=>-1500]+$commercial;
$acc=['expected'=>[8000,3000,9500],'paid'=>9500,'fee'=>3000]+$draft;
$out=IntranetCourseChangePreview::make($result,$acc,'EXEMPLE');
if ($out['notice']||$out['due']!==1500||$out['fee_prior']!==1500||$out['fee_increment']!==1500
    ||!str_contains($out['mail'][0]['html'],'15,00 € de despeses de gestió de canvis anteriors'))
    throw new RuntimeException('Successive change mail must distinguish prior fees');
$free=IntranetCourseChangePreview::make($result,['kind'=>1,'expected'=>[8000,1500,9500],'fee'=>1500]+$acc,'EXEMPLE');
if ($free['notice']||$free['due']!==0||$free['fee_increment']!==0
    ||!str_contains($free['mail'][0]['html'],'15,00 € de despeses de gestió de canvis anteriors')
    ||str_contains($free['mail'][0]['html'],'cost afegit')) throw new RuntimeException('No duplicate surcharge in mail');
$result['commercial_preview']=$commercial;
LegacyConnexioWeb::$email='invalid';
$result['source']['state']='1';
$out=IntranetCourseChangePreview::make($result,['skip'=>false]+$draft,'EXEMPLE');
if (!$out['notice'] || array_column($out['mail'],'role')!==['tutor-origen']) throw new RuntimeException('Invalid email');

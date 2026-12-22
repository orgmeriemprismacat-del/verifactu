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
// A reserved/refund amount must not appear as already paid on the destination.
$result['source']['state']='0';
$result['commercial_preview']['target_price_cents']=4000;
$result['commercial_preview']['projected_difference_without_fee_cents']=-1000;
$surplus=['expected'=>[4000,0,8000],'price'=>4000,'paid'=>5000,'fee'=>0,'kind'=>1,
    'choice'=>'REFUND_PART','partial'=>500,'skip'=>false]+$draft;
$preview=IntranetCourseChangePreview::make($result,$surplus,'EXEMPLE');
if ($preview['notice'] || count($preview['mail'])!==1) throw new RuntimeException('Surplus preview');
$html=$preview['mail'][0]['html'];
foreach (['50,00 €','45,00 €','5,00 €','40,00 €'] as $amount) {
    if (!str_contains($html,$amount)) throw new RuntimeException('Missing partition amount');
}
if (str_contains($html,'href="https://pay-dev')) throw new RuntimeException('Token in preview');
$result['commercial_preview']['target_price_cents']=8000;
$result['commercial_preview']['projected_difference_without_fee_cents']=5000;
LegacyConnexioWeb::$email='invalid';
$result['source']['state']='1';
$out=IntranetCourseChangePreview::make($result,['skip'=>false]+$draft,'EXEMPLE');
if (!$out['notice'] || array_column($out['mail'],'role')!==['tutor-origen']) throw new RuntimeException('Invalid email');

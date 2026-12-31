<?php
declare(strict_types=1);
namespace Prisma\Sif\Qa;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{ConfirmedReceiptInvoiceRoutingPolicy,CourseBillingConfirmationPolicy,PackBillingConfirmationPolicy,GroupBillingConfirmationPolicy,FiscalRecipientIdentificationBoundary,CourseReceiptFiscalRecipientGuard,LegacyCourseInvoicePayloadBuilder,SharedInstallmentFiscalLineBuilder,SharedReceiptDistributionCoordinator,GroupLegacyFullInvoiceGuard,OriginalPaymentMailTemplate};

/** Pure synthetic contract preview: no operational settlement or persistence. */
final class FractionPostpaymentFixture
{
    public const RUN='QA-FRACTION-POSTPAYMENT-20261231-R1';
    public const EMAIL='prisma-qa@example.invalid';
    public const BUYER='PAGADOR FICTICI QA';
    private const PLAN=[
        'CURS'=>[900000001,[10000],[3333,3333,3334]],
        'PACK'=>[900000002,[4500,7500],[4000,4001,3999]],
        'GRUP'=>[900000003,[3000,3500,5500],[4001,3999,4000]],
    ];

    public static function money(int $value): string {return sprintf('%d.%02d',intdiv($value,100),$value%100);}
    private static function cents(string $value): int {return (int)str_replace('.','',$value);}
    private static function check(bool $ok,string $code): void {if(!$ok)throw new \RuntimeException('QA_'.$code);}
    private static function rejected(callable $fn,string $message): bool {
        try {$fn();} catch(SifException $e) {return str_contains($e->getMessage(),$message);}
        return false;
    }
    private static function billing(int $i): array {
        $labels=['ALFA','BETA','GAMMA'];$codes=['00000001R','00000002W','00000003A'];
        return ['name'=>'DESTINATARI FICTICI QA '.$labels[$i],'nif'=>$codes[$i],
            'address'=>'Adreca Ficticia '.$labels[$i].' '.($i+1),'cp'=>['08001','17001','25001'][$i],
            'city'=>['Barcelona','Girona','Lleida'][$i],'province'=>['Barcelona','Girona','Lleida'][$i],
            'country'=>'ES','email'=>strtolower($labels[$i]).'@example.invalid'];
    }
    private static function uuid(int $family,int $index): string {
        return sprintf('00000000-0000-4000-8000-%06d%06d',$family,$index);
    }

    /** @return array<string,array> all nine candidates; blocked operational paths are explicitly recorded */
    public static function buildAll(array $issuer,\DateTimeImmutable $when): array {
        $out=[];$allKeys=[];
        foreach(self::PLAN as $source=>[$idpag,$capacities,$receipts]) {
            $total=self::money(array_sum($capacities));$paid='0.00';$coverage=[];$covered=array_fill(0,count($capacities),0);
            $previousFrozen=null;$previousBilling=null;$familySnapshots=[];
            $items=[];$family=$idpag-900000000;
            foreach($capacities as $j=>$capacity) {
                $items[]=['inscription'=>['ID'=>$idpag*10+$j+1,'IDPAG'=>$idpag]];
            }
            $trusted=['items'=>$items,'pack'=>['ID_PACK'=>$idpag]];
            foreach($receipts as $i=>$amount) {
                $label=$source.'-F'.($i+1);$receipt=self::money($amount);$ref='QA|'.$label;
                $number='QA-SENSE-VALIDESA-'.$label.'-20261231';
                $billing=self::billing($i);
                $raw=['billing'=>$billing,'payer'=>['name'=>self::BUYER,'document'=>'QA-PAGADOR','source'=>'PAY_CHECKOUT_DECLARED'],
                    'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z')];
                if($source==='PACK'){
                    $raw['pack_scope']=PackBillingConfirmationPolicy::scope($trusted,$idpag,$idpag,$receipt);
                    $confirmed=PackBillingConfirmationPolicy::normalize($raw,$trusted,$idpag,$idpag,$receipt);
                }elseif($source==='GRUP'){
                    $raw['group_scope']=['idpag'=>$idpag,'amount'=>$receipt,'inscription_ids'=>GroupBillingConfirmationPolicy::idsFromSnapshot($trusted)];
                    $confirmed=GroupBillingConfirmationPolicy::normalize($raw,$trusted,$idpag,$receipt);
                }else $confirmed=CourseBillingConfirmationPolicy::normalize($raw);
                $billing=$confirmed['billing'];
                $frozen=['confirmed_billing'=>$billing,'declared_payer'=>$confirmed['payer'],'billing_confirmed_at'=>$confirmed['confirmed_at']];
                if($source==='PACK')$frozen['confirmed_pack_scope']=$confirmed['pack_scope'];
                if($source==='GRUP')$frozen['confirmed_group_scope']=$confirmed['group_scope'];
                $guard=match($source){'PACK'=>PackBillingConfirmationPolicy::class,'GRUP'=>GroupBillingConfirmationPolicy::class,default=>CourseBillingConfirmationPolicy::class};
                $guard::assertSameFrozen($frozen,$confirmed);
                if($previousFrozen!==null)self::check(self::rejected(fn()=>$guard::assertSameFrozen($previousFrozen,$confirmed),'different'), 'PENDING_INTENT_MUTATION_ALLOWED');

                $router=new ConfirmedReceiptInvoiceRoutingPolicy();
                $plan=$router->plan($total,$paid,$receipt,$coverage,$idpag,$ref);
                self::check($plan['new_invoice_amount']===$receipt&&$plan['invoice_allocations']===[]&&
                    $plan['fiscal_action']==='ISSUE_INVOICE_FOR_UNBILLED_RECEIPT'&&
                    $router->plan($total,$paid,$receipt,$coverage,$idpag,$ref)===$plan,'ROUTING');
                $key=$plan['invoice_idempotency_key'];self::check(is_string($key)&&!isset($allKeys[$key]),'DUPLICATE_KEY');$allKeys[$key]=true;

                $recipientKey=$billing['nif'];$sharedRoute='NOT_APPLICABLE';
                if($source==='CURS'){
                    $courseSnapshot=$frozen+['inscription'=>['ID'=>$items[0]['inscription']['ID'],'IDPAG'=>$idpag,'ANY'=>2027,'MES'=>'Gener','CURS'=>'QA','FRACCIONAT'=>1,'A_PAGAR'=>$total],
                        'course'=>['NOM_CURS'=>'PROVA QA, SENSE VALIDESA FISCAL - CURS'],
                        'payment'=>['amount'=>$receipt,'contract_total'=>$total,'paid_before'=>$paid]];
                    $payload=(new LegacyCourseInvoicePayloadBuilder())->build($courseSnapshot);
                    self::check($payload['billing']===$billing,'COURSE_PAYLOAD_RECIPIENT');
                }else{
                    $participants=[];$commercial=[];
                    foreach($capacities as $j=>$capacity){
                        $insc=$items[$j]['inscription']['ID'];
                        $participants[]=['id_insc'=>$insc,'recipient_key'=>$recipientKey];
                        $commercial[]=['uuid_line'=>self::uuid($family,100+$j),'ordinal'=>$j+1,'id_insc'=>$insc,
                            'recipient_key'=>$recipientKey,'description'=>'PROVA QA, SENSE VALIDESA FISCAL - '.$source.' '.($j+1),
                            'gross_amount'=>self::money($capacity),'discount_amount'=>'0.00','net_amount'=>self::money($capacity),
                            'tax_regime'=>'EXEMPT','exemption_reason'=>'E1','discount_materialized_before'=>'0.00','covered_before'=>self::money($covered[$j])];
                    }
                    // Exercise the existing coordinator with the true historic recipient,
                    // not a rewritten earlier invoice. If it rejects, these documents
                    // are ONLY prospective previews of the intended result.
                    $coordinator=new SharedReceiptDistributionCoordinator();
                    try {
                        $route=$coordinator->route($source,$idpag,$ref,$total,$paid,$receipt,$participants,$coverage);
                        self::check($route['new_invoice_amount']===$receipt,'SHARED_ROUTE_AMOUNT');$sharedRoute='PURE_ROUTE_ACCEPTED';
                    }catch(SifException $error){
                        if($i===0||!str_contains($error->getMessage(),'different fiscal recipient'))throw $error;
                        $sharedRoute='BLOCKED_HISTORIC_RECIPIENT';
                    }
                    $payload=(new SharedInstallmentFiscalLineBuilder())->buildOrderedFromLockedCoverage($commercial,$receipt,$recipientKey);
                    foreach($payload['net_line_links'] as $link){
                        foreach($commercial as $j=>$row)if($row['uuid_line']===$link['uuid_operation_line'])
                            $covered[$j]+=self::cents($link['net_amount']);
                    }
                    $payload['billing']=$billing;
                    if($source==='GRUP')self::check(self::rejected(fn()=>(new GroupLegacyFullInvoiceGuard())->assertNewInvoiceWouldBeFullCoverage($total,$receipt),'partial first receipt'),'GROUP_LEGACY_GUARD');
                }
                self::check($payload['totals']['total']===$receipt&&array_sum(array_map(fn($l)=>self::cents($l['total']),$payload['lines']))===$amount,'FISCAL_TOTAL');
                // A genuine pre-existing UNPAID invoice is different from a fully
                // collected previous fraction: changing its recipient is prohibited.
                if($previousBilling!==null){
                    $identifier=FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
                    self::check(self::rejected(fn()=>CourseReceiptFiscalRecipientGuard::assertSameInvoiceRecipient(
                        $previousBilling,$previousBilling['nif'],$identifier),'different fiscal recipient'),'EXISTING_INVOICE_OWNER');
                    CourseReceiptFiscalRecipientGuard::assertSameInvoiceRecipient($previousBilling,$previousBilling['nif'],
                        FiscalRecipientIdentificationBoundary::toAeatIdentifier($previousBilling));
                }
                $payload['type']='F1';$payload['idempotency_key']=$key;
                $payload['fiscal_snapshot']=['issuer'=>$issuer,'invoice'=>['billing'=>$billing]];
                $payload['fiscal_qr_enabled']=false;$payload['aeat_send_enabled_at_issue']=false;
                $payload['aeat']=['record'=>[
                    'IDFactura'=>['IDEmisorFactura'=>$issuer['nif'],'NumSerieFactura'=>$number,'FechaExpedicionFactura'=>$when->format('d-m-Y')],
                    'NombreRazonEmisor'=>$issuer['name'],'TipoFactura'=>'F1','ImporteTotal'=>$receipt,'CuotaTotal'=>'0.00',
                    'Destinatarios'=>['IDDestinatario'=>[['NombreRazon'=>$billing['name'],'NIF'=>$billing['nif']]]],
                    'Desglose'=>['DetalleDesglose'=>[['Impuesto'=>'01','ClaveRegimen'=>'01','OperacionExenta'=>'E1','BaseImponibleOimporteNoSujeto'=>$receipt]]],
                ]];
                $now=$when->format('Y-m-d H:i:s');
                $snapshot=['invoice'=>['type'=>'F1','num_visible'=>$number,'issued_at'=>$now,'aeat_status'=>'PENDING','invoice_status'=>'ISSUED'],'payload'=>$payload];
                $mail=self::mail($source,$label,$number,$receipt,$total,$plan,$billing,$when);
                self::check(str_contains($mail['text'],$number)&&str_contains($mail['html'],$number)&&
                    str_contains($mail['text'],str_replace('.',',',$receipt)), 'MAIL_RECEIPT');
                foreach($familySnapshots as $older){
                    self::check(!str_contains($mail['text'],$older['invoice']['num_visible'])&&
                        !str_contains($mail['html'],$older['payload']['billing']['email']),'MAIL_PREVIOUS_RECIPIENT');
                }
                $familySnapshots[]=$snapshot;
                $coverage[]=['uuid_factura'=>self::uuid($family,$i+1),'issue_order'=>$i+1,'covered_amount'=>$receipt,
                    'allocated_before'=>$receipt,'recipient_key'=>$recipientKey];
                $previousFrozen=$frozen;$previousBilling=$billing;$paid=$plan['paid_after'];
                $out[$label]=['source'=>$source,'fraction'=>$i+1,'receipt'=>$receipt,'total'=>$total,'plan'=>$plan,
                    'billing'=>$billing,'snapshot'=>$snapshot,'mail'=>$mail,'number'=>$number,'shared_route'=>$sharedRoute];
            }
            self::check($paid===$total&&$plan['pending_payment_after']==='0.00'&&$plan['unbilled_contract_after']==='0.00','FINAL_BALANCE');
            if($source!=='CURS')self::check($covered===$capacities,'FINAL_LINE_COVERAGE');
            foreach($familySnapshots as $i=>$older)self::check($older['payload']['billing']===self::billing($i),'HISTORIC_BILLING_MUTATED');
        }
        return $out;
    }

    private static function mail(string $source,string $label,string $number,string $receipt,string $total,array $plan,array $billing,\DateTimeImmutable $when):array{
        $course=['title'=>'Curs fictici QA','course_title'=>'Curs fictici QA','start_date'=>$when->modify('+10 days')->format('Y-m-d'),
            'end_date'=>$when->modify('+40 days')->format('Y-m-d'),'hours'=>'30'];
        $base=['source_type'=>$source,'course_title'=>$course['title'],'ds_order'=>'0000QA'.$label,
            'payment_amount'=>$receipt,'receipt_amount'=>$receipt,'num_visible'=>$number,
            'payment_status'=>$plan['pending_payment_after']==='0.00'?'PAID':'PARTIALLY_PAID',
            'projected_payment'=>$plan['paid_after'],'paid_after'=>$plan['paid_after'],'contract_total'=>$total,
            'remaining_after'=>$plan['pending_payment_after'],'payment_datetime'=>$when->format('Y-m-d H:i:s'),
            'mail_contact_email'=>$billing['email'],'mail_details'=>$course,'mail_invoice_numbers'=>[$number],'mail_invoice_attached'=>true];
        if($source==='CURS')$mail=OriginalPaymentMailTemplate::course($base,$billing['name']);
        elseif($source==='PACK'){
            $base['pack_title']='Pack fictici QA';$base['mail_details']=['courses'=>[
                array_replace($course,['title'=>'Curs fictici QA A']),array_replace($course,['title'=>'Curs fictici QA B'])]];
            $mail=OriginalPaymentMailTemplate::pack($base,$billing['name'],$receipt,[$number]);
        }else $mail=OriginalPaymentMailTemplate::group($base,$billing['name']);
        $banner='PROVA QA SINTÈTICA · CAP PAGAMENT REAL · DOCUMENT SENSE VALIDESA FISCAL · PREVISUALITZACIÓ';
        $html='<p style="background:#fff1cf;border:2px solid #925300;padding:12px;font-weight:bold">'.$banner.'</p>';
        $mail['html']=preg_replace('/<body\b[^>]*>/i','$0'.$html,$mail['html'],1,$count);
        if($count!==1)$mail['html']=$html.$mail['html'];
        $mail['text']=$banner."\n".$mail['text'];$mail['subject']='['.self::RUN.']['.$label.'] '.$mail['subject'];
        return $mail;
    }
}

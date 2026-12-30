<?php
declare(strict_types=1);
// Only synthetic input; no PDO, real callback, fiscal emission or worker.
namespace Prisma\Sif\Qa;

use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\OriginalPaymentMailTemplate;

final class PostpaymentFixture
{
    public const RUN = 'QA-POSTPAYMENT-20261230-R3';
    public const BUYER = 'DESTINATARI FICTICI - PROVA QA';
    public const EMAIL = 'prisma-qa@example.invalid';

    public static function cases(): array
    {
        return [
            'CURS' => ['total'=>'40.00','receipt'=>'20.00','paid_before'=>'0.00','lines'=>['20.00'],'order'=>'0000QACURS01'],
            'PACK' => ['total'=>'60.00','receipt'=>'60.00','paid_before'=>'0.00','lines'=>['30.00','30.00'],'order'=>'0000QAPACK01'],
            'GRUP' => ['total'=>'90.00','receipt'=>'90.00','paid_before'=>'0.00','lines'=>['30.00','30.00','30.00'],'order'=>'0000QAGRUP01'],
        ];
    }
    public static function compose(string $source, array $case, array $issuer, \DateTimeImmutable $when): array
    {
        $now=$when->format('Y-m-d H:i:s');
        $number='QA-SENSE-VALIDESA-'.$source.'-20261230';
        $receipt=$case['receipt'];
        $plan=(new ConfirmedReceiptInvoiceRoutingPolicy())->plan($case['total'],$case['paid_before'],$receipt,[],999999999,'QA|'.$case['order']);
        if (($plan['new_invoice_amount']??null)!==$receipt || ($plan['receipt_amount']??null)!==$receipt) {
            throw new \RuntimeException('QA_ROUTING_MISMATCH');
        }
        $billing=['name'=>self::BUYER,'nif'=>'00000000T','address'=>'Carrer de Prova 1','cp'=>'08001',
            'city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'];
        $lines=[];
        foreach ($case['lines'] as $i=>$amount) {
            $lines[]=['concept'=>'PROVA QA, SENSE VALIDESA FISCAL - '.$source.' '.($i+1),
                'quantity'=>'1.00','unit_price'=>$amount,'base'=>$amount,'taxable_base'=>$amount,
                'iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','exemption_reason'=>'E1','total'=>$amount];
        }
        $payload=['type'=>'F1','billing'=>$billing,'lines'=>$lines,'totals'=>[
            'taxable_base'=>$receipt,'iva_regim'=>'EXEMPT','exemption_reason'=>'E1','iva_import'=>'0.00','total'=>$receipt],
            'fiscal_snapshot'=>['issuer'=>$issuer,'invoice'=>['billing'=>$billing]],
            'fiscal_qr_enabled'=>false,'aeat_send_enabled_at_issue'=>false,
            'aeat'=>['record'=>[
                'IDFactura'=>['IDEmisorFactura'=>$issuer['nif'],'NumSerieFactura'=>$number,'FechaExpedicionFactura'=>$when->format('d-m-Y')],
                'NombreRazonEmisor'=>$issuer['name'],'TipoFactura'=>'F1','ImporteTotal'=>$receipt,'CuotaTotal'=>'0.00',
                'Destinatarios'=>['IDDestinatario'=>[['NombreRazon'=>$billing['name'],'NIF'=>$billing['nif']]]],
                'Desglose'=>['DetalleDesglose'=>[['Impuesto'=>'01','ClaveRegimen'=>'01','OperacionExenta'=>'E1',
                    'BaseImponibleOimporteNoSujeto'=>$receipt]]],
            ]]];
        $snapshot=['invoice'=>['type'=>'F1','num_visible'=>$number,'issued_at'=>$now,'aeat_status'=>'PENDING','invoice_status'=>'ISSUED'],
            'payload'=>$payload];
        $start=$when->modify('+10 days')->format('Y-m-d');
        $end=$when->modify('+40 days')->format('Y-m-d');
        $course=['title'=>'Curs fictici QA','course_title'=>'Curs fictici QA','start_date'=>$start,'end_date'=>$end,'hours'=>'30'];
        $base=['source_type'=>$source,'course_title'=>'Curs fictici QA','ds_order'=>$case['order'],
            'payment_amount'=>$receipt,'receipt_amount'=>$receipt,'num_visible'=>$number,
            'payment_status'=>$plan['pending_payment_after']==='0.00'?'PAID':'PARTIALLY_PAID',
            'projected_payment'=>$plan['paid_after'],'paid_after'=>$plan['paid_after'],
            'contract_total'=>$case['total'],'remaining_after'=>$plan['pending_payment_after'],
            'payment_datetime'=>$now,'mail_contact_email'=>self::EMAIL,'mail_details'=>$course,
            'mail_invoice_numbers'=>[$number],'mail_invoice_attached'=>true];
        if ($source==='CURS') {
            $mail=OriginalPaymentMailTemplate::course($base,self::BUYER);
        } elseif ($source==='PACK') {
            $base['pack_title']='Pack fictici QA';
            $base['mail_details']=['courses'=>[
                array_replace($course,['title'=>'Curs fictici QA A']),
                array_replace($course,['title'=>'Curs fictici QA B']),
            ]];
            $mail=OriginalPaymentMailTemplate::pack($base,self::BUYER,$receipt,[$number]);
        } else {
            $mail=OriginalPaymentMailTemplate::group($base,self::BUYER);
        }
        $banner='<p style="background:#fff1cf;border:2px solid #925300;padding:12px;font-weight:bold">PROVA QA SINTÈTICA · CAP PAGAMENT REAL · DOCUMENT SENSE VALIDESA FISCAL</p>';
        $html=preg_replace('/<body\b[^>]*>/i','$0'.$banner,$mail['html'],1,$count);
        if (!is_string($html)||$count!==1) $html=$banner.$mail['html'];
        $mail['html']=$html;
        $mail['text']="PROVA QA SINTÈTICA. CAP PAGAMENT REAL. DOCUMENT SENSE VALIDESA FISCAL.\n".$mail['text'];
        $mail['subject']='['.self::RUN.']['.$source.'] '.$mail['subject'];
        return ['snapshot'=>$snapshot,'mail'=>$mail,'plan'=>$plan,'number'=>$number];
    }
}

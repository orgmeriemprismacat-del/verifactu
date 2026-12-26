<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** UC004 v2. Stable rendering: no mutable balance, no live credentials in
 * preview, no payment link until the dedicated invoice terminal is ready. */
final class BeforePaymentInvoiceMailTemplate
{
    // Reviewed original WEB payment instructions (versioned with this notice).
    private const BANKS = [
        ['CaixaBank (La Caixa)', 'ES30 2100 4279 21 2200080678', 'ASSOC. PEL DESENVOLUPAMENT INFANTIL FAMILIAR PRISMA'],
        ['BBVA', 'ES04 0182 5117 00 0201534816', 'ASSOCIACIO PER AL DESENVOLOPAMENT INFANTIL I FAMILIAR PRISMA'],
    ];

    public static function compose(array $payload,string $number,string $to,bool $contact,string $email,bool $invoiceLink=false):array
    {
        $esc=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $money=static fn(string $s):string=>str_replace('.',',',$s).' €';
        $subject='Factura · '.$number.' · PrisMa';
        $intro="T’adjuntem la factura corresponent a la formació sol·licitada.";
        $text="Bon dia,\n\n".$intro."\n\nFactura: ".$number."\n";
        $html='<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#293747"><p>Bon dia,</p><p>'.$esc($intro).'</p>'
            .'<p><strong>Factura:</strong> '.$esc($number).'</p>';
        foreach($payload['lines'] as $line){
            $text.=$line['concept'].' · '.$money($line['total'])."\n";
            $html.='<p><strong>'.$esc($line['concept']).'</strong> · '.$esc($money($line['total']));
            // Only the frozen automatically generated participant detail.
            // No mutable WEB lookup or arbitrary internal notes in mail.
            $detail=explode("\n",(string)($line['detail']??''),2)[0];
            if(str_starts_with($detail,'Realitzat per: ')){
                $text.=$detail."\n";$html.='<br>'.$esc($detail);
            }
            $html.='</p>';
        }
        $total=$money($payload['totals']['total']);
        $text.="Import total de la factura: ".$total."\n\n";
        $html.='<p><strong>Import total de la factura: '.$esc($total).'</strong></p>';
        $condition='Si queda algun import pendent de pagament, comprova el saldo amb Gestió abans de fer un nou pagament.';
        $card=$invoiceLink?'Pagament amb targeta: utilitza només l’enllaç específic de la factura, que rebràs en un correu separat si està disponible. En cas contrari, contacta amb Gestió.':'Pagament amb targeta: el pagament directe d’aquesta factura des de PAY encara no està disponible. Contacta amb Gestió; no utilitzis un altre enllaç sense confirmar la cobertura.';
        $transfer='Transferència o ingrés bancari: indica el concepte «Factura '.$number.'» i utilitza un dels comptes següents.';
        $text.=$condition."\n\n".$card."\n\n".$transfer."\n";
        $html.='<p>'.$esc($condition).'</p><table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:640px;border:1px solid #e0e6ec;border-radius:10px">'
            .'<tr><td style="padding:20px;text-align:center"><strong style="color:#496baa">Pagament amb targeta</strong><p>'.$esc($card).'</p></td></tr>'
            .'<tr><td style="padding:20px;text-align:center;border-top:1px solid #e0e6ec"><strong style="color:#496baa">Transferència o ingrés bancari</strong><p>'.$esc($transfer).'</p>';
        foreach(self::BANKS as [$name,$iban,$beneficiary]){
            $text.=$name."\n".$iban."\nBeneficiari: ".$beneficiary."\n\n";
            $html.='<p style="background:#eff6fb;padding:14px;border-radius:6px"><strong>'.$esc($name).'<br>'.$esc($iban).'</strong><br>Beneficiari: '.$esc($beneficiary).'</p>';
        }
        $closing="Revisa l’IBAN abans de confirmar l’operació i conserva el justificant bancari fins que rebis la confirmació del cobrament.";
        $text.=$closing."\n\nAdjunt: factura.pdf\n\n".OriginalPaymentMailTemplate::corporateSignatureText();
        $html.='</td></tr></table><p>'.$esc($closing).'</p><p>Adjunt: factura.pdf</p>'.OriginalPaymentMailTemplate::corporateSignatureHtml().'</div>';
        return ['to'=>$to,'subject'=>$subject,'text'=>$text,'html'=>$html,'contact_available'=>$contact,'contact_email'=>$contact?$email:null];
    }
}

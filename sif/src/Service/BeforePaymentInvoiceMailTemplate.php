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
    /** Shared branded formation mail. Only an authorized, already published
     * invitation may be clickable; preview never contains a bearer token. */
    public static function formation(array $payload,string $number,?string $pending,?string $url=null,bool $draft=false,string $filename='factura.pdf',string $title='Factura de formació',string $type='Factura',bool $linked=false,array $filenames=[],bool $modern=false,bool $minimal=false,bool $detailed=false,bool $paid=false,bool $independentV4=false):array
    {
        $e=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $money=static fn(string $v):string=>str_replace('.',',',$v).' €';
        $date=static fn(string $v):string=>substr($v,8,2).'/'.substr($v,5,2).'/'.substr($v,0,4);
        $subject=$minimal?('Factura '.($draft?'[número de factura]':$number).' · PrisMa'):($modern&&$draft?'Factura de formació · PrisMa':$type.' '.$number.' · PrisMa');
        $intro=$draft?'T’adjuntarem la factura corresponent a la formació que has sol·licitat.':'T’adjuntem la factura corresponent a la formació que has sol·licitat.';
        if($type==='Factures')$intro=$draft?'T’adjuntarem les factures corresponents.':'T’adjuntem les factures corresponents.';
        if($type==='Factura rectificativa')$intro=$draft?'T’adjuntarem la factura rectificativa corresponent.':'T’adjuntem la factura rectificativa corresponent.';
        if($linked&&$type==='Factura'&&$title==='Factura')$intro=$draft?'T’adjuntarem la factura corresponent.':'T’adjuntem la factura corresponent.';
        if($minimal)$intro='T’adjuntem la factura corresponent a la formació que has sol·licitat.';
        if($detailed){
            $subject=$type.' '.($draft?'[número de factura]':$number).' · PrisMa';
            $intro=$type==='Factura rectificativa'?'T’adjuntem la factura rectificativa corresponent.':($title==='Factura'?'T’adjuntem la factura corresponent.':'T’adjuntem la factura corresponent a la formació que has sol·licitat.');
        }
        $text="Bon dia,\n\n".$intro."\n\nDades de la factura\nNúmero de factura: ".$number."\n";
        $html='<div lang="ca" style="'.($detailed?'background:#ffffff;padding:16px 8px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#293747':'background:#edf1f5;padding:16px 8px;font:14px/1.6 Arial,Helvetica,sans-serif;color:#293747').'">'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;margin:auto;background:#fff;border:1px solid #e0e6ec;border-radius:8px">'
            .(($minimal||$detailed)?'':'<tr><td style="padding:18px;color:#496baa;font-size:21px;font-weight:bold">PrisMa</td></tr>'
            .'<tr><td style="background:#496baa;color:#fff;text-align:center;padding:12px;font-weight:bold">'.$e($title).'</td></tr>')
            .'<tr><td style="padding:16px"><p>Bon dia,</p><p>'.$e($intro).'</p>'
            .'<div '.($independentV4?'data-prisma-section="invoice-data" ':'').'style="background:#f1f6fa;border:1px solid #dce5eb;border-radius:7px;padding:15px">'
            .'<h3 style="margin:0 0 14px;padding-bottom:10px;border-bottom:1px solid #dce5eb;color:#496baa">Dades de la factura</h3>'
            .'<div style="font-size:12px;color:#687584">Número de factura</div><div>'.$e($number).'</div>';
        $presentation=$modern?Uc004InvoicePresentation::from($payload):null;
        foreach($payload['lines']??[] as $index=>$line){
            $concept=(string)($line['concept']??'');
            $lineLabel=$independentV4&&str_starts_with((string)($line['total']??''),'-')?'Descompte':'Concepte';
            $html.='<div style="font-size:12px;color:#687584;margin-top:12px">'.$lineLabel.'</div><div>'.$e($concept).'</div>';
            $text.=$lineLabel.": ".$concept."\n";
            if(($linked||$detailed)&&!$modern&&isset($line['total'])){
                $html.='<div style="font-size:12px;color:#687584">'.$e($money((string)$line['total'])).'</div>';
                $text.='Import de la línia: '.$money((string)$line['total'])."\n";
            }
            $detail=(string)($line['detail']??'');
            if($independentV4&&trim($detail)!==''&&!preg_match('/Període del curs:|Realitzat per:|Participant:/u',$detail)){
                $html.='<div style="font-size:12px;color:#687584;margin-top:5px">Detall</div><div style="white-space:pre-line">'.$e($detail).'</div>';
                $text.='Detall: '.$detail."\n";
            }
            if(preg_match('/Període del curs: (\d{4}-\d{2}-\d{2}) a (\d{4}-\d{2}-\d{2})\./u',$detail,$m)){
                $period='Del '.$date($m[1]).' al '.$date($m[2]);
                $html.='<div style="font-size:12px;color:#687584;margin-top:8px">Període de formació</div><div>'.$e($period).'</div>';
                $text.="Període de formació: ".$period."\n";
            }
            if($modern&&$index===0){
                $names=$presentation['participants']??[];
                $html.='<div style="font-size:12px;color:#687584;margin-top:8px">Participants</div><ul style="padding-left:22px;margin:4px 0">';
                $text.="Participants:\n";
                foreach($names as $name){$html.='<li>'.$e($name).'</li>';$text.='- '.$name."\n";}
                $html.='</ul>';
            }elseif(!$modern&&(preg_match('/(?:^|\n)Realitzat per: ([^\n]+?)(?: Període del curs:|$|\n)/u',$detail,$m)
                ||preg_match('/(?:^|[.] )Participant: ([^\n]+?)(?: Període del curs:|$|\n)/u',$detail,$m))){
                $names=array_filter(array_map('trim',explode(';',rtrim($m[1],'.'))));
                $html.='<div style="font-size:12px;color:#687584;margin-top:8px">Participants</div><ul style="padding-left:22px;margin:4px 0">';
                $text.="Participants:\n";
                foreach($names as $name){$html.='<li>'.$e($name).'</li>';$text.='- '.$name."\n";}
                $html.='</ul>';
            }
        }
        $total=(string)($payload['totals']['total']??'');
        if($detailed&&$pending!==null){
            $html.='<table role="presentation" width="100%" style="margin-top:14px"><tr><td>Import total de la factura</td><td align="right" style="font-weight:bold">'.$e($money($total)).'</td></tr></table>';
            $text.='Import total de la factura: '.$money($total)."\n";
        }
        $label=$pending!==null?'Import pendent de pagament':'Import total de la factura';
        $amount=$pending??$total;
        $text.=$label.': '.$money($amount)."\n";
        $html.='<table role="presentation" width="100%" style="border-top:1px solid #dce5eb;margin-top:14px;padding-top:12px"><tr><td>'.$e($label).'</td><td align="right" style="font-size:20px;color:#496baa;font-weight:bold">'.$e($money($amount)).'</td></tr></table></div>';
        if($detailed&&$paid&&$pending===null){
            $html.='<p style="color:#23643d;font-weight:bold">Factura cobrada</p>';
            $text.="Factura cobrada\n";
        }
        foreach($filenames?:[$filename] as $attached){
            $html.='<div style="'.($detailed?'background:#fff;border:1px solid #dce5eb;':'background:#f1f6fa;').'margin:12px 0;padding:12px;border-radius:6px;color:#496baa"><strong>▤ '.$e($attached).'</strong><div style="font-size:12px;color:#687584">'.($draft?'PDF definitiu després de l’emissió':'Document adjunt').'</div></div>';
        $text.=($draft?"PDF definitiu després de l’emissió: ":"Adjunt: ").$attached."\n";
        }
        if($modern&&$pending!==null&&$pending!=='0.00'){
            $buttonStyle='display:inline-block;background-color:#285691;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;padding:13px 50px;border-radius:6px;text-align:center';
            if($url!==null){
                if(!preg_match('~^https://pay(?:-dev|-pre)?\.prisma\.cat/(?:factura/|api/invoice-payment/checkout\.php)#(?:ip1|mi2)\.[a-f0-9]{32}\.[1-9][0-9]{0,9}\.[a-f0-9]{64}$~D',$url))
                    throw new \InvalidArgumentException('Invalid secure invoice URL');
                $button='<a href="'.$e($url).'" style="'.$buttonStyle.'">Pagar amb targeta</a>';
                $text.="Pagament amb targeta: ".$url."\n";
            }else{
                $note=$draft?'Enllaç segur en el correu definitiu, si està disponible.':'Contacta amb Gestió per obtenir un enllaç específic de pagament.';
                $button=($draft?'<span style="'.$buttonStyle.'">Pagar amb targeta</span>':'').'<p style="font-size:12px;color:#687584">'.$e($note).'</p>';
                $text.=$note."\n";
            }
            $template=require dirname(__DIR__,2).'/templates/mail/uc004-payment-options-v7.php';
            $html.='<h3 style="color:#496baa;margin:20px 0 8px">Opcions de pagament</h3>'.strtr($template,[
                '[INVOICE_PAYMENT_BUTTON]'=>$button,'[INVOICE_NUMBER]'=>$e($number)]);
            $text.="Transferència o ingrés bancari: indica Factura ".$number.". Comprova l’import pendent abans de pagar.\n";
            foreach(self::BANKS as [$name,$iban,$beneficiary])$text.=$name."\n".$iban."\n".$beneficiary."\n";
            $text.="Conserva el justificant bancari fins que rebis la confirmació del pagament.\n";
        }elseif($pending!==null&&$pending!=='0.00'){
            $html.='<h3 style="color:#496baa;margin:20px 0 8px">Opcions de pagament</h3><div style="border:1px solid #dce5eb;border-radius:7px;padding:14px;text-align:center">'
                .'<div style="font-size:20px;color:#496baa">▣</div><strong>Opció 1. Pagament amb targeta</strong><p>Pots pagar a través de la pàgina segura de pagaments de PrisMa.</p>';
            if($url!==null){
                // Only the exact native secure invitation generated by PAY.
                if(!preg_match('~^https://pay(?:-dev|-pre)?\.prisma\.cat/(?:factura/|api/invoice-payment/checkout\.php)#(?:ip1|mi2)\.[a-f0-9]{32}\.[1-9][0-9]{0,9}\.[a-f0-9]{64}$~D',$url))
                    throw new \InvalidArgumentException('Invalid secure invoice URL');
                $html.='<a href="'.$e($url).'" style="display:block;color:white;text-decoration:none;background:#25558e;padding:12px;border-radius:5px;font-weight:bold">Pagar amb targeta</a>';
                $text.="Pagament amb targeta: ".$url."\n";
            }else{
                $note=$draft?'Enllaç segur si està autoritzat després de l’emissió.':'El pagament amb targeta requereix un enllaç específic autoritzat. Contacta amb Gestió per obtenir-lo.';
                if($draft)$html.='<div style="background:#25558e;color:#fff;padding:12px;border-radius:5px;font-weight:bold">Pagar amb targeta</div>';
                $html.='<p style="font-size:12px;color:#687584">'.$e($note).'</p>';$text.=$note."\n";
            }
            $html.='<p style="font-size:12px;color:#687584">Per autoritzar el pagament, és possible que el teu banc et demani una verificació addicional.</p>'
                .'<div style="border-top:1px solid #dce5eb;padding-top:14px"><div style="font-size:20px;color:#496baa">▥</div><strong>Opció 2. Transferència o ingrés bancari</strong>';
            $transfer='Indica clarament el concepte «'.($type==='Factures'?'Factures':'Factura').' '.$number.'» i verifica que l’import continua pendent abans de pagar. Si ja has iniciat un altre pagament o has fet una transferència, espera la confirmació de PrisMa.';
            $html.='<p>'.$e($transfer).'</p>';$text.="Transferència o ingrés bancari: ".$transfer."\n";
            foreach(self::BANKS as [$name,$iban,$beneficiary]){
                $html.='<p style="text-align:left;background:'.($detailed?'#fff':'#f1f6fa').';padding:12px;border-radius:5px"><strong>'.$e($name).'<br>'.$e($iban).'</strong><br>'.$e($beneficiary).'</p>';
                $text.=$name."\n".$iban."\n".$beneficiary."\n";
            }
            $html.='</div></div>';
        }
        $signature=OriginalPaymentMailTemplate::corporateSignatureHtml();
        $signatureText=OriginalPaymentMailTemplate::corporateSignatureText();
        if($modern||$detailed){
            // Intranet invoice dispatch is Gestió, not a WEB course notice.
            $signature=str_replace('Departament de Formació','Departament de Gestió',$signature);
            $signatureText=str_replace('Departament de Formació','Departament de Gestió',$signatureText);
        }
        $html.='<p>Si tens algun dubte, contacta amb Gestió.</p>'.$signature.'</td></tr></table></div>';
        $text.="\nSi tens algun dubte, contacta amb Gestió.\n\n".$signatureText;
        return ['subject'=>$subject,'text'=>$text,'html'=>$html];
    }

}

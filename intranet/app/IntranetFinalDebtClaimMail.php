<?php
declare(strict_types=1);

require_once __DIR__.'/Template.php';
require_once __DIR__.'/Date.php';

/** Original FINAL X messages. No DB, mail sender or payment URL. */
final class IntranetFinalDebtClaimMail
{
    public static function renderCancellation(string $destination,array $facts): array
    {
        if(!in_array($destination,['PRIMARY','RESGUARD','TUTOR','RESGUARD_TUTOR'],true))
            throw new DomainException('FINAL destination unavailable');
        $tutor=in_array($destination,['TUTOR','RESGUARD_TUTOR'],true);
        $archive=in_array($destination,['RESGUARD','RESGUARD_TUTOR'],true);
        $escape=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $name=self::label($facts['student']['NOM']??null);
        $surname=self::label($facts['student']['COGNOMS']??null);
        $title=self::label($facts['course']??null);
        $email=self::email($facts['email']??null);
        $original=new Date(self::label($facts['end']??null));
        $fields=['[DATAF]'=>$escape($original->getPronomEl()).'<strong>'.$escape($original->getDataLlarga()).'</strong>',
            '[TITOL]'=>$escape($title),'[NOM_ALUMNE]'=>$escape($name),'[COG_ALUMNE]'=>$escape($surname)];
        $template=new Template();
        if($tutor){
            $contact=$facts['tutor']??null;
            $replyName=self::label($contact['name']??null);
            $reply=self::email($contact['email']??null);
            $fields+=['[AULA]'=>$escape(self::label($facts['group']??null)),'[NOM_TUTOR]'=>$escape($replyName)];
            $subject="Baixa de l'alumne: ".$name.' '.$surname.' al curs '.$title;
            $body=$template->getTemplate_LastClaimPayNoApproveTut();
        }else{
            $replyName=$name.' '.$surname;
            $reply=$email;
            $paid=$facts['paid']??null;
            if(!is_string($paid)||!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',$paid))
                throw new DomainException('FINAL original amount unavailable');
            $fields+=['[CORREU_ALUMNE]'=>$escape($email)];
            $subject='Baixa del curs '.$title;
            if (preg_match('/[1-9]/',$paid)) {
                $subject.=' i reserva de l’import';
                $fields+=['[PAGAMENT]'=>$escape($paid)];
                $body=$template->getTemplate_LastClaimPayNoApproveAlumnPay();
            } else {
                $fee=$facts['fee']??null;
                if(!is_string($fee)||!preg_match('/^[0-9]{1,10}(?:[.,][0-9]{1,2})?$/D',$fee))
                    throw new DomainException('FINAL original tariff unavailable');
                $fields+=['[DESPESES_GESTIO]'=>$escape($fee)];
                $body=$template->getTemplate_LastClaimPayNoApproveAlumnPayNothing();
            }
        }
        if($archive){
            // Durable occurrence time, not a different subject on each retry.
            $stamp=new DateTimeImmutable(self::label($facts['occurred_at']??null),new DateTimeZone('Europe/Madrid'));
            $subject.=' '.$stamp->format('d/m/Y H:i');
        }
        $html=strtr($body,$fields);
        if(preg_match('/\\[[A-Z_]+\\]/',$html)) throw new DomainException('FINAL unresolved template variable');
        return ['to'=>$archive?self::email($facts['archive']??null):$reply,
            'to_name'=>$archive?'PrisMa Gestió':$replyName,'reply_to'=>$reply,'reply_to_name'=>$replyName,
            'subject'=>$subject,'html'=>$html,'text'=>trim(html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')),
            'attachments'=>[],'archive_payment_copy'=>false];
    }

    /** Original approved student, tutor or responsible payer, only with the
     * current PAY-provided URL. No URL construction occurs here. */
    public static function renderApproved(string $destination,array $facts): array
    {
        if(!in_array($destination,['PRIMARY','RESGUARD','TUTOR','RESGUARD_TUTOR'],true))
            throw new DomainException('FINAL destination unavailable');
        $tutor=in_array($destination,['TUTOR','RESGUARD_TUTOR'],true);
        $archive=in_array($destination,['RESGUARD','RESGUARD_TUTOR'],true);
        $escape=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $name=self::label($facts['student']['NOM']??null);$surname=self::label($facts['student']['COGNOMS']??null);
        $title=self::label($facts['course']??null);$date=new Date(self::label($facts['end']??null));
        $fields=['[DATAF]'=>$escape($date->getPronomEl()).'<strong>'.$escape($date->getDataLlarga()).'</strong>',
            '[TITOL]'=>$escape($title),'[NOM_ALUMNE]'=>$escape($name),'[COG_ALUMNE]'=>$escape($surname)];
        $template=new Template();
        if($tutor){
            if(!in_array($facts['payer_type']??null,['INDIVIDUAL','PACK'],true)) throw new DomainException('FINAL tutor not applicable');
            $contact=$facts['tutor']??null;
            $subject="Suspensió de l’accés de l'alumne ".$name.' '.$surname.' al curs '.$title;
            $fields+=['[AULA]'=>$escape(self::label($facts['group']??null)),
                '[NOM_TUTOR]'=>$escape(self::label($contact['name']??null))];
            $body=$template->getTemplate_LastClaimPayApproveTut();
        }else{
            $type=$facts['payer_type']??null;
            $url=self::label($facts['url']??null);
            // The upstream invitation policy is sole issuer. No URL from
            // HTTP, legacy CBC or a new payment authorization is accepted.
            $scope=$facts['payment_scope']??null;
            if($type==='GROUP'||$scope==='GRUP'){
                if(!in_array($type,['GROUP','ENTITY'],true)||($scope!==null&&$scope!=='GRUP')||!preg_match('~^https://pay-dev[.]prisma[.]cat/pagaments/gp[45][.]GRUP[.][1-9][0-9]*[.][A-Za-z0-9_-]+$~D',$url))
                    throw new DomainException('FINAL authorized group invitation unavailable');
            }elseif($scope==='PACK'){
                // The original recipient/template is the student, but the
                // purchased courses have one native, versioned PACK URL.
                if(!in_array($type,['PACK','ENTITY'],true)||!preg_match('~^https://pay-dev[.]prisma[.]cat/pagaments/gp[45][.]PACK[.][1-9][0-9]*[.][A-Za-z0-9_-]+$~D',$url))
                    throw new DomainException('FINAL authorized PACK invitation unavailable');
            }elseif($scope===null&&in_array($type,['INDIVIDUAL','ENTITY'],true)){
                $order=$facts['idpag']??null;
                if(!is_int($order)||$order<=0
                    ||!preg_match('~^https://pay-dev[.]prisma[.]cat/pagament/#(?:(?:ci2|cp2)[.]'.$order.'[.][a-f0-9]{64}|(?:ci3|cp3)[.][A-Za-z0-9_-]{39,380})$~D',$url))
                    throw new DomainException('FINAL authorized original course invitation unavailable');
            }else throw new DomainException('FINAL payer unavailable');
            $fields+=['[URL_PAGAMENT]'=>$escape($url)];
            if(in_array($type,['INDIVIDUAL','PACK'],true)){
                $contact=['name'=>$name.' '.$surname,'email'=>self::email($facts['email']??null)];
                $fields+=['[CORREU_ALUMNE]'=>$escape($contact['email'])];
                $subject='Pagament pendent per a la tramitació del certificat del curs '.$title;
                $body=$template->getTemplate_LastClaimPayApproveAlumn();
            }else{
                $contact=$facts['responsible']??null;
                $subject='Pagament pendent del curs '.$title;
                $fields+=['[NOM_RESPONSABLE]'=>$escape(self::label($contact['greeting']??$contact['name']??null))];
                $body=$template->getTemplate_LastClaimPay_Responsable();
            }
        }
        $reply=self::email($contact['email']??null);$replyName=self::label($contact['name']??null);
        if($archive){
            $stamp=new DateTimeImmutable(self::label($facts['occurred_at']??null),new DateTimeZone('Europe/Madrid'));
            $subject.=' '.$stamp->format('d/m/Y H:i');
        }
        $html=strtr($body,$fields);
        if(preg_match('/\[[A-Z_]+\]/',$html)) throw new DomainException('FINAL unresolved template variable');
        return ['to'=>$archive?self::email($facts['archive']??null):$reply,
            'to_name'=>$archive?'PrisMa Gestió':$replyName,'reply_to'=>$reply,'reply_to_name'=>$replyName,
            'subject'=>$subject,'html'=>$html,'text'=>trim(html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')),
            'attachments'=>[],'archive_payment_copy'=>false];
    }

    private static function label(mixed $value): string
    {
        if(!is_string($value)||trim($value)===''||preg_match('/[[:cntrl:]]/',$value))
            throw new DomainException('FINAL message value unavailable');
        return trim($value);
    }

    private static function email(mixed $value): string
    {
        $value=self::label($value);
        if(!filter_var($value,FILTER_VALIDATE_EMAIL)||strpbrk($value,"\r\n\0")!==false)
            throw new DomainException('FINAL message recipient unavailable');
        return $value;
    }
}

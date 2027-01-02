<?php
declare(strict_types=1);

require_once __DIR__.'/Template.php';

/** UC-012 FIRST / COURSE_END / DEFAULTER, owned by the INTRA legacy-writer boundary.
 * Only render. No SMTP, claim, academic mutation, or automatic requeue.
 * The existing claim owner must supply freshly verified committed facts and
 * the scoped payment invitation after claimNotificationDelivery.
 */
final class IntranetDebtClaimReminderMail extends Template
{
    /** No bearer token in the preview. Same template and facts as prepare. */
    public function preview(string $stage,array $facts): array
    {
        return $this->render($stage,$facts,null);
    }

    /** The caller must independently verify payer identity, active debt and
     * source facts; payer_key_hash is an identity hash, NOT an email hash.
     * Only the original, committed UC012 envelope may be rendered for delivery.
     */
    public function prepare(array $row,array $case,array $event,array $facts,string $url,bool $acceptedCopy = false): array
    {
        $stage=$this->validateEnvelope($row,$case,$event,$facts,$acceptedCopy?'SENT':'SENDING',$acceptedCopy);
        $shared=$facts['shared_source']??null;
        $valid=$stage==='DEFAULTER' && ($facts['transitional_invitation']??null)===true
            ? preg_match('!^https://pay-dev[.]prisma[.]cat/api/debt-claims/payment-link[.]php#dc1[.][a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}[.][a-f0-9]{64}$!D',$url)
            : ($stage==='DEFAULTER' && in_array($shared,['PACK','GRUP'],true)
            ? preg_match('!^https://pay-dev[.]prisma[.]cat/pagaments/gp[45][.]'.$shared.'[.][1-9][0-9]*[.][A-Za-z0-9_-]+$!D',$url)
            : preg_match('!^https://pay-dev[.]prisma[.]cat/pagament/#(?:(?:ci2|cp2)[.][1-9][0-9]*[.][a-f0-9]{64}|(?:ci3|cp3)[.][A-Za-z0-9_-]{39,380})$!D',$url));
        if (!$valid || !filter_var($url,FILTER_VALIDATE_URL)) throw new DomainException('Review reminder invitation');
        return $this->render($stage,$facts,$url);
    }

    /** Preview on the genuine PENDING row. A token never leaves preview. */
    public function previewCommitted(array $row,array $case,array $event,array $facts): array
    {
        $stage=$this->validateEnvelope($row,$case,$event,$facts,'PENDING');
        return $this->render($stage,$facts,null);
    }

    private function validateEnvelope(array $row,array $case,array $event,array $facts,string $status,bool $acceptedCopy = false): string
    {
        if (getenv('SIF_ENV')!=='development') throw new DomainException('DEV reminder only');
        $payload=json_decode($row['PAYLOAD_JSON']??'',true,16,JSON_THROW_ON_ERROR);
        $stage=$payload['stage']??null;
        $eventPayload=json_decode($event['PAYLOAD_JSON']??'',true,16,JSON_THROW_ON_ERROR);
        $payer=$case['PAYER_KEY_HASH']??null;
        $eventUuid=$event['UUID_EVENT']??null;
        if (!is_string($stage) || !is_string($eventUuid) || !is_string($payer)
            || !preg_match('/^[a-f0-9]{64}$/D',$payer) || ($facts['payer_key_hash']??null)!==$payer
            || ($case['STATE']??null)!=='OPEN' || ($event['RESULT']??null)!==($acceptedCopy?'APPLIED':'REQUESTED')
            || ($acceptedCopy && $stage!=='DEFAULTER')
            || ($event['EVENT_TYPE']??null)!=='NOTICE' || ($event['STAGE']??null)!==$stage || ($case['UUID_CASE']??null)!==($event['UUID_CASE']??null)
            || ($payload['uuid_case']??null)!==($case['UUID_CASE']??null) || ($payload['uuid_event']??null)!==$eventUuid
            || ($row['TEMPLATE_CODE']??null)!=='UC012_DEBT_CLAIM_'.$stage || ($row['TEMPLATE_VERSION']??null)!=='v1'
            || ($row['STATUS']??null)!==$status || ($row['IDEMPOTENCY_KEY']??null)!=='NOTIFY|UC012|'.$eventUuid
            || ($row['RECIPIENT_HASH']??null)!==$payer || ($row['RECIPIENT_TYPE']??null)!==($case['PAYER_TYPE']??null)
            || ($row['CORRELATION_ID']??null)!==($case['CORRELATION_ID']??null)
            || ($payload['source_id']??null)!==($case['SOURCE_ID']??null)
            || ($payload['source_type']??null)!==($case['SOURCE_TYPE']??null)
            || ($facts['source_id']??null)!==($payload['source_id']??null)
            || ($facts['source_type']??null)!==($payload['source_type']??null)
            || ($facts['active_debt_verified']??null)!==true || ($facts['recipient_verified']??null)!==true
            || ($payload['source_type']??null)!=='LEGACY_INSCRIPTION'
            || ($eventPayload['source_id']??null)!==($payload['source_id']??null)
            || ($eventPayload['source_type']??null)!==($payload['source_type']??null)
            || ($eventPayload['stage']??null)!==$stage || ($eventPayload['enrollment_state']??null)!==($stage==='DEFAULTER'?'M':'1')
            || ($facts['course_date']??null)!==substr((string)($eventPayload[$stage==='FIRST'?'course_start_at':'course_end_at']??''),0,10)
            || ($eventPayload['extension_active']??null)!==false
            || ($eventPayload['pending_amount']??null)!==($facts['pending_decimal']??null)) throw new DomainException('Review reminder');
        if ($stage==='DEFAULTER' && (($eventPayload['reason_code']??null)!==($facts['reason_code']??null)
            || ($payload['reason_code']??null)!==($facts['reason_code']??null))) throw new DomainException('Review defaulter category');
        return $stage;
    }

    private function render(string $stage,array $facts,?string $url): array
    {
        if (!in_array($stage,['FIRST','COURSE_END','DEFAULTER'],true)) throw new DomainException('Unsupported reminder stage');
        foreach (['name','course','email','pending_decimal','course_date'] as $field) {
            $value=$facts[$field]??null;
            if (!is_string($value) || trim($value)==='' || strlen($value)>500 || preg_match('/[[:cntrl:]]/',$value)) {
                throw new DomainException('Invalid reminder fact');
            }
        }
        if (!filter_var($facts['email'],FILTER_VALIDATE_EMAIL) || !is_bool($facts['third_payer']??null)
            || !preg_match('/^(0|[1-9][0-9]{0,9})[.]([0-9]{2})$/D',$facts['pending_decimal'],$money)
            || $facts['pending_decimal']==='0.00'
            || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$facts['course_date'],$day)
            || !checkdate((int)$day[2],(int)$day[3],(int)$day[1])) throw new DomainException('Invalid reminder amount or date');
        if ($stage==='DEFAULTER') return $this->renderDefaulter($facts,$url,$money,$day);
        $subject=($stage==='FIRST'?'Recordatori de pagament de la inscripció del curs ':'Recordatori pagament pendent. ').$facts['course'];
        $date=$day[3].'/'.$day[2].'/'.$day[1];
        $amount=$money[1].','.$money[2].' €';
        $name=$facts['name'];$course=$facts['course'];$email=$facts['email'];$thirdPayer=$facts['third_payer'];
        include IntranetPrivateTemplatePath::resolve('templates/facturacio/recordatoris/missatge.php');
        $html=nl2br(htmlspecialchars($missatge,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
        if ($url!==null) {
            $safe=htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            $html=str_replace($safe,'<a href="'.$safe.'">'.$safe.'</a>',$html);
        }
        return ['preview'=>$url===null,'to'=>$email,'subject'=>$subject,'text'=>$missatge,
            'html'=>'<p>'.$html.'</p>','attachments'=>[]];
    }
    /** Reuse the original three private templates, with escaped substitutions.
     * A delegated contact receives the responsible-person wording, never a
     * student's certificate promise. A successful receipt is not a certificate. */
    private function renderDefaulter(array $facts,?string $url,array $money,array $day): array
    {
        $reason=$facts['reason_code']??null;
        $template=match($reason) {
            'DEFAULTER_ENTITY'=>'responsable-grup-entitat.php',
            'DEFAULTER_STUDENT_NO_CERT'=>'alumnes-sense-certificat.php',
            'DEFAULTER_STUDENT_CERT'=>'deutes-antics.php',
            default=>throw new DomainException('Invalid defaulter category'),
        };
        if ($reason==='DEFAULTER_ENTITY' && !$facts['third_payer']) throw new DomainException('Entity payer missing');
        if ($facts['third_payer']) $template='responsable-grup-entitat.php';
        foreach (['student_name','student_surname','student_email'] as $key) {
            if (!is_string($facts[$key]??null) || strlen($facts[$key])>500 || preg_match('/[[:cntrl:]]/',$facts[$key]))
                throw new DomainException('Invalid student data');
        }
        if (!filter_var($facts['student_email'],FILTER_VALIDATE_EMAIL)) throw new DomainException('Invalid student email');
        $subject=($reason==='DEFAULTER_STUDENT_NO_CERT' && !$facts['third_payer']
            ? 'Pagament pendent per a la tramitació del certificat del curs ' : 'Pagament pendent del curs ').$facts['course'];
        $escape=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $missatge=match($template) {
            'responsable-grup-entitat.php'=>$this->getTemplate_RespEntity_EntityClaimPayDefaulter(),
            'alumnes-sense-certificat.php'=>$this->getTemplate_AlumnNoCertClaimPayDefaulter(),
            'deutes-antics.php'=>$this->getTemplate_AlumnCertClaimPayDefaulter(),
        };
        $link=$url??'Enllaç disponible només després de confirmar l’avís.';
        // Preserve the template but do not output an inert/bearer link in preview.
        if ($url===null) $missatge=preg_replace("~<a href='\[URL_PAGAMENT\]'[^>]*>\[URL_PAGAMENT\]</a>~",
            '[URL_PAGAMENT]',$missatge);
        $html=strtr($missatge,[
            '[NOM_RESPONSABLE]'=>$escape($facts['name']),
            '[NOM_ALUMNE]'=>$escape($facts['student_name']),
            '[COG_ALUMNE]'=>$escape($facts['student_surname']),
            '[CORREU_ALUMNE]'=>$escape($facts['student_email']),
            '[TITOL]'=>$escape($facts['course']),
            '[DATAF]'=>$day[3].'/'.$day[2].'/'.$day[1],
            '[URL_PAGAMENT]'=>$escape($link),
        ]);
        $html='<p>Import pendent de la inscripció: '.$money[1].','.$money[2].' €.</p>'.$html
            .'<p>Departament de Gestió de PrisMa</p>';
        $text=html_entity_decode(strip_tags(str_replace('</p>',"</p>\n\n",$html)),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return ['preview'=>$url===null,'to'=>$facts['email'],'subject'=>$subject,'text'=>trim($text),'html'=>$html,'attachments'=>[]];
    }

}

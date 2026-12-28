<?php
declare(strict_types=1);

/** UC007 selection and UC005 immutable approved proposal. No browser
 * approval UUID, fingerprint, or correction payload reaches the terminal. */
final class ManualWorkspaceRectificationSession
{
    private const SLOT='_manual_workspace_rectification';
    private const SEARCH='_manual_workspace_rectification_search';
    private const RESULT='_manual_workspace_rectification_result';

    public static function search(array &$s,string $actor,array $items):void
    {
        $ids=[];foreach($items as $item)if(self::uuid($item['uuid_factura']??null))$ids[]=$item['uuid_factura'];
        $s[self::SEARCH]=['actor'=>$actor,'ids'=>$ids,'at'=>time()];
    }
    public static function selected(array $s,string $actor,mixed $uuid):string
    {
        $e=$s[self::SEARCH]??null;
        if(!self::uuid($uuid)||!is_array($e)||$e['actor']!==$actor||time()-$e['at']>900
            ||!in_array($uuid,$e['ids'],true))throw new RuntimeException('Torna a cercar la factura original',409);
        return $uuid;
    }
    /** Only the actor-bound SIF journal can restore an approvable
     * proposal. Draft-only and stale responses cannot grant a write. */
    public static function proposalPreview(string $uuid,array $proposal,bool $recovered=false):array
    {
        $preview=$recovered?($proposal['preview']??null):$proposal;
        if(!is_array($preview)||!is_array($preview['billing']??null)
            ||!is_array($preview['totals']??null)||!is_array($preview['lines']??null))
            throw new RuntimeException('Proposta rectificativa no verificable',409);
        $write=getenv('INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED')==='1'
            &&(!$recovered||($proposal['workspace_execution_available']??false)===true)
            &&($proposal['state']??null)==='PROPOSED'&&self::uuid($proposal['proposal_uuid']??null);
        return ['ok'=>true,'status'=>'RECTIFICATION_RECIPIENT_PREVIEW','uuid_factura'=>$uuid,
            'billing'=>$preview['billing'],'totals'=>$preview['totals'],'lines'=>$preview['lines'],
            'member_effect'=>$preview['member_effect']??null,'specialist_line_effect'=>$preview['specialist_line_effect']??null,
            'mail_previews'=>$preview['mail_previews']??null,'draft_pdf_available'=>$preview['draft_pdf_available']??false,
            'draft_pdf_base64'=>$preview['draft_pdf_base64']??null,'proposal_uuid'=>$write?$proposal['proposal_uuid']:null,
            'recovered_proposal'=>$recovered];
    }

    public static function prepare(array &$s,string $actor,string $uuid,array $context,array $preview):?string
    {
        self::selected($s,$actor,$uuid);
        if(self::pending($s,$actor)!==null)return null;
        if(($preview['workspace_execution_available']??null)!==true||getenv('INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED')!=='1')return null;
        $event=$context['decision_event_uuid']??null;$finger=$preview['fingerprint']??null;
        if(($context['state']??null)!=='APPROVED'||isset($context['execution'])||!self::uuid($event)
            ||!is_array($context['correction']??null)||($preview['uuid_factura_rectificada']??null)!==$uuid
            ||!is_string($finger)||!preg_match('/^[a-f0-9]{64}$/D',$finger))
            throw new RuntimeException('Proposta rectificativa no vàlida',409);
        $choices=[];
        foreach(['GESTIO','CONTACT'] as $destination){
            $hash=$preview['mail_previews'][$destination]['fingerprint']??null;
            if(is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash))$choices[$destination]=$hash;
        }
        if(!isset($choices['GESTIO']))throw new RuntimeException('Falta la previsualització del correu rectificatiu',409);
        $s[self::SLOT]=['actor'=>$actor,'original'=>$uuid,'decision'=>$event,'correction'=>$context['correction'],
            'fingerprint'=>$finger,'mail_choices'=>$choices,'state'=>'PREPARED','at'=>time()];
        return $event;
    }
    public static function reserve(array &$s,string $actor,string $event,?string $destination=null):array
    {
        $e=$s[self::SLOT]??null;
        if(getenv('INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED')!=='1'||!is_array($e)
            ||$e['actor']!==$actor||$e['decision']!==$event||$e['state']!=='PREPARED'||time()-$e['at']>900)
            throw new RuntimeException('La proposta ha canviat o ja s’ha enviat',409);
        self::selected($s,$actor,$e['original']);
        $mail=$e['mail_choices'][$destination??'']??null;
        if(!is_string($mail))throw new RuntimeException('Selecciona el destinatari del correu rectificatiu',409);
        $s[self::SLOT]['state']='DISPATCHED';unset($s[self::SLOT]['correction'],$s[self::SLOT]['fingerprint'],$s[self::SLOT]['mail_choices']);
        return ['action'=>'confirm','uuid_factura'=>$e['original'],'correction'=>$e['correction'],
            'classification_event_uuid'=>$event,'expected_fingerprint'=>$e['fingerprint'],
            'delivery'=>['destination'=>$destination,'fingerprint'=>$mail]];
    }
    public static function pending(array $s,string $actor):?array
    {
        $e=$s[self::SLOT]??null;
        return is_array($e)&&$e['actor']===$actor&&$e['state']==='DISPATCHED'
            ?['original'=>$e['original'],'decision'=>$e['decision']]:null;
    }
    public static function reconcile(array &$s,string $actor,array $context):void
    {
        $p=self::pending($s,$actor);$x=$context['execution']??null;
        if($p!==null&&($context['decision_event_uuid']??null)===$p['decision']
            &&is_array($x)&&($x['decision_event_uuid']??null)===$p['decision']
            &&in_array($x['result']??null,['SUCCEEDED','REUSED'],true)&&self::uuid($x['uuid_factura_rectificativa']??null)
            &&($context['workspace_result']['uuid_factura']??null)===$x['uuid_factura_rectificativa'])
            unset($s[self::SLOT]);
    }
    /** Render only the exact committed rectification family proved by PAY.
     * The same function is used for the initial ACK and read-only refresh. */
    public static function committedResult(array $context,?string $decision=null,?string $issued=null):array
    {
        $event=$context['decision_event_uuid']??null;$x=$context['execution']??null;
        $info=$context['workspace_result']??null;
        $invoice=$x['uuid_factura_rectificativa']??null;
        if(($context['state']??null)!=='APPROVED'||!self::uuid($event)
            ||($decision!==null&&$event!==$decision)||!is_array($x)
            ||($x['decision_event_uuid']??null)!==$event
            ||!in_array($x['result']??null,['SUCCEEDED','REUSED'],true)||!self::uuid($invoice)
            ||($issued!==null&&$invoice!==$issued)
            ||!is_array($info)||($info['uuid_factura']??null)!==$invoice)
            throw new RuntimeException('Resultat rectificatiu no verificable',409);
        $result=['ok'=>true,'status'=>'RECTIFICATION_COMMITTED','uuid_factura'=>$invoice,
            'command_id'=>$event,'payment_registered'=>false,'can_repeat'=>false];
        foreach(['num_visible','total','document_status','pdf_document_id'] as $field)
            $result[$field]=$info[$field]??null;
        return $result;
    }

    /** Keep the last confirmed result separate from the write journal.
     * A completed command never becomes PREPARED again during refresh. */
    public static function rememberResult(array &$s,string $actor,string $original,array $result):void
    {
        if(!self::uuid($original)||!self::uuid($result['command_id']??null)
            ||!self::uuid($result['uuid_factura']??null)||($result['status']??null)!=='RECTIFICATION_COMMITTED'
            ||($result['can_repeat']??null)!==false)
            throw new RuntimeException('Resultat rectificatiu no verificable',409);
        $s[self::RESULT]=['actor'=>$actor,'original'=>$original,'decision'=>$result['command_id'],
            'issued'=>$result['uuid_factura'],'at'=>time()];
    }

    public static function resultScope(array $s,string $actor,mixed $event):array
    {
        $e=$s[self::RESULT]??null;
        if(!self::uuid($event)||!is_array($e)||($e['actor']??null)!==$actor
            ||($e['decision']??null)!==$event||!self::uuid($e['original']??null)||!self::uuid($e['issued']??null)
            ||time()-(int)($e['at']??0)>1800)
            throw new RuntimeException('Torna a consultar el resultat de la rectificativa original',409);
        return ['original'=>$e['original'],'decision'=>$e['decision'],'issued'=>$e['issued']];
    }
    public static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}
}

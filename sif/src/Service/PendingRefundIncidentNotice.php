<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** FAC-044 template. UC028 receipts remain separate. */
final class PendingRefundIncidentNotice
{
    public function __construct(public readonly bool $management=false) {}
    public const MANAGEMENT='REFUND_MANAGEMENT_EMAIL';
    public const MANAGEMENT_INTERNAL='REFUND_MANAGEMENT_INTRA';
    public const TEMPLATE = 'REFUND_INCIDENT_EMAIL';
    public const INTERNAL = 'REFUND_INCIDENT_INTRA';
    public const CASE_INTERNAL = 'REFUND_CASE_INTRA';
    public const RESOLUTION_INTERNAL = 'REFUND_RESOLUTION_INTRA';
    public const TRANSFER_INTERNAL = 'REFUND_TRANSFER_INTRA';
    public const VERSION = 'FAC044-v1';

    public static function source(\PDO $db, array $row, bool $internal, bool $deferPending=false): ?array
    {
        $p=json_decode($row['PAYLOAD_JSON'],true,8,JSON_THROW_ON_ERROR);
        $id=$p['case_id']??null;
        $version=$p['version']??null;
        $target=$p['target']??null;
        $paid=$row['TEMPLATE_CODE']===($internal?self::MANAGEMENT_INTERNAL:self::MANAGEMENT);
        $initial=$internal && $row['TEMPLATE_CODE']===self::CASE_INTERNAL;
        $resolution=$internal && $row['TEMPLATE_CODE']===self::RESOLUTION_INTERNAL;
        $transfer=$internal && $row['TEMPLATE_CODE']===self::TRANSFER_INTERNAL;
        $targets=$paid?PendingRefundCases::MANAGEMENT_TARGETS:PendingRefundCases::INCIDENT_TARGETS;
        if (!is_array($p) || count($p)!==3 || !is_string($id) || !is_int($version) || ($initial?$version!==1:$version<2)
            || !is_string($target) || !isset($targets[$target])
            || ($target==='intranet')!==$internal
            || (!$paid && !$initial && !$resolution && !$transfer && $row['TEMPLATE_CODE']!==($internal?self::INTERNAL:self::TEMPLATE))
            || $row['TEMPLATE_VERSION']!==self::VERSION || $row['RECIPIENT_TYPE']!=='REFUND_OPERATOR'
            || $row['CORRELATION_ID']!==$id || isset($row['UUID_PAYMENT']) || isset($row['UUID_FACTURA'])
            || !hash_equals(hash('sha256',"FAC044|$id|$version|$target"),$row['IDEMPOTENCY_KEY'])
            || !hash_equals(hash('sha256',$targets[$target]),$row['RECIPIENT_HASH'])) {
            throw new \DomainException('Invalid incident envelope');
        }
        $event=($initial || $resolution || $transfer)?RefundRegistrationSql::one($db,
            "SELECT e.case_id,e.version,e.created_at,e.action_name
             FROM pending_refund_event e JOIN pending_refund_case c ON e.case_id=c.case_id
             WHERE e.case_id=? AND e.version=? AND ".($initial
                ?"e.action_name IN ('decision','authorized','fiscal_review')":($transfer
                    ?"e.action_name IN ('transfer_pending','transfer_confirmed')":"e.action_name='resolve'")),[$id,$version])
            :($paid?RefundRegistrationSql::one($db,
            "SELECT e.case_id,e.version,e.created_at,e.actor_name,e.reason,e.action_name,c.display_json,s.cents
             FROM pending_refund_event e JOIN pending_refund_case c ON e.case_id=c.case_id
             JOIN pending_refund_settlement s ON s.case_id=e.case_id AND s.version=e.version
             WHERE e.case_id=? AND e.version=? AND e.action_name IN ('PARTIAL','COMPLETED') AND s.cents>0
               AND EXISTS (SELECT 1 FROM pending_refund_access a WHERE a.case_id=e.case_id
                   AND a.actor_id=e.actor_id AND a.can_manage=1)",[$id,$version])
            :RefundRegistrationSql::one($db,
            "SELECT e.case_id,e.version,e.created_at,e.actor_name,e.reason,e.action_name,c.display_json,c.reserved_cents
             FROM pending_refund_event e JOIN pending_refund_case c ON e.case_id=c.case_id
             WHERE e.case_id=? AND e.version=? AND e.action_name='incident'
               AND c.version=e.version AND c.state='REVIEW'
               AND EXISTS (SELECT 1 FROM pending_refund_access a WHERE a.case_id=e.case_id
                   AND a.actor_id=e.actor_id AND a.can_manage=1)",[$id,$version]));
        if (!$event) throw new \DomainException('Incident no longer current');
        if ($paid && $internal) {
            // Keep the original outbox UUID and exact idempotency key. The
            // registered-return email remains separate; the internal notice
            // is delivered only when the original WEB projection is confirmed.
            $projection=(new PendingRefundCases($db))->settlementNoticeStatus($id,$version,$event['action_name']);
            if ($projection==='PENDING' && $deferPending) return null;
            if ($projection!=='ACKNOWLEDGED') throw new \DomainException('Refund projection not acknowledged');
        }
        return [$event,$target];
    }

    public function prepare(\PDO $db, array $row): array
    {
        if ($db->inTransaction()) throw new \LogicException('Committed incident required');
        if (($row['TEMPLATE_CODE']??null)!==($this->management?self::MANAGEMENT:self::TEMPLATE)) {
            throw new \DomainException('Wrong refund notice template');
        }
        [$event,$target]=self::source($db,$row,false);
        return self::render($event,$target);
    }

    public static function render(array $event,string $target): array
    {
        $action=$event['action_name']??null;
        $paid=in_array($action,['PARTIAL','COMPLETED'],true);
        $targets=$paid?PendingRefundCases::MANAGEMENT_TARGETS:PendingRefundCases::INCIDENT_TARGETS;
        if ((!$paid && $action!=='incident') || $target==='intranet' || !isset($targets[$target])) {
            throw new \DomainException('Invalid mail target or event');
        }
        $data=json_decode($event['display_json'],true,12,JSON_THROW_ON_ERROR);
        $ref=$data['reference']??null;
        foreach ([$ref,$data['student']??null,$data['course']??null,$event['actor_name']??null,$event['created_at']??null] as $value) {
            if (!is_string($value) || trim($value)==='' || strlen($value)>500 || preg_match('/[[:cntrl:]]/',$value)) {
                throw new \DomainException('Invalid refund notice facts');
            }
        }
        if (!is_string($event['reason']??null) || trim($event['reason'])==='' || str_contains($event['reason'],"\0")
            || !is_string($event['case_id']??null) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$event['case_id'])
            || strlen($ref)>100) throw new \DomainException('Invalid refund notice identity');
        $raw=$event[$paid?'cents':'reserved_cents']??null;
        $cents=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>$paid?1:0,'max_range'=>999999999999]]);
        if ((!is_int($raw) && !is_string($raw)) || $cents===false) throw new \DomainException('Invalid refund amount');
        $amount=intdiv($cents,100).','.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT).' €';
        $url='https://intranet-dev.prisma.cat/gestio/devolucions/#cas/'.rawurlencode($event['case_id']);
        $text="Hola,\n\nS’ha comunicat una incidència en una devolució pendent.\n\n"
            ."Expedient: $ref\nAlumne: ".$data['student']."\nCurs: ".$data['course']
            ."\nImport reservat: $amount\nComunicada per: ".$event['actor_name']
            ."\nData: ".$event['created_at']."\n\nMotiu i observacions\n".$event['reason']
            ."\n\nL’import continua reservat. Consulta l’expedient a la intranet.\n";
        $subject='PrisMa · Incidència en una devolució · '.$ref;
        if ($paid) {
            $student=trim((string)$data['student']);
            if ($student==='' || preg_match('/[[:cntrl:]]/',$student) || $cents<1) throw new \DomainException();
            $kind=$event['action_name']==='PARTIAL'?'Retorn parcial registrat':'Retorn complet registrat';
            $subject="PrisMa · $kind · $student · $amount";
            $text="Hola,\n\n$kind\nExpedient: $ref\nAlumne: $student\nCurs: ".$data['course']
                ."\nImport d’aquest retorn: $amount\nRegistrat per: ".$event['actor_name']
                ."\nData: ".$event['created_at']."\nDetall: ".$event['reason']."\n\nConsulta la confirmació de la projecció WEB i el tancament de l’expedient a Gestió de devolucions.\n";
        }
        $html='<html lang="ca"><body><p>'.nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'))
            .'</p><p><a href="'.$url.'">Consultar l’expedient</a></p><p>PrisMa</p></body></html>';
        return ['ready'=>true,'to'=>$targets[$target],
            'subject'=>$subject,
            'text'=>$text.$url."\n\nPrisMa",'html'=>$html,'attachments'=>[]];
    }
}

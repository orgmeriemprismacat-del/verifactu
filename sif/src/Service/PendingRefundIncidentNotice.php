<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** FAC-044 template. UC028 receipts remain separate. */
final class PendingRefundIncidentNotice
{
    public const TEMPLATE = 'REFUND_INCIDENT_EMAIL';
    public const INTERNAL = 'REFUND_INCIDENT_INTRA';
    public const VERSION = 'FAC044-v1';

    public static function source(\PDO $db, array $row, bool $internal): array
    {
        $p=json_decode($row['PAYLOAD_JSON'],true,8,JSON_THROW_ON_ERROR);
        $id=$p['case_id']??null;
        $version=$p['version']??null;
        $target=$p['target']??null;
        if (!is_array($p) || count($p)!==3 || !is_string($id) || !is_int($version) || $version<2
            || !is_string($target) || !isset(PendingRefundCases::INCIDENT_TARGETS[$target])
            || ($target==='intranet')!==$internal
            || $row['TEMPLATE_CODE']!==($internal?self::INTERNAL:self::TEMPLATE)
            || $row['TEMPLATE_VERSION']!==self::VERSION || $row['RECIPIENT_TYPE']!=='REFUND_OPERATOR'
            || $row['CORRELATION_ID']!==$id || isset($row['UUID_PAYMENT']) || isset($row['UUID_FACTURA'])
            || !hash_equals(hash('sha256',"FAC044|$id|$version|$target"),$row['IDEMPOTENCY_KEY'])
            || !hash_equals(hash('sha256',PendingRefundCases::INCIDENT_TARGETS[$target]),$row['RECIPIENT_HASH'])) {
            throw new \DomainException('Invalid incident envelope');
        }
        $event=RefundRegistrationSql::one($db,
            "SELECT e.case_id,e.version,e.created_at,e.actor_name,e.reason,c.display_json,c.reserved_cents
             FROM pending_refund_event e JOIN pending_refund_case c ON e.case_id=c.case_id
             WHERE e.case_id=? AND e.version=? AND e.action_name='incident'
               AND c.version=e.version AND c.state='REVIEW'
               AND EXISTS (SELECT 1 FROM pending_refund_access a WHERE a.case_id=e.case_id
                   AND a.actor_id=e.actor_id AND a.can_manage=1)",[$id,$version]);
        if (!$event) throw new \DomainException('Incident no longer current');
        return [$event,$target];
    }

    public function prepare(\PDO $db, array $row): array
    {
        if ($db->inTransaction()) throw new \LogicException('Committed incident required');
        [$event,$target]=self::source($db,$row,false);
        return self::render($event,$target);
    }

    public static function render(array $event,string $target): array
    {
        if ($target==='intranet' || !isset(PendingRefundCases::INCIDENT_TARGETS[$target])) {
            throw new \DomainException('Invalid mail target');
        }
        $data=json_decode($event['display_json'],true,12,JSON_THROW_ON_ERROR);
        $ref=$data['reference'];
        if (!is_string($ref) || trim($ref)==='' || strlen($ref)>100 || preg_match('/[[:cntrl:]]/',$ref)) {
            throw new \DomainException('Invalid case reference');
        }
        $cents=(int)$event['reserved_cents'];
        $amount=intdiv($cents,100).','.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT).' €';
        $url='https://intranet-dev.prisma.cat/gestio/devolucions/#cas/'.rawurlencode($event['case_id']);
        $text="Hola,\n\nS’ha comunicat una incidència en una devolució pendent.\n\n"
            ."Expedient: $ref\nAlumne: ".$data['student']."\nCurs: ".$data['course']
            ."\nImport pendent: $amount\nComunicada per: ".$event['actor_name']
            ."\nData: ".$event['created_at']."\n\nMotiu i observacions\n".$event['reason']
            ."\n\nL’import continua reservat. Consulta l’expedient a la intranet.\n";
        $html='<html lang="ca"><body><p>'.nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'))
            .'</p><p><a href="'.$url.'">Consultar l’expedient</a></p><p>PrisMa</p></body></html>';
        return ['ready'=>true,'to'=>PendingRefundCases::INCIDENT_TARGETS[$target],
            'subject'=>'PrisMa · Incidència en una devolució · '.$ref,
            'text'=>$text.$url."\n\nPrisMa",'html'=>$html,'attachments'=>[]];
    }
}

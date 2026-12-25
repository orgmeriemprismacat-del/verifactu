<?php
declare(strict_types=1);
require_once __DIR__ . '/ConnexioWeb.php';

/** #2006. Project only cases granted by #2181 and linked to this WEB student. */
final class IntranetEnrollmentRefundSummary
{
    private const STATES = [
        'AUTHORIZED' => 'Pendent de retornar', 'IN_PROGRESS' => 'En tramitació',
        'PARTIAL' => 'Retorn parcial', 'DECISION_REQUIRED' => 'Pendent de decidir',
        'REQUESTED' => 'Pendent d’autorització', 'REVIEW' => 'Incidència',
        'FISCAL_REVIEW' => 'Revisió fiscal pendent',
        'ENTITLEMENT_REVIEW' => 'REGAL · Pendent de decidir',
        'COMPLETED' => 'Retorn completat', 'CANCELLED' => 'Tancat sense nou retorn',
    ];

    public static function read(Usuari $user, string $actor, string $dni, bool $detail = false): array
    {
        $seen = $_SESSION['dev_seen_at'] ?? null;
        if (getenv('INTRA_PENDING_REFUNDS_DEV') !== '1' || !is_file(__DIR__.'/PendingRefundInbox.php')
            || session_status() !== PHP_SESSION_ACTIVE || !is_int($seen)
            || $seen > time() || time() - $seen > 1800) return ['enabled' => false];
        try {
            require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
            LegacyInvoiceReadAuthorization::assertCanView($user, '/gestio/devolucions/');
        } catch (Throwable) {
            return ['enabled' => false];
        }
        try {
            require_once __DIR__.'/PendingRefundInbox.php';
            require_once __DIR__.'/ConnexioWeb.php';
            $ids = self::enrollments($dni);
            $cases = $ids === [] ? [] :
                PendingRefundInbox::dispatch($actor, ['FAC044_READ'], ['action' => 'list', 'view' => $detail ? 'detail' : 'summary'])['cases'];
            $items=self::project($cases,$ids,$dni,$detail);
            // The SIF case grant is necessary but never substitutes for the
            // current INTRA FAC044 write policy.
            $writable=false;
            if (array_filter($items, static fn(array $item): bool => isset($item['withdrawal_transfer_version']))) {
                try {
                    require_once __DIR__.'/SifAuthenticatedActor.php';
                    [, $roles]=SifAuthenticatedActor::fromUser($user);
                    $writable=PendingRefundInbox::writable($actor,$roles);
                } catch (Throwable) { /* Read access must survive unavailable write authorization. */ }
            }
            if (!$writable) foreach ($items as &$item) unset($item['withdrawal_transfer_version']);
            unset($item);
            return ['enabled'=>true,'items'=>$items];
        } catch (Throwable $e) {
            error_log('INTRA_REFUND_SUMMARY_UNAVAILABLE class=' . get_class($e));
            return ['enabled' => true, 'items' => null];
        }
    }

    private static function enrollments(string $dni): array
    {
        $web = new ConnexioWeb();
        $web->connectarBD();
        try {
            // Keep the indexed equality and additionally require the exact document
            // used by FAC044; a legacy collation may equate different identities.
            $stmt = $web->prepareIndependent('SELECT ID FROM inscripcions WHERE DNI = ? AND BINARY DNI = BINARY ?');
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException();
            try {
                if (!$stmt->bind_param('ss', $dni, $dni) || !$stmt->execute() || !$stmt->bind_result($id)) {
                    throw new RuntimeException();
                }
                $ids = [];
                while (($next = $stmt->fetch()) === true) $ids[(int)$id] = true;
                if ($next !== null) throw new RuntimeException();
                return $ids;
            } finally {
                $stmt->close();
            }
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
    }

    public static function project(array $cases, array $ids, string $dni, bool $detail = false): array
    {
        if (!array_is_list($cases) || $dni === '') throw new UnexpectedValueException();
        $items = [];
        foreach ($cases as $case) {
            if (($case['dni'] ?? null) !== $dni) continue;
            $links = $case['enrollment_ids'] ?? null;
            $state = $case['state'] ?? '';
            $reserved = $case['reserved_cents'] ?? null;
            if (!is_array($links) || !array_is_list($links) || !$links || !isset(self::STATES[$state])
                || !is_string($case['reference'] ?? null) || !is_int($reserved) || $reserved < 0) {
                throw new UnexpectedValueException();
            }
            // FAC044 validates the monetary policy. Project its amounts without reconstructing lots.
            $requested=$case['requested_cents']??null;
            $authorized=$case['authorized_cents']??null;
            $confirmed=$case['confirmed_cents']??null;
            if (!is_int($requested) || !is_int($authorized) || !is_int($confirmed)
                || $confirmed<0 || $confirmed>$authorized || $authorized>$requested
                || $requested>999999999999 || $reserved>999999999999) throw new UnexpectedValueException();
            $individual=count($links)===1;
            $label=self::STATES[$state];
            $projection=$case['projection_status']??null;
            $awaitingAck=$state==='COMPLETED' && $projection!=='ACKNOWLEDGED';
            if ($awaitingAck) {
                $label=$projection==='PENDING'?'Retorn registrat · Projecció WEB pendent':'Retorn registrat · Revisió WEB pendent';
            }
            if ($state==='AUTHORIZED' && $authorized>0 && $authorized<$requested) {
                $label='Retorn parcial autoritzat';
            }
            // FAC044 full-residual disposition for course cancellation:
            // a registered internal transfer is never another bank return.
            // Keep the case operationally open until both causal ACKs and
            // the actual terminal state are verified. Unknown/old summaries
            // with transfer fields fail closed instead of showing closure.
            $transfer=array_key_exists('transfer_resolution',$case)
                || array_key_exists('transfer_projection_status',$case);
            $transferred=null;$retained=null;
            if ($transfer) {
                $resolution=$case['transfer_resolution']??null;
                $status=$case['transfer_projection_status']??null;
                $n=$case['transferred_cents']??null;
                $terminal=$confirmed>0?'COMPLETED':'CANCELLED';
                $kept=$case['retained_cents']??0;
                $valid=$individual && is_int($kept) && $kept>=0 && is_int($n) && $n>0 && $n+$confirmed+$reserved+$kept===$requested
                    && in_array($status,['PENDING','ACKNOWLEDGED'],true)
                    && (($resolution==='TRANSFER_PROJECTION_PENDING' && $state==='REVIEW' && $authorized===$confirmed)
                        || ($resolution==='TRANSFERRED' && $state===$terminal && $reserved===0 && $authorized===$confirmed)
                        || ($resolution==='TRANSFER_PARTIAL' && $status==='ACKNOWLEDGED' && $authorized-$confirmed<=$reserved));
                $awaitingAck=true;
                $label='Traspàs pendent de revisió';
                if ($valid) {
                    $transferred=$n;
                    if ($kept>0) $retained=$kept;
                    $amount=number_format($n/100,2,',','.') . ' €';
                    if ($confirmed>0 && $projection!=='ACKNOWLEDGED') {
                        $label='Traspàs registrat · Retorn anterior pendent de conciliació';
                    } elseif ($status==='PENDING') {
                        $label='Traspàs de '.$amount.' registrat · Projecció WEB pendent';
                    } elseif ($resolution==='TRANSFER_PROJECTION_PENDING') {
                        $label='Traspàs de '.$amount.' conciliat · '.($reserved>0?'Pendent de tancar el moviment':'Pendent de tancar');
                    } elseif ($resolution==='TRANSFER_PARTIAL') {
                        $label='Traspàs de '.$amount.' conciliat · '.self::STATES[$state];
                        $awaitingAck=$state==='COMPLETED' && $projection!=='ACKNOWLEDGED';
                    } else {
                        $label='Traspàs de '.$amount.' conciliat'.($confirmed>0?' · Retorn parcial conciliat':' · Tancat sense retorn');
                        $awaitingAck=false;
                    }
                }
            }
            $pendingDecision=match($state) {
                'REQUESTED'=>$requested,
                'DECISION_REQUIRED'=>$reserved,
                'AUTHORIZED','IN_PROGRESS','PARTIAL','REVIEW'=>max(0,$reserved-($authorized-$confirmed))?:null,
                default=>null,
            };
            foreach ($links as $id) {
                if (!is_int($id) || $id <= 0) throw new UnexpectedValueException();
                if (!isset($ids[$id])) continue;
                $uuid = $case['case_id'] ?? null;
                $item = [
                    'case_id' => is_string($uuid) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid) ? $uuid : null,
                    'id' => $id, 'reference' => $case['reference'], 'label' => $label,
                    'open' => $awaitingAck || !in_array($state, ['COMPLETED','CANCELLED'], true),
                    // Only the canonical case amounts, never an available balance or a new obligation.
                    'requested' => $individual ? $requested : null,
                    'pending_decision' => $individual ? $pendingDecision : null,
                    'pending_return' => $individual ? $authorized - $confirmed : null,
                    'reserved' => $individual ? $reserved : null,
                    'authorized' => $individual ? $authorized : null,
                    'confirmed' => $individual ? $confirmed : null,
                ];
                if ($transfer) $item['transferred']=$transferred;
                if ($retained!==null) $item['retained']=$retained;
                if ($individual && $state==='DECISION_REQUIRED' && $item['case_id']!==null
                    && is_int($case['withdrawal_transfer_version']??null) && $case['withdrawal_transfer_version']>0
                    && $reserved>0 && $requested===$reserved+($transferred??0) && $authorized===0 && $confirmed===0)
                    $item['withdrawal_transfer_version']=$case['withdrawal_transfer_version'];
                // Only the explicit course-change entry requests this bounded
                // detail. Never return payment lots or the rest of the history.
                if ($detail && $individual && $item['case_id']!==null && ($case['decide']??false)===true
                    && $state==='DECISION_REQUIRED' && ($case['origin']??null)==='Anul·lació de curs'
                    && ($case['resolution']??null)==='CHANGE_PENDING'
                    && in_array($case['change_discount_percent']??null,[0,25],true)
                    && $reserved>0 && $authorized===$confirmed && $requested-$confirmed===$reserved
                    && ($confirmed===0 || $projection==='ACKNOWLEDGED')) {
                    $decision=null;
                    foreach ($case['history']??[] as $event) {
                        if (($event['action']??null)==='change_pending' && is_string($event['event']??null)) {
                            $decision=$event['event'];
                            break;
                        }
                    }
                    $item['pending_change']=[
                        'case_id'=>$item['case_id'], 'reference'=>$item['reference'],
                        'reserved_cents'=>$reserved, 'discount_percent'=>$case['change_discount_percent'],
                        'decision'=>$decision,
                    ];
                }
                $items[]=$item;
            }
        }
        return $items;
    }
}

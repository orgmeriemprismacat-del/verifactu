<?php
declare(strict_types=1);

/** #2007. Reduce the person-wide UC042 response before it reaches the browser. */
final class IntranetCourseChangeEconomicEvidence
{
    /** Positive evidence only. An empty list cannot certify that no money exists. */
    public static function direct(Usuari $user,int $id): string
    {
        try {
            require_once __DIR__.'/SifInternalApiClient.php';
            [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
            $rows=(SifInternalApiClient::forStudentConsultation())->readCourseChangeDirectCharge($actor,$roles,$id);
            return $rows===[] ? 'NO_DIRECT_MATCH' : 'DIRECT_CHARGE';
        } catch (Throwable $error) {
            error_log('INTRA_UC071_DIRECT code='.(int)$error->getCode());
            return 'UNAVAILABLE';
        }
    }

    public static function read(Usuari $user, int $id, string $dni): array
    {
        try {
            require_once __DIR__ . '/SifInternalApiClient.php';
            [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
            $result = (SifInternalApiClient::forStudentConsultation())->viewStudentEconomics($actor, $roles, $id, null, true);
            if (($result['_http_status'] ?? null) !== 200) {
                $ref=$result['_student_read_reference']??'';
                error_log('INTRA_UC071_ECONOMICS http='.(int)($result['_http_status']??0)
                    .' ref='.(is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'-'));
                return ['status' => 'UNAVAILABLE'];
            }
            return self::project($result, $id, $dni);
        } catch (Throwable $error) {
            error_log('INTRA_UC071_ECONOMICS code='.(int)$error->getCode());
            // WEB preparation remains available even without economic access.
            return ['status' => 'UNAVAILABLE'];
        }
    }

    private static function matches(array $row, int $id): bool
    {
        return in_array(strtoupper((string) ($row['SOURCE_TYPE'] ?? '')), ['INSCRIPCIO', 'ENROLLMENT'], true)
            && (string) ($row['SOURCE_ID'] ?? '') === (string) $id;
    }

    private static function amount(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^-?[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $value)
            ? $value : null;
    }

    public static function project(array $data, int $id, string $dni): array
    {
        $unknown = ['status' => 'REVIEW'];
        if (($data['ok'] ?? null) !== true || ($data['read_only'] ?? null) !== true
            || ($data['projection'] ?? null) !== 'FULL'
            || ($data['person']['anchor_enrollment_id'] ?? null) !== $id
            || $id <= 0 || $dni === '') {
            return $unknown;
        }
        foreach (['enrollments', 'invoices', 'fact_rels', 'invoice_rectifications',
            'payments', 'payment_allocations'] as $key) {
            if (!is_array($data[$key] ?? null) || !array_is_list($data[$key])) return $unknown;
        }
        $anchors = 0;
        foreach ($data['enrollments'] as $row) {
            if ((string) ($row['ID'] ?? '') !== (string) $id) continue;
            if (($row['DNI'] ?? null) !== $dni) return $unknown;
            ++$anchors;
        }
        if ($anchors !== 1) return $unknown;

        $direct = [];
        $visible = $details = $foreign = [];
        foreach ($data['fact_rels'] as $relation) {
            if (self::matches($relation, $id)) $direct[$relation['UUID_FACTURA']] = true;
            else $foreign[$relation['UUID_FACTURA']??''] = true;
        }
        foreach ($data['invoices'] as $view) {
            $invoice = $view['invoice'] ?? [];
            $key = $invoice['uuid_factura'] ?? null;
            if (!is_string($key) || $key === '' || isset($visible[$key])) return $unknown;
            $visible[$key] = $invoice;
            $details[$key]=['lines'=>[], 'pdf'=>[]];
            if (count($view['lines']??[])>200 || count($view['documents']??[])>40) return $unknown;
            foreach ($view['documents']??[] as $doc) {
                if (($doc['TIPUS']??'')==='PDF' && ($doc['ESTAT']??'')==='READY'
                    && ($doc['UUID_FACTURA']??'')===$key && preg_match('/^[1-9][0-9]{0,14}$/D',(string)($doc['ID']??''))) {
                    $details[$key]['pdf'][]=(int)$doc['ID'];
                }
            }
            foreach ($view['lines'] ?? [] as $line) {
                if (!self::matches($line,$id)) $foreign[$key]=true;
                elseif (is_string($line['CONCEPTE']??null) && self::amount($line['TOTAL']??null)!==null) {
                    $details[$key]['lines'][]=['label'=>$line['CONCEPTE'],'amount'=>$line['TOTAL']];
                }
                else $foreign[$key]=true;
                if (self::matches($line, $id)) $direct[$key] = true;
            }
        }
        // Only immediate visible neighbours. Never expand via another enrollment or payment.
        $selected = array_intersect_key($direct, $visible);
        $corrects = [];
        $incomplete = count($selected) !== count($direct);
        foreach ($data['invoice_rectifications'] as $relation) {
            $original = $relation['UUID_FACTURA_RECTIFICADA'] ?? '';
            $child = $relation['UUID_FACTURA_RECTIFICATIVA'] ?? '';
            if (!isset($direct[$original]) && !isset($direct[$child])) continue;
            if (!isset($visible[$original], $visible[$child])) {
                $incomplete = true;
                continue;
            }
            $selected[$original] = $selected[$child] = true;
            $corrects[$child][$original] = $visible[$original]['num_visible'] ?? '—';
        }
        // Documentary absence is not evidence of zero payments. Only an
        // independently verified full response with no direct references can
        // distinguish this case from missing or inaccessible invoice documents.
        if (!$selected) return $direct === []
            ? ['status' => 'NO_DOCUMENTS', 'incomplete' => false, 'rows' => []]
            : $unknown;
        if (count($selected) > 100) return $unknown;

        $payments = [];
        foreach ($data['payments'] as $payment) {
            $key = $payment['UUID_PAYMENT'] ?? '';
            if ($key === '' || isset($payments[$key])) return $unknown;
            $payments[$key] = $payment;
        }
        $entries = [];
        $count = 0;
        foreach ($data['payment_allocations'] as $allocation) {
            $key = $allocation['UUID_FACTURA'] ?? '';
            if (!isset($selected[$key])) continue;
            if (++$count > 300) return $unknown;
            $payment = $payments[$allocation['UUID_PAYMENT'] ?? ''] ?? [];
            $type = $payment['TIPUS_MOVIMENT'] ?? '';
            $amount = self::amount($allocation['IMPORT_ASSIGNAT'] ?? null);
            if (($payment['ESTAT'] ?? null) !== 'CONFIRMED' || $amount === null
                || !in_array($type, ['CHARGE', 'REFUND', 'COMPENSATION'], true)) {
                $incomplete = true;
                continue;
            }
            $entries[$key][] = ['type' => $type, 'amount' => $amount];
        }
        $rows = [];
        foreach ($selected as $key => $_) {
            $invoice = $visible[$key];
            $total = self::amount($invoice['totals']['total'] ?? null);
            if ($total === null) $incomplete = true;
            $rows[] = [
                'exclusive' => isset($direct[$key]) && !isset($foreign[$key]) && !empty($details[$key]['lines']),
                'lines' => isset($direct[$key]) ? $details[$key]['lines'] : [],
                'pdf' => isset($direct[$key]) && !isset($foreign[$key]) ? $details[$key]['pdf'] : [],
                'number' => $invoice['num_visible'] ?? null,
                'type' => $invoice['tipus_factura'] ?? null,
                'historical' => $invoice['is_historical'] ?? null,
                'before_payment' => match ($invoice['emesa_abans_cobrament'] ?? null) {
                    1,'1',true => true, 0,'0',false => false, default => null,
                },
                'direct' => isset($direct[$key]),
                'corrects' => array_values($corrects[$key] ?? []),
                'total' => $total,
                'allocations' => $entries[$key] ?? [],
            ];
        }
        return ['status' => 'DOCUMENTS_ONLY', 'incomplete' => $incomplete, 'rows' => $rows];
    }
}

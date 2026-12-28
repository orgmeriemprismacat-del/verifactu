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
            $client=SifInternalApiClient::forStudentConsultation();
            $result=$client->viewStudentEconomics($actor,$roles,$id,null,true,false,true);
            // During a staggered deployment, old PAY rejects the extra key.
            // Reuse only the same authorized read, and never retry denial/outage.
            if (in_array($result['_http_status']??null,[400,422],true))
                $result=$client->viewStudentEconomics($actor,$roles,$id,null,true);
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

    private static function enrollmentSource(array $row): bool
    {
        return in_array(strtoupper((string)($row['SOURCE_TYPE']??'')),['INSCRIPCIO','ENROLLMENT'],true);
    }

    /** Canonical line-specific fact_rels alternative used by the SIF method reader.
     * A document-level relation is never enough to assign a line. */
    private static function lineMatches(array $line,array $relations,int $id): bool
    {
        $owned=self::matches($line,$id);
        if (self::enrollmentSource($line)&&!$owned) return false;
        foreach ($relations as $relation) {
            if (!self::enrollmentSource($relation)) continue;
            if (!self::matches($relation,$id)) return false;
            $owned=true;
        }
        return $owned;
    }

    private static function lineId(mixed $value): ?string
    {
        return (is_int($value)||is_string($value))
            && preg_match('/^[1-9][0-9]{0,14}$/D',(string)$value)?(string)$value:null;
    }

    private static function exactCents(string $value): int
    {
        $negative=$value[0]==='-';
        $parts=explode('.',ltrim($value,'-'),2);
        return ($negative?-1:1)*((int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0'));
    }

    private static function amount(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^-?[0-9]{1,16}(?:\.[0-9]{1,2})?$/D', $value)
            ? $value : null;
    }

    /** Accept only an invoice+line-bound proof from the signed SIF FULL response. */
    private static function verifiedDiscountLines(array $data,int $id): array
    {
        $scope=$data['uc071_line_scope']??null;
        if (!is_array($scope)||($scope['schema']??null)!=='UC071_COURSE_ONLY_DISCOUNT_LINES_V1'
            ||($scope['id_insc']??null)!==$id||!is_array($scope['invoices']??null)
            ||!array_is_list($scope['invoices'])) return [];
        $verified=[];
        foreach ($scope['invoices'] as $r) {
            if (!is_array($r)||!is_string($r['uuid_factura']??null)||$r['uuid_factura']===''
                ||isset($verified[$r['uuid_factura']])||!is_array($r['line_ids']??null)
                ||!array_is_list($r['line_ids'])||count($r['line_ids'])<1||count($r['line_ids'])>20) return [];
            $ids=[];
            foreach ($r['line_ids'] as $value) {
                if (($line=self::lineId($value))===null||isset($ids[$line])) return [];
                $ids[$line]=true;
            }
            $verified[$r['uuid_factura']]=$ids;
        }
        return $verified;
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

        $discounts=self::verifiedDiscountLines($data,$id);
        $direct = [];
        $visible = $details = $foreign = $lineRelations = [];
        foreach ($data['fact_rels'] as $relation) {
            if (!is_array($relation)||!is_string($relation['UUID_FACTURA']??null)||$relation['UUID_FACTURA']==='') return $unknown;
            $key=$relation['UUID_FACTURA'];
            if (self::matches($relation, $id)) $direct[$key] = true;
            else $foreign[$key] = true;
            $lineId=self::lineId($relation['ID_FACTURA_LINIA']??null);
            if ($lineId!==null) $lineRelations[$key][$lineId][]=$relation;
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
            $proofLines=$discounts[$key]??[];
            if ($proofLines!==[]) {
                $positive=0;$proofValid=!isset($foreign[$key])&&($invoice['tipus_factura']??null)==='F1';
                foreach ($view['lines']??[] as $l) {
                    if (!is_array($l)||($lid=self::lineId($l['ID']??null))===null) { $proofValid=false;break; }
                    if (isset($proofLines[$lid])) {
                        if (trim((string)($l['SOURCE_TYPE']??''))!==''
                            ||!array_key_exists('SOURCE_ID',$l)||$l['SOURCE_ID']!==null
                            ||self::amount($l['TOTAL']??null)===null||self::exactCents($l['TOTAL'])>=0) $proofValid=false;
                    } elseif (self::matches($l,$id)&&self::amount($l['TOTAL']??null)!==null&&self::exactCents($l['TOTAL'])>0) {
                        ++$positive;
                    } else $proofValid=false;
                }
                if (!$proofValid||$positive!==1||count($proofLines)+1!==count($view['lines']??[])) {
                    $foreign[$key]=true;$proofLines=[];
                }
            }
            $seenLines=[];
            foreach ($view['lines'] ?? [] as $line) {
                if (!is_array($line)) return $unknown;
                $lineId=self::lineId($line['ID']??null);
                // Reject duplicate or cross-document line identities. Canonical
                // FULL views contain both ID and UUID_FACTURA for every line.
                if ($lineId===null||isset($seenLines[$lineId])||($line['UUID_FACTURA']??null)!==$key) return $unknown;
                $seenLines[$lineId]=true;
                if (self::matches($line,$id)) $direct[$key]=true;
                $owned=self::lineMatches($line,$lineRelations[$key][$lineId]??[],$id);
                $proof=isset($proofLines[$lineId]);
                // A proof is only for canonical negative, otherwise unlinked
                // lines. It cannot repair foreign relations or positive lines.
                $discount=$proof&&($invoice['tipus_factura']??null)==='F1'
                    &&trim((string)($line['SOURCE_TYPE']??''))===''
                    &&array_key_exists('SOURCE_ID',$line)&&$line['SOURCE_ID']===null
                    &&self::amount($line['TOTAL']??null)!==null&&self::exactCents($line['TOTAL'])<0
                    &&!isset($foreign[$key]);
                if ($proof&&!$discount) $foreign[$key]=true;
                if (!$owned&&!$discount) {
                    $foreign[$key]=true;
                    continue;
                }
                if (is_string($line['CONCEPTE']??null)&&self::amount($line['TOTAL']??null)!==null)
                    $details[$key]['lines'][]=['label'=>$line['CONCEPTE'],'amount'=>$line['TOTAL']];
                else $foreign[$key]=true;
            }
            // A dangling participant link cannot confer document exclusivity.
            if (array_diff_key($lineRelations[$key]??[],$seenLines)
                ||array_diff_key($discounts[$key]??[],$seenLines)) $foreign[$key]=true;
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
            $lines=isset($direct[$key])?$details[$key]['lines']:[];
            // The invoice-wide total is not an entitlement to its PDF or an
            // enrollment-specific allocation. Require an exact full line sum.
            $sum=0;
            foreach ($lines as $line) {
                $value=self::exactCents($line['amount']);
                if (!is_int($sum+$value)) { $foreign[$key]=true; break; }
                $sum+=$value;
            }
            $exclusive=isset($direct[$key])&&!isset($foreign[$key])&&$lines!==[]
                &&$total!==null&&$sum===self::exactCents($total);
            $rows[] = [
                'exclusive' => $exclusive,
                'lines' => $lines,
                'pdf' => $exclusive ? $details[$key]['pdf'] : [],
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

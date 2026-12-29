<?php
declare(strict_types=1);

/**
 * #2007: original individual course-change tariff rules, read-only estimate.
 * Source and destination come from the verified reader, never browser amounts.
 * Legacy PAGAMENT is a projection; no fiscal or monetary authorization.
 */
final class IntranetTransitionalCourseChangePricing
{
    /** A zero-row lookup is null; multiple candidates are never resolved arbitrarily. */
    private static function one(object $db, string $sql, string $types, mixed ...$params): mixed
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) {
            throw new RuntimeException('Consulta de tarifa no disponible', 503);
        }
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Consulta de tarifa no disponible', 503);
            }
            if ($stmt->num_rows > 1) {
                throw new RuntimeException('Tarifa o paràmetre ambigu', 409);
            }
            if ($stmt->num_rows === 0) return null;
            if (!$stmt->bind_result($value) || $stmt->fetch() !== true) {
                throw new RuntimeException('Lectura de tarifa incompleta', 503);
            }
            return $value;
        } finally {
            // ConnexioIntranet owns its statement; LegacyConnexioWeb also exposes closeStmt.
            $db->closeStmt();
        }
    }

    /** Reject malformed/negative/sub-cent values rather than rounding unknown data. */
    private static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value) && !is_float($value))
            || preg_match('/^([0-9]{1,8})(?:\.([0-9]{1,2})0*)?$/D', (string) $value, $parts) !== 1) {
            throw new RuntimeException('Import absent o invàlid', 409);
        }
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    /** INTRA stores a textual tariff. Accept exact cents in either decimal notation, never round. */
    private static function managementFeeCents(mixed $value): int
    {
        // An existing but unconfigured tariff is neither missing nor zero.
        if ($value===null||(is_string($value)&&trim($value)==='')) {
            throw new RuntimeException('Tarifa vigent de despeses sense import',409);
        }
        if (is_string($value)) {
            $value=trim($value);
            if (preg_match('/^[0-9]{1,8},[0-9]{1,2}0*$/D',$value)) $value=str_replace(',','.',$value);
        }
        return self::cents($value);
    }

    private static function fee(ConnexioWeb|LegacyConnexioWeb $web, array $source): int
    {
        $hours = self::one($web, ($source['original_context']['event']??false)===true
            ? 'SELECT HORES FROM jornades WHERE ANY = ? AND MES = ? AND CODI_CURS = ? LIMIT 2'
            : 'SELECT HORES FROM curs WHERE ANY = ? AND MES = ? AND CURS = ? LIMIT 2',
            'iss', $source['year'], $source['month'], $source['course']);
        return self::feeForHours(trim((string)$hours));
    }

    /** Exact positive duration; no floating-point comparison or nearest tariff. */
    private static function durationKey(mixed $value): ?string
    {
        if (!is_string($value)&&!is_int($value)) return null;
        $value=trim((string)$value);
        if (!preg_match('/^([0-9]{1,6})(?:[.,]([0-9]{1,8}))?$/D',$value,$parts)) return null;
        $whole=ltrim($parts[1],'0');
        $fraction=rtrim($parts[2]??'','0');
        if ($whole===''&&$fraction==='') return null;
        return ($whole===''?'0':$whole).($fraction===''?'':'.'.$fraction);
    }

    /** SELECT all current tariff keys, then match exact numeric representation.
     * Preserve duplicate detection even when TIPUS contains different decimal
     * representations of the very same duration. NULL VALOR is invalid, not missing.
     */
    private static function selectManagementFee(string $key, iterable $rows): mixed
    {
        $found=false;
        $value=null;
        foreach ($rows as [$duration,$amount]) {
            if (self::durationKey($duration)!==$key) continue;
            if ($found) throw new RuntimeException('Tarifa o paràmetre ambigu',409);
            $found=true;
            $value=$amount;
        }
        if (!$found) throw new RuntimeException('Falta el paràmetre vigent de despeses',409);
        return $value;
    }

    private static function activeManagementFees(ConnexioIntranet $intra): array
    {
        $stmt=$intra->prepare('SELECT TIPUS,VALOR FROM params WHERE PARAM = ?
            AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 1001');
        try {
            $parameter='despeses-gestio';
            if (!$stmt->bind_param('s',$parameter)||!$stmt->execute()||!$stmt->store_result()
                ||$stmt->num_rows>1000||!$stmt->bind_result($duration,$amount)) {
                throw new RuntimeException('Consulta de tarifa no disponible',503);
            }
            $rows=[];
            while (($read=$stmt->fetch())===true) $rows[]=[$duration,$amount];
            if ($read!==null||count($rows)!==(int)$stmt->num_rows)
                throw new RuntimeException('Lectura de tarifa incompleta',503);
            return $rows;
        } finally {
            $intra->closeStmt();
        }
    }

    private static function feeForHours(string $raw,?string &$formatIssue=null): int
    {
        $key=self::durationKey($raw);
        if ($key===null) throw new RuntimeException('Hores d’origen no verificades',409);
        require_once __DIR__ . '/ConnexioIntranet.php';
        $intra = new ConnexioIntranet();
        $intra->connectarBD();
        try {
            $value=self::selectManagementFee($key,self::activeManagementFees($intra));
            try {
                return self::managementFeeCents($value);
            } catch (RuntimeException $error) {
                // Diagnose the owner's data without exposing values, student IDs or credentials.
                $formatIssue=self::managementFeeIssue($value);
                error_log('INTRA_UC071_FEE reason=INVALID_AMOUNT source=INTRA_PARAMS format='.$formatIssue);
                throw $error;
            }
        } finally {
            $intra->desconectarBD();
        }
    }

    /** Fixed diagnostic vocabulary, not a second parser or a pricing fallback. */
    private static function managementFeeIssue(mixed $value): string
    {
        if ($value===null) return 'EMPTY';
        if (!is_string($value)&&!is_int($value)&&!is_float($value)) return 'NON_SCALAR';
        $s=trim((string)$value);
        if ($s==='') return 'EMPTY';
        if (str_contains($s,'%')) return 'PERCENTAGE';
        if (preg_match('/(?:€|EUR)/iu',$s)) return 'CURRENCY_MARKER';
        if (str_starts_with($s,'-')) return 'NEGATIVE';
        if (substr_count($s,'.')+substr_count($s,',')>1) return 'AMBIGUOUS_SEPARATOR';
        if (preg_match('/^[0-9]{9,}(?:[.,][0-9]+)?$/D',$s)) return 'OUT_OF_RANGE';
        if (preg_match('/^[0-9]+[.,][0-9]{2}[0-9]*[1-9][0-9]*$/D',$s)) return 'SUBCENT';
        return 'NON_DECIMAL';
    }

    private static function feeError(Throwable $error): string
    {
        if ($error instanceof RuntimeException&&$error->getCode()===409) {
            return match($error->getMessage()) {
                'Hores d’origen no verificades'=>'HOURS',
                'Falta el paràmetre vigent de despeses'=>'MISSING',
                'Tarifa o paràmetre ambigu'=>'AMBIGUOUS',
                'Tarifa vigent de despeses sense import'=>'EMPTY',
                'Import absent o invàlid'=>'INVALID',
                default=>'UNAVAILABLE',
            };
        }
        error_log('INTRA_UC071_FEE reason=READ_UNAVAILABLE class='.get_class($error));
        return 'UNAVAILABLE';
    }

    /** Operational diagnostic uses the exact same tariff owner and parser. */
    public static function auditFee(string $hours): array
    {
        if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development')
            throw new RuntimeException('DEV CLI only',403);
        $formatIssue=null;
        try {
            return ['status'=>'VERIFIED','cents'=>self::feeForHours($hours,$formatIssue)];
        } catch (Throwable $error) {
            $result=['status'=>self::feeError($error),'cents'=>null];
            if ($formatIssue!==null) $result['format_issue']=$formatIssue;
            return $result;
        }
    }

    public static function read(ConnexioWeb|LegacyConnexioWeb $db, array $source, array $target,
        string $dni, mixed $enrolledAt, bool $youthCard): array
    {
        $review = ['status' => 'REVIEW', 'reason' => 'UNRESOLVED_COMMERCIAL_EVIDENCE'];
        if ($source['kind'] !== 'I' || $source['shared_idpag'] || $source['gift_relation']) {
            return ['status' => 'REVIEW', 'reason' => 'NON_INDIVIDUAL_OR_LINKED_PURCHASE'];
        }
        try {
            $projection = $source['legacy_projection'];
            $oldPrice = self::cents($projection['a_pagar']);
            $paid = self::cents($projection['pagament']);
            require_once __DIR__.'/IntranetCourseChangeFeeHistory.php';
            try {
                $history=IntranetCourseChangeFeeHistory::read($db->connexio,$source['id'],$dni,$oldPrice);
            } catch (JsonException) {
                return ['status'=>'REVIEW','reason'=>'UNRESOLVED_FEE_HISTORY'];
            } catch (RuntimeException $error) {
                if ($error->getCode()!==409) throw $error;
                return ['status'=>'REVIEW','reason'=>'UNRESOLVED_FEE_HISTORY'];
            }
            $previousFee=$history['cents'];
            if ($previousFee>$oldPrice) return ['status'=>'REVIEW','reason'=>'UNRESOLVED_FEE_HISTORY'];
            $oldCoursePrice=$oldPrice-$previousFee;
            $type = $projection['discount_type'];
            $valid = $projection['discount_status'];
            $priceId = $target['price_reference'];
            if (!is_string($enrolledAt)
                || preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D', $enrolledAt) !== 1
                || !is_string($priceId) || preg_match('/^[1-9][0-9]{0,9}$/D', $priceId) !== 1
                || !is_string($type) || preg_match('/^[0-9]{1,2}$/D', $type) !== 1
                || !in_array($valid, ['0', '1'], true)) return $review;
            // Do not silently drop a pending documentary discount or a special financing case.
            if (in_array((int) $type, [4,5,6,7,8], true) && $valid !== '1') return $review;
            $course = $target['course'];
            $month = $target['month'];
            $oldDecimal = intdiv($oldCoursePrice, 100) . '.' . str_pad((string) ($oldCoursePrice % 100), 2, '0', STR_PAD_LEFT);
            $promotion = self::one($db, 'SELECT ID FROM descomptes WHERE TIPUS >= 10 AND CURS = ?
                AND MES = ? AND DATAI <= ? AND (? <= DATAF OR DATAF IS NULL) AND PREU = ? LIMIT 1',
                'sssss', $course, $month, $enrolledAt, $enrolledAt, $oldDecimal);
            $amount = null;
            $rule = '';
            if ($promotion !== null) {
                $amount = $oldCoursePrice;
                $rule = 'HISTORICAL_PROMOTION_MATCH';
            } elseif (in_array((int) $type, [4,5,6,7,8], true)) {
                $discount = self::one($db, "SELECT PREU FROM descomptes WHERE TIPUS = ? AND ID_PREU = ?
                    AND (CURS = ? OR CURS = 'TOTS') AND (MES = ? OR MES = 'TOTS')
                    AND DATAI <= ? AND (? <= DATAF OR DATAF IS NULL) LIMIT 2",
                    'ssssss', $type, $priceId, $course, $month, $enrolledAt, $enrolledAt);
                // The old method fell back to another tariff if absent. Make that case reviewable instead.
                if ($discount === null) return $review;
                $amount = self::cents($discount);
                $rule = 'VALIDATED_DISCOUNT';
            } elseif (in_array((int) $type, [0,1,2], true)) {
                $former = !$youthCard && self::one($db, "SELECT ID FROM inscripcions WHERE DNI = ?
                    AND ((A_PAGAR > 0 AND PAGAMENT > 0) OR (A_PAGAR = 0 AND OBSERVACIONS LIKE '%CURS REGAL%'))
                    AND UPPER(`INSC CURS`) != 'D' AND UPPER(`INSC CURS`) != 'M' AND ID != ?
                    AND DATA_INSC <= ? LIMIT 1", 'sis', $dni, $source['id'], $enrolledAt) !== null;
                if ($youthCard || $former) {
                    $discountType = $youthCard ? '2' : '1';
                    $amount = self::cents(self::one($db, 'SELECT PREU FROM descomptes WHERE ID_PREU = ?
                        AND TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP
                        AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2', 'ss', $priceId, $discountType));
                    $rule = $youthCard ? 'YOUTH_CARD' : 'FORMER_STUDENT';
                } else {
                    $amount = self::cents(self::one($db, 'SELECT IMPORT FROM preu WHERE ID = ?
                        AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2',
                        's', $priceId));
                    $rule = 'STANDARD';
                }
            } else {
                return $review;
            }

            $standard = $rule === 'STANDARD' ? $amount : null;
            if ($standard === null) {
                try {
                    $standard = self::cents(self::one($db, 'SELECT IMPORT FROM preu WHERE ID = ?
                        AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2',
                        's', $priceId));
                } catch (RuntimeException $error) {
                    if ($error->getCode() !== 409) throw $error;
                }
            }
            $fee = null;
            try {
                $fee = self::fee($db, $source);
            } catch (Throwable $error) {
                // Tariff outage does not erase the independently verified
                // course price. Only changes requiring the tariff are blocked.
                $feeIssue=self::feeError($error);
            }
            return [
                'status' => 'ESTIMATE_ONLY',
                'rule' => $rule, 'standard_cents'=>$standard,
                'target_price_cents' => $amount,
                'origin_price_cents' => $oldPrice,
                'price_difference_cents' => $amount - $oldPrice,
                'origin_management_fee_cents' => $fee,
                'projected_difference_without_fee_cents' => $amount - $paid,
                'projected_difference_with_fee_cents' => $fee === null ? null : $amount + $previousFee + $fee - $paid,
            ]+($fee===null?['fee_issue'=>$feeIssue]:[])+($previousFee===0?[]:[
                'origin_course_price_cents'=>$oldCoursePrice,
                'origin_accumulated_fee_cents'=>$previousFee,
                'origin_fee_history_sha256'=>$history['digest'],
            ]);
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 409) throw $error;
            return $review;
        }
    }
}

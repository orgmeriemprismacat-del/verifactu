<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class InvoiceBeforePaymentServerPayloadAssembler
{
    public function buildInput(array $selection, array $billingParty, array $context = []): array
    {
        if ($selection === []) {
            throw SifException::validation('Invoice before payment requires a non-empty server selection');
        }

        $normalisedRows = [];
        $firstContext = null;
        $totalCents = 0;
        $relations = [];
        $lines = [];
        $participantNames = [];
        $grouped = array_key_exists('additional_detail', $context);
        $seen = [];

        foreach ($selection as $index => $row) {
            if (!is_array($row)) {
                throw SifException::validation("Invalid server selection row {$index}");
            }

            $id = $this->positiveInt($row['ID'] ?? null, 'Invalid selected inscription ID');
            if (isset($seen[$id])) throw SifException::validation('Duplicate selected inscription');
            $seen[$id] = true;
            $status = strtoupper(trim((string) ($row['INSC_CURS'] ?? '')));
            if (!in_array($status, ['0', '1', 'M'], true)) {
                throw SifException::conflict(
                    "Selected inscription {$id} is no longer eligible for invoice-before-payment"
                );
            }

            $existingInvoice = $row['FACTURA_RELACIONADA'] ?? null;
            // WEB.inscripcions uses NULL, empty string and numeric/textual zero
            // for no legacy invoice (DEC-UC001-INSC-FACTREL-2026-10-18-01).
            // This is NOT proof of no SIF invoice/payment: the SIF coverage
            // guards still run before issuance. Do not accept other markers.
            // Compare exact types/values. trim() would silently convert
            // whitespace-only legacy data into an approved empty marker.
            $legacyInvoiceMissing = $existingInvoice === null
                || $existingInvoice === ''
                || $existingInvoice === 0
                || $existingInvoice === '0';
            if (!$legacyInvoiceMissing) {
                throw SifException::conflict(
                    "Selected inscription {$id} already has a legacy related invoice"
                );
            }

            $paid = $this->money($row['PAGAMENT'] ?? '0.00', 'Invalid selected inscription payment amount');
            if ($this->moneyToCents($paid) !== 0) {
                throw SifException::conflict(
                    "Selected inscription {$id} already has a registered payment"
                );
            }

            $amount = $this->positiveMoney(
                $row['A_PAGAR'] ?? null,
                "Selected inscription {$id} has no positive amount to invoice"
            );

            $year = $this->positiveInt($row['ANY'] ?? null, 'Invalid selected inscription edition year');
            $month = $this->month($row['MES'] ?? null);
            $courseCode = $this->requiredString($row['CURS'] ?? null, 'Missing selected course code');
            $courseTitle = $this->requiredString($row['NOM_CURS'] ?? null, 'Missing selected course title');
            $hours = $this->nullableString($row['HORES'] ?? null);
            $name = trim(
                $this->requiredString($row['NOM'] ?? null, 'Missing selected participant name')
                . ' '
                . ($this->nullableString($row['COGNOMS'] ?? null) ?? '')
            );

            $rowContext = [$year, $month, strtoupper($courseCode)];
            if ($firstContext === null) {
                $firstContext = $rowContext;
            } elseif ($rowContext !== $firstContext) {
                throw SifException::validation(
                    'Invoice before payment selection must belong to the same course and edition'
                );
            }

            $participantNames[] = $name;
            $amountCents = $this->moneyToCents($amount);
            if ($totalCents > PHP_INT_MAX - $amountCents) {
                throw SifException::validation('Invoice before payment total exceeds the integer range');
            }
            $totalCents += $amountCents;

            $line = [
                'concept' => 'Curs ' . $courseTitle,
                'detail' => $this->editionText($month, $year) . '. Participant: ' . $name,
                'quantity' => '1.00',
                'unit_price' => $amount,
                'base' => $amount,
                'import_base' => $amount,
                'discount_amount' => '0.00',
                'taxable_base' => $amount,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'exemption_reason' => 'E1',
                'total' => $amount,
                'source_type' => 'INSCRIPCIO',
                'source_id' => $id,
            ];

            if ($hours !== null) {
                $line['legacy_course_hours'] = $hours;
            }

            $relation = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => $id,
                'relation_type' => 'ORIGIN',
                'visible_alumne' => 1,
            ];

            $idpag = $row['IDPAG'] ?? null;
            // The legacy no-IDPAG markers must not be interpreted as payments.
            // A present IDPAG cannot be truncated/coerced into another source.
            if ($idpag !== null && $idpag !== '' && $idpag !== 0 && $idpag !== '0') {
                $relation['idpag'] = $this->positiveInt(
                    $idpag, 'Invalid selected inscription payment group ID'
                );
            }

            $normalisedRows[] = [
                'id' => $id,
                'year' => $year,
                'month' => $month,
                'course_code' => $courseCode,
                'course_title' => $courseTitle,
                'hours' => $hours,
                'participant' => $name,
                'amount' => $amount,
            ];
            $lines[] = $line;
            if ($grouped) $relation['uc004_amount'] = $amount;
            $relations[] = $relation;
        }

        $entityId = $this->positiveInt(
            $billingParty['entity_id'] ?? null,
            'Invalid invoice before payment billing entity ID'
        );

        $billing = [
            'name' => $this->requiredString($billingParty['name'] ?? null, 'Missing billing name'),
            'nif' => $this->requiredString($billingParty['nif'] ?? null, 'Missing billing NIF/CIF'),
            'address' => $this->nullableString($billingParty['address'] ?? null),
            'cp' => $this->nullableString($billingParty['cp'] ?? null),
            'city' => $this->nullableString($billingParty['city'] ?? null),
            'province' => $this->nullableString($billingParty['province'] ?? null),
            'country' => $this->nullableString($billingParty['country'] ?? null) ?? 'ES',
            'email' => $this->nullableString($billingParty['email'] ?? null),
        ];

        $fiscalYear = $this->fiscalYear($context['fiscal_year'] ?? null);
        $ids = array_column($normalisedRows, 'id');
        sort($ids, SORT_NUMERIC);

        $idempotencyKey = $this->nullableString($context['idempotency_key'] ?? null)
            ?? self::selectionKey($entityId, $ids);

        if (strlen($idempotencyKey) > 100) {
            throw SifException::validation('Invoice before payment idempotency key exceeds 100 characters');
        }

        $course = $normalisedRows[0];
        $legacyConcept1 = 'Curs ' . $course['course_title']
            . ', realitzat per: ' . $this->joinPeople($participantNames);
        $legacyConcept2 = $this->editionText($course['month'], $course['year']);
        $total = $this->centsToMoney($totalCents);
        if ($grouped) {
            $additional = GroupedUc004Coverage::normalizeAdditionalDetail($context['additional_detail']);
            $detail = 'Realitzat per: ' . $this->joinPeople($participantNames) . '.';
            $line = $lines[0];
            $line['concept'] = 'Curs ' . $course['course_title'];
            $line['detail'] = $detail . ($additional === '' ? '' : "\n" . $additional);
            foreach (['unit_price','base','import_base','taxable_base','total'] as $field) $line[$field] = $total;
            if (count($ids) > 1) {
                // The fiscal course line is shared: it must not impersonate any one member.
                $line['source_type'] = 'CURS';
                unset($line['source_id']);
            }
            $lines = [$line];
            $legacyConcept1 = $line['concept'];
            $legacyConcept2 = null;
        }

        $input = [
            'idempotency_key' => $idempotencyKey,
            'series' => 'A',
            'year' => $fiscalYear,
            'type' => 'F1',
            'source_channel' => 'INTRANET',
            'created_by' => $this->nullableString($context['created_by'] ?? null)
                ?? 'intranet-factura-abans-cobrar',
            'billing' => $billing,
            'totals' => [
                'import_base' => $total,
                'discount' => '0.00',
                'taxable_base' => $total,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'exemption_reason' => 'E1',
                'total' => $total,
            ],
            'lines' => $lines,
            'relations' => $relations,
            'uc004_context' => [
                'billing_entity_id' => $entityId,
                'inscription_ids' => $ids,
                'course_year' => $course['year'],
                'course_month' => $course['month'],
                'course_code' => $course['course_code'],
                'course_title' => $course['course_title'],
                'legacy_concept1' => $legacyConcept1,
                'legacy_concept2' => $legacyConcept2,
                'observations' => $this->nullableString($context['observations'] ?? null),
                'pricing_source' => 'legacy.inscripcions.A_PAGAR',
            ] + ($grouped ? ['line_schema'=>GroupedUc004Coverage::SCHEMA, 'additional_detail'=>$additional,
                'participant_detail'=>$detail,'course_concept'=>$line['concept']] : []),
        ];
        if (isset($context['multiline']['course_text'])) {
            // Frozen from the selected rows, never by splitting the edited
            // natural-language invoice detail or accepting client names.
            $input['uc004_context']['participant_names'] = array_values($participantNames);
        }
        if (!empty($context['group_original_pricing'])) {
            $input['uc004_context']['group_original_pricing'] = $context['group_original_pricing'];
        }
        if(isset($context['original_course_pricing'])){
            $rows=$context['original_course_pricing'];$members=[];
            foreach($normalisedRows as $r)$members[$r['id']]=$this->moneyToCents($r['amount']);
            $original=Uc004OriginalPricing::summary($rows,$members);
            $input['uc004_context']['original_course_pricing']=$rows;
            $input['uc004_context']['pricing_source']='WEB_ORIGINAL_COURSE_PRICING';
            if($grouped){
                $input['uc004_context']['course_concept']='Curs '.$course['course_title'];
                $input['lines'][0]['concept']=$input['uc004_context']['course_concept'];
                $input['uc004_context']['legacy_concept1']=$input['lines'][0]['concept'];
            }
            if($grouped){
                $input['lines'][0]=Uc004OriginalPricing::line($input['lines'][0],$original);
            }else{
                $byId=array_column($rows,null,'id_insc');
                foreach($input['lines'] as &$l){
                    $id=$l['source_id'];
                    $l=Uc004OriginalPricing::line($l,Uc004OriginalPricing::summary([$byId[$id]],[$id=>$members[$id]]));
                }
                unset($l);
            }
            $input['totals']['import_base']=$this->centsToMoney($original['gross']);
            $input['totals']['discount']=$this->centsToMoney($original['discount']);
        }
        return array_key_exists('multiline',$context) ? Uc004MultilineModel::apply($input,$context['multiline']) : $input;
    }

    /** Stable server identity; exact same derivation for committed recovery. */
    public static function selectionKey(int $entityId, array $ids): string
    {
        sort($ids, SORT_NUMERIC);
        $selectionIdentity = json_encode(
            ['entity_id' => $entityId, 'inscription_ids' => $ids],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        return 'INTRANET|FACTURA_ABANS_COBRAR|SEL:' . substr(hash('sha256', $selectionIdentity), 0, 40);
    }

    private function fiscalYear(mixed $value): int
    {
        if ($value === null || $value === '') {
            return (int) (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y');
        }

        $year = $this->positiveInt($value, 'Invalid fiscal year');
        if ($year < 2000 || $year > 2100) {
            throw SifException::validation('Invalid fiscal year');
        }

        return $year;
    }

    private function month(mixed $value): string
    {
        // SQL rows can supply integers or textual edition codes, never
        // booleans, floats, arrays or stringable objects. In particular,
        // true must not silently become the nonnumeric month label "1".
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid selected inscription edition month');
        }
        if (is_int($value) || is_numeric($value)) {
            // No fractional/scientific numeric edition aliases, even from a
            // legacy row. Do not turn '1.9' into month 01 or '1e1' into 10.
            $month = $this->positiveInt($value, 'Invalid selected inscription edition month');
            if ($month < 1 || $month > 12) {
                throw SifException::validation('Invalid selected inscription edition month');
            }

            return str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        }

        $month = trim((string) $value);
        if ($month === '') {
            throw SifException::validation('Invalid selected inscription edition month');
        }

        return $month;
    }

    private function editionText(string $month, int $year): string
    {
        $months = [
            '01' => 'gener',
            '02' => 'febrer',
            '03' => 'març',
            '04' => 'abril',
            '05' => 'maig',
            '06' => 'juny',
            '07' => 'juliol',
            '08' => 'agost',
            '09' => 'setembre',
            '10' => 'octubre',
            '11' => 'novembre',
            '12' => 'desembre',
        ];

        return 'Convocatòria ' . ($months[$month] ?? $month) . ' ' . $year;
    }

    private function joinPeople(array $people): string
    {
        $people = array_values(array_filter(array_map('trim', $people), static fn (string $v): bool => $v !== ''));
        if ($people === []) {
            throw SifException::validation('Invoice before payment requires participant names');
        }
        if (count($people) === 1) {
            return $people[0];
        }
        if (count($people) === 2) {
            return $people[0] . ' i ' . $people[1];
        }

        $last = array_pop($people);

        return implode(', ', $people) . ' i ' . $last;
    }

    private function positiveInt(mixed $value, string $message): int
    {
        // PDO may return integer SQL columns as decimal strings. Validate the
        // original representation, not a lossy PHP (int) conversion.
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation($message);
        }

        $raw = (string) $value;
        if ($raw === '' || preg_match('/^[0-9]+$/D', $raw) !== 1) {
            throw SifException::validation($message);
        }

        $digits = ltrim($raw, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)
        ) {
            throw SifException::validation($message);
        }

        return (int) $digits;
    }

    private function positiveMoney(mixed $value, string $message): string
    {
        $money = $this->money($value, $message);
        if ($this->moneyToCents($money) <= 0) {
            throw SifException::validation($message);
        }

        return $money;
    }

    private function money(mixed $value, string $message): string
    {
        // DEC-SIF-2026-10-12: reject lossy inputs before preview/fingerprint.
        // DecimalAmount also supports floats for other consumers; UC-004 must not.
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation($message);
        }

        try {
            return DecimalAmount::normalize($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation($message);
        }
    }

    private function moneyToCents(string $money): int
    {
        return DecimalAmount::cents($money);
    }

    private function centsToMoney(int $cents): string
    {
        return $this->money(
            DecimalAmount::format($cents),
            'Invoice before payment total exceeds the supported monetary range'
        );
    }

    private function requiredString(mixed $value, string $message): string
    {
        $string = $this->nullableString($value);
        if ($string === null) {
            throw SifException::validation($message);
        }

        return $string;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }
}

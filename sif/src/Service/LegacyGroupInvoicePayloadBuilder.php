<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class LegacyGroupInvoicePayloadBuilder
{
    private FiscalYearResolver $fiscalYears;

    public function __construct(?FiscalYearResolver $fiscalYears = null)
    {
        $this->fiscalYears = $fiscalYears ?? new FiscalYearResolver();
    }

    public function build(array $snapshot): array
    {
        $responsible = $this->requiredArray($snapshot, 'responsible');
        $items = $this->requiredArray($snapshot, 'items');

        if ($items === []) {
            throw SifException::validation('Group invoice requires at least one participant line');
        }

        $firstInscription = $this->itemInscription($items[0], 0);
        $academicYear = $this->positiveId(
            $this->required($firstInscription, ['ANY', 'any', 'year'], 'inscription.ANY'),
            'inscription.ANY'
        );
        if ($academicYear <= 0) {
            throw SifException::validation('Invalid inscription.ANY');
        }
        $fiscalYear = $this->fiscalYears->currentIssueYear();

        $idpag = $this->idpag($snapshot, $firstInscription);
        $lines = [];
        $seenInscriptionIds = [];
        $relations = [[
            'source_type' => 'GRUP',
            'source_id' => $idpag,
            'idpag' => $idpag,
            'visible_alumne' => 0,
        ]];

        foreach ($items as $index => $item) {
            $inscription = $this->itemInscription($item, $index);
            $course = $this->itemCourse($item, $index);
            $inscriptionId = $this->positiveId(
                $this->required($inscription, ['ID', 'id'], 'inscription.ID'),
                'inscription.ID'
            );
            if ($inscriptionId <= 0) {
                throw SifException::validation('Invalid inscription.ID');
            }
            if (isset($seenInscriptionIds[$inscriptionId])) {
                throw SifException::conflict('Group fiscal snapshot contains duplicate inscription IDs');
            }
            $seenInscriptionIds[$inscriptionId] = true;

            $itemIdpag = $this->consistentPositiveIdAliases($inscription, ['IDPAG', 'idpag'], 'inscription.IDPAG');
            if ($itemIdpag !== null && $itemIdpag !== ''
                && $this->positiveId($itemIdpag, 'inscription.IDPAG') !== $idpag) {
                throw SifException::conflict('Group fiscal snapshot mixes distinct IDPAGs');
            }

            $lines[] = $this->line($inscription, $course, $inscriptionId);
            $relations[] = $this->relation($inscription, $inscriptionId, $idpag);
        }

        return [
            'idempotency_key' => 'LEGACY|GRUP|IDPAG:' . $idpag,
            'series' => 'A',
            'year' => $fiscalYear,
            'type' => 'F1',
            'source_type' => 'GRUP',
            'source_channel' => 'REDSYS',
            'created_by' => 'legacy-group',
            'billing' => isset($snapshot['confirmed_billing'])
                ? $this->confirmedBilling($snapshot['confirmed_billing'])
                : $this->billing($responsible),
            'totals' => $this->totals($lines),
            'lines' => $lines,
            'relations' => $relations,
        ];
    }

    private function confirmedBilling(mixed $billing): array
    {
        if (!is_array($billing)) {
            throw SifException::validation('Group confirmed billing snapshot is invalid');
        }
        foreach (['name', 'nif', 'address', 'cp', 'city', 'country', 'email'] as $key) {
            if (!is_string($billing[$key] ?? null) || trim($billing[$key]) === '') {
                throw SifException::validation('Incomplete group confirmed invoice recipient');
            }
        }
        return $billing;
    }

    private function billing(array $responsible): array
    {
        $name = trim($this->requiredString($responsible, ['NOM', 'nom'], 'responsible.NOM')
            . ' '
            . $this->optionalString($responsible, ['COGNOMS', 'cognoms'], ''));

        if ($name === '') {
            throw SifException::validation('Missing billing name');
        }

        return [
            'name' => $name,
            'nif' => $this->requiredString($responsible, ['DNI', 'dni', 'nif'], 'responsible.DNI'),
            'address' => $this->optionalString($responsible, ['ADRECA', 'adreca', 'address']),
            'cp' => $this->optionalString($responsible, ['Codi_Postal', 'CODI_POSTAL', 'cp']),
            'city' => $this->optionalString($responsible, ['Poblacio', 'POBLACIO', 'poblacio', 'city']),
            'province' => $this->optionalString($responsible, ['Provincia', 'PROVINCIA', 'province']),
            'country' => $this->optionalString($responsible, ['Pais', 'PAIS', 'country'], 'ES'),
            'email' => $this->optionalString($responsible, ['CORREU', 'correu', 'email']),
        ];
    }

    private function totals(array $lines): array
    {
        $importBase = 0;
        $discount = 0;
        $total = 0;

        foreach ($lines as $line) {
            $importBase = $this->addCents($importBase, $line['import_base']);
            $discount = $this->addCents($discount, $line['discount_amount']);
            $total = $this->addCents($total, $line['total']);
        }

        $total = $this->money(DecimalAmount::format($total));

        return [
            'import_base' => $this->money(DecimalAmount::format($importBase)),
            'discount' => $this->money(DecimalAmount::format($discount)),
            'taxable_base' => $total,
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $total,
        ];
    }

    private function line(array $inscription, array $course, int $inscriptionId): array
    {
        $courseTitle = $this->requiredString($course, ['NOM_CURS', 'TITOL', 'title', 'nom_curs'], 'course.NOM_CURS');
        $participantName = $this->participantName($inscription);
        $amounts = $this->lineAmounts($inscription);

        $line = [
            'concept' => 'Grup ' . $courseTitle . ' - ' . $participantName,
            'detail' => $this->detail($inscription),
            'quantity' => '1.00',
            'unit_price' => $amounts['import_base'],
            'base' => $amounts['import_base'],
            'import_base' => $amounts['import_base'],
            'discount_amount' => $amounts['discount_amount'],
            'taxable_base' => $amounts['taxable_base'],
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $amounts['total'],
            'source_type' => 'INSCRIPCIO',
            'source_id' => $inscriptionId,
        ];

        if ($this->cents($amounts['discount_amount']) > 0) {
            $line['discount_origin'] = $this->optionalString($inscription, ['DESC_ORIGEN', 'discount_origin'], 'GRUP');
            $line['discount_mode'] = $this->optionalString($inscription, ['DESC_MODE', 'discount_mode'], 'AMOUNT');
            $line['discount_pct'] = $this->optionalString($inscription, ['DESC_PCT', 'discount_pct']);
            $line['discount_text'] = $this->optionalString($inscription, ['DESC_TEXT', 'discount_text'], 'Descompte grup');
            $line['discount_internal_reason'] = 'Preu/descompte de grup congelat per participant';
        }

        return $line;
    }

    private function lineAmounts(array $inscription): array
    {
        $total = $this->money($this->requiredMoneyAliases($inscription, ['TOTAL', 'total', 'A_PAGAR', 'a_pagar'], 'inscription.A_PAGAR'));
        $explicitBase = $this->consistentMoneyAliases($inscription, ['IMPORT_BASE', 'import_base', 'BASE', 'base', 'PREU_BASE', 'preu_base'], 'group gross amount');
        $explicitDiscount = $this->consistentMoneyAliases($inscription, ['DESC_IMPORT', 'discount_amount', 'DESCOMPTE', 'descompte'], 'group discount amount');

        if ($explicitBase !== null && $explicitBase !== '') {
            $base = $this->money($explicitBase);
            $discount = $explicitDiscount === null || $explicitDiscount === ''
                ? $this->money(DecimalAmount::format($this->cents($base) - $this->cents($total)))
                : $this->money($explicitDiscount);
        } else {
            // A nonzero discount without a frozen gross amount cannot be
            // attributed to an invoice line. Never discard it silently or
            // manufacture gross/discount evidence from today's group price.
            if ($explicitDiscount !== null && $explicitDiscount !== ''
                && $this->cents($explicitDiscount) !== 0) {
                throw SifException::validation('Group discount lacks frozen gross amount');
            }
            $base = $total;
            $discount = '0.00';
        }

        $baseCents = $this->cents($base);
        $discountCents = $this->cents($discount);
        $netCents = $this->cents($total);
        if ($baseCents < 0 || $netCents < 0 || $discountCents < 0
            || $baseCents - $discountCents !== $netCents) {
            throw SifException::validation('Group gross, discount and net are inconsistent');
        }

        return [
            'import_base' => $base,
            'discount_amount' => $discount,
            'taxable_base' => $total,
            'total' => $total,
        ];
    }

    private function relation(array $inscription, int $inscriptionId, int $idpag): array
    {
        $relation = [
            'source_type' => 'INSCRIPCIO',
            'source_id' => $inscriptionId,
            'idpag' => $idpag,
            'visible_alumne' => 0,
        ];

        $facturaRelacionada = $this->optional($inscription, ['FACTURA_RELACIONADA', 'factura_relacionada']);
        if ($facturaRelacionada !== null && $facturaRelacionada !== '') {
            // Legacy invoice identity must not be changed by PHP's integer
            // coercion. A malformed prior link requires reconciliation.
            $relation['factura_relacionada'] = $this->positiveId(
                $facturaRelacionada,
                'inscription.FACTURA_RELACIONADA'
            );
        }

        return $relation;
    }

    private function participantName(array $inscription): string
    {
        $name = trim($this->requiredString($inscription, ['NOM', 'nom'], 'inscription.NOM')
            . ' '
            . $this->optionalString($inscription, ['COGNOMS', 'cognoms'], ''));

        if ($name === '') {
            throw SifException::validation('Missing participant name');
        }

        return $name;
    }

    private function detail(array $inscription): string
    {
        $year = $this->positiveId(
            $this->required($inscription, ['ANY', 'any', 'year'], 'inscription.ANY'),
            'inscription.ANY'
        );
        $month = $this->month($this->required($inscription, ['MES', 'mes'], 'inscription.MES'));

        return 'Convocatoria ' . $month . ' ' . $year;
    }

    private function idpag(array $snapshot, array $inscription): int
    {
        $payment = $snapshot['payment'] ?? [];
        if (!is_array($payment)) {
            throw SifException::validation('Invalid payment snapshot');
        }

        // An explicitly supplied but invalid payment ID is not permission
        // to fall back to the first member's IDPAG. The legacy fallback is
        // only for truly absent payment ID fields.
        $value = array_key_exists('idpag', $payment) || array_key_exists('IDPAG', $payment)
            ? $this->consistentPositiveIdAliases($payment, ['idpag', 'IDPAG'], 'payment.IDPAG')
            : $this->consistentPositiveIdAliases($inscription, ['IDPAG', 'idpag'], 'inscription.IDPAG');

        if ($value === null || $value === '') {
            throw SifException::validation('Missing group IDPAG');
        }

        return $this->positiveId($value, 'group IDPAG');
    }

    private function positiveId(mixed $value, string $label): int
    {
        // Source IDs and academic years must survive exact round-trip into
        // MySQL integer keys; avoid float/bool/leading-zero/overflow aliases.
        if (is_int($value)) {
            if ($value > 0) return $value;
        } elseif (is_string($value)
            && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && (string) (int) $value === $value) {
            return (int) $value;
        }
        throw SifException::validation('Invalid ' . $label);
    }

    private function requiredMoneyAliases(array $data, array $keys, string $label): mixed
    {
        $value = $this->consistentMoneyAliases($data, $keys, $label);
        if ($value === null || $value === '') {
            throw SifException::validation('Missing ' . $label);
        }
        return $value;
    }

    private function consistentMoneyAliases(array $data, array $keys, string $label): mixed
    {
        // An unused shadow alias must never silently disagree with the
        // authoritative commercial row or hide malformed monetary precision.
        $selected = $this->optional($data, $keys);
        $reference = null;
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)
                || $data[$key] === null || $data[$key] === '') {
                continue;
            }
            $cents = $this->cents($data[$key]);
            if ($reference !== null && $reference !== $cents) {
                throw SifException::conflict('Contradictory group money aliases: ' . $label);
            }
            $reference = $cents;
        }
        if (($selected === null || $selected === '') && $reference !== null) {
            throw SifException::validation('Missing primary group money alias: ' . $label);
        }
        return $selected;
    }

    private function consistentPositiveIdAliases(array $data, array $keys, string $label): mixed
    {
        $selected = $this->optional($data, $keys);
        $reference = null;
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)
                || $data[$key] === null || $data[$key] === '') {
                continue;
            }
            $id = $this->positiveId($data[$key], $label);
            if ($reference !== null && $reference !== $id) {
                throw SifException::conflict('Contradictory group ID aliases: ' . $label);
            }
            $reference = $id;
        }
        if (($selected === null || $selected === '') && $reference !== null) {
            throw SifException::validation('Missing primary group ID alias: ' . $label);
        }
        return $selected;
    }

    private function itemInscription(mixed $item, int $index): array
    {
        if (!is_array($item) || !isset($item['inscription']) || !is_array($item['inscription'])) {
            throw SifException::validation('Missing group item inscription ' . $index);
        }

        return $item['inscription'];
    }

    private function itemCourse(mixed $item, int $index): array
    {
        if (!is_array($item) || !isset($item['course']) || !is_array($item['course'])) {
            throw SifException::validation('Missing group item course ' . $index);
        }

        return $item['course'];
    }

    private function month(mixed $value): string
    {
        if (is_numeric($value)) {
            return str_pad((string) (int) $value, 2, '0', STR_PAD_LEFT);
        }

        $month = trim((string) $value);
        if ($month === '') {
            throw SifException::validation('Invalid inscription.MES');
        }

        return $month;
    }

    private function money(mixed $value): string
    {
        return DecimalAmount::format($this->cents($value));
    }

    private function cents(mixed $value): int
    {
        // DEC-SIF-2026-10-12: do not hide invalid source precision before
        // InvoicePayloadValidator. DecimalAmount also supports legacy floats;
        // this fiscal boundary intentionally accepts only strings and integers.
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid group money amount: expected decimal string or integer');
        }

        try {
            return DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $error) {
            throw SifException::validation('Invalid group money amount: ' . $error->getMessage());
        }
    }

    private function addCents(int $sum, mixed $amount): int
    {
        $cents = $this->cents($amount);
        if (($cents > 0 && $sum > PHP_INT_MAX - $cents)
            || ($cents < 0 && $sum < PHP_INT_MIN - $cents)) {
            throw SifException::validation('Group monetary total exceeds integer capacity');
        }

        return $sum + $cents;
    }

    private function requiredArray(array $data, string $key): array
    {
        if (!array_key_exists($key, $data) || !is_array($data[$key])) {
            throw SifException::validation("Missing snapshot {$key}");
        }

        return $data[$key];
    }

    private function requiredString(array $data, array $keys, string $label): string
    {
        $value = $this->required($data, $keys, $label);
        $string = trim((string) $value);
        if ($string === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $string;
    }

    private function required(array $data, array $keys, string $label): mixed
    {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $value;
    }

    private function optionalString(array $data, array $keys, ?string $default = null): ?string
    {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            return $default;
        }

        return trim((string) $value);
    }

    private function optional(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                return $data[$key];
            }
        }

        return null;
    }
}

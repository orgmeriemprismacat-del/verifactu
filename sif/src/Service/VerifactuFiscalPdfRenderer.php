<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class VerifactuFiscalPdfRenderer implements FiscalDocumentRendererInterface
{
    public function __construct(
        private PdfEngineInterface $pdf,
        private QrCodePngEncoderInterface $qrEncoder,
        private AeatInvoiceQrUrlBuilder $qrUrlBuilder,
        private string $issuerNif,
        private string $issuerName,
        private int $qrSizeMm = 35,
        private bool $transitionalOnly = false
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->issuerName = trim($this->issuerName);
        if ($this->issuerName === '' || $this->qrSizeMm < 30 || $this->qrSizeMm > 40) {
            throw new \RuntimeException('Invalid VERI*FACTU PDF renderer configuration');
        }
    }

    public function render(array $snapshot, array $job): array
    {
        if (strtoupper(trim((string) ($job['DOCUMENT_TYPE'] ?? ''))) !== 'PDF') {
            throw SifException::validation('VERI*FACTU PDF renderer only accepts PDF jobs');
        }

        $invoice = $snapshot['invoice'] ?? null;
        $payload = $snapshot['payload'] ?? null;
        if (!is_array($invoice) || !is_array($payload)) {
            throw SifException::validation('Invalid immutable invoice snapshot for PDF');
        }

        $frozenIssuer = $this->frozenIssuerIdentity($payload);
        // An immutable fiscal total must retain its exact decimal string
        // type. A cast here would silently launder a float (e.g. 120.0)
        // into a seemingly valid QR amount before the strict QR builder.
        $total = $payload['totals']['total'] ?? null;
        if (!is_string($total)) {
            throw SifException::validation('Immutable invoice total for AEAT QR must be an exact decimal string');
        }
        $qr = [];
        $png = '';
        if ($this->transitionalOnly && ($payload['fiscal_qr_enabled'] ?? null) !== false) {
            throw SifException::conflict('Non-transitional PDF requires separate review');
        }
        if (FiscalRuntimeFlags::qrForFrozenPayload($payload)) {
            $qr = $this->qrUrlBuilder->build(
                $frozenIssuer['nif'],
                (string) ($invoice['num_visible'] ?? ''),
                (string) ($invoice['issued_at'] ?? ''),
                $total
            );

            if (($qr['error_correction'] ?? null) !== 'M') {
                throw SifException::conflict('QR configuration must use error correction level M');
            }

            $png = $this->qrEncoder->encode((string) $qr['url'], 'M');
            if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
                throw SifException::conflict('QR encoder returned invalid PNG bytes');
            }
        }

        $html = $this->html($invoice, $payload, $qr, $png);
        $pdf = $this->pdf->renderHtml($html);
        // Match the minimum recognizability already required when recovering
        // published bytes. A partial engine response must not become READY
        // merely because it begins with a PDF header. The final EOF marker
        // must be the last non-whitespace content (not an earlier PDF revision).
        if (!str_starts_with($pdf, '%PDF-')
            || preg_match('/%%EOF[ \t\r\n]*\z/', $pdf) !== 1) {
            throw SifException::conflict('PDF engine returned invalid PDF bytes');
        }

        return ['contents' => $pdf, 'extension' => 'pdf'];
    }

    private function html(array $invoice, array $payload, array $qr, string $png): string
    {
        $frozenIssuer = $this->frozenIssuerIdentity($payload);
        $invoiceType = $this->validatedInvoiceType($invoice, $payload);
        $this->assertAeatDocumentAmounts($invoice, $payload);
        $rectificationMeta = $this->rectificationMetadata($invoiceType, $payload);
        $taxMeta = $this->taxMetadata($payload) . $this->taxBreakdownMetadata($payload);
        $exemptionLegalText = PrismaInvoiceExemptionLegalNotice::fromFrozenPayload($payload);
        // Validate the complete fiscal address before presentation. All
        // values remain owned by the immutable ALTA (never by live settings).
        $this->issuerAddressMetadata($payload);
        $issuerFrozen = $payload['fiscal_snapshot']['issuer'];
        $issuerPostalLines = $this->e(trim((string) $issuerFrozen['address']))
            . '<br>' . $this->e(trim((string) $issuerFrozen['postal_code']) . ' '
                . trim((string) $issuerFrozen['city']));
        $issuerProvince = trim((string) ($issuerFrozen['province'] ?? ''));
        $issuerCountry = trim((string) ($issuerFrozen['country'] ?? ''));
        if ($issuerProvince !== '' && strcasecmp($issuerProvince, trim((string) $issuerFrozen['city'])) !== 0) {
            $issuerPostalLines .= '<br>' . $this->e($issuerProvince);
        }
        if ($issuerCountry !== '' && strtoupper($issuerCountry) !== 'ES') {
            $issuerPostalLines .= '<br>' . $this->e($issuerCountry);
        }
        $title = match ($invoiceType) {
            'F2' => 'Factura simplificada ',
            'R5' => 'Factura rectificativa de factura simplificada ',
            default => str_starts_with($invoiceType, 'R') ? 'Factura rectificativa ' : 'Factura ',
        };

        $billing = is_array($payload['billing'] ?? null) ? $payload['billing'] : [];
        $this->assertRecipientDocumentRequirements($invoiceType, $billing);
        // Present only the identification choice of the immutable AEAT alta.
        // An international ID is not a Spanish NIF, and the PDF may be
        // regenerated later with the issuance flag disabled.
        $recipientIdentifier = $this->immutableRecipientIdentifier($invoiceType, $billing, $payload);
        $operationDate = $this->operationDateMetadata($invoice, $payload);
        $uc004=Uc004InvoicePresentation::from($payload);
        $lines = $uc004['lines']??(is_array($payload['lines'] ?? null) ? $payload['lines'] : []);
        $rows = '';
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $concept = trim((string) ($line['concept'] ?? $line['detail'] ?? ''));
            if ($concept === '') {
                throw SifException::conflict('Invoice PDF requires each operation to have a description');
            }
            // Only independent manual invoices have the approved separate
            // operator-entered detail contract. Other invoice families keep
            // their current immutable rendering semantics.
            if ($uc004!==null || str_starts_with((string)($payload['idempotency_key']??''),'INTRANET|INDEPENDENT|')) {
                $detail=trim((string)($line['detail']??''));
                if($detail!=='' && $detail!==$concept) $concept.="\n".$detail;
            }
            $discount = $line['discount_amount'] ?? null;
            // A separate negative discount row already explains the
            // deduction in the table. Do not add a duplicate inline note.
            if ($discount !== null
                && $this->moneyInCents((string) $discount) !== 0
                && $this->moneyInCents((string) ($line['total'] ?? '0.00')) >= 0) {
                $concept .= ' — Descompte no inclòs al preu unitari: '
                    . $this->centsAsMoney($this->moneyInCents((string) $discount)) . ' EUR';
            }
            // A school-issued manual invoice may contain intentional line breaks.
            // Escape each line before inserting BR tags; never accept markup
            // from the fiscal concept itself.
            $conceptHtml = implode('<br>', array_map(
                fn (string $line): string => $this->e($line),
                preg_split('/\r\n|\r|\n/u', $concept) ?: [$concept]
            ));
            $rows .= '<tr><td>' . $conceptHtml . '</td>'
                . '<td class="num">' . $this->e((string) ($line['quantity'] ?? '')) . '</td>'
                . '<td class="num">' . $this->e((string) ($line['unit_price'] ?? '')) . '</td>'
                . '<td class="num">' . $this->e((string) ($line['total'] ?? '')) . '</td></tr>';
        }

        $street = trim((string) ($billing['address'] ?? ''));
        $city = trim((string) ($billing['city'] ?? ''));
        $province = trim((string) ($billing['province'] ?? ''));
        $country = trim((string) ($billing['country'] ?? ''));
        $postalCity = trim(trim((string) ($billing['cp'] ?? '')) . ' ' . $city);
        // In the printed invoice, province belongs beside the city:
        // 17486 Castelló d'Empúries (Girona). Keep the frozen spelling,
        // avoid redundant (Girona) after Girona, and never alter the ALTA.
        if ($province !== '' && $city !== '' && strcasecmp($province, $city) !== 0) {
            $postalCity .= ' (' . $province . ')';
        }
        $address = array_values(array_filter([
            $street,
            $postalCity,
            ($province !== '' && $city === '') ? $province : '',
            ($country !== '' && strtoupper($country) !== 'ES') ? $country : '',
        ], static fn (string $v): bool => $v !== ''));
        $recipientPostalLines = implode('<br>', array_map(
            fn (string $value): string => $this->e($value), $address
        ));

        $qrData = 'data:image/png;base64,' . base64_encode($png);
        $size = $this->qrSizeMm . 'mm';
        // AEAT: a single fiscal QR at the beginning of the first page,
        // before the invoice content. No repeating PDF header/footer.
        $qrHeader = $qr === [] ? '' : '<div class="qr"><div class="qr-label">' . $this->e((string) $qr['label']) . '</div>'
            . '<img alt="QR tributario VERI*FACTU" src="' . $qrData . '"'
            . '><div class="vf">' . $this->e((string) $qr['verifactu_legend']) . '</div></div>';

        // The markup remains valid for Dompdf, but the bundled tFPDF engine
        // reads the fiscal sections and draws a print-native PrisMa layout.
        // No CSS-only assumption is allowed on PAY/Comvive.
        return '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . '@page{margin:14mm}body{font-family:Roboto,Arial,sans-serif;font-size:9pt;color:#273B55}'
            . '.invoice-issuer,.invoice-recipient{display:inline-block;vertical-align:top;width:45%;'
            . 'padding:4mm;background:#fafbfb;border:1px solid #e5eaeb;border-radius:2mm}'
            . '.invoice-recipient{margin-left:2%}.invoice-dates{margin:2mm 0 5mm}'
            . '.invoice-tax,.invoice-rectification{margin-top:5mm;font-size:8.5pt;color:#5A6A7C}'
            . '.grid{width:100%;border-collapse:collapse;margin-top:5mm}'
            . '.grid th{background:#EAEEF6;color:#496BAA;text-align:left;font-size:8pt}'
            . '.grid th,.grid td{border-bottom:1px solid #e4e8e9;padding:2.5mm}'
            . '.num{text-align:right}.qr{float:right;text-align:center;page-break-inside:avoid}'
            . '.qr img{display:block;margin:1mm auto 0;width:' . $size . ';height:' . $size . '}'
            . '.qr-label{font-weight:bold;font-size:8pt}.vf{font-weight:bold;font-size:9pt;margin-top:2mm}'
            . 'h1{color:#496BAA;font-size:17pt;margin:0 0 5mm}.meta{margin-bottom:5mm}'
            . '.invoice-total{text-align:right;background:#EAEEF6;padding:4mm;font-size:14pt}'
            . '.invoice-exemption-law{font-size:7.3pt;line-height:1.3;color:#60759A;margin-top:5mm}'
            . '</style></head><body data-prisma-fiscal="v2"'
            . ' data-invoice-number="' . $this->e((string) ($invoice['num_visible'] ?? '')) . '"'
            . ' data-fiscal-qr="' . ($qr === [] ? '0' : '1') . '"'
            . ' data-invoice-type="' . $this->e($invoiceType) . '">'
            . $qrHeader
            . '<h1>' . $title . $this->e((string) ($invoice['num_visible'] ?? '')) . '</h1>'
            . '<div class="meta">'
            . '<div class="invoice-issuer"><strong>' . $this->e($frozenIssuer['name']) . '</strong><br>'
            . 'NIF: ' . $this->e($frozenIssuer['nif']) . '<br>'
            . $issuerPostalLines . '</div>'
            . '<div class="invoice-dates">Data d’emissió: '
            . $this->e($this->printDate((string) ($invoice['issued_at'] ?? ''))) . '<br>'
            . $operationDate . '</div>'
            . '<div class="invoice-recipient"><strong>'
            . $this->e((string) ($billing['name'] ?? '')) . '</strong><br>'
            . $this->e($recipientIdentifier) . '<br>'
            . $recipientPostalLines . '</div>'
            . '<div class="invoice-rectification">' . $rectificationMeta . '</div>'
            . '<div class="invoice-tax">' . $taxMeta . '</div></div>'
            . '<table class="grid"><thead><tr><th>Concepte</th><th>Quantitat</th><th>Preu unitari</th><th>Total</th></tr></thead><tbody>'
            . $rows . '</tbody></table>'
            . '<p class="invoice-total"><strong>Total factura: '
            . $this->e((string) ($payload['totals']['total'] ?? '')) . ' €</strong></p>'
            . ($exemptionLegalText === null ? ''
                : '<p class="invoice-exemption-law">' . $this->e($exemptionLegalText) . '</p>')
            . '</body></html>';
    }


    /**
     * The invoice type must agree with the hash-verified fiscal payload.
     * Never infer rectifications from series, file names or client metadata.
     */
    /**
     * A PDF's issuer address must come from the hash-verified issuance-time
     * snapshot. NEVER substitute today's runtime configuration for history.
     */
    /**
     * Source of truth for historical invoice render and fiscal QR identity.
     * The currently configured emitter may have been renamed since issuance.
     */
    /**
     * Article 6 complete invoices require the recipient identity and address.
     * Simplified invoices follow Article 7 and must not be forced into F1.
     * Additional situations requiring the recipient NIF remain a functional
     * policy gate, not a silent assumption from the PDF renderer.
     */
    private function assertRecipientDocumentRequirements(string $type, array $billing): void
    {
        if (in_array($type, ['F2', 'R5'], true)) {
            return;
        }
        foreach (['name', 'address', 'cp', 'city', 'country'] as $field) {
            $value = $billing[$field] ?? null;
            // UC-087: match pre-issuance meaningful UTF-8 presence, rather
            // than accepting a visually empty field made of Cf/Z characters.
            if (!is_string($value)
                || preg_match('/[^\p{Z}\p{C}]/u', $value) !== 1
                // Do not silently replace invalid immutable fiscal text
                // during PDF HTML rendering (XML 1.0 noncharacters included).
                || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $value) !== 1) {
                throw SifException::conflict(
                    'Complete invoice PDF requires recipient ' . $field . ' in frozen billing'
                );
            }
        }
        if (($billing['country'] ?? null) === 'ES') {
            $province = $billing['province'] ?? null;
            if (!is_string($province)
                || preg_match('/[^\p{Z}\p{C}]/u', $province) !== 1
                || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $province) !== 1) {
                throw SifException::conflict('Complete ES invoice PDF requires recipient province');
            }
        } elseif (array_key_exists('province', $billing)
            && $billing['province'] !== null && $billing['province'] !== '') {
            $province = $billing['province'];
            if (!is_string($province)
                || preg_match('/[^\p{Z}\p{C}]/u', $province) !== 1
                || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $province) !== 1) {
                throw SifException::conflict('Optional foreign invoice province is not XML-safe');
            }
        }
    }

    /**
     * UC-087: the printable recipient MUST match the immutable AEAT choice.
     * No current checkout feature flag is consulted to re-render historical
     * documents: this is a read-only integrity check, never an issuance path.
     */
    private function immutableRecipientIdentifier(string $type, array $billing, array $payload): string
    {
        if (in_array($type, ['F2', 'R5'], true)) {
            // Simplified invoices have no AEAT Destinatarios choice.
            return (string) ($billing['nif'] ?? '');
        }

        $frozen = $payload['fiscal_snapshot']['invoice']['billing'] ?? null;
        // The immutable snapshot is mandatory for complete invoices.
        // Missing evidence must fail closed rather than trusting a mutable
        // projection of billing that merely resembles an AEAT recipient.
        if (!is_array($frozen) || $frozen !== $billing) {
            throw SifException::conflict('PDF recipient differs from immutable fiscal snapshot');
        }

        $recipients = $payload['aeat']['record']['Destinatarios']['IDDestinatario'] ?? null;
        if (!is_array($recipients) || !array_is_list($recipients)
            || count($recipients) !== 1 || !is_array($recipients[0])) {
            throw SifException::conflict('PDF requires one immutable AEAT recipient');
        }
        $recipient = $recipients[0];
        $name = $recipient['NombreRazon'] ?? null;
        if (!is_string($name) || trim($name) === ''
            || !is_string($billing['name'] ?? null)
            || !hash_equals(trim($name), trim($billing['name']))) {
            throw SifException::conflict('PDF recipient name differs from immutable AEAT record');
        }

        $hasNif = array_key_exists('NIF', $recipient);
        $hasOther = array_key_exists('IDOtro', $recipient);
        if ($hasNif === $hasOther || !is_string($billing['nif'] ?? null)) {
            throw SifException::conflict('PDF requires an unambiguous immutable recipient ID');
        }

        if ($hasNif) {
            $nif = $recipient['NIF'];
            if (!is_string($nif) || $nif === ''
                || !hash_equals($nif, strtoupper(trim($billing['nif'])))
                || (array_key_exists('id_type', $billing)
                    && $billing['id_type'] !== 'NIF')
                || (isset($billing['id_country']) && $billing['id_country'] !== '')) {
                throw SifException::conflict('PDF NIF differs from immutable AEAT recipient');
            }
            return 'NIF: ' . $nif;
        }

        $other = $recipient['IDOtro'];
        if (!is_array($other)
            || !is_string($other['ID'] ?? null) || $other['ID'] === ''
            || !is_string($other['IDType'] ?? null)
            || !is_string($other['CodigoPais'] ?? null)
            || !hash_equals($other['ID'], $billing['nif'])
            || ($billing['id_type'] ?? null) !== $other['IDType']
            || ($billing['id_country'] ?? null) !== $other['CodigoPais']) {
            throw SifException::conflict('PDF IDOtro differs from immutable AEAT recipient');
        }
        return 'IDOtro (' . $other['IDType'] . ', ' . $other['CodigoPais'] . '): ' . $other['ID'];
    }

    /**
     * Display-only Catalan date; never changes the immutable issuance date or
     * the date used in the AEAT registration and fiscal QR.
     */
    private function printDate(string $dateTime): string
    {
        $ymd = substr(trim($dateTime), 0, 10);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $ymd, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw SifException::conflict('Invalid immutable issue date for PDF presentation');
        }
        return $parts[3] . '/' . $parts[2] . '/' . $parts[1];
    }

    private function operationDateMetadata(array $invoice, array $payload): string
    {
        $date = trim((string) ($payload['fiscal_snapshot']['invoice']['operation_date'] ?? ''));
        if ($date === '') {
            return '';
        }

        $issued = substr((string) ($invoice['issued_at'] ?? ''), 0, 10);
        $issueDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $issued);
        $operation = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
        if ($issueDate === false || $operation === false
            || $issueDate->format('Y-m-d') !== $issued
            || $operation->format('Y-m-d') !== substr($date, 0, 10)) {
            throw SifException::conflict('Invalid frozen invoice issue or operation date');
        }
        // A valid frozen operation date is shown even when it happens on the
        // issue day. Do not infer one if the ALTA does not contain it.
        return '<strong>Data d’operació:</strong> '
            . $this->e($operation->format('d/m/Y')) . '<br>';
    }

    private function frozenIssuerIdentity(array $payload): array
    {
        $issuer = $payload['fiscal_snapshot']['issuer'] ?? null;
        if (!is_array($issuer)) {
            throw SifException::conflict('PDF issuer identity is missing from immutable fiscal snapshot');
        }
        $name = trim((string) ($issuer['name'] ?? ''));
        $nif = strtoupper(trim((string) ($issuer['nif'] ?? '')));
        if ($name === '' || $nif === '') {
            throw SifException::conflict('PDF immutable issuer name or NIF missing');
        }

        return ['name' => $name, 'nif' => $nif];
    }

    private function issuerAddressMetadata(array $payload): string
    {
        $issuer = $payload['fiscal_snapshot']['issuer'] ?? null;
        if (!is_array($issuer)) {
            throw SifException::conflict('PDF requires frozen fiscal issuer identity');
        }

        $values = [];
        foreach (['address', 'postal_code', 'city', 'country'] as $field) {
            $value = trim((string) ($issuer[$field] ?? ''));
            if ($value === '' || strlen($value) > 250) {
                throw SifException::conflict(
                    'PDF requires complete immutable issuer fiscal address (' . $field . ')'
                );
            }
            $values[$field] = $value;
        }
        $province = trim((string) ($issuer['province'] ?? ''));
        if (strlen($province) > 250) {
            throw SifException::conflict('Invalid issuer province in immutable fiscal snapshot');
        }

        return '<strong>Adreça fiscal emissor:</strong> '
            . $this->e($values['address']) . ' · '
            . $this->e($values['postal_code']) . ' '
            . $this->e($values['city'])
            . ($province !== '' ? ' · ' . $this->e($province) : '')
            . ' · ' . $this->e($values['country']) . '<br>';
    }

    private function validatedInvoiceType(array $invoice, array $payload): string
    {
        $type = strtoupper(trim((string) ($invoice['type'] ?? '')));
        $payloadType = strtoupper(trim((string) ($payload['type'] ?? '')));
        if (
            !in_array($type, ['F1', 'F2', 'R1', 'R2', 'R3', 'R4', 'R5'], true)
            || !hash_equals($type, $payloadType)
        ) {
            throw SifException::conflict('PDF fiscal invoice type does not match the immutable snapshot');
        }

        return $type;
    }

    /**
     * Render rectification evidence from the same verified immutable payload
     * that was used to create the fiscal registration record.
     */
    private function rectificationMetadata(string $type, array $payload): string
    {
        if (!str_starts_with($type, 'R')) {
            return '';
        }

        $rectification = $payload['rectification'] ?? null;
        if (!is_array($rectification)) {
            throw SifException::conflict('Rectification PDF requires a frozen rectification snapshot');
        }

        $mode = strtoupper(trim((string) ($rectification['mode'] ?? '')));
        $reason = trim((string) ($rectification['reason'] ?? ''));
        $originals = $rectification['invoices'] ?? null;
        if (
            !in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)
            || $reason === ''
            || !is_array($originals)
            || $originals === []
        ) {
            throw SifException::conflict('Rectification PDF is missing its mode, reason or original invoices');
        }

        $aeatRecord = $payload['aeat']['record'] ?? null;
        $aeatMode = strtoupper(trim((string) ($aeatRecord['TipoRectificativa'] ?? '')));
        $expectedAeatMode = $mode === 'SUBSTITUCIO' ? 'S' : 'I';
        if (!is_array($aeatRecord) || !hash_equals($expectedAeatMode, $aeatMode)) {
            throw SifException::conflict('Rectification PDF mode differs from immutable AEAT data');
        }
        if (strtoupper(trim((string) ($aeatRecord['TipoFactura'] ?? ''))) !== $type) {
            throw SifException::conflict('Rectification PDF tax type differs from AEAT snapshot');
        }

        $aeatOriginals = $aeatRecord['FacturasRectificadas']['IDFacturaRectificada'] ?? null;
        if (!is_array($aeatOriginals) || count($aeatOriginals) !== count($originals)) {
            throw SifException::conflict('AEAT original invoice references differ from rectification PDF');
        }
        $aeatNumbers = [];
        $frozenNumbers = [];
        foreach ($aeatOriginals as $item) {
            if (!is_array($item) || trim((string) ($item['NumSerieFactura'] ?? '')) === '') {
                throw SifException::conflict('Invalid AEAT rectified invoice number in frozen PDF snapshot');
            }
            $aeatNumbers[] = trim((string) $item['NumSerieFactura']);
        }
        foreach ($originals as $item) {
            if (!is_array($item) || trim((string) ($item['number'] ?? '')) === '') {
                throw SifException::conflict('Invalid original invoice reference in frozen PDF snapshot');
            }
            $frozenNumbers[] = trim((string) $item['number']);
        }
        sort($aeatNumbers);
        sort($frozenNumbers);
        if ($aeatNumbers !== $frozenNumbers) {
            throw SifException::conflict('Rectification PDF references different original invoices than AEAT');
        }

        if ($mode === 'DIFERENCIES' && array_key_exists('ImporteRectificacion', $aeatRecord)) {
            throw SifException::conflict('Differences rectification must not contain substitution amounts');
        }

        $text = '<strong>Tipus fiscal:</strong> ' . $this->e($type) . '<br>'
            . '<strong>Modalitat:</strong> '
            . ($mode === 'SUBSTITUCIO' ? 'Per substitució (S)' : 'Per diferències (I)')
            . '<br><strong>Motiu:</strong> ' . $this->e($reason) . '<br>'
            . '<strong>Factura/es rectificada/es:</strong><br>';

        foreach ($originals as $original) {
            if (!is_array($original)) {
                throw SifException::conflict('Invalid original invoice in rectification snapshot');
            }
            $number = trim((string) ($original['number'] ?? ''));
            $date = trim((string) ($original['issue_date'] ?? ''));
            if ($number === '' || $date === '') {
                throw SifException::conflict('Original invoice number/date missing from rectification PDF');
            }
            $text .= $this->e($number) . ' — ' . $this->e($date) . '<br>';
        }

        if ($mode === 'SUBSTITUCIO') {
            $originalAmounts = $rectification['original_amounts'] ?? null;
            if (
                !is_array($originalAmounts)
                || !is_numeric($originalAmounts['taxable_base'] ?? null)
                || !is_numeric($originalAmounts['iva_import'] ?? null)
            ) {
                throw SifException::conflict('Substitution PDF requires original taxable base and tax');
            }

            $aeatAmounts = $aeatRecord['ImporteRectificacion'] ?? null;
            if (!is_array($aeatAmounts)
                || $this->moneyInCents((string) ($aeatAmounts['BaseRectificada'] ?? ''))
                    !== $this->moneyInCents((string) $originalAmounts['taxable_base'])
                || $this->moneyInCents((string) ($aeatAmounts['CuotaRectificada'] ?? ''))
                    !== $this->moneyInCents((string) $originalAmounts['iva_import'])) {
                throw SifException::conflict('Original substitution amounts differ from immutable AEAT data');
            }

            $totals = $payload['totals'] ?? [];
            if (
                !is_numeric($totals['taxable_base'] ?? null)
                || !is_numeric($totals['iva_import'] ?? null)
            ) {
                throw SifException::conflict('Substitution PDF requires corrected taxable base and tax');
            }

            $text .= '<strong>Base rectificada:</strong> '
                . $this->e((string) $originalAmounts['taxable_base'])
                . ' €<br><strong>Quota IVA rectificada:</strong> '
                . $this->e((string) $originalAmounts['iva_import'])
                . ' €<br><strong>Variació de base:</strong> '
                . $this->e($this->moneyDifference(
                    (string) $totals['taxable_base'],
                    (string) $originalAmounts['taxable_base']
                ))
                . ' €<br><strong>Variació de quota IVA:</strong> '
                . $this->e($this->moneyDifference(
                    (string) $totals['iva_import'],
                    (string) $originalAmounts['iva_import']
                ))
                . ' €<br><strong>Imports:</strong> Valors correctes després de la substitució.<br>';
        } else {
            $text .= '<strong>Imports:</strong> Diferència de la rectificació, amb el seu signe.<br>';
        }

        return $text;
    }


    /**
     * Exact two-decimal arithmetic; monetary deltas must not depend on floats.
     */
    private function moneyDifference(string $corrected, string $original): string
    {
        $toCents = static function (string $amount): int {
            $amount = trim($amount);
            if (preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D', $amount, $match) !== 1) {
                throw SifException::conflict('Rectification PDF contains an invalid monetary amount');
            }

            $fraction = str_pad($match[3] ?? '', 2, '0');
            $value = ((int) $match[2] * 100) + (int) $fraction;
            return ($match[1] === '-' ? -$value : $value);
        };

        $difference = $toCents($corrected) - $toCents($original);
        $absolute = abs($difference);
        return ($difference < 0 ? '-' : '') . intdiv($absolute, 100)
            . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    private function taxMetadata(array $payload): string
    {
        $totals = $payload['totals'] ?? null;
        if (
            !is_array($totals)
            || !is_numeric($totals['taxable_base'] ?? null)
            || !is_numeric($totals['iva_import'] ?? null)
        ) {
            throw SifException::conflict('PDF requires frozen taxable base and IVA quota');
        }

        $regime = strtoupper(trim((string) ($totals['iva_regim'] ?? '')));
        if ($regime === '') {
            throw SifException::conflict('PDF requires frozen IVA classification');
        }

        $meta = '<strong>Base imposable:</strong> '
            . $this->e((string) $totals['taxable_base']) . ' €<br>'
            . '<strong>Quota IVA:</strong> '
            . $this->e((string) $totals['iva_import']) . ' €<br>'
            . '<strong>Règim IVA:</strong> ' . $this->e($regime) . '<br>';

        if ($regime === 'EXEMPT') {
            // The header-level exemption reason is optional in the normalized
            // fiscal payload. The legal AEAT classification lives in each
            // frozen Desglose detail and is printed in taxBreakdownMetadata().
            $reason = strtoupper(trim((string) ($totals['exemption_reason'] ?? '')));
            if ($reason !== '') {
                $details = $payload['aeat']['record']['Desglose']['DetalleDesglose'] ?? null;
                $matched = false;
                foreach (is_array($details) ? $details : [] as $detail) {
                    if (is_array($detail)
                        && $reason === strtoupper(trim((string) ($detail['OperacionExenta'] ?? '')))) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    throw SifException::conflict('Exemption reason disagrees with frozen AEAT details');
                }
                $meta .= '<strong>Exempció:</strong> ' . $this->e($reason) . '<br>';
            }
        }

        // Do not print the aggregate iva_pct as a single effective VAT rate:
        // invoices may have different rates in their immutable line items.
        // Each distinct rate is printed by taxBreakdownMetadata().

        return $meta;
    }


    /**
     * Show each fiscal regime/rate separately and ensure the visible breakdown
     * reconciles exactly with the immutable invoice totals (integer cents).
     */

    /**
     * Fiscal PDF bytes and QR must refer to the same frozen AEAT invoice.
     * Unlike document labels, these comparisons are a release gate.
     */
    private function assertAeatDocumentAmounts(array $invoice, array $payload): void
    {
        $record = $payload['aeat']['record'] ?? null;
        $identity = $record['IDFactura'] ?? null;
        $frozenIssuer = $payload['fiscal_snapshot']['issuer']['nif'] ?? null;
        $frozenIssuerName = $payload['fiscal_snapshot']['issuer']['name'] ?? null;
        if (!is_array($record) || !is_array($identity)
            || !is_string($frozenIssuer) || trim($frozenIssuer) === ''
            || !is_string($frozenIssuerName) || trim($frozenIssuerName) === '') {
            throw SifException::conflict('Fiscal PDF requires the immutable AEAT invoice and issuer');
        }

        $documentNumber = trim((string) ($invoice['num_visible'] ?? ''));
        $documentDate = trim((string) ($invoice['issued_at'] ?? ''));
        $issuedDay = substr($documentDate, 0, 10);
        $fiscalDate = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $issuedDay, $parts) === 1
            ? "{$parts[3]}-{$parts[2]}-{$parts[1]}" : '';

        if (
            !hash_equals(strtoupper(trim($frozenIssuer)), strtoupper(trim((string) ($identity['IDEmisorFactura'] ?? ''))))
            || !hash_equals(trim($frozenIssuerName), trim((string) ($record['NombreRazonEmisor'] ?? '')))
            || !hash_equals($documentNumber, trim((string) ($identity['NumSerieFactura'] ?? '')))
            || $fiscalDate === ''
            || !hash_equals($fiscalDate, trim((string) ($identity['FechaExpedicionFactura'] ?? '')))
            || strtoupper(trim((string) ($record['TipoFactura'] ?? '')))
                !== strtoupper(trim((string) ($invoice['type'] ?? '')))
        ) {
            throw SifException::conflict('Fiscal PDF/QR identity differs from immutable AEAT identity');
        }

        $totals = $payload['totals'] ?? null;
        if (!is_array($totals)
            || $this->moneyInCents((string) ($record['ImporteTotal'] ?? ''))
                !== $this->moneyInCents((string) ($totals['total'] ?? ''))
            || $this->moneyInCents((string) ($record['CuotaTotal'] ?? ''))
                !== $this->moneyInCents((string) ($totals['iva_import'] ?? ''))) {
            throw SifException::conflict('Fiscal PDF amount or IVA differs from immutable AEAT totals');
        }

        $details = $record['Desglose']['DetalleDesglose'] ?? null;
        if (!is_array($details) || $details === []) {
            throw SifException::conflict('Fiscal PDF has no immutable AEAT tax breakdown');
        }

        $baseCents = 0;
        $quotaCents = 0;
        foreach ($details as $detail) {
            if (!is_array($detail)
                || !array_key_exists('BaseImponibleOimporteNoSujeto', $detail)) {
                throw SifException::conflict('Incomplete AEAT tax breakdown for PDF');
            }
            if (array_key_exists('CuotaRecargoEquivalencia', $detail)
                && $this->moneyInCents((string) $detail['CuotaRecargoEquivalencia']) !== 0) {
                throw SifException::conflict('PDF template cannot represent equivalence surcharge');
            }

            $baseCents += $this->moneyInCents((string) $detail['BaseImponibleOimporteNoSujeto']);
            $quotaCents += $this->moneyInCents((string) ($detail['CuotaRepercutida'] ?? '0.00'));
        }

        if ($baseCents !== $this->moneyInCents((string) ($totals['taxable_base'] ?? ''))
            || $quotaCents !== $this->moneyInCents((string) ($totals['iva_import'] ?? ''))) {
            throw SifException::conflict('Fiscal PDF tax breakdown differs from immutable AEAT details');
        }
    }

    /**
     * Print the same tax groups as the immutable AEAT registration, including
     * their code, regime, qualification and exemption/non-subject reason.
     * The fiscal hash was verified before the snapshot was loaded.
     */
    private function taxBreakdownMetadata(array $payload): string
    {
        $lines = $payload['lines'] ?? null;
        $totals = $payload['totals'] ?? null;
        $details = $payload['aeat']['record']['Desglose']['DetalleDesglose'] ?? null;
        if (!is_array($lines) || $lines === [] || !is_array($totals)
            || !is_array($details) || $details === []) {
            throw SifException::conflict('Fiscal PDF requires immutable lines and AEAT tax details');
        }

        $sumBase = 0;
        $sumQuota = 0;
        $sumLineTotal = 0;
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw SifException::conflict('Invalid immutable invoice line for PDF');
            }
            $sumBase += $this->moneyInCents((string) ($line['taxable_base'] ?? $line['base'] ?? ''));
            $sumQuota += $this->moneyInCents((string) ($line['iva_import'] ?? '0.00'));
            $sumLineTotal += $this->moneyInCents((string) ($line['total'] ?? ''));
        }

        if ($sumBase !== $this->moneyInCents((string) ($totals['taxable_base'] ?? ''))
            || $sumQuota !== $this->moneyInCents((string) ($totals['iva_import'] ?? ''))
            || $sumLineTotal !== $this->moneyInCents((string) ($totals['total'] ?? ''))) {
            throw SifException::conflict('PDF line-by-line base, VAT or total differs from frozen totals');
        }

        $html = '<strong>Desglossament fiscal per règim i tipus:</strong><br>';
        foreach ($details as $detail) {
            if (!is_array($detail)) {
                throw SifException::conflict('Invalid AEAT tax detail for PDF');
            }
            $taxCode = trim((string) ($detail['Impuesto'] ?? ''));
            $regimeKey = trim((string) ($detail['ClaveRegimen'] ?? ''));
            if ($taxCode === '' || $regimeKey === '') {
                throw SifException::conflict('AEAT PDF detail lacks tax or regime code');
            }

            $html .= 'Impost ' . $this->e($taxCode)
                . ' — Clau règim ' . $this->e($regimeKey)
                . ' — Base/Import: '
                . $this->e($this->centsAsMoney($this->moneyInCents(
                    (string) ($detail['BaseImponibleOimporteNoSujeto'] ?? '')
                ))) . ' €';

            if (isset($detail['OperacionExenta'])) {
                $html .= ' — Exempció: ' . $this->e((string) $detail['OperacionExenta']);
            } else {
                $qualification = trim((string) ($detail['CalificacionOperacion'] ?? ''));
                if ($qualification === '') {
                    throw SifException::conflict('AEAT PDF detail lacks tax qualification or exemption');
                }
                $html .= ' — Qualificació: ' . $this->e($qualification);
                if (isset($detail['TipoImpositivo'])) {
                    $html .= ' — Tipus IVA: ' . $this->e((string) $detail['TipoImpositivo']) . ' %';
                }
                if (isset($detail['CuotaRepercutida'])) {
                    $html .= ' — Quota IVA: '
                        . $this->e($this->centsAsMoney($this->moneyInCents(
                            (string) $detail['CuotaRepercutida']
                        ))) . ' €';
                }
            }
            $html .= '<br>';
        }
        return $html;
    }

    private function moneyInCents(string $amount): int
    {
        $amount = trim($amount);
        if (preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D', $amount, $match) !== 1) {
            throw SifException::conflict('Invalid frozen PDF monetary amount');
        }
        $value = (int) $match[2] * 100 + (int) str_pad($match[3] ?? '', 2, '0');
        return $match[1] === '-' ? -$value : $value;
    }

    private function centsAsMoney(int $cents): string
    {
        $positive = abs($cents);
        return ($cents < 0 ? '-' : '') . intdiv($positive, 100) . '.'
            . str_pad((string) ($positive % 100), 2, '0', STR_PAD_LEFT);
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}


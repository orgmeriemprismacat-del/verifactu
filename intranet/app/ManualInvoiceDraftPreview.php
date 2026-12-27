<?php
declare(strict_types=1);

/**
 * Intranet-only candidate invoice preview. No SIF issue request, no number,
 * no receipt acceptance and no fiscal document. Exact-cent arithmetic only.
 */
final class ManualInvoiceDraftPreview
{
    public static function build(array $input): array
    {
        if (array_keys($input) !== ['action', 'draft'] || $input['action'] !== 'PREVIEW'
            || !is_array($input['draft']) || array_is_list($input['draft'])) {
            throw new InvalidArgumentException('Sol·licitud de previsualització no vàlida', 422);
        }
        $draft = $input['draft'];
        $allowed = ['billing', 'contact', 'entity_id', 'operation', 'lines', 'receipt', 'send_preference'];
        if (array_diff(array_keys($draft), $allowed) !== []
            || !is_array($draft['billing'] ?? null) || !is_array($draft['lines'] ?? null)
            || !is_array($draft['operation'] ?? null) || !is_array($draft['receipt'] ?? null)
            || !is_array($draft['contact'] ?? null)) {
            throw new InvalidArgumentException('Esborrany incomplet o amb camps desconeguts', 422);
        }

        $billing = self::billing($draft['billing']);
        $operation = self::operation($draft['operation']);
        $receipt = self::receipt($draft['receipt']);
        $contact = self::contact($draft['contact']);
        $entityId = $draft['entity_id'] ?? null;
        if ($entityId !== null
            && (!is_int($entityId) || $entityId < 1 || $entityId > 2147483647)) {
            throw new InvalidArgumentException('Identificador d’entitat invàlid', 422);
        }
        $send = $draft['send_preference'] ?? 'ASK_AFTER_READY';
        if (!in_array($send, ['ASK_AFTER_READY', 'NO_OPTIONAL_SEND', 'CONTACT', 'GESTIO'], true)) {
            throw new InvalidArgumentException('Opció de correu no vàlida', 422);
        }

        if (!array_is_list($draft['lines']) || count($draft['lines']) < 1
            || count($draft['lines']) > 30) {
            throw new InvalidArgumentException('Cal indicar entre 1 i 30 conceptes', 422);
        }
        $lines = [];
        $sum = 0;
        $vat = 0;
        $breakdown = [];
        $gross = 0; $discount = 0; $e1Gross = 0;
        foreach ($draft['lines'] as $index => $line) {
            if (!is_array($line) || array_is_list($line)
                || array_diff(array_keys($line), ['concept', 'detail', 'quantity', 'unit_price', 'tax', 'kind']) !== []) {
                throw new InvalidArgumentException('Línia de factura invàlida', 422);
            }
            $kind = array_key_exists('kind', $line) ? $line['kind'] : 'CONCEPT';
            if (!in_array($kind, ['CONCEPT','DISCOUNT'], true)) {
                throw new InvalidArgumentException('Tipus de línia invàlid', 422);
            }
            $isDiscount = $kind === 'DISCOUNT';
            $concept = self::field($line, 'concept', 180);
            if ($isDiscount && strlen($concept)>165) throw new InvalidArgumentException('Concepte del descompte massa llarg',422);
            $detail = self::field($line, 'detail', 500, true, true);
            $quantity = self::quantity($line['quantity'] ?? null);
            $unit = self::money($line['unit_price'] ?? null, false);
            if ($unit < 1) throw new InvalidArgumentException('El preu unitari ha de ser positiu', 422);
            if ($quantity > intdiv(PHP_INT_MAX, $unit)) {
                throw new InvalidArgumentException('Import fora de límits', 422);
            }
            $product = $quantity * $unit;
            if ($product % 100 !== 0) {
                throw new InvalidArgumentException(
                    'La quantitat i el preu generen fraccions de cèntim a la línia ' . ($index + 1), 422
                );
            }
            $base = intdiv($product, 100);
            $taxCode = $line['tax'] ?? null;
            if ($isDiscount) {
                if ($operation['kind'] !== 'INDEPENDENT' || $quantity !== 100 || $taxCode !== 'EXEMPT_E1') {
                    throw new InvalidArgumentException('El descompte manual només és admissible sobre conceptes de formació exempta d’una factura independent.', 422);
                }
                $discount += $base;
                $base = -$base;
                $unit = -$unit;
            } else {
                $gross += $base;
                if ($taxCode === 'EXEMPT_E1') $e1Gross += $base;
            }
            if ($gross > 999999999999 || $discount > 999999999999) {
                throw new InvalidArgumentException('Total de factura fora de límits', 422);
            }
            $rate = match ($taxCode) {
                'EXEMPT_E1' => 0,
                'IVA_4' => 4,
                'IVA_10' => 10,
                'IVA_21' => 21,
                default => throw new InvalidArgumentException('Tractament d’IVA desconegut', 422),
            };
            $tax = intdiv($base * $rate + 50, 100);
            $lineTotal = $base + $tax;
            if ($sum > 999999999999 - $lineTotal) {
                throw new InvalidArgumentException('Total de factura fora de límits', 422);
            }
            $sum += $lineTotal;
            $vat += $tax;
            $breakdown[$taxCode] = ($breakdown[$taxCode] ?? 0) + $base;
            $lines[] = [
                'concept' => $concept, 'detail' => $detail, 'kind' => $kind,
                'quantity' => self::formatQuantity($quantity),
                'unit_price' => self::formatMoney($unit),
                'base' => self::formatMoney($base),
                'iva_pct' => $rate, 'iva_amount' => self::formatMoney($tax),
                'tax' => $taxCode, 'total' => self::formatMoney($lineTotal),
            ];
        }
        if ($discount > 0 && $discount >= $e1Gross) {
            throw new InvalidArgumentException('El descompte ha de ser inferior a la base dels conceptes de formació exempta.', 422);
        }
        if ($sum < 1) throw new InvalidArgumentException('Total no vàlid', 422);
        $known = array_keys($breakdown);
        $homogeneous = count($known) === 1;
        $warnings = [
            'Aquesta és una previsualització d’Intranet, no un document fiscal ni una factura emesa.',
            'Els imports, el destinatari, la cobertura i el pagament encara s’han de verificar al SIF.',
        ];
        if ($operation['kind']==='INDEPENDENT' && $receipt['mode']==='NONE' && !$operation['completed']) {
            $warnings[] = 'Esborrany sense cobrament ni servei confirmat. L’emissió fiscal independent continua condicionada a la política SIF vigent.';
        }
        if (!$homogeneous) {
            $warnings[] = 'Diferents règims fiscals: cal validació del desglossament abans de l’emissió.';
        }
        if ($operation['kind'] !== 'INDEPENDENT') {
            $warnings[] = 'La referència comercial indicada no acredita per si sola la inscripció ni el cobrament.';
        }
        if ($receipt['mode'] === 'BANK_DECLARED') {
            $warnings[] = 'La declaració de transferència no és una prova bancària ni registra un CHARGE.';
            if (self::money($receipt['amount'], false) !== $sum) {
                $warnings[] = 'La quantitat declarada difereix del total: les fraccions i els rebuts compartits necessiten conciliació i cobertura autoritatives del SIF.';
            }
        }

        return [
            'status' => 'DRAFT_PREVIEW_ONLY',
            'issuer' => 'Associació per al Desenvolupament Infantil i Familiar PrisMa',
            'billing' => $billing, 'contact' => $contact, 'entity_id' => $entityId,
            'operation' => $operation, 'receipt' => $receipt, 'lines' => $lines,
            'totals' => [
                'gross' => self::formatMoney($gross), 'discount' => self::formatMoney($discount),
                'taxable_base' => self::formatMoney($sum - $vat),
                'iva_amount' => self::formatMoney($vat),
                'total' => self::formatMoney($sum),
                'breakdown' => array_map(
                    static fn(int $v): string => self::formatMoney($v), $breakdown
                ),
            ],
            'send_preference' => $send, 'warnings' => $warnings,
            'invoice_number' => null, 'uuid_factura' => null, 'pdf' => null,
            'aeat_status' => null, 'can_issue_invoice' => false,
            'money_registered' => false, 'fiscal_document_created' => false,
        ];
    }

    private static function billing(array $raw): array
    {
        $allowed = ['name', 'nif', 'address', 'cp', 'city', 'province', 'country', 'id_type', 'id_country'];
        if (array_diff(array_keys($raw), $allowed) !== []) {
            throw new InvalidArgumentException('Camp fiscal no admès', 422);
        }
        $out = [];
        foreach (['name'=>160,'nif'=>32,'address'=>150,'cp'=>20,
                  'city'=>100,'province'=>100,'country'=>2,'id_type'=>4,'id_country'=>2] as $key=>$max) {
            $out[$key] = self::field($raw, $key, $max,
                in_array($key, ['id_country'], true));
        }
        $out['country'] = strtoupper($out['country']);
        $out['id_type'] = strtoupper($out['id_type']);
        $out['id_country'] = strtoupper($out['id_country']);
        if (!preg_match('/^[A-Z]{2}$/D', $out['country'])
            || !in_array($out['id_type'], ['NIF', '02', '03', '04', '05', '06'], true)
            || ($out['id_type'] === 'NIF' && $out['id_country'] !== '')) {
            throw new InvalidArgumentException('País o identificació fiscal no confirmada', 422);
        }
        if ($out['country'] === 'ES' && !preg_match('/^[0-9]{5}$/D', $out['cp'])) {
            throw new InvalidArgumentException('Codi postal espanyol invàlid', 422);
        }
        if ($out['id_type'] === 'NIF' && !preg_match('/^[A-Za-z0-9]{9}$/D', $out['nif'])) {
            throw new InvalidArgumentException('NIF/CIF fiscal invàlid', 422);
        }
        if ($out['id_type'] !== 'NIF' && !preg_match('/^[A-Z]{2}$/D', $out['id_country'])) {
            throw new InvalidArgumentException('Cal el país de la identificació estrangera', 422);
        }
        return $out;
    }

    private static function operation(array $raw): array
    {
        if (array_diff(array_keys($raw), ['kind', 'reference', 'date', 'completed']) !== []) {
            throw new InvalidArgumentException('Operació no vàlida', 422);
        }
        $kind = $raw['kind'] ?? null;
        if (!in_array($kind, ['CURS', 'PACK', 'GRUP', 'INDEPENDENT'], true)) {
            throw new InvalidArgumentException('Origen de factura desconegut', 422);
        }
        $ref = self::field($raw, 'reference', 80);
        $date=self::field($raw,'date',10,true);
        if ($date!=='' && !self::validDate($date)) {
            throw new InvalidArgumentException('Data d’operació invàlida',422);
        }
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
        if ($date!=='' && $date>$today) {
            throw new InvalidArgumentException('La data de servei no pot ser futura',422);
        }
        $completed=$raw['completed']??false;
        if (!is_bool($completed)
            || ($completed===true && $date==='')
            || ($kind==='INDEPENDENT' && !$completed && $date!=='')) {
            throw new InvalidArgumentException(
                'La data ha de correspondre a un servei realment prestat',422
            );
        }
        return ['kind'=>$kind,'reference'=>$ref,'date'=>$date,'completed'=>$completed];
    }

    private static function receipt(array $raw): array
    {
        if (array_diff(array_keys($raw), ['mode', 'bank', 'reference', 'date', 'amount', 'notes']) !== []) {
            throw new InvalidArgumentException('Cobrament no vàlid', 422);
        }
        $mode = $raw['mode'] ?? null;
        if (!in_array($mode, ['NONE', 'BANK_DECLARED', 'SIF_EXISTING', 'TPV_INTENT', 'TPV_HISTORICAL'], true)) {
            throw new InvalidArgumentException('Situació de cobrament desconeguda', 422);
        }
        $bank = self::field($raw, 'bank', 10, true);
        $reference = self::field($raw, 'reference', 120, in_array($mode,['NONE','TPV_INTENT'],true));
        $date = self::field($raw, 'date', 10, $mode !== 'BANK_DECLARED');
        $amount = self::field($raw, 'amount', 20, $mode !== 'BANK_DECLARED');
        $notes=self::field($raw,'notes',500,true,true);
        if ($mode!=='BANK_DECLARED' && $notes!=='') {
            throw new InvalidArgumentException('Les observacions només corresponen a un cobrament nou.',422);
        }
        if ($mode==='TPV_INTENT' && ($bank!==''||$reference!==''||$date!==''||$amount!=='')) {
            throw new InvalidArgumentException('El cobrament TPV només admet la comanda nativa del SIF.',422);
        }
        if ($mode === 'BANK_DECLARED') {
            if (!in_array($bank, ['BBVA','CAIXA'], true)
                || !self::validDate($date) || self::money($amount, false) < 1) {
                throw new InvalidArgumentException('Falten dades de la transferència bancària', 422);
            }
        } elseif ($mode === 'TPV_HISTORICAL') {
            if(!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$reference)||$bank!==''||$date!==''||$amount!=='')throw new InvalidArgumentException('Cal indicar el DS_ORDER autoritzat al SIF, sense declarar un nou cobrament.',422);
        } elseif ($mode === 'SIF_EXISTING') {
            if (!preg_match('/^[0-9a-fA-F-]{36}$/D', $reference)) {
                throw new InvalidArgumentException('Cal identificar el cobrament SIF existent', 422);
            }
        } else {
            $bank = ''; $reference = ''; $date = ''; $amount = '';
        }
        return [
            'mode' => $mode, 'bank' => $bank, 'reference' => $reference,
            'date' => $date, 'amount' => $amount,
            'notes' => $notes,
            'verified_by_sif' => false,
        ];
    }

    private static function contact(array $raw): array
    {
        if (array_diff(array_keys($raw), ['name', 'surname', 'email']) !== []) {
            throw new InvalidArgumentException('Contacte no vàlid', 422);
        }
        $name = self::field($raw, 'name', 150, true);
        $surname = self::field($raw, 'surname', 150, true);
        $email = self::field($raw, 'email', 150, true);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Correu de contacte no vàlid', 422);
        }
        return ['name'=>$name,'surname'=>$surname,'email'=>$email];
    }

    private static function field(array $data, string $key, int $max, bool $optional=false, bool $multiline=false): string
    {
        $raw = $data[$key] ?? '';
        if ($multiline && is_string($raw)) $raw = str_replace("\r\n", "\n", $raw);
        if (!is_string($raw) || (!$optional && trim($raw)==='')
            || trim($raw)!==$raw || strlen($raw)>$max
            || preg_match('//u', $raw)!==1
            || preg_match($multiline ? '/[\x00-\x09\x0b-\x1f\x7f<>]/' : '/[\x00-\x1f\x7f<>]/', $raw)===1) {
            throw new InvalidArgumentException('Camp invàlid: ' . $key, 422);
        }
        return $raw;
    }

    private static function money(mixed $value, bool $allowZero): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value)!==1) {
            throw new InvalidArgumentException('Import monetari exacte no vàlid', 422);
        }
        [$whole,$fraction] = array_pad(explode('.', $value,2),2,'');
        $cents = ((int)$whole*100) + (int)str_pad($fraction,2,'0');
        if (!$allowZero && $cents<1) throw new InvalidArgumentException('Import ha de ser positiu',422);
        return $cents;
    }

    private static function quantity(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:[1-9][0-9]{0,3})(?:\.[0-9]{1,2})?$/D', $value)!==1) {
            throw new InvalidArgumentException('Quantitat exacta no vàlida', 422);
        }
        [$major,$minor] = array_pad(explode('.',$value,2),2,'');
        return (int)$major*100 + (int)str_pad($minor,2,'0');
    }

    private static function formatMoney(int $cents): string
    {
        $sign = $cents < 0 ? '-' : ''; $cents = abs($cents);
        return $sign . intdiv($cents,100) . '.' . str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }

    private static function formatQuantity(int $q): string
    {
        return intdiv($q,100) . '.' . str_pad((string)($q%100),2,'0',STR_PAD_LEFT);
    }

    private static function validDate(string $value): bool
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $dt instanceof DateTimeImmutable && $dt->format('Y-m-d')===$value;
    }
}

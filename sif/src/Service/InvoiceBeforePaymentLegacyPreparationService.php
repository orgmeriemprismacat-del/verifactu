<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;

final class InvoiceBeforePaymentLegacyPreparationService
{
    public function __construct(
        private InvoiceBeforePaymentSelectionRepository $selection,
        private InvoiceBeforePaymentBillingPartyRepository $billing,
        private InvoiceBeforePaymentServerPayloadAssembler $assembler,
        private InvoiceBeforePaymentPayloadBuilder $beforePaymentBuilder,
        private PayloadIdempotencyValidator $fingerprints
    ) {
    }

    public function prepare(
        \PDO $legacyWebDb,
        \PDO $legacyIntranetDb,
        array $inscriptionIds,
        int $entityId,
        array $context = [],
        ?\PDO $sifDb = null
    ): array {
        // Parse and validate the signed operator declaration before any
        // legacy DB reads. An empty legacy CIF is accepted only when a
        // replacement document is explicitly supplied for this invoice.
        $electronicFlag = InvoiceBeforePaymentPayloadBuilder::electronicFlag($context);
        $recipient = InvoiceBeforePaymentRecipientInput::normalize($context);
        $selection = $this->selection->loadByIds($legacyWebDb, $inscriptionIds);
        self::assertSpecialistContract($selection,$context);
        $billing = $this->billing->loadByEntityId(
            $legacyIntranetDb, $entityId,
            array_key_exists('billing_document', $recipient)
        );

        // The legacy entity record does not carry an authoritative province.
        // Accept only a normalized, explicit, operator-provided value through
        // the signed UC-004 preview/confirm contract. Never guess from CP,
        // municipality or the student's address, and never UPDATE legacy.
        if (array_key_exists('billing_province', $context)) {
            $billing['province'] = InvoiceBeforePaymentProvinceInput::normalize(
                $context['billing_province']
            );
        }

        foreach (['billing_country' => 'country', 'billing_id_type' => 'id_type', 'billing_id_country' => 'id_country'] as $key => $field) {
            if (array_key_exists($key, $recipient)) $billing[$field] = $recipient[$key];
        }

        if (array_key_exists('billing_document', $recipient)) {
            // Never UPDATE entitats or infer a new recipient from student
            // enrollment. The operator's explicit value is for this frozen
            // fiscal proposal and is rechecked by the UC087 issuance guard.
            $billing['nif'] = $recipient['billing_document'];
        }
        if (array_key_exists('responsible_contact', $context)) {
            // Frozen communication context; the authoritative fiscal entity remains unchanged.
            $contact = InvoiceBeforePaymentHttpInputValidator::normalizeContact($context['responsible_contact']);
            $billing['responsible'] = $contact;
            $billing['email'] = $contact['email'];
        }
        // The signed browser declaration cannot supply original commercial prices.
        unset($context['group_original_pricing'],$context['original_course_pricing']);
        if (isset($context['multiline']) && $selection !== []
            && count(array_filter($selection, static fn(array $r): bool => ($r['TIPUS_INSC'] ?? null) === 'G')) === count($selection)) {
            $context['group_original_pricing'] = self::groupOriginalPricing($legacyWebDb, $selection);
        }
        if($sifDb!==null&&!isset($context['group_original_pricing'])){
            $prices=Uc004OriginalPricing::read($sifDb,$legacyWebDb,$selection);
            if(array_filter($prices,static fn($r)=>$r['discount']!=='0.00'))$context['original_course_pricing']=$prices;
        }
        return $this->assemblePrepared($selection,$billing,$context,$recipient,$electronicFlag,$contact??null);
    }

    /** Pure assembly of the already-read, validated sources. Only prepare()
     * may load commercial evidence and invoke this in the HTTP circuit.
     */
    private function assemblePrepared(array $selection,array $billing,array $context,array $recipient,
        int $electronicFlag,?array $contact):array
    {
        $input = $this->assembler->buildInput($selection, $billing, $context);
        if (isset($contact)) {
            $input['uc004_context']['responsible_contact'] = $contact;
            $input['uc004_context']['responsible_contact_source'] = 'OPERATOR_DECLARED';
        }
        if ($electronicFlag === 1) {
            $input['e_fact'] = 1;
        }
        // Preserve the identification after the shared monetary assembler,
        // without touching that file or changing totals/lines owned by #871.
        foreach (['billing_country' => 'country', 'billing_id_type' => 'id_type', 'billing_id_country' => 'id_country'] as $key => $field) {
            if (array_key_exists($key, $recipient)) {
                $input['billing'][$field] = $recipient[$key];
                $input['uc004_context'][$key . '_source'] = 'OPERATOR_DECLARED';
            }
        }

        if (array_key_exists('billing_document', $recipient)) {
            $input['billing']['nif'] = $recipient['billing_document'];
            $input['uc004_context']['billing_document_source'] = 'OPERATOR_DECLARED';
        }

        if (array_key_exists('billing_province', $context)) {
            // This provenance participates in the approved preview digest.
            $input['uc004_context']['billing_province_source'] = 'OPERATOR_DECLARED';
        }
        $payload = $this->beforePaymentBuilder->build($input);

        return [
            'input' => $input,
            'payload' => $payload,
            'fingerprint' => $this->fingerprints->calculateHash($payload),
            'selection' => [
                'ids' => array_values(array_map(
                    static fn (array $row): int => (int) $row['ID'],
                    $selection
                )),
                'count' => count($selection),
            ],
            'billing' => [
                'entity_id' => (int) $billing['entity_id'],
                'name' => (string) $billing['name'],
                'nif' => (string) $billing['nif'],
                'address' => $billing['address'] ?? null,
                'cp' => $billing['cp'] ?? null,
                'city' => $billing['city'] ?? null,
                'province' => $billing['province'] ?? null,
                'country' => $billing['country'] ?? 'ES',
                'email' => $billing['email'] ?? null,
                'responsible' => $billing['responsible'] ?? null,
                'id_type' => $payload['billing']['id_type'] ?? null,
                'id_country' => $payload['billing']['id_country'] ?? null,
            ],
        ];
    }
    /** Accepted UC091 originals, never the current tariff or a guessed gross.
     * A missing historical quote remains an explicit issuance blocker.
     */
    private static function groupOriginalPricing(\PDO $web, array $selection): array
    {
        $byGroup = [];
        foreach ($selection as $row) $byGroup[(int)$row['IDPAG']][(int)$row['ID']] = (string)$row['A_PAGAR'];
        try {
            return \Prisma\Sif\Repository\Uc091FrozenGroupQuoteReader::withUc004Snapshot($web,
                static function (\Prisma\Sif\Repository\Uc091FrozenGroupQuoteReader $reader) use ($web, $byGroup): array {
                    $result = [];
                    foreach ($byGroup as $idpag => $members) {
                        $read = $reader->readUc004Snapshot($web, $idpag);
                        foreach ($read['items'] as $item) {
                            $i = $item['inscription']; $id = (int)$i['ID'];
                            if (!array_key_exists($id, $members)) continue;
                            $net = Uc004MultilineModel::cents($i['TOTAL']);
                            if ($net !== Uc004MultilineModel::cents($members[$id]))
                                throw new \DomainException('UC091 selected member price changed');
                            $result[$id] = ['id_insc'=>$id, 'base'=>$i['IMPORT_BASE'], 'discount'=>$i['DESC_IMPORT'], 'net'=>$i['TOTAL']];
                            unset($members[$id]);
                        }
                        if ($members !== []) throw new \DomainException('UC091 selected member missing');
                    }
                    ksort($result, SORT_NUMERIC);
                    return array_values($result);
                });
        } catch (\DomainException|\PDOException|\Prisma\Sif\Exception\SifException $error) {
            // Keep the readable net draft, never certify an invented original.
            // InitialIssue independently requires authoritative UC091 evidence.
            return [];
        }
    }

    /** A zero-value additional discount is still V7 for specialist purchases.
     * Do not silently issue the old grouped CURS contract: it has no PACK/GRUP
     * materialization or financed-student quota ownership. */
    public static function assertSpecialistContract(array $selection,array $context):void
    {
        foreach($selection as $row){
            $type=$row['TIPUS_INSC']??null;$model=(string)($row['USOC_PAYMENT_MODEL']??'');
            if(!in_array($row['DATA_BAIXA']??null,[null,'','0000-00-00','0000-00-00 00:00:00'],true))
                throw \Prisma\Sif\Exception\SifException::conflict('UC004 cancelled enrollment cannot be invoiced');
            if(!in_array($type,[null,'','I','P','G'],true)
                ||($model!==''&&!in_array($model,[UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT,UsocCheckoutModelPolicy::ENTITY_FINANCING],true))
                ||($model!==''&&((int)($row['TIPUS_DESC']??0)!==4||(string)($row['VALID_DESC']??'')!=='1'))
                ||((int)($row['TIPUS_DESC']??0)===4&&$model===''))
                throw \Prisma\Sif\Exception\SifException::conflict('UC004 inscription needs an authoritative commercial type');
            if((in_array($type,['P','G'],true)||$model===UsocCheckoutModelPolicy::ENTITY_FINANCING)
                &&!array_key_exists('multiline',$context))
                throw \Prisma\Sif\Exception\SifException::conflict('UC004 specialist requires V7; reload the selection and preview');
        }
    }

}

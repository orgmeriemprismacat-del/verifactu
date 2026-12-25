<?php
declare(strict_types=1);

/**
 * The entity record is mutable, but every fiscal invoice keeps its own SIF
 * frozen recipient. Revision guards only the Intranet entity/contact editor.
 */
final class ManualInvoiceEntitySnapshot
{
    public static function revision(
        int $entityId, int $contactGroup, ?int $activeId, ?string $activeFrom,
        array $billing, ?array $contact
    ): string {
        $canonical = [
            'entity_id' => $entityId,
            'contact_group' => $contactGroup,
            'active_contact_id' => $activeId,
            'active_contact_from' => $activeFrom,
            'billing' => $billing,
            'contact' => $contact,
        ];
        $json = json_encode($canonical, JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return hash('sha256', $json);
    }

    public static function canonicalBilling(array $legacy, array $fiscal): array
    {
        return [
            'name'=>(string)($legacy['RAO'] ?? ''),
            'nif'=>(string)($legacy['CIF'] ?? ''),
            'address'=>(string)($legacy['ADRECA'] ?? ''),
            'cp'=>(string)($legacy['CP'] ?? ''),
            'city'=>(string)($legacy['POBLACIO'] ?? ''),
            'province'=>(string)($fiscal['PROVINCIA'] ?? ''),
            'country'=>(string)($fiscal['PAIS'] ?? 'ES'),
            'id_type'=>(string)($fiscal['IDENT_TIPUS'] ?? 'NIF'),
            'id_country'=>(string)($fiscal['IDENT_PAIS'] ?? ''),
        ];
    }

    /**
     * Only NIF/CIF Spanish parties can be permanently saved to this legacy
     * table (CIF varchar(9)); foreign IDOtro remains a draft pending
     * separate fiscal/schema approval.
     */
    public static function input(array $data): array
    {
        if (array_diff(array_keys($data), ['billing','contact']) !== []
            || !is_array($data['billing'] ?? null)
            || !is_array($data['contact'] ?? null)) {
            throw new InvalidArgumentException('Dades d’entitat incompletes', 422);
        }
        $billing = $data['billing'];
        $contact = $data['contact'];
        $allowedBilling = ['name','nif','address','cp','city','province','country','id_type','id_country'];
        if (array_diff(array_keys($billing), $allowedBilling) !== []
            || array_diff($allowedBilling, array_keys($billing)) !== []) {
            throw new InvalidArgumentException('Dades fiscals no acceptades', 422);
        }
        $clean = [];
        foreach ([
            'name'=>160,'nif'=>32,'address'=>150,'cp'=>5,
            'city'=>100,'province'=>100,'country'=>2,
            'id_type'=>4,'id_country'=>2
        ] as $key=>$max) {
            $clean[$key] = self::text($billing[$key], $max, $key, $key==='id_country');
        }
        $clean['nif'] = strtoupper(preg_replace('/[\s.\-]/u','',$clean['nif']));
        $clean['country'] = strtoupper($clean['country']);
        $clean['id_type'] = strtoupper($clean['id_type']);
        if ($clean['id_type'] !== 'NIF' || $clean['country'] !== 'ES'
            || $clean['id_country'] !== '') {
            throw new RuntimeException(
                'Les identificacions estrangeres requereixen el circuit fiscal específic', 409
            );
        }
        if (!preg_match('/^[A-Z0-9]{9}$/D',$clean['nif'])
            || !preg_match('/^[0-9]{5}$/D',$clean['cp'])) {
            throw new InvalidArgumentException('CIF/NIF o codi postal no vàlid', 422);
        }

        return ['billing'=>$clean,'contact'=>self::contact($contact)];
    }

    public static function contact(array $contact): array
    {
        $contactFields = ['name','surname','email'];
        if (array_diff(array_keys($contact), $contactFields) !== []
            || array_diff($contactFields, array_keys($contact)) !== []) {
            throw new InvalidArgumentException('Dades de contacte no acceptades', 422);
        }
        $outContact=[];
        foreach (['name'=>150,'surname'=>150,'email'=>150] as $key=>$max) {
            $outContact[$key]=self::text($contact[$key],$max,$key);
        }
        $outContact['email']=strtolower($outContact['email']);
        if (filter_var($outContact['email'], FILTER_VALIDATE_EMAIL)===false) {
            throw new InvalidArgumentException('Correu del responsable invàlid', 422);
        }
        return $outContact;
    }

    public static function contactHash(array $contact): string
    {
        $canonical=self::contact($contact);
        return hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    private static function text(mixed $v, int $max, string $name, bool $optional=false): string
    {
        if (!is_string($v) || (!$optional && trim($v)==='')
            || trim($v)!==$v || strlen($v)>$max
            || preg_match('//u',$v)!==1
            || preg_match('/[\x00-\x1f\x7f<>]/',$v)===1) {
            throw new InvalidArgumentException('Camp d’entitat invàlid: '.$name,422);
        }
        return $v;
    }
}

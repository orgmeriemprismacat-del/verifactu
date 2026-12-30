<?php
declare(strict_types=1);
require_once __DIR__.'/FiscalProvinceProposal.php';

/** Read-only proposals; the operator confirms the signed SIF preview. */
final class Uc004EntityFiscalPrefill
{

    public static function prepare(array $legacy, ?array $fiscal, bool $available): array
    {
        $out = [];
        foreach (['name','nif','address','cp','city'] as $field) {
            $out[$field] = trim((string)($legacy[$field] ?? ''));
        }
        foreach (['province','country','id_type','id_country'] as $field) {
            $out[$field] = trim((string)($fiscal[$field] ?? ''));
        }
        $out['source'] = !$available ? 'UNAVAILABLE' : ($fiscal === null ? 'LEGACY' : 'ENTITY');
        // A postal prefix and an apparently Spanish ID are only a proposal,
        // never a verified domicile. Do not infer country for foreign IDs or
        // where the dedicated fiscal metadata could not be read.
        if ($available && $fiscal === null
            && preg_match('/^(?:[0-9]{8}[A-Z]|[XYZ][0-9]{7}[A-Z]|[ABCDEFGHJNPQRSUVW][0-9]{7}[0-9A-Z])$/D', strtoupper($out['nif']))
            && FiscalProvinceProposal::suggest('ES', $out['cp']) !== '') {
            $out['country'] = 'ES';
            $out['id_type'] = 'NIF';
        }
        if ($available && FiscalProvinceProposal::missing($out) !== '') {
            $out['province'] = FiscalProvinceProposal::missing($out);
            $out['source'] = 'POSTCODE_PROPOSAL';
        }
        return $out;
    }
}

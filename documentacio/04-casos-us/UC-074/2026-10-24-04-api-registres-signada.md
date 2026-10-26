# UC-074 · Entrada interna HMAC d'aprovació i execució de registre

**Data:** 24/10/2026. **Estat:** IMPLEMENTAT EN BRANCA / NO-GO HTTP, fiscal i desplegament. **Font:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`. No s'ha fet merge.

## Contracte nou

`POST /api/factures/fiscal-record-correction.php` és una entrada **additiva**, no substitueix `classify-correction.php`, `rectify.php` ni els executors de registre ja existents. Comparteix l'`InternalApiAuthenticator` signat amb ruta pròpia `SIF_INTERNAL_UC074_RECORD_SIGNED_PATH`. La signatura incorpora mètode, ruta, timestamp, request-id, actor, rols i SHA-256 del body. El nonce es registra abans dels efectes fiscals.

El JSON admet exactament `action`, `uuid_factura`, `record_type`, `input` i, segons acció:
- `approve_record`: `approval_request_id` i `approval_evidence` amb justificació humana. Només qui disposa de rol d'aprovació explícit (ACL separada) pot crear una decisió; aquesta acció no genera registres AEAT.
- `execute_record`: `classification_event_uuid` retornat per l'aprovació. Exigeix rol específic d'execució. Invoca `FiscalRecordService::createApprovedCancellationByUuid` que revalida la decisió sota lock i dins de la transacció del registre fiscal original.

L'endpoint mai pren `actor_id`/rol, `source_fingerprint`, `policy_version` ni `aeat_fields` del JSON. Política/causes i rols són configuració server-owned. La petició de registre accepta `reason`, `reference`, `detail` i `cancellation_mode` estrictament tipificats per `ANULACIO`; si manca `cancellation_mode`, s'utilitza `NORMAL` en totes dues accions, congelat en el fingerprint.

**SUBSANACIO per HTTP = 503 (expressament).** La dada `corrected_fields` nativa AEAT no s'ha de proporcionar des d'una pantalla com a arbre no verificat. Cal un resolver server-owned, amb snapshot original i camps corregits fiables, del front fiscal propietari. El servei UC075/076 en branca continua disponible com a contracte intern, però això no equival a aprovar l'entrada HTTP.

## Configuració nova — totes les portes desactivades

A `sif/config/uc074-fiscal-record.php` hi ha la configuració pròpia d'aquest lot, **sense modificar el `sif/config/sif.php` compartit**:

- `SIF_UC074_RECORD_APPROVAL_ENABLED` = 0 per defecte
- `SIF_UC074_RECORD_EXECUTION_ENABLED` = 0 per defecte
- `SIF_UC074_RECORD_APPROVAL_ROLES` = buit
- `SIF_UC074_RECORD_EXECUTION_ROLES` = buit
- `SIF_UC074_RECORD_TYPES` = buit
- `SIF_UC074_ANULACIO_REASON_CODES` = buit
- `SIF_UC074_SUBSANACIO_REASON_CODES` = buit
- `SIF_INTERNAL_UC074_RECORD_SIGNED_PATH` = `/api/factures/fiscal-record-correction.php` (només plantilla de ruta, no secret).

El backend no amplia permisos per ser Secretaria/Gestió/Facturació si el rol real no figura explícitament en la llista; tampoc no implica que un aprovador pugui executar.

## Errors i recuperació

`405` mètode diferent de POST, `422` estructura invàlida, `403` porta/rol/motiu no permès, `401` HMAC incorrecte, `409` classificació obsoleta, registre/font canviats o reintent incompatible, `503` subsanació HTTP/funcionalitat sense política configurada. No hi ha fallback a escriptures llegades.

Un `execute_record` equivalent retorna el mateix registre si el payload i l'UUID de classificació coincideixen en la cua immutable; no crea una nova cadena ni un nou moviment econòmic. Un 409 obliga a revisar la situació i la decisió humana, no a regenerar silenciosament la correcció.

## Frontera, proves i dependències

**PASS local:** 15/15 casos del runner `sif/tests/run-uc074-fiscal-record-http-contract-no-db.php`, amb classes exactes GitHub; [evidència](../../../documentacio/05-proves-i-evidencies/UC-074/2026-10-24-record-http-no-db.md).

**NO EXECUTAT:** HTTP signat, PHP lint de l'endpoint complet sobre checkout, MySQL, concurrència, integració AEAT, rols/CSRF del navegador, workers i deploy. El control de versió de la segona aprovació de rectificatives està en #1296 i el productor NO_FISCAL_EFFECT en #1313; cadascuna és independent. El `sif/config/sif.php` compartit es preserva byte-idèntic a `main` (blob `0d258c927044dcd265a0d4a4af2aa2524963d4bc`), de manera que aquest lot no competeix amb els canvis de #1313. La política UC074 comuna continua subjecta a reconciliació funcional abans d'activar. Reorientar els antics `process-fiscal-record.php` i callers PHP directes requereix un cutover específic i proves, no s'ha fet en aquest lot.

**No merge, FTP, dades, DDL, flags ni desplegament.**


**Validació addicional del mateix 24/10:** `php -l` PASS del fitxer d'endpoint complet (blob exacte `9c8cadda55bde14c531f32d1781fa8649df2ff89`) i de `uc074-fiscal-record.php` (blob exacte `adb8b54b1783397ec11a77f8b1e4c381fff0b16e`). Els flags per defecte, rols i causes buits s'han comprovat executant el fitxer real amb PHP 8.4.24, tot OFF. Això no és una prova HTTP.

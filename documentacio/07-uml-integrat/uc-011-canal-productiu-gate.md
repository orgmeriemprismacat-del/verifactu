# UC-011 · Canal productiu, evidència preflight i production gate

**Tall:** 08/10/2026  
**Estat:** boundary tècnic implementat i fail-closed; activació real pendent d'evidència d'entorn.

## 1. Principi

Una factura històrica **no pot passar a producció només perquè el payload sigui vàlid**.

El canal exigeix la cadena completa:

`payload exacte`
→ `preflight a sif_pre`
→ `evidència privada append-only`
→ `SHA-256 evidència`
→ `gate d'importació aprovat`
→ `HMAC + actor + rol + anti-replay`
→ `importació transaccional UC-011`
→ `custody gate per UUID + hash original`
→ `custòdia productiva autenticada`
→ `evidència material production`
→ `inventari final --evidence-file`
→ `HistoricalInvoiceReconciliationEvidenceVerifier`
→ `fully_reconciled=true`.

Qualsevol divergència tanca el gate.

## 2. Configuració

### Emissor

- `SIF_HISTORICAL_ISSUER_MODE=single`
- `SIF_HISTORICAL_ISSUER_NIF=<NIF emissor>`

Cada payload ha d'incloure el mateix NIF emissor.

### Autenticació

S'utilitza la configuració interna existent:

- `SIF_INTERNAL_API_KEY_ID`
- `SIF_INTERNAL_API_SECRET`
- `SIF_INTERNAL_API_MAX_SKEW`

La petició queda reclamada a `internal_api_request`; reutilitzar el mateix request UUID és replay i falla.

### Producció UC-011

- `SIF_HISTORICAL_PRODUCTION_ENABLED=0|1`
- `SIF_HISTORICAL_RELEASE_ID=<release>`
- `SIF_HISTORICAL_GATE_FILE=<fitxer privat fora del release SIF>`
- `SIF_HISTORICAL_SIGNED_PATH=/cli/historical-invoice-migration/process`
- `SIF_HISTORICAL_PRODUCTION_ROLES=MIGRATION_OPERATOR,...`

`production_enabled` és `false` per defecte.

## 3. Generar evidència a sif_pre

Per totes les candidates del lot:

~~~bash
php sif/scripts/preflight-historical-invoices.php \
  --payload-file=payload-9123.json \
  --payload-file=payload-9124.json \
  --evidence-file=/storage/privat/uc011-preflight-20261008-001.json
~~~

L'script:

- no importa cap factura;
- valida cada candidat amb el mateix Builder + MigrationPreflight;
- comprova claims d'origen i cobertura `E_FACT`;
- incorpora `payload_hash` per candidat;
- desa el fitxer amb permisos 0600;
- refusa paths dins del release SIF;
- refusa symlinks;
- refusa sobreescriure una evidència existent.

Per ser utilitzable en producció, l'artefacte ha d'indicar `environment=preproduction`, `ready_for_controlled_migration=true` i tots els checks exigits en verd.

## 4. Format del production gate

El gate és un JSON privat amb esquema:

~~~json
{
  "schema": "sif-historical-invoice-production-release/v1",
  "approved": true,
  "environment": "production",
  "release_id": "uc011-release-20261008",
  "batch_id": "uc011-batch-20261008",
  "issuer_nif": "<NIF_EMISSOR>",
  "payload_hashes": [
    "<SHA256_PAYLOAD_1>",
    "<SHA256_PAYLOAD_2>"
  ],
  "preflight_evidence_hash": "<SHA256_EVIDENCIA_SIF_PRE>",
  "authorized_roles": [
    "MIGRATION_OPERATOR"
  ],
  "approved_by": "<IDENTITAT_APROVADOR>",
  "approved_at": "2026-10-08T10:00:00+02:00",
  "expires_at": "2026-10-08T18:00:00+02:00"
}
~~~

Condicions del fitxer:

- fora de l'arbre/release SIF;
- no symlink;
- permisos privats;
- `approved=true`;
- no caducat;
- `approved_at` no pot estar en el futur;
- release, batch, emissor, rol, payload hash i evidence hash han de coincidir exactament.

## 5. Signatura HMAC

`InternalApiAuthenticator` calcula:

`BODY_HASH = SHA256(bytes exactes del payload JSON)`.

La cadena canònica és:

~~~text
POST
/cli/historical-invoice-migration/process
<TIMESTAMP_UNIX>
<REQUEST_UUID_V4_EN_MINUSCULES>
<ACTOR_ID>
<ROLS_NORMALITZATS_SEPARATS_PER_COMA>
<BODY_HASH>
~~~

I la signatura:

~~~text
HMAC_SHA256(cadena_canònica, SIF_INTERNAL_API_SECRET)
~~~

El header/argument de rols ha de correspondre al rol aprovat pel gate i a `SIF_HISTORICAL_PRODUCTION_ROLES`.

## 6. Execució productiva

~~~bash
php sif/scripts/process-historical-invoice-migration.php \
  --payload-file=payload-9123.json \
  --batch-id=uc011-batch-20261008 \
  --preflight-evidence-file=/storage/privat/uc011-preflight-20261008-001.json \
  --auth-key-id=<KEY_ID> \
  --auth-timestamp=<UNIX_TIMESTAMP> \
  --auth-request-id=<UUID_V4> \
  --auth-actor-id=<ACTOR_ID> \
  --auth-roles=MIGRATION_OPERATOR \
  --auth-signature=<HMAC_SHA256>
~~~

En producció els camps `actor_id`, `actor_role`, `request_id`, `correlation_id` i `created_by` del payload **no són autoritat**: el processador els substitueix pel context autenticat.

## 7. Resultat

Només després de superar tots els gates el procés pot retornar:

- `production_authorized=true`;
- `batch_id`;
- `payload_hash`;
- `preflight_evidence_hash`;
- `actor_id`;
- `actor_role`;
- `request_id`;
- resultat normal d'UC-011.

Continua garantint:

- cap registre VERI*FACTU retrospectiu;
- cap cua AEAT;
- cap cobrament fictici;
- cap avanç de `fiscal_sequence`.

## 8. Custòdia productiva posterior a l'import

La custòdia no reutilitza el gate d'importació: després d'obtenir el UUID productiu s'aprova un gate específic `sif-historical-invoice-custody-release/v1`.

Aquest gate vincula:

- release;
- batch;
- emissor;
- UUID productiu;
- tipus PDF/XML;
- SHA-256 de l'original;
- rol;
- aprovador;
- vigència.

`custody-historical-invoice-document.php` autentica amb HMAC els **bytes exactes de l'original**, reclama el request ID contra replay i només després invoca `HistoricalInvoiceDocumentCustodyService`.

Configuració addicional:

- `SIF_HISTORICAL_CUSTODY_PRODUCTION_ENABLED`;
- `SIF_HISTORICAL_CUSTODY_GATE_FILE`;
- `SIF_HISTORICAL_CUSTODY_SIGNED_PATH`;
- `SIF_HISTORICAL_CUSTODY_ROLES`.

Aquest segon canal també queda deshabilitat per defecte.

## 9. Reconciliació material final

L'evidència que permet promocionar el payload és obligatòriament de `preproduction`.

En canvi, després de l'import i custòdia reals, la reconciliació final de producció exigeix una **evidència material `production`** vinculada al UUID productiu, al `sif_material_hash` productiu i al SHA-256 de l'original custodiat.

Una evidència material de `sif_pre` no pot tancar una factura productiva.

## 10. Evidències que s'han de conservar per tancar el lot

1. inventari inicial;
2. payloads candidats exactes;
3. preflight `sif_pre` privat;
4. SHA-256 del preflight;
5. gate aprovat;
6. request IDs productius;
7. resultats d'importació;
8. custody gates productius;
9. custòdia/hashes dels originals;
10. evidència material `production`;
11. inventari/reconciliació posterior;
12. artefacte final `sif-historical-invoice-reconciliation-evidence/v1` i el seu SHA-256;
13. resultat del `HistoricalInvoiceReconciliationEvidenceVerifier`;
14. incidències o excepcions que impedeixin `fully_reconciled=true`.

## 11. Què no acredita el codi per si sol

La presència d'aquest boundary **no autoritza producció**.

Continuen sent evidència externa necessària:

- configuració real de secrets i rols;
- NIF d'emissor correcte;
- execució real a `sif_pre`;
- originals físics controlats;
- cut-over real del llegat;
- aprovació humana del gate;
- prova del lot;
- reconciliació material/fiscal suficient.

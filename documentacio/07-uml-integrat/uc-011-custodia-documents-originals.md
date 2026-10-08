# UC-011 · Custòdia privada de documents històrics

**Tall reconciliat:** 08/10/2026  
**Branca:** `audit/uc-011-close-gaps-2026-10-08`  
**Estat:** custòdia implementada en no-production i canal productiu governat/fail-closed implementat; activació i evidència real pendents.

## 1. Objectiu

Incorporar els bytes d'un original històric a `SIF_DOCUMENT_ROOT` sense reemetre la factura, sense alterar la cadena fiscal i sense substituir silenciosament un original per uns bytes diferents.

## 2. Servei implementat

`HistoricalInvoiceDocumentCustodyService`:

- només accepta factures `HISTORICAL/NO_VERIFACTU`;
- només accepta originals PDF/XML;
- calcula mida i SHA-256 directament del fitxer font;
- comprova signatura mínima PDF/XML;
- genera una referència privada determinista:
  `historical-invoices/<uuid>/<sha256>.<ext>`;
- crea directoris privats;
- usa escriptura exclusiva;
- torna a verificar mida/hash després de copiar;
- és idempotent per factura + tipus + hash;
- rebutja un segon original diferent del mateix tipus;
- conserva `PATH_FITXER` preexistent quan hi havia metadata llegada;
- desa la còpia privada a `factura_documents.STORAGE_REF`;
- marca el document `ARCHIVED`;
- verifica la còpia amb `PrivateDocumentStore`;
- registra `operational_event` i `sif_audit_event`;
- fa cleanup best-effort si la transacció falla després de crear l'objecte.

Quan el context aporta `expected_issuer_nif`, el servei bloqueja amb 409 si `factura.EMISSOR_NIF` no coincideix.

## 3. Canal no-production

~~~bash
php sif/scripts/custody-historical-invoice-document.php \
  --uuid=<UUID_FACTURA> \
  --type=PDF \
  --source-file=/ruta/privada/original.pdf \
  --actor-id=<OPERADOR> \
  --correlation-id=<CORRELACIO>
~~~

En test/preproduction continua disponible el canal operatiu directe amb actor explícit.

## 4. Canal productiu governat

La custòdia a producció està **deshabilitada per defecte**.

Requereix:

- `SIF_HISTORICAL_CUSTODY_PRODUCTION_ENABLED=1`;
- `SIF_HISTORICAL_CUSTODY_GATE_FILE=<gate privat>`;
- `SIF_HISTORICAL_CUSTODY_SIGNED_PATH=/cli/historical-invoice-document/custody`;
- `SIF_HISTORICAL_CUSTODY_ROLES=MIGRATION_OPERATOR,...`;
- configuració HMAC de l'API interna;
- `SIF_DOCUMENT_ROOT` privat i disponible;
- `--batch-id`;
- request UUID, actor i rols signats.

El cos signat és **el contingut binari exacte de l'original**. Per tant:

`BODY_HASH = SHA256(bytes_original)`.

## 5. Production custody gate

El gate és diferent del gate d'importació, perquè només es pot aprovar quan ja existeix el UUID real de la factura.

Esquema:

~~~json
{
  "schema": "sif-historical-invoice-custody-release/v1",
  "approved": true,
  "environment": "production",
  "release_id": "uc011-release-...",
  "batch_id": "uc011-batch-...",
  "issuer_nif": "<NIF_EMISSOR>",
  "uuid_factura": "<UUID_FACTURA_PRODUCCIO>",
  "document_type": "PDF",
  "document_hash": "<SHA256_ORIGINAL>",
  "authorized_roles": ["MIGRATION_OPERATOR"],
  "approved_by": "<APROVADOR>",
  "approved_at": "<DATA>",
  "expires_at": "<DATA>"
}
~~~

`HistoricalInvoiceCustodyProductionGate` exigeix:

- fitxer llegible i no symlink;
- fora de l'arbre del release SIF;
- permisos privats;
- schema i environment exactes;
- production enabled;
- release/batch exactes;
- UUID exacte;
- PDF/XML exacte;
- SHA-256 exacte;
- NIF emissor exacte;
- rol autoritzat;
- aprovador present;
- `approved_at <= now`;
- gate no caducat.

## 6. Autenticació i anti-replay

S'utilitza `InternalApiAuthenticator`:

- key ID;
- timestamp amb skew limitat;
- UUID v4 de request;
- actor;
- rols;
- HMAC-SHA256;
- claim a `internal_api_request`.

Reutilitzar el mateix request ID falla amb 409 abans d'una nova custòdia.

En producció l'actor i el rol d'auditoria provenen del context autenticat, no d'un `--actor-id` no signat.

## 7. Flux productiu

~~~text
Factura HISTORICAL creada
→ obtenir original acreditat
→ calcular SHA-256
→ aprovar custody gate per UUID/hash
→ signar bytes originals amb HMAC
→ custody CLI
→ verificar emissor de la factura
→ copiar a storage privat
→ rellegir + verificar SHA-256
→ ARCHIVED + STORAGE_REF
→ operational_event + sif_audit_event
~~~

## 8. Garanties

La custòdia:

- no crea `factura_registres`;
- no crea `fiscal_queue`;
- no modifica `fiscal_sequence`;
- no crea moviments de pagament;
- no substitueix un original per bytes diferents;
- no publica el path font local ni els bytes a la resposta;
- no confia en actor/rol no autenticats a producció.

## 9. Relació amb la reconciliació material

L'original custodiat és una condició necessària del tancament material.

La reconciliació final comprova que:

- existeix PDF/XML `ARCHIVED`;
- hi ha `STORAGE_REF` privat;
- `PrivateDocumentStore` rellegeix els bytes;
- el SHA-256 coincideix amb `source_document_hash` de l'evidència material;
- el `sif_material_hash` actual continua sent el revisat.

L'evidència material ha de correspondre **al mateix entorn de la factura**:

- factura de `sif_pre` → evidència `preproduction`;
- factura real de producció → evidència `production`.

Això és diferent de la **preflight evidence de promoció**, que continua sent obligatòriament `preproduction`.

## 10. Proves

Cobertura actual:

- preservació de path llegat + `STORAGE_REF`;
- idempotència de bytes;
- rebuig d'un original diferent;
- rebuig de format incorrecte;
- rebuig de factura no històrica;
- rebuig d'emissor configurat diferent;
- production custody gate;
- E2E CLI productiu amb HMAC, gate, storage, auditoria i replay 409.

## 11. Pendent real

Ja no falta un canal tècnic de custòdia productiva.

Continua pendent d'entorn:

1. configurar `SIF_DOCUMENT_ROOT` real;
2. acreditar el procediment d'obtenció dels originals;
3. provar la custòdia sobre `sif_pre`;
4. aprovar gates reals;
5. executar la custòdia de les factures productives;
6. conservar request IDs, hashes i events;
7. completar la reconciliació material final de producció.

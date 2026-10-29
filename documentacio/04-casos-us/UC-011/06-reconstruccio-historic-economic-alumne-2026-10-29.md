# UC-011 — Reconstrucció executable de l'històric econòmic de l'alumne

**Data:** 29/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Límit:** PR #870, sense fusionar ni desplegar; #1410 és propietària de les migracions estructurals de WEB/GESTIO/SIF/INTRA. **Versió de contracte:** `UC011-STUDENT-HISTORY-V1`.

## Decisió executiva i fronteres

Encàrrec explícit de la responsable: reconstruir l'històric econòmic **per alumne** amb els fitxers reals i les relacions SIF existents. No generar cobraments, rectificatives, factures, saldo o registres AEAT retroactius. **No es crea cap taula, numerador ni ledger econòmic nou.** La sortida és una **projecció reproduïble i descartable** que reconstrueix fonts, cites i discrepàncies; no és una nova font de veritat.

L'actor d'aquesta UC és un operador tècnic autoritzat amb accés a exports privats. No hi ha endpoint HTTP de reconstrucció ni accés públic a DNI. La futura consulta de fitxa d'alumne requereix autorització real i es desenvoluparà a la seva UC corresponent, reutilitzant `payment_transaction`, `payment_allocation`, `fact_rels`, factura, fons i incidències com a fonts SIF.

### Esquemes inspeccionats

| Origen | Camps reals rellevants | Interpretació segura |
|---|---|---|
| `gestio.inscripcions` | `ID`, `DNI`, `DATA_INSC`, `A_PAGAR`, `PAGAMENT`, `DATA PAG`, `FRACCIONAT`, `FRACCIO`, `IDPAG`, `FACTURA_RELACIONADA`, `DATA_BAIXA`, `TIPUS_INSC`, `CURS`, `ANY`, `MES` | Fonts comercials / snapshots; **PAGAMENT no és un CHARGE acreditat**, `DATA_BAIXA` no prova REFUND |
| `gestio.factures`, `gestio.facts_rels` | `id`, `tipus`, `any`, `ordre`, `num`, `import`; relacions d'origen | UC-011 fiscal, no equivalen a un pagament ni a una vinculació 1:1 amb estudiant |
| `sif.factura` + `sif.fact_rels` | `UUID_FACTURA`, `NUM_VISIBLE`, classificació, `SOURCE_TYPE`, `SOURCE_ID`, `RELATION_TYPE` | Només `INSCRIPCIO/ORIGIN` explícit permet vincular factura a una inscripció; `HISTORIC_WEB_FACTURES/HISTORIC_LINK` no és titularitat d'alumne |
| `sif.payment_transaction` + `payment_allocation` | UUID de cobrament, tipus, import, estat, canal i import assignat per factura | Font econòmica SIF. Si el canal és `MIGRACIO`, la confiança és `SIF_CONFIRMED_MIGRATION_PROVENANCE`, **no nova confirmació bancària** |
| `enrollment_cancellation_event` / `course_change_event*` | Referències i decisions amb procedència verificable quan existeixen | Relació temporal documentada; transferències, retorns i despeses **no** es comptabilitzen fins a evidència de moviment en SIF |

No es parsegen les observacions de text lliure com si fossin pagaments. La mateixa `IDPAG` en dues inscripcions no autoritza repetir imports. Una factura amb dues relacions `INSCRIPCIO` queda en `SHARED_INVOICE_UNALLOCATABLE` fins disposar d'assignacions individuals acreditades.

## Implementació (sense alterar la PR #1410)

- `sif/src/Service/HistoricalStudentEconomicReconstructor.php`: normalitza imports a cèntims, conserva esdeveniments comercials, límits de procedència i comprovants SIF, calcula diferència **indicativa**, anota incidències i retorna un SHA-256 determinista de projecció. `pending_balance_authoritative_cents` sempre `null`.
- `sif/scripts/rebuild-uc011-student-economic-history.php`: càrrega CSV protegida i manifest SHA-256, índex de factures/orígens/pagaments, verificació de conservació per UUID de pagament, recorre inscripcions ordenades per DNI, agrupa per subjecte HMAC (mai publica el DNI), reconstrueix per lots i genera JSONL privat immutable només amb `--write-private`.
- `gestio/database/diagnostics/2026_10_29_uc011_student_history_source_readonly.sql`: única extracció d'inscripcions original (només SELECT).
- `sif/database/diagnostics/2026_10_29_uc011_student_history_sif_readonly.sql`: quatre exports SELECT separats: factures, relacions, cobraments i assignacions.
- `sif/database/diagnostics/2026_10_29_uc011_history_lifecycle_review_only.sql`: inspecció d'esdeveniments UC-071/072 amb revisió, sense fer inserts ni atribucions financeres.
- Dues suites `sif/tests/run-uc011-student-economic-*-no-db.php` per al càlcul pur i l'orquestració dels lots.

### Manifest d'entrada i CLI

Cada CSV va a una carpeta privada **fora de l'arbre del repositori i de qualsevol DocumentRoot**, UTF-8 amb capçaleres i coma separadora. `inscriptions.csv` ha d'estar ordenat per `UPPER(TRIM(DNI)), ID`. `source-manifest.json`:

```json
{
  "contract": "UC011-HISTORY-EXPORTS-V1",
  "gestio_source_sha256": "<SHA256-real-del-dump-GESTIO>",
  "sif_source_sha256": "<SHA256-real-del-dump-SIF>",
  "sha256": {
    "inscriptions": "<SHA256-del-CSV>",
    "invoices": "<SHA256-del-CSV>",
    "relations": "<SHA256-del-CSV>",
    "payments": "<SHA256-del-CSV>",
    "allocations": "<SHA256-del-CSV>"
  }
}
```

```sh
# Previsualització per defecte, sense fitxers d'històric creats:
export UC011_HISTORY_HMAC_KEY='<clau-privada-aleatòria-de-32-o-més-bytes>'
php -d memory_limit=1024M sif/scripts/rebuild-uc011-student-economic-history.php \
  --inscriptions=/private/inscriptions.csv --invoices=/private/invoices.csv \
  --relations=/private/relations.csv --payments=/private/payments.csv \
  --allocations=/private/allocations.csv --manifest=/private/source-manifest.json \
  --batch-size=500

# Només després de revisar preflight, escriure projecció privada, NO bases de dades:
php -d memory_limit=1024M sif/scripts/rebuild-uc011-student-economic-history.php \
  --inscriptions=/private/inscriptions.csv --invoices=/private/invoices.csv \
  --relations=/private/relations.csv --payments=/private/payments.csv \
  --allocations=/private/allocations.csv --manifest=/private/source-manifest.json \
  --batch-size=500 --start-batch=1 --max-batches=1 \
  --write-private=/private/uc011-student-history
```

`--lifecycle=/private/reviewed-lifecycle.csv` és opcional i exigeix capçalera `kind,source_enrollment_id,target_enrollment_id,amount,date,evidence_sha256,evidence_ref`. Els registres es mostren com a `REFERENCED_*` pendents de verificació; no esdevenen CHARGE/REFUND ni saldo. Quan no hi ha dades, no s'inventa una migració. L'export CSV de `inscripcions` conté DNI: aplicar control d'accés i retenció i **mai** versionar-lo al repositori.

La sortida JSONL conté únicament la clau HMAC del subjecte, IDs tècnics, imports en cèntims, UUID de documents/pagaments i codis de procedència. No conté noms ni DNI. Cada lot té `batch-xxxxxx.jsonl` i `batch-xxxxxx.manifest.json` amb SHA-256; reexecució idèntica és reutilitzable, canvi de contingut → `IMMUTABLE_BATCH_CONFLICT`. El resum agregat de CLI no inclou identificadors personals. **No equivale a desplegament ni a importació fiscal.**

### Estat econòmic i confiança

1. `ENROLLMENT_SNAPSHOT`: preu original/contractat, no rebut.
2. `LEGACY_PAYMENT_INDICATOR`: import acumulat i data del llegat, **no confirmat** com a moviment; no augmenta CHARGE.
3. `SIF_CHARGE`, `SIF_REFUND`, `SIF_COMPENSATION`: assignació única per factura i origen `INSCRIPCIO` inequívoc, conserva UUID i tipus. Import `MIGRACIO` etiquetat com a tal, no banc independent.
4. `CANCELLATION_INDICATOR`: baixa documentada, **no infereix devolució**. `DATA_BAIXA=0000` és desconeguda, no baixa.
5. `REFERENCED_COURSE_CHANGE/TRANSFER/MANAGEMENT_FEE/CREDIT/...`: esdeveniment referenciat, **cap càrrec/retorn nou**; si no hi ha un moviment SIF acreditat, revisió.
6. `SHARED_INVOICE_UNALLOCATABLE`, `GROUP_INVOICE_NOT_AN_ENROLLMENT_LINK`, imports diferents i altres anomalies: revisar, sense inventar distribució multireceptor.

L'import ``indicative_uncovered_cents`` és orientatiu, no deute. `authoritative_pending_balance_cents=null` sempre. A la futura fitxa econòmica es recalcularà la posició acreditada del SIF amb drets exactes sobre l'alumne; **la projecció mai substituirà el ledger de pagaments**.

## Coordinació i NO-GO

La PR #1410 és responsable de transportar les dades generals d'inscripció, baixes i canvis i de resoldre l'esquema de destí; aquesta implementació només les **llegeix**. Sense nou esquema per ara. Si més endavant es vol una cache per consulta, proposar taula **no autoritativa** amb `SUBJECT_HASH`, `SNAPSHOT_SHA256`, `RECONCILIATION_STATE`, `PAYLOAD_HASH`, `SOURCE_REVISION`, timestamps i caducitat, sense duplicar `payment_transaction` / `payment_allocation`, i tramitar el DDL al propietari de #1410. **PENDENT DE DECISIÓ**: persistència i permisos de la fitxa d'alumne.

La classificació fiscal de les factures pendents continua al circuit preexistent `HistoricalInvoiceMigrationService`, sense noves emissions ni `fiscal_queue` per llegat. La taula `historical_invoice_legacy_coverage` no consta al dump aportat: seguir `MigrationRunner` + preflight UC-011; cap DDL/backfill cec. Dossiers [05](05-conciliacio-real-dumps-2026-10-29.md), [04](04-conciliacio-offline-desti-sif-2026-10-29.md) i #561/#737.

**Resultat local sobre els dumps aportats (no sobre hosting):** 118.703 inscripcions, 42.099 claus de trajectòria, 12.007 assignacions SIF atribuïbles tècnicament a un origen individual, 49 sense atribució individual automàtica; 0 errors de reconstrucció després de tractar dates `0000` i grups malformats. `fully_reconciled=false`. Els 12.056 CHARGE del SIF estan marcats `MIGRACIO`, i no substitueixen la prova externa del moviment.

**Proves locals:** 21/21 càlcul pur, 10/10 integració de lot amb fixture sintètica, previsualització completa offline dels dumps, sense MySQL 8, FTP, Redsys, AEAT, HTTP, permisos d'intranet ni dades bancàries externes. Desplegament NO. Cap fusió a main. Seguretat i custòdia privada obligatòries.

## UML d'activitat

```mermaid
flowchart TD
  A[Exports congelats GESTIO i SIF] --> B[SHA256 + CSV preflight]
  B --> C[Enllaços exactes inscripció + factura + assignació]
  C --> D{Un únic origen per factura?}
  D -->|No| E[REVIEW_REQUIRED sense repartir imports]
  D -->|Sí| F[Reconstruir esdeveniments només lectura]
  F --> G[Separar PAGAMENT legacy de CHARGE SIF]
  G --> H[Conservar baixes/canvis sense inventar diners]
  H --> I[Projecció HMAC per alumne + incidències]
  I --> J{Escriure JSONL privat?}
  J -->|No| K[DRY_RUN agregat]
  J -->|Sí| L[Lot immutable SHA256 + idempotència]
  E --> I
```

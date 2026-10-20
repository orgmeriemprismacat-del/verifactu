# UC-049 · Auditoria durable del PREVIEW abans del PDF privat (20/10/2026)

**Abast:** exclusivament la **previsualització de factura fiscal**, sense e-mail real ni autoritzar cap destinatari. **Base contrastada:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Desenvolupament a [#1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188) **OPEN/DRAFT**; cap codi a main fins a merge autoritzat.

## Troballa i solució acotada

L'API interna de la branca havia incorporat autenticació HMAC i comprovacions de bytes PDF; només `internal_api_request` enregistrava la invocació de seguretat, **sense relació auditada amb `FACTURA_DOCUMENT_ID`**. La lectura de bytes per calcular/validar el hash és un accés documental, encara que el PDF no es retorni. Abans de qualsevol possible flag DEV/TEST cal evitar una consulta no auditada.

La nova classe `sif/src/Service/Uc049PreviewAuditService.php` reutilitza exactament `FiscalDocumentAccessRepository` de main i `fiscal_document_access`, sense introduir DDL ni modificar cap writer compartit. El `POST /api/notifications/uc049-preview.php` ara passa pel servei després de l'actor `InternalApiAuthenticator`/FULL.

```text
POST signat (HMAC + request_id) -> rol FULL
  -> DocumentAccessRepository::findById(document_id)
     -> UUID_FACTURA i ID coherents / existeixen
     -> fiscal_document_access: ACTION=PREVIEW, RESULT=REQUESTED,
        REASON_CODE=BEFORE_PRIVATE_READ  [autocommit abans dels bytes]
        -> Uc049InvoiceMailInspectionService
            -> ALTA congelada/hash -> relacions -> PrivateDocumentStore::readVerified
            -> resposta conservadora REVIEW_REQUIRED / send_allowed=false
        -> fiscal_document_access: ACTION=PREVIEW, RESULT=ALLOWED,
           REASON_CODE=REVIEW_ONLY_NO_SEND
        -> HTTP: només resum sense email/PDF/URL/hash
     error de comprovació -> RESULT=DENIED o FAILED, motiu neutre
     fallada del primer/segon audit -> HTTP 503, MAI resum positiu
```

### Invariants d'auditoria

- `REQUESTED` **no** acredita consulta completada: si el procés mor abans del terminal o falla la segona inserció, queda deliberadament un intent **ambigu** per analitzar. Això és una traça documental, no una cua de reintents automàtics d'UC-058.
- `ALLOWED` significa **previsualització tècnica verificada**, **no** autorització de rebre el PDF, SMTP acceptat, correu lliurat, factura electrònica entregada o cobrament.
- `DENIED` deriva d'un 401/403 durant la revisió; `FAILED` de 404/409/422/503 o una fallada desconeguda. El codi de causa és constant, sense path, NIF, destinatari, subject ni excepció crua.
- `actor_id`, rol, `request_id`, `correlation_id`, `document_id` i UUID de factura són els de l'actor signat i la fila canònica de document. **No provenen d'un formulari de destinatari**.
- El servei conserva el **SHA-256 de la primera fila documental** i compara `hash_equals` amb el del resultat de l'inspector, que torna a llegir les metadades i els bytes: qualsevol canvi concurrent de hash queda com a `FAILED/DOCUMENT_CONFLICT`, mai `ALLOWED`.
- Si no hi ha document/correspondència FK vàlida, l'intent queda reflectit només al journal HMAC `internal_api_request` (ja existia): `fiscal_document_access` no accepta un document/invoice FK inventat.
- No s'insereix cap `notification_outbox`, `notification_delivery_attempt`, `factura`, `payment_transaction`, `factura_registres` ni registre AEAT; tampoc s'envia cap correu. La inserció d'auditoria PREVIEW **és un efecte local nou i explícit de la futura invocació habilitada** i no s'ha executat sobre bases del projecte en aquesta PR.
- El PDO canònic del SIF s'obre amb `PDO::ERRMODE_EXCEPTION`; `Uc049PreviewAuditService` **exigeix activament** aquesta opció i `!inTransaction()` per garantir autocommit abans de llegir els bytes. Rebutja qualsevol transacció exterior o mode d'errors silenciós abans de SQL. Si falla la persistència, falla tancat. No usar `PDO::ERRMODE_SILENT` per a aquesta operació.
- El servei `Uc049InvoiceMailInspectionService` continua purament de lectura i consumible pel CLI local; l'auditoria és una capa de l'**endpoint HTTP signat** i no duplica el motor SMTP.

## Fitxers i propietat

| Ruta | Acció |
| --- | --- |
| `sif/src/Service/Uc049PreviewAuditService.php` | **NOVA EN BRANCA**: precommit d'intent, validació de retorn i terminal audit |
| `sif/public/api/notifications/uc049-preview.php` | **ADAPTADA EN BRANCA** per passar pel wrapper abans de respondre |
| `sif/tests/run-uc049-preview-audit-no-db.php` | **NOVA EN BRANCA**: suite PHP amb `PDO/PDOStatement` simulats i repositoris reals finals |
| `sif/tests/Contract/uc049-preview-audit-boundary-no-db.cjs` | **NOVA EN BRANCA**: contracte de l'ordre de registres i absència de SMTP |
| `sif/tests/Contract/uc049-preview-manifest-readonly.cjs` | **ADAPTADA EN BRANCA**: 6 paths PHP UC049 necessaris abans de release |
| `.github/workflows/uc049-invoice-mail-offline.yml` | **ADAPTADA EN BRANCA**: lint, runner i verificació sense serveis externs |

**No es toquen** `FiscalDocumentAccessRepository`, `DocumentAccessRepository`, `UuidGenerator`, el repositori de notificacions ni el manifest propietari. `original/` i `codi-drive/` intactes. No es duplica la correcció de grup d'#1017, ni el consumidor UC-058 de #969/#1020.

## Proves executades i limitacions reals

- **PHP 8.4.24 natiu en local**, amb el blob de `Uc049PreviewAuditService.php` **exacte segons `git hash-object` i GitHub**, i blobs canònics exactes de `FiscalDocumentAccessRepository.php`, `DocumentAccessRepository.php`, `UuidGenerator.php` i `SifException.php`: **48 PASS / 0 FAIL** en una prova audit-only sobre `PDO/PDOStatement` sense driver. El preflight i inspector es van substituir en aquest smoke per sentinelles locals; **no és un test del recorregut fiscal complet** ni una execució del runner versionat exactament.
- **20 comprovacions estructurals** avaluades contra els blobs exactes GitHub de servei, endpoint i runner, **20 PASS / 0 FAIL**. No s'ha executat el runner Node natiu de la branca. Les quatre proves addicionals del smoke PHP comproven transacció exterior i PDO silenciós rebutjats **abans de qualsevol consulta SQL**; les dues addicionals comproven la detecció de hash alterat o metadades de hash invàlides.
- `php -l` del servei d'auditoria reconstruït amb SHA exacte **PASS**. La suite PHP `run-uc049-preview-audit-no-db.php` continua pendent d'execució **exacta** sobre un checkout íntegre.
- **NO EXECUTAT**: MySQL 8 de `fiscal_document_access`, FKs, doble procés, transaccions i crash real, HMAC end-to-end, cookies/sessió d'Intranet, documents/PDF reals, SMTP, proves de proveïdor i CI amb passos de runner.

## Diagnòstic operatiu sense canvis de dades

S'ha versionat `sif/database/diagnostics/2026_10_20_uc049_preview_audit_readonly.sql`, amb tres SELECTs: parelles REQUESTED/terminal, registres irregulars i REQUESTED antics sense terminal. **No s'ha executat** contra cap BD; mai no reconciliï automàticament un intent ambigu ni desencadeni SMTP.

## Bloquejos mantinguts / NO-GO

**Decisió funcional pendent** sobre el destinatari fiscal/representant, el dret a adjuntar PDF vs URL segura, les plantilles i les condicions de reenviament. La semàntica de PREVIEW proposta s'ha implementat de manera conservadora i queda **PENDENT D'APROVACIÓ** abans de cutover; no es registra com a acordada perquè la responsable no l'ha aprovada expressament. El manifest PAY actual de main **no declara els 6 paths PHP nous**, per tant la ruta no és empaquetable; l'owner del manifest (#976 entre d'altres) en conserva el control. A més, cal validar MySQL i el journal abans d'autoritzar qualsevol `SIF_UC049_PREVIEW_ENABLED=1`.

**Conclusió:** auditar la previsualització **ja està implementat en aquesta PR**, però **NO** està integrat a main, provat en entorn ni autoritzat per activar-se; l'enviament de correu de la UC-049 continua fora de cobertura.

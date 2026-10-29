# UC-036 — Runbook d'operació, custòdia i recuperació (29/10/2026)

**Font de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Estat:** document operatiu nou proposat a PR #1415, no desplegat. **Abast:** circuit intern PHP CLI PDF/QR, `document_job`, custòdia i descàrrega INTRANET→PAY. No autoritza modificacions de dades ni reemissions fiscals.

## 1. Topologia, dependències i activació

Arquitectura separada:
- WEB i INTRANET consulten PAY per API; el SIF fiscal i el storage privat viuen a PAY.
- PAY-DEV té DocumentRoot físic `htdocs/public/`; `src/`, `config/`, `scripts/`, `vendor/` i `private/` són directoris germans de `public/`, segons `sif/config/ENVIRONMENTS.md`. Cap factura PDF ni secret s'ha de col·locar a `public/`.
- `sif/scripts/run-document-worker.php` exigeix **PHP CLI** i comprova el root privat abans de SQL. Processa **un job PDF per invocació**; que el fitxer existeixi no acredita un planificador real (cron o equivalent) en el hosting.
- La descàrrega del canal està tancada mentre `SIF_UC080_DOCUMENT_ENABLED` no sigui `1`, amb gate de canal; no activar-la en aquesta auditoria.
- Les proves òptiques locals utilitzen Poppler/zbarimg, però els executables del hosting no es consideren disponibles fins a provar-ho. PHP QR/tFPDF empaquetat és una altra dependència separada. No donar per present `pdfinfo`/zbarimg perquè existeixen els paths per defecte.

| Configuració sense secrets | Font de codi / comprovació |
| --- | --- |
| `SIF_ENV`, DSN de BD | `sif/config/sif.php`; `DATABASE()` només lectura |
| `SIF_DOCUMENT_ROOT`, `SIF_DOCUMENT_MAX_BYTES` | Arrel privada existent, fora del DocumentRoot |
| `SIF_DOCUMENT_GENERATOR_VERSION` | Identitat de generador per clau idempotent de job |
| `SIF_PDF_ENGINE`, `SIF_QR_ENCODER`, llibreries | Renderitzat de PDF i QR |
| `SIF_VERIFACTU_QR_BASE_URL`, `SIF_VERIFACTU_QR_SIZE_MM` | URL de l'entorn i mida esperada en PDF |
| `SIF_INTERNAL_DOCUMENT_API_URL`, `SIF_INTERNAL_DOCUMENT_SIGNED_PATH` | Destí i signed path des d'INTRANET |
| `SIF_INTERNAL_API_KEY_ID`, `SIF_INTERNAL_API_SECRET` | HMAC únicament a fitxer privat/entorn |
| `SIF_UC080_DOCUMENT_ENABLED` | Gate INTRANET explícit |

**No copiar configuracions `runtime-secrets.ini`, tokens, PII, PDF de factures reals, dump de base ni cap HMAC al repositori.** La configuració descrita és la necessària, no una comprovació de desplegament efectiu.

## 2. Preflight de lectura sense mutació (abans d'un GO)

Obtenir autorització de l'entorn de TEST/PRE i l'actor responsable. Verificar per FTP/documentació de hosting la correspondència del release manifest/SHA i rutes. Verificar amb phpMyAdmin (només SELECT) base de dades i schema. Exemple **només lectura**, adaptable als drets del compte:

```sql
SELECT DATABASE() AS esquema_actual;
SHOW TABLES LIKE 'document_job';
SHOW TABLES LIKE 'factura_documents';
SHOW TABLES LIKE 'fiscal_document_access';

SELECT STATUS, DOCUMENT_TYPE, COUNT(*) AS total
FROM document_job
GROUP BY STATUS, DOCUMENT_TYPE
ORDER BY DOCUMENT_TYPE, STATUS;

SELECT DOCUMENT_TYPE, STATUS, COUNT(*) AS total, MAX(ATTEMPTS) AS maxim_intents
FROM document_job
WHERE STATUS IN ('PENDING','RETRY','PROCESSING','ERROR')
GROUP BY DOCUMENT_TYPE, STATUS;
```

Si cal inspeccionar una factura **de prova** amb UUID específic, consultar camps no sensibles; no publicar identificadors de persones ni payload fiscal:

```sql
SELECT UUID_JOB, DOCUMENT_TYPE, GENERATOR_VERSION, STATUS,
       ATTEMPTS, MAX_ATTEMPTS, NEXT_ATTEMPT_AT,
       FACTURA_DOCUMENT_ID, OUTPUT_HASH
FROM document_job
WHERE UUID_FACTURA = :uuid_factura
ORDER BY ID DESC;

SELECT ID, TIPUS, ESTAT, HASH_FITXER, CREATED_AT
FROM factura_documents
WHERE UUID_FACTURA = :uuid_factura
ORDER BY ID DESC;

SELECT ACTION, RESULT, REASON_CODE, RECORDED_AT
FROM fiscal_document_access
WHERE UUID_FACTURA = :uuid_factura
ORDER BY ID DESC;
```

**Nota SQL:** `:uuid_factura` és un marcador per a un client amb sentències preparades; substituir-lo de manera segura en phpMyAdmin, no enganxar-lo literalment en l'execució. Verificar `SHOW CREATE TABLE`/columnes abans de formular consultes addicionals. No executar DDL ni `UPDATE document_job` per accelerar recuperacions.

## 3. Cicle document_job i fronteres transaccionals

La taula `document_job` comença en `PENDING`; els workers reclamen `PENDING|RETRY` fins `MAX_ATTEMPTS`, amb `FOR UPDATE SKIP LOCKED`, marquen `PROCESSING`, incrementen `ATTEMPTS`, i:
- amb document privat verificat, fan `factura_documents.READY` i `document_job.COMPLETED` en transacció;
- amb error recuperable, el job passa a `RETRY` amb `NEXT_ATTEMPT_AT` (backoff; no s'ha de rearmar amb SQL ad hoc);
- amb esgotament, `ERROR` i incident correlacionat.

**Filesystem i MySQL no formen una transacció única.** Si el PDF va ser publicat i el procés cau abans del commit SQL, el worker recupera **els bytes originals** si passen validació; no torna a generar un document potencialment diferent. Si hi ha bytes amb hash/format inesperat, cal revisió, **no** esborrar/reescriure ni regenerar la factura.

**`ARCHIVED` és estat de document autoritzat per a lectura**, no una transició que `FiscalDocumentJobProcessor` efectuï. `CREATED` és metadada no descarregable.

## 4. Accions executables — exclusivament en entorn amb CLI autoritzat

| Eina versionada | Condició d'ús i efecte |
| --- | --- |
| `php sif/scripts/run-document-worker.php` | Un cicle de worker **PDF**; requereix SIF config i PHP CLI segur. Pot mutar BD de proves i storage: no executar sense identificar/autoritzar entorn. |
| `php sif/scripts/recover-missing-pdf-jobs.php --limit=100` | Per defecte `DRY_RUN`, identifica factures SIF elegibles sense PDF job ni PDF READY; no emet factures. Només amb DB preparada i permís. |
| `php sif/scripts/recover-missing-pdf-jobs.php --apply --confirm-env=test --limit=100` | **Exemple només per a TEST sintètic** amb `SIF_ENV=test` verificat; encola jobs on correspongui. És mutació de DB; NO executar des d'aquest document ni sobre entorns reals sense ordre expressa. |
| `php sif/scripts/verify-custodied-pdf-qr.php manifest.json` | Verificació local de PDF baixats, hash, mida i QR òptic. Manifest amb 1–20 fitxers, nomes simples, hash SHA-256 i URL esperada; no altera factures. |
| `php sif/scripts/probe-pdf-readback-tools.php` | Descobrir disponibilitat local dels binaris necessaris abans de la prova òptica; no suposar que el hosting tingui CLI per fer-lo. |

`InvoicePdfJobRecoveryService` només cerca ALTA immutables elegibles, exclou `HISTORICAL`, `NO_VERIFACTU` i `SOURCE_CHANNEL=MIGRACIO|MIGRATION`, i exigeix absència de job PDF i PDF READY. **No és un migrador general, no toca el hash fiscal ni registra cobrament**. El `--apply` només es proposarà després de comparar candidats de DRY_RUN, estat fiscal i configuració exacta. La ruta de PRE/PROD no s'activa automàticament.

**Limitació operativa actual:** les restriccions d'accés al hosting poden impedir CLI/cron. No s'ha identificat en aquesta auditoria un endpoint HTTP substitut segur per programar el worker. Si no hi ha una via CLI autoritzada i viable, marcar **BLOQUEJAT DESPLEGAMENT**, no simular que la cua es processa.

## 5. Diagnòstic i resposta a incidències

| Símptoma | Diagnòstic de només lectura | Resposta segura |
| --- | --- | --- |
| Factura emesa però PDF no disponible | `document_job` absent, PENDING/RETRY/PROCESSING o ERROR, `factura_documents.ESTAT` | Confirmar snapshot/ALTA, cron i prerequisites; no emetre una segona factura |
| `RETRY` molt antic | `NEXT_ATTEMPT_AT`, `ATTEMPTS`, logs sense dades sensibles | Comprovar execució worker i errors; no forçar estats amb SQL |
| `PROCESSING` vell | `LOCKED_AT`, intent, disponibilitat de fitxer físic | Revisar lease/crash i recuperació integrada; no eliminar fitxers |
| `ERROR` i incident | `LAST_ERROR`, correlació, hash/ruta sense divulgar | Escalar a UC-055/incidències i recuperació supervisada |
| 503 del proxy INTRANET | Flag OFF, gate, PAY disponible, status doc | No activar el flag per ocultar bloquejos; verificar entorn i autorització |
| 403 del PDF | Resolver FULL, scope per factura, tipus PDF | Revisar sessió/rol des de l'origen; no afluixar ACL |
| 409/503 del PAY | SHA-256/fitxer/path/estat/PDF no íntegre | Quarantena operativa/incident; no re-render ni sobreescriure |
| 502 del proxy | MIME, ID, PDF envelope, error upstream no mapat | Revisar configuració i contracte de client; no lliurar bytes |
| QR no llegible del PDF final | Verificador de bytes real, pàgina/mida/URL i binaris | NO-GO documental/operatiu; no confiar en PNG origen |

**Rols:** desenvolupament investiga codi i fixtures; operador SIF comprova tasques i configuracions; responsable funcional autoritza activació; validació fiscal/compliment del SIF és global. No atribuir una autorització no documentada.

## 6. Controls d'acceptació d'entorn i evidència mínima

Abans de considerar el circuit *verificat* per a un entorn:
1. Captura de versió desplegada, manifest i hash dels fitxers executables, sense secrets.
2. Prova real de root privat no navegable per HTTP, permisos de lectura/escriptura i bloqueig de symlinks.
3. Validació de schema físic, constraints i integritat FK a la BD de l'entorn.
4. Confirmació d'una via d'execució programada del worker (no simplement script al FTP).
5. Generació de prova PDF/QR amb factura sintètica i snapshot fiscal immutable correcte.
6. Recuperació de PDF custodiat, hash exacte i lectura òptica del PDF final baixat.
7. Prova de sessió INTRANET amb FULL i MINIMAL, ID incorrecte, HMAC alterat/replay i no-store.
8. Reconciliació d'auditories i incidents amb `request_id` sense dades personals.
9. Acta PASS/FAIL/NO-GO datada i revisió de permisos/retenció/backups del storage.
10. Verificació separada de declaració responsable/versió SIF, tipus de factura i mode AEAT.

**Fins a aquest punt:** només proves locals publicades el 27/10, no implementació operativa del hosting. No fer FTP, DDL, flags ni AEAT durant la documentació.

## 7. Fonts i propietaris compartits

- [Runbook general d'entorns](../../../../sif/config/ENVIRONMENTS.md) — PAY-DEV pla, TEST/PRE/PROD i secrets.
- [Runbook antic PDF/QR/FTP](../../05-bases-de-dades/PAY-PDF-QR-CUSTODIA-FTP-2026-10-10.md) — antecedents; el seu esquema de root inicial s'ha de contrastar amb l'aclariment posterior d'`ENVIRONMENTS.md`.
- [UC-078](../UC-078/README.md) — format PDF/QR i custodis.
- [UC-055](../UC-055/README.md) — incidències, custòdia/reintent.
- [11 — Contracte HTTP](11-contracte-api-hmac-i-errors-2026-10-29.md), [12 — Matriu de QA](12-matriu-acceptacio-qa-2026-10-29.md), [14 — Matriu fiscal](14-traçabilitat-fiscal-sif-2026-10-29.md).

**No utilitzar la publicació d'aquest document com a permís per executar cap comanda.**

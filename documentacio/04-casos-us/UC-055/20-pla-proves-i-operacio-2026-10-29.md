# UC-055/20 — Pla de proves, evidència i operació segura (29/10/2026)

> **Document en PR #1413, SHA de font `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`.** És un **protocol pendent d'execució**, no un certificat PASS. Propietat operativa única: [issue #1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087), que resta oberta. La [issue #696](https://github.com/orgmeriemprismacat-del/verifactu/issues/696) està **tancada administrativament**, però la prova física de crash continua expressament ajornada i **NO EXECUTADA**; no confondre estat d'issue amb resultat de prova.
>
> Referències: [contractes UC-055/19](19-contractes-api-cli-persistencia-2026-10-29.md), [matriu UC-055/18](18-matriu-tracabilitat-i-compliment-2026-10-29.md), [decisió QR final](../../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md), [topologia](../../../sif/config/ENVIRONMENTS.md), [manifest](../../../sif/config/pay-domain-deployment.json) i [proves SIF](../../../sif/tests/README.md).

## 1. Fronteres de seguretat i autorització

1. **No executar** migracions, `run-tests.php`, workers, `recover-missing-pdf-jobs.php --apply`, emissió de factures o crash-test contra `sif_dev`, `sif_pre`, `factures` ni cap DB compartida. Aquest document no dóna permís per a escriptures.
2. Les proves d'emissió, concurrència i crash requereixen una **BD TEST física dedicada i descartable**, credencials pròpies, configuració validada i autorització específica. La #696 definia `sif_test_pdf_crash` (no reutilitzar automàticament `sif_test`).
3. No activar `SIF_UC080_DOCUMENT_ENABLED`, API de factura prèvia, Redsys, AEAT, SMTP ni cap altra flag per obtenir un 200. `503` pot ser el comportament correcte dels canals tancats.
4. **FTP sense SSH**: per PAY-DEV pla, DocumentRoot `htdocs/public/`; `htdocs/src/`, `htdocs/scripts/`, `htdocs/config/` i `htdocs/private/` són **germanes**, no `htdocs/sif/`. No publicar `private/`, `tools/`, dumps, secrets, logs ni resultats de proves com a arxius HTTP.
5. No fer servir una URL HTTP temporal per emular un worker CLI. Si el hosting no ofereix CLI, sol·licitar execució controlada al proveïdor o limitar-se a proves locals sobre el checkout auditat.

## 2. Inventari de proves existents i evidència acreditada

| Prova / eina | Abast | Última evidència documentada | Per què **no** certifica tota la UC |
| --- | --- | --- | --- |
| `run-uc055-document-metadata-no-db.php` | Guard de metadata, bytes buits, PDO | **15/15 PASS** locals PHP 8.4.24, 24/10 | PDO simulat; no MySQL ni custòdia real |
| `run-uc055-document-queue-no-db.php` | Idempotència, SQL errors, jobs/retries | **29/29 PASS** locals, 24/10 | Sis mètodes del repositori de jobs reconstituïts, no classe completa ni MySQL |
| `run-uc055-invoice-queue-no-db.php` | Handoff productor→cua | **5/5 PASS** locals, 24/10 | No prova emissió fiscal real ni HTTP |
| `run-uc055-private-read-no-db.php` | Path traversal, symlink, SHA, mida | **10/10 PASS** locals, 24/10 | No valida permisos/fitxer real al hosting |
| `run-uc055-document-availability-no-db.php` | `CREATED` no `READY`, document actual | **19/19 PASS** locals, 24/10 | No activa l'endpoint UC-004 amb 503 |
| `.github/workflows/uc055-document-boundaries.yml` | Lint i cinc runners | Workflow versionat amb passos i `workflow_dispatch`; el filtre `pull_request.paths` **no inclou `documentacio/**`** | **La PR #1413 només canvia documentació, per tant no dispara aquest workflow per `pull_request`**. Runs històrics `failure` amb `steps=[]` tampoc acrediten PHP |
| `run-pdf-worker-e2e.php` i tests d'integració | Emissió+PDF/worker MySQL sintètics i tFPDF/dompdf | Script a main, **no executat** en aquest tall | **Restableix fixtures**; només BD local descartable `sif_test_pdf_qr_<digits>`, directori de sortida nou fora de `public/`; prepara manifest però no llegeix òpticament el QR per si mateix |
| `verify-custodied-pdf-qr.php` | Bytes finals i QR llegible | Script disponible | **Cap lectura òptica final del hosting acreditada** |

Font exacta dels recomptes i límits: [evidència local postmerge](../../05-proves-i-evidencies/UC-055/2026-10-24-main-postmerge-static.json), [postmerge implementat](../../05-proves-i-evidencies/UC-055/2026-10-24-implemented-main-postmerge.json). Els **78/78** casos són reals del subconjunt documentat, **no** d'un checkout de producció complet.

### Què executa realment la CI i què no (comprovat al SHA 29/10)

El workflow `.github/workflows/uc055-document-boundaries.yml` conté lint PHP i els cinc runners no-DB. El trigger `pull_request` està restringit a una llista de fitxers del **runtime/tests/workflow**; **no inclou** `documentacio/04-casos-us/UC-055/**`. Per tant, aquesta PR purament documental **no provoca** l'execució automàtica de la suite UC-055. També hi ha `workflow_dispatch`, però l'existència del trigger manual no n'acredita cap execució. No editar la CI o provocar una execució per aquesta tasca documental sense autorització; `NO EXECUTAT` és l'estat correcte.

L'script d'integració `sif/tests/run-pdf-worker-e2e.php` és un circuit **diferent dels cinc no-DB**:

- exigeix `PHP_SAPI=cli` i **un argument**: ruta d'un **directori privat de sortida nou**, amb pare existent, fora de `sif/public`;
- `TestDatabase::connect()` ha de resoldre exactament una BD `sif_test_pdf_qr_<digits>`. Si no coincideix, falla; `TestDatabase::fresh()` **reinicialitza fixtures** dins el bucle;
- prova els motors `tfpdf` i `dompdf` amb quatre variants (`F1`, `R1-I`, `R1-S`, `F1-MULTI`), la creació del job en emetre, `READY/COMPLETED`, hash dels bytes reoberts i absència de factura/job nous en replay;
- desa `e2e-results.json` i `manifest.json` juntament amb PDFs sintètics. **No descodifica òpticament el QR del PDF final**: aquest gate posterior requereix `verify-custodied-pdf-qr.php` i eines independents. Els PDFs d'aquesta E2E local tampoc són, per definició, els bytes descarregats del hosting;
- **no executar** l'E2E sobre `sif_dev`, `sif_test` compartit, PRE ni PROD; el guard de nom no substitueix l'acreditació de BD descartable, permisos i aïllament.

**Estat:** existència i guards del script **comprovats estàticament**; **cap execució E2E atribuïble a aquesta PR**.

### Manifest de desplegament: cobertura de fitxers, no disponibilitat de servei

A `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, `sif/config/pay-domain-deployment.json` declara `environment=development`, `kind=complete_dev_code_release_requires_server_configuration` i **1337 entrades `sifFiles`**. S'han comprovat per pertinença exacta **27 paths seleccionats** per a l'auditoria UC-055 (worker i recovery, API documents, repositoris, renderer, storage, HMAC, ACL, projector i serveis auxiliars): **27/27 presents, 0 absents**. SHA Git del manifest: `34d61d581f9551cfc0fb0440ea9690e6b069e158`.

L'endpoint `public/api/factures/before-payment-document.php` figura al manifest, però el seu **503 incondicional continua actiu**; la inclusió al manifest no el converteix en servei disponible. Aquest recompte **no és una auditoria de totes les dependències de 1337 fitxers**, no comprova bytes físics del FTP ni les variables, extensions, SQL, flags o ACL del host. El punt P2 conserva el gate d'**inventari real per entorn** i no permet un GO basat només en la llista de paths.

### Revalidació al 02/11: manifest i rutes INTRANET

El manifest PAY-DEV del nou main@dd9fb575890413e0dae155faa0a2c60c76aef890 inclou **1505 sifFiles** (blob aedc8aa4c8a82640c82a5ded48a330d4f5c9fe2f); els 27 paths crítics seleccionats del control 29/10 mantenen **27/27 presència**. El recompte 1337 de l'apartat anterior és **històric**, no la versió vigent. Cap verificació FTP, DB o permís real.

Per als escenaris P2 i P6 (AC-55-21), l'INTRANET DEV usa https://intranet-pre.prisma.cat/intranet-dev/ amb intra_dev/PAY-DEV, i PRE usa https://intranet-pre.prisma.cat/intranet-pre/ amb intra_pre/PAY-PRE. Són dues instal·lacions sota un mateix host. La prova ha d'incloure path/prefix, credencials, sessió/cookies, rol i HMAC per confirmar que no hi ha accés creuat. No deduir l'entorn del nom del host, ni reactivar el domini intranet-dev.prisma.cat. Font: [revalidació documental 02/11](18-matriu-tracabilitat-i-compliment-2026-10-29.md).

**NO EXECUTAT:** no s'ha verificat cap canal al servidor ni reexecutat runners per aquesta actualització.

## 3. Seqüència de verificació proposada (no executada)

| Fase | Permís / requisit | Accions | Evidència exigible | GO / NO-GO |
| --- | --- | --- | --- | --- |
| P0 · baseline | Lectura de GitHub | Fixar SHA codi, manifest, versions PHP/QR/renderer, PR fusionades, noms de scripts i dependències | Hashos Git dels fitxers, versions, arbre i manifest; sense credencials | GO si tot és identificable |
| P1 · proves pures locals | Checkout complet aïllat, PHP CLI local | `php -l` dels fitxers i cinc runners no-DB, **sense** SQL/SMTP/AEAT | Comanda, exit code, versió PHP, `stdout/stderr`, SHA de font, totals | GO si 5 runners i lint passen sobre el checkout íntegre |
| P2 · preflight hosting només lectura | Autorització del propietari de PAY-DEV/TEST | Verificar topologia, presència de fitxers del manifest, root privat no exposat, mode CLI/engine/QR, configuració entorns sense mostrar secrets i schema SQL **SELECT/SHOW** | Captures i inventari anonimitzat per host, entorn i SHA desplegat | NO-GO si `private/` és públic o la DB/schema no coincideix |
| P3 · TEST E2E PDF | Autorització explícita + DB TEST **exclusiva** + dades sintètiques | Emissió original i rectificativa de prova, job, worker CLI, `READY/COMPLETED`; guardar hash abans/després | ID sintètics, 1 factura/job, camps del registre immutable, SHA bytes, log de worker i temps | NO-GO si diferència de hash, duplicat fiscal o pending inesperat |
| P4 · concurrència/retries | DB exclusiva i workers controlats | Dos claims simultanis, lease caducat, errors de storage, màxim d'intents, `ERROR` terminal i incident idempotent | SQL ordenat/anonimitzat, log d'ambdós workers i reintents | NO-GO si dos completions, rearmament d'ERROR o reemissió |
| P5 · PDF+QR final | PDF **descarregat del servei** i metadata SIF confiable | Recalcular SHA/mida de bytes i lectura òptica sobre totes les pàgines amb URL exacta | PDF sintètic privat, manifest, lector independent, sortida i exit | NO-GO si un QR no es descodifica o URL distinta |
| P6 · HTTP/HMAC/ACL | Canal/flag autoritzats en entorn aïllat | Replay HMAC, JSON, ID, MIME, rol/scope, integritat, errors 4xx/5xx, audit durable | HTTP status, headers redaccionats, events en journal, hash de bytes | NO-GO amb lliurament no autoritzat o audit inexistent |
| P7 · crash físic #696 | TEST crash **independent**, autorització expressa | Caiguda intencionada després de publicar bytes i abans del commit documental; reprendre sense nou render/registre fiscal | Snapshot, sha/IDs abans i després, stdout/stderr i invariants | Manté-se ajornat fins a la seva autorització |
| P8 · PRE/PROD | Acord de release separat | Revalidar canvis, declaració SIF global/versió, migracions aplicades, permisos/backup i rollback sense esborrar documents | Acta de GO formal + SHA deploy + config/host revisats | **No autoritzat per aquesta PR** |

### Exemple de prova pura local — només si es disposa del checkout correcte

```bash
php -l sif/src/Repository/DocumentRepository.php
php -l sif/src/Repository/DocumentJobRepository.php
php -l sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php
php sif/tests/run-uc055-document-metadata-no-db.php
php sif/tests/run-uc055-document-queue-no-db.php
php sif/tests/run-uc055-invoice-queue-no-db.php
php sif/tests/run-uc055-private-read-no-db.php
php sif/tests/run-uc055-document-availability-no-db.php
```

**No** són comandes que s'hagin executat en aquesta auditoria documental. Registrar sempre PHP, `SIF_ENV` sense secrets, SHA real, codi de sortida i si cada runner usa classes íntegres o dobles/fixtures.

### P4/P7 — Escenaris de concurrència i recuperació de l'últim intent

Els criteris **AC-55-15 a AC-55-18** de [UC-055/18](18-matriu-tracabilitat-i-compliment-2026-10-29.md) amplien el pla de proves:

- **PRECLAIM:** job `PROCESSING` amb `ATTEMPTS >= MAX_ATTEMPTS`, lease expirada i bytes publicats íntegres. Cal observar `COMPLETED` amb el mateix `UUID_JOB` i `ATTEMPTS`, sense renderer nou, ni nova factura/ALTA.
- **SENSE BYTES:** mateix cas sense bytes verificables. El recuperador d'últim intent **no** pot fer un render substitutiu; el sweeper pot terminalitzar a `ERROR` i registrar incidència.
- **STALE:** dues sessions competeixen per una lease; el worker perdedor no pot completar-la o registrar la fallada de la lease nova. `status=STALE`/`DOCUMENT_JOB_LEASE_LOST` són resultat del processador, no estat SQL.
- **COMMIT FALLIT:** s'han publicat bytes immutables però ha fallat el commit SQL `READY/COMPLETED`. El nou poll ha de reutilitzar els mateixos bytes i no duplicar la factura ni reemplaçar la custòdia. Registrar `UUID_JOB`, `ATTEMPTS`, hash i transicions.

Aquests escenaris **no estan executats aquí**. Exigeixen MySQL8, dos workers controlats o una prova de crash específica, **TEST exclusiva** i autorització operativa separada. Cap línia Mermaid implica que s'hagin superat.

### P5 — Modalitat del SIF i llegenda fiscal al PDF

Abans d'acceptar `AC-55-10`, verificar la **modalitat real d'emissió** de la factura sintètica i la URL fiscal configurada al host: `AeatInvoiceQrUrlBuilder::build()` retorna sempre `verifactu_legend = VERI*FACTU`; `VerifactuFiscalPdfRenderer::html()` imprimeix sempre aquesta llegenda en el camí d'aquest renderer. L'art. 20.1.b de l'Ordre HAC/1177/2024 estableix que la menció correspon a factures de **sistemes VERI*FACTU**. L'elegibilitat dels productors per usar aquest renderer, inclosos eventuals modes NO VERI*FACTU, **no s'ha comprovat funcionalment** en aquesta auditoria documental. En cas de factura fora de la modalitat que correspongui, marcar **NO-GO** fins a validar la política del productor; no modificar ni amagar la llegenda des d'una PR de documentació.

La prova òptica continua essent independent de la inspecció del codi HTML i de la descodificació del PNG previ: llegir el PDF final i comparar la URL descodificada exactament amb el snapshot SIF.

### P4/P6 — Versions de PDF, representació actual i autorització històrica

Els casos **AC-55-22 a AC-55-25** de [UC-055/18](18-matriu-tracabilitat-i-compliment-2026-10-29.md) són criteris addicionals, no proves executades d'aquesta PR:

- **Mateixa versió:** `ensurePending(uuidFactura, PDF, generatorVersion)` repetit conserva `UUID_JOB`, clau idempotent i un sol job. `ERROR` es reutilitza com a terminal; no es reinicia automàticament. **Nova versió autoritzada:** comprovar que el productor pot crear un altre job i `storageKey` diferent sense alterar número, ALTA ni hash fiscal. No utilitzar el CLI de backfill com a mecanisme de canvi de versió.
- **Job més recent pendent:** amb un PDF vell READY i job nou PENDING/RETRY, `InvoiceBeforePaymentDocumentProjectionService::project` no ofereix l'ID anterior com a PDF actual. Amb **cap job** i nou document CREATED, tampoc reutilitza el vell READY.
- **Scope de descàrrega:** comparar el projector d'UC-004 amb `InvoiceDocumentAccessService::download` d'UC-080. Aquesta API d'accés per document **no executa `assertCurrentDownload`**, encara que segueix exigint FULL, PDF, READY/ARCHIVED, SHA i auditoria; no assumir que UC-004 i UC-080 tenen el mateix contracte. La ruta específica UC-004 continua retornant **503** abans del seu codi `status/download`.
- **Fallback ARCHIVED:** sense job, UC-004 tracta ARCHIVED com a READY a la projecció, mentre `InvoiceReadRepository::latestPdfStatus` només busca READY per al fallback. Contrastar l'expectativa funcional del consumidor abans de donar per coherent una UI transversal.

**Proves existents:** `run-uc055-document-availability-no-db.php` ja cobreix 19 escenaris purs incloent PENDING nou, CREATED nou i ARCHIVED sense job, però **no** fa una E2E entre les dues APIs ni valida el canvi real de versió en MySQL. La prova completa exigeix TEST exclusiva, flags/ACL autoritzats i evidència de hash, UUID, permisos, estats i codi HTTP. La divergència de política s'ha de **resoldre funcionalment per les UC propietàries**, no corregir implícitament dins aquesta PR de documentació.

## 4. Evidència QR del PDF final: contracte reproduïble

Després de P3/P6, amb bytes sintètics descarregats legítimament i metadades consultades de manera autenticada al SIF, crear **localment** un manifest conforme a `sif/scripts/verify-custodied-pdf-qr.php`. **Exemple de forma, no resultat ni URL real:**

```json
{
  "documents": [
    {
      "file": "factura-sintetica.pdf",
      "sha256": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
      "bytes": 12345,
      "expected_url": "https://EXEMPLE-NO-REAL.invalid/verificacio?factura=EXEMPLE",
      "qr_size_mm": 35
    }
  ]
}
```

La URL i els hashes anteriors són **marcadors ficticis** i no han de donar PASS. Els valors de prova reals s'han d'extreure de la **font SIF congelada** i dels bytes finalment descarregats. L'eina exigeix de 1 a 20 documents, fitxers locals (sense rutes externes), SHA-256 minúscules, mida positiva i límit de 20 MiB; llegeix els bytes i el QR del PDF amb un lector independent. Una comparació amb metadades **aportades manualment** no certifica l'autenticitat de l'origen; conservar els registres SIF que les acrediten.

**Ordre d'evidència:** snapshot i versió fiscal → job i `OUTPUT_HASH` → `factura_documents.HASH_FITXER` → SHA dels bytes físics → bytes retornats per API → URL prevista immutable → URL descodificada de la rasterització del PDF final. Una prova sobre PNG de QR abans d'inserir-lo al PDF **no** compleix [DEC-PDF-QR-FINAL](../../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md).

**Preflight SQL reproduïble:** [UC-055/21 §4](21-vinculacio-sif-declaracio-i-preflight-schema-2026-10-29.md#4-preflight-sql-de-només-lectura-per-identificar-divergència-desquema) inclou SELECT sobre `information_schema` per a esquema, índexs i FKs. No executar sense verificació de l'entorn i accés autoritzat.

**AC-55-20 — Esquema insuficient:** quan `factura_documents` existeix però encara manca `STORAGE_REF`, la prova de només lectura ha de classificar el resultat com a **NO-GO per al consumidor de descàrrega**. `DocumentAccessRepository::findById` inclou aquesta columna en el SELECT. El resultat no s'ha de confondre amb un error de hash ni reparar amb DDL dins d'aquesta auditoria. 

**Gate addicional de migració documental:** a P2, comprovar a `information_schema.columns` que `factura_documents` disposa de `STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH`, `VERIFACTU_TEXT` segons `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`. La lectura actual `DocumentAccessRepository` usa explícitament `STORAGE_REF` i falla sense la columna. Cap d'aquests camps opcionals no es pressuposa emplenat per `registerDocument`. Consultes **només lectura**, sense executar la migració en aquest lot.

**Frontera amb UC-011 (AC-55-19):** validar en **TEST exclusiva**, sense alterar dades reals, que el backfill PDF ordinari exclou `ESTAT_FACTURA=HISTORICAL`, `ESTAT_AEAT=NO_VERIFACTU` i `SOURCE_CHANNEL=MIGRACIO/MIGRATION`, i que la custòdia històrica sota el seu servei propi conserva bytes originals, `ARCHIVED` i `STORAGE_REF`. Una prova històrica no ha d'emetre una ALTA VeriFactu nova ni presentar un PDF re-renderitzat com a original. Procediment especialitzat i acceptació complets pertanyen a UC-011; el contracte és a [UC-055/19 §6.1](19-contractes-api-cli-persistencia-2026-10-29.md).

## 5. Operació, recuperació i incident

### Diagnòstic de només lectura

- Consultar `document_job` per `UUID_JOB`/ `UUID_FACTURA`, `STATUS`, `ATTEMPTS/MAX_ATTEMPTS`, `NEXT_ATTEMPT_AT`, `LOCKED_AT`, `FACTURA_DOCUMENT_ID`, `STORAGE_KEY`, `OUTPUT_HASH`; verificar que l'actor té permís i que l'exportació no conté dades personals.
- Contrastar `factura_documents.ID/UUID_FACTURA/TIPUS/ESTAT/PATH_FITXER/HASH_FITXER` i `factura_registres` amb el snapshot immutable. No tocar els bytes de producció ni corregir hashes «a mà».
- Identificar `ERROR` terminal i incidència `DOCUMENT_JOB_EXHAUSTED` per correlació; no canviar `ERROR` a `PENDING` sense procediment autoritzat.
- Verificar que no s'han publicat fitxers a `public/`, que el root privat existeix i que no hi ha symlinks cap a arrels externes.

### Diagnòstic SQL reproduïble de la cua (només SELECT)

> **Protocol, NO execució:** aplicar únicament amb operador autoritzat, connexió read-only i **BD/host explícits**. No publicar cap `UUID_FACTURA`, `UUID_JOB`, actor ni `LAST_ERROR` en captures o logs compartits. [Preflight mínim d'esquema](21-vinculacio-sif-declaracio-i-preflight-schema-2026-10-29.md) obligatori abans de consultar; especialment `errors_verifactu.IDEMPOTENCY_KEY` (migració `2026_09_29_000010_add_incident_lifecycle.sql`).

```sql
-- P0: identificar entorn i rellotge, sense modificar sessió ni dades.
SELECT DATABASE() AS db_activa,
       @@session.time_zone AS tz_sessio,
       @@global.time_zone AS tz_global,
       NOW(6) AS ara_bd;

-- P1: distribució de la cua; els intents terminals depenen de MAX_ATTEMPTS
-- persistit per fila (la migració només en defineix DEFAULT 5).
SELECT DOCUMENT_TYPE, STATUS,
       COUNT(*) AS nombre_jobs,
       SUM(CASE WHEN ATTEMPTS >= MAX_ATTEMPTS THEN 1 ELSE 0 END) AS intents_esgotats
FROM document_job
GROUP BY DOCUMENT_TYPE, STATUS
ORDER BY DOCUMENT_TYPE, STATUS;

-- P2: metadades incoherents en jobs completats (resum, sense UUID/PII).
-- Un PDF pot existir físicament i no ser llegible encara que el registre SQL
-- coincideixi: aquest SELECT NO verifica el hash dels bytes físics.
SELECT COUNT(*) AS jobs_completats_amb_incoherencia_sql
FROM document_job AS j
LEFT JOIN factura_documents AS d
  ON d.ID = j.FACTURA_DOCUMENT_ID
WHERE j.STATUS = 'COMPLETED'
  AND (
       j.FACTURA_DOCUMENT_ID IS NULL
    OR d.ID IS NULL
    OR d.UUID_FACTURA <> j.UUID_FACTURA
    OR d.TIPUS <> j.DOCUMENT_TYPE
    OR d.ESTAT NOT IN ('READY', 'ARCHIVED')
    OR j.STORAGE_KEY IS NULL
    OR j.OUTPUT_HASH IS NULL
    OR LOWER(COALESCE(d.HASH_FITXER, '')) <> LOWER(COALESCE(j.OUTPUT_HASH, ''))
  );

-- P3: errors terminals encara sense incidència idempotent registrada.
-- Requereix errors_verifactu.IDEMPOTENCY_KEY de la migració 2026_09_29.
SELECT COUNT(*) AS errors_terminals_sense_incidencia
FROM document_job AS j
LEFT JOIN errors_verifactu AS e
  ON e.IDEMPOTENCY_KEY = CONCAT('DOCUMENT_JOB_ERROR|', j.UUID_JOB)
WHERE j.STATUS = 'ERROR' AND e.ID IS NULL;

-- P4: observació de PROCESSING que excedeixen la finestra de lease
-- de 900 segons del constructor per defecte; NO canvi d'estat.
-- Només interpretable quan el rellotge BD i Europe/Madrid són coherents.
SELECT DOCUMENT_TYPE,
       COUNT(*) AS processing_stale_aparent
FROM document_job
WHERE STATUS = 'PROCESSING'
  AND LOCKED_AT IS NOT NULL
  AND LOCKED_AT < DATE_SUB(NOW(6), INTERVAL 900 SECOND)
GROUP BY DOCUMENT_TYPE;
```

**Interpretació i límits:** `P2 > 0` requereix investigar el vincle job/document; `P3 > 0` assenyala incidències pendents d'alta o una migració incorrecta. Un `P4 > 0` **no autoritza** forçar la lease ni rearmer un `ERROR`: el processador ha de prioritzar la recuperació de bytes publicats en l'últim intent abans de terminalitzar. `LOCKED_AT` s'escriu des de PHP amb `Europe/Madrid`, mentre `NOW(6)` fa servir la zona horària MySQL de la sessió: sense verificar la diferència, l'edat aparent pot ser falsa. El valor 900 s'ha de substituir pel valor real del worker si s'ha personalitzat al constructor.

**No inferir** que `jobs_completats_amb_incoherencia_sql = 0` acredita fitxers privats existents, QR llegible, permís del destinatari o conformitat VeriFactu. Aquests controls requereixen lectura autenticada i prova física separada. La sessió no ha d'executar `UPDATE`, `DELETE`, `ALTER`, `--apply`, `TRUNCATE` ni cap altre comandament de mutació.

### Casos de recuperació

| Incident | Acció segura proposada | Mai fer |
| --- | --- | --- |
| Job pendent després de factura emesa | Inspecció de root, worker/cron i dependències; executar worker només amb autorització | Reemetre factura per «forçar» PDF |
| `PROCESSING` stale amb bytes existents | Recovery de bytes originals verificats, mantenint UUID_JOB, versió i hash, sota locks | Sobre-escriure PDF històric |
| `RETRY` amb errors de render | Diagnòstic tipificat; reintent segons la política de cua | Reintentar amb generator diferent sense preservar versió |
| `ERROR` terminal | Incidència, decisió explícita de resolució, prova en TEST | Rearmar automàticament `ERROR` |
| Factura ALTA sense job/PDF READY | Dry-run de `recover-missing-pdf-jobs.php` en entorn autoritzat; aplicar només amb `--apply --confirm-env` i aprovació | Executar el CLI a PROD o DEV compartit |
| Hash PDF inconsistent | Bloquejar lliurament, conservar byte i metadata per diagnòstic, escalar | Edició del fitxer/hash per «arreglar» |
| UC-004 retorna 503 | Registrar com a gate/cutover del consumidor; coordinar amb UC-004 | Treure `return` des d'aquesta PR documental |
| Email sense PDF adjunt | Seguir UC-049/058/080; no deduir lliurament des de `READY` | Crear un segon mecanisme d'enviament UC-055 |

## 6. Plantilla de registre d'evidència

Aquest registre **no existeix com a PASS nou** per la mera redacció. Desa'l sota `documentacio/05-proves-i-evidencies/UC-055/<data>-<entorn>-<SHA>/` només després d'una execució real validada. No sobreescriure els JSON històrics del 24/10.

```json
{
  "uc": "UC-055",
  "execution_status": "NOT_EXECUTED",
  "executed_at_utc": null,
  "source_commit_sha": "REPLACE_WITH_40_HEX_SHA",
  "deployment_sha": null,
  "environment": "NOT_VERIFIED",
  "db_name_synthetic": null,
  "php_version": null,
  "scenario": "AC-55-XX",
  "source_blobs_checked": [],
  "command_or_http_request_redacted": null,
  "exit_code_or_http_status": null,
  "expected_invariant": "REPLACE",
  "observed_result": null,
  "pdf_sha256": null,
  "qr_url_expected_source": null,
  "optical_qr_readback": "NOT_EXECUTED",
  "audit_event_ids_synthetic": [],
  "limitations": ["NO_CLAIM_OF_PASS_WITHOUT_EXECUTION"],
  "reviewed_by": null
}
```

**Criteri de PASS:** evidència atribuïble al commit i al **servidor/BD autoritzat**, sortides/exit reals, invariants comprovats i resultats separats per fase. Un `steps=[]` a Actions, un HTTP 503 per gate OFF o una inspecció textual són evidència d'estat/configuració, **no** validació funcional de PDF/QR.

## 7. Pendents que continuen oberts després del document

1. Execució conjunta dels cinc runners sobre checkout complet i interpretació dels logs reals.
2. Preflight schema/config/root, ACL/HMAC i workers PAY-DEV/TEST autoritzats.
3. Proves MySQL8 de cues/locks/retries amb dos workers en TEST aïllat.
4. PDF+QR del document final custodiat, llegit de manera independent amb dades esperades del SIF.
5. Crash físic #696 quan la seva infraestructura i autorització existeixin.
6. Consumidor UC-004 encara 503 i comunicacions UC-049/058/080 sense QA de lliurament acreditat.
7. Revalidació de declaració global i paquet fiscal del SIF per versió abans de producció.

**Estat documental:** protocol PREPARAT A PR. **Estat de validació:** PENDENT d'execució. **Sense canvis de flags, FTP, SQL, API ni codi funcional.**

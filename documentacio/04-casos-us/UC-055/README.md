# UC-055 · Desenvolupament IMPLEMENTAT A MAIN (24/10/2026)

> **DOCUMENTACIÓ FUNCIONAL I UML REVALIDADA (29/10/2026, tall `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`):** [fitxa funcional, contractes i sis diagrames Mermaid](17-fitxa-vigent-i-uml-2026-10-29.md) · [matriu requisits → codi → proves, compliment SIF i acceptació](18-matriu-tracabilitat-i-compliment-2026-10-29.md) · [contractes API/CLI, persistència i gates](19-contractes-api-cli-persistencia-2026-10-29.md) · [pla de proves, evidències i recuperació segura](20-pla-proves-i-operacio-2026-10-29.md) · [vinculació a la declaració SIF global i preflight SQL](21-vinculacio-sif-declaracio-i-preflight-schema-2026-10-29.md). Aquests documents descriuen **el codi auditat**, no la configuració desplegada. La ruta `sif/public/api/factures/before-payment-document.php` conserva un `503` inicial, i la verificació funcional/òptica/HTTP continua pendent a [#1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087). Els antics documents de `documentacio-pendent-validacio/` continuen sent històrics, no la font vigent.

> **ESTAT CANÒNIC POSTMERGE:** `IMPLEMENTAT A MAIN` al commit [`3d3af05f6bf6c7c279482d04512f7a5d4e3e6875`](https://github.com/orgmeriemprismacat-del/verifactu/commit/3d3af05f6bf6c7c279482d04512f7a5d4e3e6875), merge autoritzat de [PR #1289](https://github.com/orgmeriemprismacat-del/verifactu/pull/1289) el 24/10/2026. Nucli PDF+QR/custòdia prèviament a main via #1170; metadades, idempotència, lectura i descàrrega HMAC via #1177. #1289 consolida la regressió `CREATED` no descarregable, dos tests i workflow, sense activar cap flag ni fer desplegament/SQL. **SUPERADA PER #1289 la fotografia «correcció només en branca» de les addendes inferiors**, que es mantenen íntegres com a històric.
>
> **Proves separades:** 78/78 PHP 8.4.24 PASS locals sobre fonts aïllades (no checkout integral; `DocumentJobRepository` exercitat amb sis mètodes contrastats), més 19/19 controls estàtics del tall inicial; GitHub Actions UC-055 va informar failure amb `steps=[]` al head rebasat i NO acredita PHP/CI. **VERIFICACIÓ d'entorn = PENDENT**: PHP checkout complet, MySQL 8/locks, QR del PDF final, HMAC/ACL, cron, permisos, PAY-DEV/TEST. **DESPLEGAT = NO acreditat.**
>
> **Seguiment operatiu únic:** [issue #1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087) amb checklist executiva postpujada i #696 crash físic ajornat expressament. Una UC implementada a main no queda verificada fins a executar les proves d'entorn. La candidata antiga #1084 no s'ha de fusionar ni substituir els blobs canònics nous.

---

> **COMPLEMENT DE CODI + QA (24/10/2026, #1289):** a més de la regressió privada de #1084, s'ha corregit una discrepància real del consumidor UC-004: `InvoiceBeforePaymentDocumentProjectionService` publicava `CREATED` com a `READY`/descarregable. La branca #1289 limita ambdós camins a `READY|ARCHIVED` i inclou `run-uc055-document-availability-no-db.php`. **78/78 PASS PHP 8.4.24 locals** sobre 5 runners versionats, amb fonts reconstituïdes aïllades; el repositori `DocumentJobRepository` es va exercitar amb els sis mètodes exactes de main verificats per checksum, no el fitxer complet. **SUPERADA** en aquest perímetre la frase de la primera auditoria que deia «tres runners pendents d'execució»; segueixen pendents l'execució nativa del checkout complet, MySQL/concurrència, HTTP/HMAC, PDF+QR òptic, permisos/cron i hosting. [Dossier/16](16-auditoria-postmerge-main-2026-10-24.md) · [evidència JSON](../../05-proves-i-evidencies/UC-055/2026-10-24-main-postmerge-static.json). Desenvolupament principal a main, correcció només en branca i **NO-GO global**. Cap merge/FTP/DDL/flags.

# Estat revisat UC-055 · 24/10/2026 (candidat de documentació en branca)

**Baseline del codi auditat:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`. El nucli documental UC-055 (job/metadades, PDF/QR i custòdia, descàrrega privada signada) és **CODI INTEGRAT A MAIN** a través de #1170 i #1177. **SUPERADA PER #1170/#1177** tota afirmació històrica d'aquest mateix README que indiqui que els blobs seleccionats continuen només a #921, #928 o #1084; les seves proves i dades operatives no passen a ser verificades per això.

- [**Auditoria postmerge UC-055/16**](16-auditoria-postmerge-main-2026-10-24.md): inventari de SHA, circuit, errors i recuperació, comparació selectiva amb `codi-drive/`/`original/`, dependències i estats reals.
- [**Evidència 19/19 comprovacions estàtiques**](../../05-proves-i-evidencies/UC-055/2026-10-24-main-postmerge-static.json): inspecció estàtica sobre `main`, separada de la prova local PHP **10/10 PASS** amb tres blobs exactes contrastats per SHA; MySQL/HTTP/E2E NO EXECUTATS. La prova de lectura privada `sif/tests/run-uc055-private-read-no-db.php` es promociona **en la mateixa branca**, encara no a `main`.
- [**QA d'entorn UC-055 #1087**](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087): proves MySQL, worker, QR òptic final, HMAC/ACL HTTP, permisos/cron i operació; crash #696 ajornat expressament.

**Desenvolupament base integrat ≠ UC certificada.** Sense prova nativa nova acreditada del checkout compost, ni verificació PAY DEV/TEST/hosting, merge, desplegament, migració, SMTP/AEAT o activació de flags. Format aprovat: PDF amb QR intern per destinatari, XML de registre AEAT separat, no Facturae/PNG independent.

---

> **POSTMERGE VIGENT (18/10/2026):** `DocumentRepository` i `DocumentJobRepository` amb comprovació SQL i idempotència completa **integrats a main per [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177)**, merge `1a584036647f73aec9477973264df85e5ef63125`. El text inferior «codi només en candidata #921» queda **SUPERAT PER #1177** en integració, no en verificació; 49/49 PASS locals històrics del propietari no són una reexecució nativa del checkout nou. MySQL/concurrència/worker real, PDF/QR òptic, SMTP, hosting i crash #696 **NO EXECUTATS / AJORNATS**. Cap revisió de fiscalitat internacional, ni FTP, DDL, flags o desplegament.

# UC-055 · Metadades documentals i cua immutable

> **ESTAT 18/10/2026: CODI CANDIDAT, NO MAIN.** Els repositoris `DocumentRepository.php` i `DocumentJobRepository.php` provenen de la [PR propietària #921](https://github.com/orgmeriemprismacat-del/verifactu/pull/921), incorporats amb els **mateixos SHA Git** a la branca `integration/uc087-uc078-secure-download-20261018`, sense substituir el worker/renderer de PDF/QR integrat per #1170.

## Contracte acotat

- Una fila `factura_documents` només informa èxit després d'un `PDO::prepare/execute` realment satisfactori i d'un ID inserit positiu sense overflow. Bytes de document buits: 422.
- `document_job` valida la identitat idempotent `UUID_FACTURA`, `DOCUMENT_TYPE`, `GENERATOR_VERSION`, `IDEMPOTENCY_KEY`, `UUID_JOB`, `ID` i `STATUS` tant a la lectura original com al reintent de clau duplicada amb lock. No reaprofitar una clau amb un destinatari o renderer diferents; un `ERROR` terminal verificat no es rearma de manera implícita.
- El PDF/QR del destinatari és immutable i ja té el seu flux de custòdia #1170; aquestes peces no permeten rectificar factures, generar pagaments ni reenviar XML fiscal.

**[Dossier de recorregut i errors](../UC-078/13-integracio-descarrega-segura-2026-10-18.md)** · [Evidència Git SHA i control estàtic](../../05-proves-i-evidencies/UC-078/2026-10-18-integracio-descarrega-segura-main.json). Els tres runners originals de #921 s'han versionat. Els **49/49 PASS històrics** són del propietari amb les fonts exactes; **NO reexecutats** en checkout integrat. PDO MySQL, concurrència, treballador, HTTP, PDF òptic, hosting, SMTP i AEAT **NO EXECUTATS/AJORNATS**.

**NO-GO global d'activació:** ni merge ni deploy/FTP/DDL/migracions/dades reals/flags en aquest lot. #876 gestiona lectura privada i #923 identificació HMAC al mateix front d'integració.

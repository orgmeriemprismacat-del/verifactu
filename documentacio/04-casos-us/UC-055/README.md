> **POSTMERGE VIGENT (18/10/2026):** `DocumentRepository` i `DocumentJobRepository` amb comprovació SQL i idempotència completa **integrats a main per [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177)**, merge `1a584036647f73aec9477973264df85e5ef63125`. El text inferior «codi només en candidata #921» queda **SUPERAT PER #1177** en integració, no en verificació; 49/49 PASS locals històrics del propietari no són una reexecució nativa del checkout nou. MySQL/concurrència/worker real, PDF/QR òptic, SMTP, hosting i crash #696 **NO EXECUTATS / AJORNATS**. Cap revisió de fiscalitat internacional, ni FTP, DDL, flags o desplegament.

# UC-055 · Metadades documentals i cua immutable

> **ESTAT 18/10/2026: CODI CANDIDAT, NO MAIN.** Els repositoris `DocumentRepository.php` i `DocumentJobRepository.php` provenen de la [PR propietària #921](https://github.com/orgmeriemprismacat-del/verifactu/pull/921), incorporats amb els **mateixos SHA Git** a la branca `integration/uc087-uc078-secure-download-20261018`, sense substituir el worker/renderer de PDF/QR integrat per #1170.

## Contracte acotat

- Una fila `factura_documents` només informa èxit després d'un `PDO::prepare/execute` realment satisfactori i d'un ID inserit positiu sense overflow. Bytes de document buits: 422.
- `document_job` valida la identitat idempotent `UUID_FACTURA`, `DOCUMENT_TYPE`, `GENERATOR_VERSION`, `IDEMPOTENCY_KEY`, `UUID_JOB`, `ID` i `STATUS` tant a la lectura original com al reintent de clau duplicada amb lock. No reaprofitar una clau amb un destinatari o renderer diferents; un `ERROR` terminal verificat no es rearma de manera implícita.
- El PDF/QR del destinatari és immutable i ja té el seu flux de custòdia #1170; aquestes peces no permeten rectificar factures, generar pagaments ni reenviar XML fiscal.

**[Dossier de recorregut i errors](../UC-078/13-integracio-descarrega-segura-2026-10-18.md)** · [Evidència Git SHA i control estàtic](../../05-proves-i-evidencies/UC-078/2026-10-18-integracio-descarrega-segura-main.json). Els tres runners originals de #921 s'han versionat. Els **49/49 PASS històrics** són del propietari amb les fonts exactes; **NO reexecutats** en checkout integrat. PDO MySQL, concurrència, treballador, HTTP, PDF òptic, hosting, SMTP i AEAT **NO EXECUTATS/AJORNATS**.

**NO-GO global d'activació:** ni merge ni deploy/FTP/DDL/migracions/dades reals/flags en aquest lot. #876 gestiona lectura privada i #923 identificació HMAC al mateix front d'integració.

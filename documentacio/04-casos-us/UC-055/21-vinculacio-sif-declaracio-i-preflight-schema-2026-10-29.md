# UC-055/21 — Vinculació a la versió global del SIF, declaració responsable i preflight de schema

**Tall documental:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Estat:** annex de documentació en **PR #1413**, no aprovat ni integrat a main. Les rutes de codi indicades existeixen en aquest SHA, però la **instal·lació i configuració efectiva de DEV/TEST/PRE/PROD no s'ha verificat**. Aquesta peça no crea una declaració responsable nova ni substitueix els dossiers comuns.

## 1. Fonts canòniques i què permet afirmar cadascuna

| Font | Estat documental comprovat | Ús correcte |
| --- | --- | --- |
| [Classificació i paquet de compliment](../../00-governanca-documental/02-compliment-fiscal.md) | Índex vigent a main; signatura i dossier final pendents | Punt d'entrada **global** del SIF, no crear un paquet paral·lel UC-055 |
| [Esborrany de declaració responsable 1.0.0](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) | Existeix, **BORRADOR / NO SUSCRIBIR TODAVÍA**, versió candidata sense tancament | Conservar com a esborrany històric i contrastar l'apartat 1.d abans de signar |
| [Acord intern de responsabilitats](../../../documentacio-pendent-validacio/01-compliment-aeat/acord-intern-responsabilitats-sif-prisma.md) | Candidat històric, no aprovat per efecte d'aquesta UC | Traçar actor i responsable, sense presentar com a acta final |
| [Vistiplau tècnic](../../../documentacio-pendent-validacio/01-compliment-aeat/vistiplau-tecnic-sif-prisma.md) | Candidat històric/pendent | Exigir aprovació real sobre la versió i els hosts verificats |
| `sif/src/Repository/SifVersionRepository.php` i `SifVersionActivationRepository.php` | Codi de versionat/activació a main, no prova de registre efectiu | Consultar un futur `UUID_VERSION`, `GIT_REVISION`, hash de paquet/config i `DATABASE_VERSION` sense inventar valors |
| `sif/src/Repository/SifDeclarationRepository.php` | Codi de registre de declaracions aprovat per versió a main, no prova d'aprovació efectiva | Distingir `sif_declaration` **esquema/funció** d'una declaració signada i disponible |
| [Normativa general](https://www.boe.es/eli/es/rd/2023/12/05/1007/con) · [Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138) · [AEAT, modalitats](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html) | Fonts legals i oficials a revalidar en el moment de l'aprovació | Distingir exigència legal, controls interns i decisions de producte |

**Divergència documental específica:** l'esborrany global 1.0.0 descriu genèricament la «generación y conservación de documentos PDF, XML y código QR». La decisió vigent [DEC-UC078-FORMATS](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md) defineix com a lliurament aprovat al destinatari **un únic PDF amb QR incrustat**; l'XML és el registre per a l'AEAT, i no s'ha aprovat un XML Facturae o PNG QR independent com a lliurable. **Abans de subscriure la declaració global**, concretar aquests dos usos de les sigles XML/QR en l'apartat de components i abast, evitant promeses funcionals no activades. No es modifica l'esborrany històric en aquesta PR.

**Conclusions:** existeix un **esborrany global** de declaració, no una declaració vigent acreditada. L'Ordre HAC/1177/2024, art. 15, exigeix identificar sistema, versió concreta, components i productora; quan el sistema incorpora components de **diferents productores** poden correspondre les declaracions de components previstes a l'art. 15.4. Això **no** equival a exigir una declaració independent per cada UC interna. L'abast de productors/declaracions de tercers no queda determinat per aquest fitxer.

## 2. Inventari de components UC-055 que cal confrontar amb la declaració global

| Grup / component | Font exacta a main (29/10) | Rol en l'apartat 1.d i al paquet | Què s'ha verificat / què no |
| --- | --- | --- | --- |
| Productor d'outbox | `sif/src/Service/InvoiceService.php` (`withPdfJob`) | Factura i job PDF a la mateixa transacció fiscal | Inspecció de codi; no E2E en instal·lació |
| Repositori de cua | `sif/src/Repository/DocumentJobRepository.php` | Clau idempotent, retries, lease/concurrència, vincle al document | Codi + runners aïllats; MySQL8/locks pendents |
| Snapshot immutable | `sif/src/Repository/InvoiceDocumentSnapshotRepository.php` | Consistència d'identitat, `PAYLOAD_JSON`, hash ALTA i rectificació | Codi revisat; no totes les variants de factura provades |
| Worker PDF | `sif/scripts/run-document-worker.php`, `FiscalDocumentJobProcessor.php` | Procés CLI PDF, render, recuperació, incident i commit documental | Codi a main; cron/execució/hosting no acreditats |
| Renderer i generador QR | `sif/src/Service/VerifactuFiscalPdfRenderer.php`, `AeatInvoiceQrUrlBuilder.php`, engines/encoders del paquet | Component de generació de PDF amb QR integrat; modalitat i URL han de reflectir entorn real | Revisió estàtica; test òptic dels bytes del host pendent |
| Custòdia | `sif/src/Service/PrivateDocumentWriter.php`, `PrivateDocumentStore.php` | Arrel privada, path no públic, integritat SHA-256, reutilització de bytes | Guards en codi; root/permisos/backup reals pendents |
| Metadata/lectura | `sif/src/Repository/DocumentRepository.php`, `DocumentAccessRepository.php`, `InvoiceDocumentAccessService.php` | `factura_documents`, `READY/ARCHIVED`, validacions i audit d'accés | Esquema inicial i evolutiu identificats; aplicació física pendent |
| API descàrrega interna | `sif/public/api/documents/download.php`; `intranet/SifInternalDocumentClient.php` | HMAC, roles/scope, PDF, autocommit d'auditoria | Codi integrat; HTTP HMAC/ACL en host no verificats |
| Consumidor de factura prèvia | `sif/public/api/factures/before-payment-document.php` | En cas d'activar-se, estat i descàrrega UC-004 | **503 incondicional al principi**; no documentar com a canal disponible |
| Recuperació operativa | `sif/scripts/recover-missing-pdf-jobs.php`, `InvoicePdfJobRecoveryService.php` | Dry-run i backfill sota lock governat | Script existent; **--apply no executat** en aquesta auditoria |
| Esquema SIF | `sif/database/migrations/2026_06_02_000001_create_sif_core.sql`, `2026_09_15_000003_add_functional_audit_control.sql`, `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql` | Factura, RF, job, accés i metadata documental estesa | DDL al repo; **no prova de migració aplicada** |

**Versions a recollir a una futura acta de versió** (cap valor no s'atribueix sense consultar instal·lació): identificador complet SIF, SHA Git del release, `UUID_VERSION` i estat, hash del paquet, hash de configuració sense revelar secrets, versió de base de dades/migracions, PHP/extensions, motor PDF, codificador QR, versió del generador `SIF_DOCUMENT_GENERATOR_VERSION`, URL QR / mode AEAT, entorn, origen/versions dels components de tercers i hash de la declaració aprovada. Les dependències externes instal·lades no es poden deduir només del manifest.

**Control estàtic del manifest, no de la instal·lació:** `sif/config/pay-domain-deployment.json` (`main`, SHA de blob `34d61d581f9551cfc0fb0440ea9690e6b069e158`) conté 1337 paths `sifFiles`. Els **27 paths crítics seleccionats per al circuit UC-055** (renderer, productor, worker, cues, repositoris, HMAC, auditoria, storage i endpoints) apareixen **27/27**. L'índex és per a `development` i requereix configuració de servidor; no és inventari de bytes instal·lats ni un aval del desplegament. La presència de `before-payment-document.php` és compatible amb el fet que aquest endpoint **encara torna 503**. No incorporar aquest recompte a una declaració signada com si fos evidència de versió operativa.

## 3. Distinció legal precisa per al component documental

| Tema | Classificació | Resultat de l'auditoria UC-055 |
| --- | --- | --- |
| QR representat a la imatge de factura | Obligació reglamentària segons format; Orden HAC/1177/2024 arts. 20–21 | Renderer implementat; **lectura òptica del PDF final i URL/camps exactes pendents** |
| Factura estructurada entre sistemes | Tractament específic art. 20.2: URL com a camp independent, sense necessitat del QR gràfic | No habilitar Facturae/XML lliurable per inferència del suport de XML fiscal AEAT |
| Llegenda `VERI*FACTU` | Obligació condicionada a modalitat VERI*FACTU, no invariant universal de tota factura NO VERI*FACTU | Comprovar **modalitat/configuració real**; no deduir-la del nom del renderer |
| Remissió d'ALTA, hash fiscal, signatura i registre d'esdeveniments | Requisits del **SIF global**, diferenciats per modalitat VERI*FACTU / NO VERI*FACTU | UC-055 consumeix un RF immutable, **no** genera ni envia un RF nou en reintentar un PDF |
| Custòdia del PDF | Serveix conservació/accés de factures i integritat documental; obligacions tributàries no es redueixen a un `SHA-256` de fitxer | Guards en codi; prova real de storage, conservació, llegibilitat i permisos pendent |
| Auditoria `fiscal_document_access` | Control intern d'accés i traçabilitat; no és automàticament el registre normatiu d'esdeveniments NO VERI*FACTU | No presentar com a prova de cobertura completa dels registres legals |
| Declaració responsable | A nivell de sistema/versionat i components/productors segons art. 15, **no per UC** | Esborrany global 1.0.0 existent però no signat/acreditat com a vigent |
| Six Mermaid, matriu, QA, README | Documentació interna de manteniment i verificació | Necessària per governança del projecte, **no** imposada per la norma com a quantitat de diagrames |

**Frontera declaració ↔ mode PDF:** el codi de `AeatInvoiceQrUrlBuilder` proporciona sempre `VERI*FACTU` com a llegenda i `VerifactuFiscalPdfRenderer` l'imprimeix. Això limita què es pot afirmar d'aquest component sense contrastar **modalitat efectiva i elegibilitat** dels productors, incloses possibles factures NO VERI*FACTU. La verificació prèvia a l'aprovació de la declaració global ha d'identificar quin camí de render s'aplica a cada modalitat i com queda reflectit al PDF. **PENDENT DE QA**; no s'altera cap comportament del renderer en aquesta PR.

## 4. Preflight SQL de **només lectura** per identificar divergència d'esquema

> A executar **únicament per operador autoritzat**, sobre la base de dades de l'entorn explícitament identificat, amb usuari de lectura. Aquestes sentències són a efectes documentals, **NO s'han executat** aquí. No substitueixen la consulta d'índexs/fks ni les dades sintètiques de TEST. Evitar exportar dades identificatives de factures reals.

```sql
-- 1. Confirmar BD activa, sense fer escriptures.
SELECT DATABASE() AS db_activa, VERSION() AS versio_mysql;

-- 2. Comprovar estructura documental i de versionat.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'factura', 'factura_registres',
    'factura_documents', 'document_job', 'fiscal_document_access',
    'sif_version', 'sif_declaration', 'sif_version_activation',
    'errors_verifactu'
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- 3. Confirmar índexs i UNIQUE reals, especialment l'idempotència del job.
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columnes
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('document_job', 'factura_documents', 'fiscal_document_access')
GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
ORDER BY TABLE_NAME, INDEX_NAME;

-- 4. Confirmar les relacions declarades i el destí de cada FK.
SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('document_job','factura_documents','fiscal_document_access')
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;
```

**Precondició nova — migració d'incidències:** `DocumentJobRepository::findTerminalErrorsWithoutIncident()` fa `LEFT JOIN errors_verifactu` per `IDEMPOTENCY_KEY`, i `IncidentRepository` reutilitza aquesta clau per mantenir l'incident terminal idempotent. La taula `errors_verifactu` **no conté aquesta columna en el DDL inicial** `2026_06_02_000001_create_sif_core.sql`; la migració `2026_09_29_000010_add_incident_lifecycle.sql` introdueix `IDEMPOTENCY_KEY VARCHAR(140) NULL`, índex `UNIQUE` `uq_errors_verifactu_idempotency` i camps de procedència. **Sense aquest DDL real, el worker pot fallar en el control d'incidències** encara que les migracions de `document_job` i `factura_documents` siguin presents. La seva existència a Git **no** prova aplicació al servidor.

Comprovació de presència exacta (només lectura, executar un cop confirmada BD i usuari autoritzat):

```sql
SELECT r.table_name, r.column_name,
       CASE WHEN c.COLUMN_NAME IS NULL THEN 'MISSING' ELSE 'PRESENT' END AS estat
FROM (
    SELECT 'factura_documents' AS table_name, 'STORAGE_REF' AS column_name
    UNION ALL SELECT 'document_job', 'IDEMPOTENCY_KEY'
    UNION ALL SELECT 'document_job', 'MAX_ATTEMPTS'
    UNION ALL SELECT 'document_job', 'FACTURA_DOCUMENT_ID'
    UNION ALL SELECT 'errors_verifactu', 'IDEMPOTENCY_KEY'
) AS r
LEFT JOIN information_schema.COLUMNS AS c
  ON c.TABLE_SCHEMA = DATABASE()
 AND c.TABLE_NAME = r.table_name
 AND c.COLUMN_NAME = r.column_name
ORDER BY r.table_name, r.column_name;
```

**NO-GO de worker/descàrrega** si falta algun dels cinc camps obligatoris per als fluxos auditat; revisar també la unicitat efectiva a `information_schema.STATISTICS`. Aquest SELECT no escriu ni completa les migracions.

**Checklist de comparació SQL:** confirmar `document_job.UUID_JOB` UNIQUE, `IDEMPOTENCY_KEY` UNIQUE, FK de factura/job/document, `factura_documents.STORAGE_REF` i `DOCUMENT_VERSION` nullables + `QR_URL`, `QR_DATA_HASH`, `VERIFACTU_TEXT` de la migració 09/16. `DocumentAccessRepository::findById()` SELECTa `STORAGE_REF`, mentre que `DocumentRepository::registerDocument()` **no escriu** aquests camps ampliats. Si manca `STORAGE_REF`, la descàrrega pot fallar amb SQL; no tractar un error de columna com a error de hash del PDF. Si els camps existeixen, no deduir que estan emplenats: cal política/consulta específica aprovada.

**NO aplicar DDL** des d'aquest dossier, ni deixar que una connexió a `sif_dev`/PRE/PROD passi a TEST per variables implícites. Els `SHOW/SELECT` només són segurs quan l'usuari i entorn estan validats. Registrar el resultat amb SHA/host/datastream, mai contrasenyes.

### Revalidació del component declarat al nou main — 02/11

La comparació entre el tall de codi del 29/10 i main@dd9fb575890413e0dae155faa0a2c60c76aef890 dona **blobs Git idèntics als components centrals** de generació/custòdia/worker/API, però **no** permet declarar desplegat el component de la versió SIF. El manifest PAY-DEV s'ha ampliat de **1337 a 1505 sifFiles** (blob nou aedc8aa4c8a82640c82a5ded48a330d4f5c9fe2f), amb **27/27** paths crítics seleccionats presents. L'actualització és de l'índex, no dels components fiscals seleccionats.

L'entorn INTRANET s'ha precisat: DEV /intranet-dev/ i PRE /intranet-pre/ al mateix host intranet-pre.prisma.cat; comprovar path/rol/sessió abans de donar per satisfet l'ACL del consumidor documental. No modificar ni signar la declaració candidata 1.0.0 sense verificació real de versió, hosts, dependències i codi instal·lat. [Revalidació detallada](18-matriu-tracabilitat-i-compliment-2026-10-29.md).

## 5. Matriu de prerequisits per a la futura declaració/acta global

| Control | Referència | Resultat conegut a 29/10 |
| --- | --- | --- |
| Sistema, codi i versió concreta | Esborrany 1.0.0 i `SifVersionRepository` | Identificadors proposats; **versió efectiva no verificada** |
| Components instal·lats i funció | Inventari §2 i manifest PAY | Codi conegut; **instal·lació real no contrastada** |
| Titularitat productora i tercers | Art. 15.1.h–j, 15.4 | Requereix verificació administrativa i versions/producció de components |
| Modalitat i dades QR/URL | Art. 15.1.e, art. 20–21 | Config a repo; **mode efectiu i bytes finals pendents** |
| Declaració aprovada disponible en el SIF | Art. 15.3 | Esborrany històric; **disponibilitat en host NO acreditada** |
| Auditoria i imatge de factura | UC-055/17–20, #1087 | Font/documentació preparada, E2E pendent |
| Integritat registre fiscal, AEAT, versions | Dossier global SIF, fora de l'ownership UC-055 | Cobertura de codi/documentació parcial, conformitat global no certificada |
| Emissió i aprovació | Vistiplau tècnic històric i òrgans competents | PENDENT; la PR documental no constitueix aprovació |

## 6. Dependències i estat final

- **Documentació compartida:** [índex de compliment](../../00-governanca-documental/02-compliment-fiscal.md), [UC-078 PDF/QR](../UC-078/README.md), [UC-080 controls d'accés](../UC-080/README.md), [DEC-UC078-FORMATS](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md), [DEC-PDF-QR-FINAL](../../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md), [entorns](../../../sif/config/ENVIRONMENTS.md).
- **Documentació UC local:** [17 funcional i UML](17-fitxa-vigent-i-uml-2026-10-29.md), [18 traçabilitat i normes](18-matriu-tracabilitat-i-compliment-2026-10-29.md), [19 contractes](19-contractes-api-cli-persistencia-2026-10-29.md), [20 operació/acceptació](20-pla-proves-i-operacio-2026-10-29.md).
- **Pendents de prova:** [issue #1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087) oberta i crash #696 administrativament tancada però **NO EXECUTADA**.
- **Sense signatura, meritatge fiscal, merge, canvi de codi, SQL aplicat o activació.** La vinculació efectiva a una versió global és **pendent** de decisió/instal·lació/revisió autoritzada.

**Veredicte del document:** component documental UC-055 **inventariat**; declaració responsable **existeix com a esborrany**, però no certificada/validada; preflight físic **NO EXECUTAT**. No promocionar a `COMPLET` el compliment SIF global per aquesta peça.

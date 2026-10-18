# UC-001 · Consolidació selectiva de la implementació · 17/10/2026

> **Contracte funcional TANCAT el 18/10/2026 — [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md):** `inscripcions.FACTURA_RELACIONADA` i `factures.factura_relacionada` **tenen la mateixa semàntica**. `NULL`, `0` i `''` signifiquen absència legítima de factura relacionada/pagament al legacy; `abc`, `-7` i números fora de rang són dades **invàlides (503 fail-closed)**. El guard valida les dues columnes amb el mateix parser decimal i exigeix sempre la primera consulta SIF per origen. La decisió #444 ja no és pendent; només resta diagnòstic de BD i verificació de les proves. **SUPERADES PER aquesta nota** les afirmacions històriques anteriors sobre incertesa funcional d'aquestes columnes. Nova font [#1015](https://github.com/orgmeriemprismacat-del/verifactu/pull/1015) (no merge a main, no desplegament).

> **Decisió funcional aprovada el 18/10/2026 — [DEC-UC001-INSC-FACTREL-2026-10-18-01](../../../00-control/01-governanca/DEC-UC001-INSC-FACTREL-2026-10-18-01.md):** `inscripcions.FACTURA_RELACIONADA = NULL / 0 / ''` és **absència legítima de factura relacionada i de pagament al registre legacy**, sense error 503. No s'omet la comprovació inicial SIF per `INSCRIPCIO`, i no s'estén aquesta equivalència a `factures.factura_relacionada`. **SUPERADA PARCIALMENT** l'afirmació d'aquest dossier segons la qual aquests tres valors d'inscripcions encara eren una decisió oberta; els altres valors malformats i l'altra columna continuen a #444. Regla documentada a #1015/b992cb342c710fc463ffa392ad68753cf6f9ce11, proves afegides però encara **NO EXECUTADES** en el nou HEAD integrat.


> **Estat:** IMPLEMENTACIÓ CONJUNTA EN CANDIDATA, **NO** integrada a `main`; revisió estàtica PASS parcial, proves aïllades PASS, suite conjunta/BD/HTTP real/entorn **NO EXECUTATS**. No és un GO de desplegament, FTP, migracions, flags, correus, Redsys ni AEAT. El criteri dels valors llegats malformats (#444) continua **PENDENT DE DECISIÓ**.

## 1. Abast i SHA fixats

Repositori `orgmeriemprismacat-del/verifactu`. Base canònica inicial: `main@8e66340da13426a296a35e1fc04d853c82222223`. Fonts publicades independents, no fusionades a main:

| Font propietària | HEAD revisat | Fitxers recuperats |
|---|---|---:|
| [#939 · integrador existent](https://github.com/orgmeriemprismacat-del/verifactu/pull/939) | `ce7bb8e2028b85f27db951ac861b01e0de29b347` | 48 |
| [#999 · documents històrics i retirada de mètodes](https://github.com/orgmeriemprismacat-del/verifactu/pull/999) | `6b7e6aa09b69b206a28c6cbe3364ab34971296f1` | 47 |
| [#1015 · guard MySQLi i diagnòstic](https://github.com/orgmeriemprismacat-del/verifactu/pull/1015) | `b992cb342c710fc463ffa392ad68753cf6f9ce11` | 14 |

#879, #936 i #876 **ja estan incorporades com a font a #939**: no s'apliquen dues vegades. #838 és **integrada a main**: no se'n recupera un writer antic. No es pressuposa integrada cap altra PR oberta.

La reconstrucció de codi sobre main conserva el graf fiscal, outbox, pagaments, seqüències, correus i configuracions més recents. Els 31 fitxers de runtime de #939 i els 17 fitxers de codi de #999 s'han comparat amb les seves bases i `main`: no hi ha deriva sobre aquests mateixos paths. També s'han contrastat els 17 paths documentals de #939. Els 109 paths propietaris dels tres lots són **disjunts entre ells**. No s'ha modificat `original/` ni `codi-drive/`.

El [manifest complet per fitxer](46-manifest-integracio-2026-10-17.json) inventaria els 107 blobs font i tres fitxers addicionals d'integració, amb origen, classificació i SHA destí. Les noves notes/evidències de la consolidació i el workflow actualitzat es documenten separadament del recompte.

## 2. Recorregut executable de UC-001

**Emissió o reutilització**: `POST /api/factures/issue.php` → `InternalApiAuthenticator` (signatura HMAC, actor, anti-replay) → `InternalInvoiceIssueScopeResolver` → `InternalInvoiceIssuePayloadPolicy` → `InvoicePayloadValidator` → `InvoiceService::issueInvoice` / `createOrReuseInvoice`. Les rectificatives genèriques R i R1–R5 queden rebutjades en aquesta porta; UC-005/074 conserven el seu executor específic. Redsys i UC-004 tenen vies pròpies i no poden utilitzar l'endpoint genèric per saltar els controls.

Dins una transacció, el servei contrasta la clau idempotent, bloqueja cobertura comercial quan aplica, reserva any/numeració i cadena, congela el snapshot fiscal, crea `factura`, línies, `factura_registres`, control, `fiscal_queue`, `fact_rels`, auditoria i eventual pagament/assignació inicial. Un retry equivalent reutilitza UUID/número; un hash o pagament divergent denega sense doble emissió. Un canvi d'any durant la creació es rollback. El guard comercial genèric segueix condicionat a l'operació; les variants específiques (fraccions, PACK/GRUP, USOC) són responsabilitat de les seves UC i no queden certificades per aquesta PR.

**Postcommit sense reemetre**: el worker AEAT llegeix `fiscal_queue`; el treball PDF/QR utilitza `document_job` i custòdia privada; `WEB.fact_rels` es projecta des de l'outbox durable #838 amb flags OFF fins a preparació de l'esquema i acceptació. SMTP i outbox comercial són independents: una fallada de WEB, document, notificació o AEAT **no justifica emetre de nou**.

**Lectura intranet**: `alumnes-factura.php` continua fail-closed amb flags/pins i lectura UC-007 separada d'edició UC-005. Els modals nous són de consulta i els antics endpoints `guardarDadesFactura_Factures.php` i `anularFactura_Factures.php` retornen 410. Les quatre vies profundes de `Intranet.php` i `IntranetProva.php` (`generaFactura`, `generarFacturaElectronica_Alumnes`, `guardarDadesFactura_Factures`, `anularFactura`) rebutgen amb 410 abans de connectar BD/legacy. Els JS/recursos de #939 substitueixen la dependència de `js/general.js` per `js/uc001-read-ui.js`; no es trasllada el monòlit.

**Històric existent**: `GET /factures-historiques.php` i `POST /ajax/alumnes/sifDocumentsHistorics.php` → cerca exacta → UUID HISTORICAL/NO_VERIFACTU/MIGRACIO → metadades de `factura_documents` → document signat amb verificació de vinculació, permisos, MIME, longitud i hash custodiat pel SIF. No hi ha renderer/reimportació de PDF històric ni derivació d'un ID de document a partir d'una factura relacionada. L'absència de bytes custodiats és una incidència de dades, no una ordre de crear un nou PDF.

## 3. Adaptació necessària de #999: INTRANET i PAY són hosts separats

La versió #999 de `Uc001HistoricalDocumentRuntime.php` intentava carregar `dirname(__DIR__) . '/sif/src/autoload.php'` al servidor d'INTRANET per resoldre el rol `FULL`. Aquesta dependència física **no està garantida en el desplegament real** `intranet` ↔ `pay-dev.prisma.cat`. No es copia `sif/src` a INTRANET.

S'adapta el runtime per exigir el nou `Uc001HistoricalFullReadGate` local: actor refrescat, rol FULL configurat i exclusió de polítiques FULL/MINIMAL amb solapament (401/403/503 en cas d'error). **És un preflight de mínim privilegi, no l'autoritat fiscal**: cada crida a cerca, vista i descàrrega continua signada i autoritzada novament al SIF servidor. Els rols venen de la sessió validada via `SifInvoiceReadContext`; el navegador no pot aportar-los.

El fixture HTTP de #999 ara prova INTRANET **sense cap carpeta SIF local**. El seu runner executa també el nou test pur de rols. **SUPERADA PER aquesta adaptació** només la necessitat de carregar localment `sif/src/autoload.php` i la fixture que el copiava al dossier [41](41-lector-documents-historics-2026-10-16.md); les comprovacions d'identitat, hash, permisos i la resta de notes/evidències originals continuen vigents.

## 4. Resultats classificats sense sobreafirmacions

**PASS executat en aquesta consolidació**:

- PHP 8.4.24: `php -l` del nou helper i del seu test; **14 PASS / 0 FAIL** de la política FULL local, incloent actor absent, rol mínim, configuració ambigua, opcional MINIMAL i rols massa llargs.
- `bash -n` del nou `sif/tests/run-uc001-code-complete-no-db.sh`: PASS.
- Inspecció estàtica sobre l'arbre conjunt: **12/12 PASS** (pins JS/AJAX, modal/històric, client cURL limitat, bytes PDF, frontera SIF, absència d'inclusió física PAY).
- Comprovació del codi íntegre dels dos monòlits: **8/8 punts de retirada 410** al primer bloc de les quatre funcions (quatre per classe); els blobs són els exactes de #999.
- Contrast de SHA: 109 paths font sense cap intersecció entre PR propietàries; manifest 112 paths, sense restaurar escriptures fiscals antigues.

**Evidència de les PR font, no reexecutada per aquest HEAD**: #939 (política, web projector, document/consulta, fake HTTP i JS); #999 (unitàries, lector històric, HTTP loopback signat, retirades legacy); #1015 (lectures MySQLi simulades, rang d'IDs i perfil agregat). Els PASS antics no es sumen a les proves noves ni equivalen a resultat del commit conjunt.

**NO EXECUTAT sobre el nou HEAD**: runner complet `bash sif/tests/run-uc001-code-complete-no-db.sh`, MySQL8/dos processos, sessions/revocació real, navegador, PDF/QR worker, AEAT, Redsys, SMTP, custòdia de documents real i E2E DEV/TEST/PRE. GitHub Actions del projecte pateix jobs fallits sense passos acreditats; el workflow preparat no és un PASS remot.

## 5. Pendents reals i portes posteriors

- **Criteri funcional #444 PENDENT DE DECISIÓ:** valors presents però malformats de `WEB.factures.factura_relacionada` i `WEB.inscripcions.FACTURA_RELACIONADA`. La diagnosi agregada només DEV/TEST de #1015 està codificada, però no executada en cap BD. No canviar la semàntica actual ni considerar legitimats uns valors no inspeccionats sense decisió registrada.
- **Fiscalitat específica**: E1, exempcions, receptor/pagador, USOC, fraccions, packs, substitució/rectificatives i casos internacionals requereixen les decisions i UC productores aplicables; **PENDENT VALIDACIÓ FISCAL** quan així consti en registre.
- **Configuració d'entorn**: `SIF_ENV`, credencials independents per BD; claus HMAC internes privades; `SIF_INVOICE_FULL_READ_ROLES` a INTRANET per al preflight i la política corresponent al servidor SIF; flags `SIF_UC001_INVOICE_PAGE_ENABLED`, `SIF_UC007_QUERY_ENABLED`, `SIF_UC080_DOCUMENT_ENABLED`, UC-005 opcional, pins de bootstrap/context i URLs del mateix entorn. Cap valor no s'ha aprovat automàticament ni activat.
- **Dades/migracions**: esquemes WEB/SIF/INTRANET, outbox i relacions, snapshots i custòdia existents; cap DDL ni import de dades en aquesta tasca.
- **Proves posteriors**: SQL real, concurrència/idempotència, revocació ACL, PDF i QR, transport/certificat AEAT, errors i reintents, operació comercial, correus, PRE/PROD i manifest de servidor. Respectar els ajornaments expressos dels altres fronts.

**Lliurament:** el codi de les tres PR queda **consolidat en una candidata d'integració**, amb adaptació mínima per a la separació física INTRANET/PAY i tests versionats. **No declarar UC-001 DESPLEGADA ni GLOBALMENT TANCADA** fins a reconciliar la decisió #444 i obtenir la verificació posterior; la completitud de l'informe no és completitud funcional.


## 6. Reconciliació sobre el main actualitzant-se (17/10/2026)

Última comparació abans de publicar: `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`. La candidata `a2026ffb88f8bbe086d4ad89f2cbbb273a5cd7c7` contenia **113 paths** de diferència respecte de la base inicial `8e66340da13426a296a35e1fc04d853c82222223`. S'han contrastat per SHA, un a un, les versions d'aquests 113 paths entre tots dos `main`: **0 solapaments / 0 modificacions concurrents sobre fitxers propietaris del lot**. El rebase selectiu crea un arbre nou sobre el darrer `main` preservant els canvis externs a l'abast, sense introduir cap pare merge ni tocar `original/` i `codi-drive/`.

La comprovació de la porta de pantalla sobre l'arbre conjunt acredita **43/43 dependències directes presents** i **4/4 pins de JS i dos AJAX 410** coincidents. És revisió de contingut versionat, **no activació de flags, aprovació dels tres pins de seguretat de sessió ni prova de permisos d'entorn**. L'acceptació de la UC segueix les portes descrites al punt 5.


## 7 · Correcció de la dependència física dels cercadors (18/10/2026)

**Motiu / defe​cte confirmat per lectura del codi:** `Uc001LegacyInvoiceLookup::assertFullReader()` carregava directament `../sif/src/Exception/SifException.php` i `../sif/src/Service/InternalInvoiceScopeResolver.php`. Els tres adaptadors POST de consulta (`consultaUsuarisFacturaRelacionada.php`, `mostrarTaulaUsuaris2.php`, `mostrarTotesFacturesUsuari_Factures.php`) arriben a aquesta funció mitjançant `Uc001LegacyLookupEndpoint::serve`; fallaven 503 quan INTRANET no contenia un PAY/SIF local, encara que l'actor tingués rol FULL. La comprovació antiga de 43/43 fitxers no detectava aquesta dependència transicional.

**Solució acotada en la propietària #939:** el lector WEB/GESTIÓ conserva el seu codi de SELECT i substitueix únicament la càrrega del nucli PAY per `require_once __DIR__ . '/Uc001HistoricalFullReadGate.php'` i `Uc001HistoricalFullReadGate::assertAllowed($actor, $roles)`. Es reutilitza el preflight FULL/MINIMAL existent (actor no buit, rols refrescats per `SifInvoiceReadContext`, llista FULL explícita, solapament denegat, rol mínim sense accés, fallada tancada). El helper no concedeix drets fiscals nous. El mateix endpoint conserva `Uc001ReadChannelGate`, origen, sessió, autorització de lectura i restricció DEV/TEST. **Per als SELECT llegats WEB/GESTIO, l'autorització local és la frontera:** aquests SELECT no són peticions noves al SIF, a diferència de la consulta/document signats, que sí són reautoritzats per PAY.

**Gate transitiu:** `Uc001InvoicePageCutoverGate::REQUIRED_FILES` incorpora el nou helper. Amb UC-005 OFF passa de 43 a **44** fitxers, i amb UC-005 ON de 45 a **46**. La prova del gate exigeix la nova dependència, en simula l'absència després de completar la fixture i reclama `ready_for_authenticated_runtime=false`. Això només garanteix presència estàtica, no execució real de la pàgina ni autorització a desplegar.

**Fitxers revisats i classificació:**

| Fitxer | Procedència / classificació | Acció |
| --- | --- | --- |
| `intranet/Uc001LegacyInvoiceLookup.php` | Adaptat de #939, no del monòlit `codi-drive` | Reutilitzar gate FULL local i eliminar `sif/src` físic |
| `intranet/Uc001HistoricalFullReadGate.php` | Ja consolidat a la candidata #939 | Reutilitzat sense duplicar la política |
| `intranet/Uc001InvoicePageCutoverGate.php` | Adaptat de #939 | Requisit transitiu del helper |
| `intranet/tests/test-uc001-legacy-full-reader-no-sif.php` | Test nou de #939 | Fixture PHP fora del checkout, sense PAY/BD |
| `intranet/tests/test-uc001-invoice-page-cutover.php` i `test-uc001-page-browser-assets.php` | Tests adaptats de #939 | Gate absent, recomptes 44/46 |
| `sif/tests/run-uc001-integrated-no-db.sh` | Runner de #939, actualitzat | Lint i invocació del test nou |
| `original/`, `codi-drive/` | Fonts històriques | Intactes, no s'hi restaura cap writer |

**Comprovacions d'aquesta correcció:** reproducció sintètica aïllada de la política antiga sense `sif/src`: **11 PASS / 8 FAIL esperats**; mateixa fixture després de delegar al helper existent: **19 PASS / 0 FAIL**, PHP CLI 8.4.24 i `php -l` sobre el mètode reproduït, helper i test. Aquesta prova local verifica la lògica de la substitució amb un **extracte de la classe**, no el fitxer GitHub complet. La prova que copia els bytes reals del fitxer s'ha afegit al repositori per executar-la en checkout complet; **NO EXECUTAT** en aquell checkout, ni la suite integrada del nou HEAD, MySQL, HTTP real, navegador, revocacions d'entorn, AEAT, PDFs, flags, FTP o deploy. No extrapolar PASS de proves anteriors de #939/#999/#1015.

**Decisions i històric:** s'aplica la separació aprovada INTRANET–PAY i la política FULL/MINIMAL ja codificada; **no és una nova decisió comercial o fiscal**. **SUPERADA PARCIALMENT** per aquesta secció només la pretensió anterior que el recompte 43/43 certificava totes les dependències de lectura WEB/GESTIO. El manifest 46 queda preservat com a instantània prèvia; no s'esborren els hashes ni les referències de #879/#936/#999/#1015. Aquesta correcció no integra automàticament cap PR, ni resol la verificació d'entorn ni la reconciliació del registre de decisions amb main.

**Estat:** DOCUMENTAT i IMPLEMENTAT a #939 si el commit està publicat; PROVAT en fixture sintètica local; prova integrada exacta del nou HEAD **NO EXECUTADA**; VERIFICAT EN ENTORN **NO**; DESPLEGAT **NO**; UC-001 global **NO-GO**.

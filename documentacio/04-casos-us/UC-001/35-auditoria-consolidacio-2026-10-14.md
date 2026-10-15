# UC-001 — Auditoria i consolidació acotada del 14/10/2026

**Estat:** correcció executable i documentació en branca; UC-001 NO TANCADA. Aquest lot no autoritza integració automàtica, desplegament ni activació. [Índex](README.md) · [Resultats i SHA de procedència](../../05-proves-i-evidencies/uc001-2026-10-14/resultats.json).

## 1. Tall, abast i decisions

Main llegit i reconsultat: `78e6878c15b86092f80fc294c69df74a97a77d6c`; arbre `b67889ed369c932ac3bc1830112b423cca759050`. Revisió nova, no reutilització dels PASS de dossiers anteriors. Abast: emissió/reutilització central, frontera interna, consulta llegada associada, sortida documental i dependències comercials demostrades. No és una auditoria exhaustiva de tots els consumidors transitivament possibles, ni de tota la intranet.

Consultats AGENTS, registre canònic, protocol `DEC-GOV-2026-10-11-01`, README pertinents i dossiers UC-001 00/32/34. S'apliquen les regles de cobertura `DEC-FRAC-2026-10-11-01..06`, `DEC-INT-PACK-GRUP-2026-10-12-01` i precisió `DEC-SIF-2026-10-12`: no una factura obligatòria per inscripció/IDPAG, no doble cobertura, diners exactes i separació de pagador, titular de fons i destinatari fiscal. Els estats tècnics antics d'aquests documents no substitueixen la lectura del main actual.

La #809 està realment fusionada: head `c1def329324e172d8363973089ca48a7e981f46a`, merge `fb8cd13e93bf3a2d5e19d0d20017eb02f1d04c20`, 12/10/2026 22:58 UTC (13/10 00:58 Madrid). `DEC-UC001-INTEGRACIO-PR809-2026-10-13-01` supera el bloqueig de publicació manual d'aquell lot, no aprova aquest nou merge ni cap desplegament. El README incorpora la reconciliació i conserva literalment l'històric en un bloc desplegable.

**No hi ha decisió fiscal nova:** F3/R2/R5 no es reobren; F2 continua separat de la seva elegibilitat funcional pendent. Les proves ajornades de REGAL #837 i el front UC-014a aparcat no s'han reactivat.

## 2. Defecte reproduït i correcció

**UC001-ISSUE-RECTIFICATION-20261014.** El contracte de la fitxa 00 separa l'emissió genèrica de les rectificacions. A main, `InternalInvoiceIssuePayloadPolicy::prepare()` no rebutja R1/R3/R4 ni la sèrie R. Una prova PHP aïllada amb actor sintètic confirma que passen aquesta política. Això no demostra una factura il·lícita realment emesa: no s'ha executat HTTP, autenticació HMAC, base de dades ni la transacció fiscal.

La ruta `sif/public/api/factures/issue.php` aplica aquesta política abans d'`InvoiceService`. En canvi, `rectify.php` aplica els controls específics UC-005/UC-074: permisos, activació, classificació aprovada, origen i confirmació. El validador compartit accepta legítimament tipus rectificatius per a aquest segon recorregut; prohibir-los dins `InvoiceService` trencaria el servei reutilitzat.

**Canvi:** `InternalInvoiceIssuePayloadPolicy.php` rebutja amb 422 la sèrie R o els tipus R1–R5 en l'entrada genèrica, abans de la transacció fiscal. No es modifica el servei compartit, ni el validador, ni `rectify.php`. Es preserven atribució d'actor, dades de negoci, imports exactes, prohibició d'AEAT aportat pel client i les fronteres ja existents Redsys/UC-004. R2/R5 continuen exclosos també al validador; no s'aproven per enviar-los a una altra ruta.

L'autenticador registra el nonce de seguretat abans d'aquesta política. Per tant, «rebuig abans d'efectes fiscals» **no** significa «cap escriptura a cap taula» en una petició HTTP real.

La regressió afegeix cinc mètodes als sis existents: R1/R3/R4 amb sèrie absent/A/R, sèrie R amb tipus absent/F1/F2/desconegut, conservació del negoci ordinari, absència d'actor i exclusió R2/R5. El marcador posterior a `prepare()` comprova el tall de control; no és un mock complet d'emissió. El cas F2 només comprova que aquesta política no decideix la seva elegibilitat fiscal.

## 3. Recorregut real i recuperació — revisió estàtica

| Tram | Codi i comportament observats | Límit de la comprovació |
| --- | --- | --- |
| Entrada interna | `POST /api/factures/issue.php` → `InternalApiAuthenticator` → resolució de rol → política → `InvoiceService::issueInvoice` → `InvoicePayloadValidator` → transacció. HMAC sobre mètode/ruta/temps/UUID/actor/rols/hash del cos; nonce reclamat. | No s'ha executat el canal HTTP ni provat el rol real de cap usuari. |
| Validació fiscal | Imports exactes, conciliació línies/capçalera, tipus admesos i exempció explícita. Redsys, UC-004 i, amb aquest canvi, rectificatives no poden usar l'entrada genèrica com a alternativa. | No equival a qualificar fiscalment cada producte o F2. |
| Emissió | `TransactionRunner` delimita commit/rollback. `createOrReuseInvoice` revalida idempotència, cobertura quan correspon, seqüència i cadena. `InvoiceRepository::createInvoiceGraph` crea `factura`, línies, `factura_registres`, `factura_registre_control`, `fiscal_queue` i `fact_rels`, amb snapshot i hash. | Llegits els mètodes implicats, no executada atomicitat MySQL ni tota variant comercial. |
| Pagament i fons | El pagament inicial, si existeix, s'integra a la transacció i conserva data real. Els circuits comercials especialitzats aporten cobertura i assignació de fons; el core genèric no acredita tot el ledger d'inscripció només retornant `uuid_factura`. | Validació completa dels connectors CURS/PACK/GRUP/USOC separada per front. |
| Reutilització | Hash complet del payload obligatori; un replay amb pagament exigeix que el moviment original existeixi i coincideixi. Un registre antic sense hash no s'inventa. La recuperació d'una clau duplicada rellegeix la factura; no crea una segona a cegues. | Concurrència, resposta perduda després de commit i any fiscal pendents d'execució. |
| PDF | `withPdfJob` encola/reutilitza PDF dins la transacció; un PDF immutable READY preexistent no es regenera en replay. `scripts/run-document-worker.php` consumeix via `FiscalDocumentJobProcessor`, snapshot congelat, renderitzador, escriptor privat i registre documental. | Llegit `processNext` fins al tractament d'errors; no executats render, custòdia ni tots els helpers de recuperació final. |
| Recuperació PDF | Reutilitza bytes privats verificats si ja es van publicar, comprova lease/attempt abans de registrar i completar; conflicte de lease → STALE, errors → reintent o incidència terminal. | La presència d'aquests controls no certifica dues instàncies ni caiguda real. |
| Descàrrega | `POST /api/documents/download.php` → autenticació/àmbit → `InvoiceDocumentAccessService`. Comprova factura, relacions, permisos, estat documental, path/hash i auditoria d'accés. | Independent de generar el PDF. No hi ha prova de bytes reals. El servei admet CREATED/READY/ARCHIVED, no només READY. |
| AEAT | `fiscal_queue` queda persistent i l'estat AEAT separat de pagament/document. Worker amb mode TEST/PROD i release gate segons guia operativa. | Transport, acceptació/rebuig i recuperació AEAT no executats ni certificats en aquest lot. |
| Avisos i WEB | La resposta d'emissió no és una confirmació SMTP ni de projecció WEB. Productors comercials i consumer privat tenen fronts propis; vegeu apartat 5. | Cap SMTP/WEB fallit ha d'invocar una nova emissió o repetir CHARGE. Contracte a provar en aquests fronts. |

En un reintent després de timeout cal conservar la clau idempotent i el negoci original, però renovar el nonce/signatura de la petició interna. Els conflictes de payload, cobrament desaparegut o origen incongruent requereixen conciliació, no canviar la clau per forçar una altra factura. La persistència de relacions SIF no demostra que el writer de `WEB.fact_rels` ja estigui integrat.

**Consulta d'intranet:** `Uc001InvoicePageCutoverGate`, `Uc001LegacyLookupEndpoint` i `Uc001LegacyInvoiceLookup` separen sessió/rols, cerca i lectura WEB/GESTIO. Consultes preparades en connexions separades, límit de resultats i dades escapades; el lector conserva la precedència de criteris existent. La taula avisa que detall/PDF llegat són pendents: no és una pantalla d'emissió completa. Les dependències del gate no s'han executat com a paquet de navegador.

**Bloqueig explícit preservat:** `before-payment-document.php` retorna 503 i `return` abans del codi inferior. És una frontera UC-004 no executable al tall, no una absència del servei genèric de descàrrega. No s'ha retirat ni s'ha activat cap flag.

## 4. Classificació de consolidació i procedència

«Ja consolidat» identifica la peça canònica que es conserva, no una qualificació E2E. La llista delimita els fitxers revisats/decidits en aquest lot; **no certifica el tancament transitiu de totes les dependències de la pantalla**. La resta queda pendent de determinar, no aprovada per omissió.

| Fitxer o peça | Classificació i actuació |
| --- | --- |
| `sif/src/Service/InternalInvoiceIssuePayloadPolicy.php` | **ADAPTAT:** correcció nova sobre main, sense còpia llegada. |
| `sif/tests/Unit/InternalInvoiceIssuePayloadPolicyTest.php` | **ADAPTAT:** conserva els sis mètodes previs i afegeix cinc regressions. |
| `sif/tests/run-uc001-issue-boundary.php` | **ADAPTAT / nou suport:** runner CLI pur que reutilitza les proves i autoload existents, sense runtime fiscal alternatiu. |
| `sif/public/api/factures/issue.php` | **JA CONSOLIDAT:** conserva el consumidor de la política; no cal duplicar endpoint. |
| `sif/src/Service/InvoicePayloadValidator.php` | **JA CONSOLIDAT:** preserva diners exactes i fiscalitat explícita; no bloquejar-hi les rectificatives legítimes. |
| `sif/src/Service/InvoiceService.php` | **JA CONSOLIDAT, deltes en altra branca:** preservat; #852 el modifica. |
| `sif/src/Repository/InvoiceRepository.php` | **JA CONSOLIDAT, delta en altra branca:** preservat; writer durable a #838. |
| `sif/public/api/factures/rectify.php` | **JA CONSOLIDAT:** frontera especialitzada preservada; no certificada íntegrament per aquesta auditoria. |
| `sif/scripts/run-document-worker.php` i `sif/src/Service/FiscalDocumentJobProcessor.php` | **JA CONSOLIDATS:** consumidor PDF real localitzat i recorregut principal llegit; no substituïts. |
| `sif/public/api/documents/download.php` i `sif/src/Service/InvoiceDocumentAccessService.php` | **JA CONSOLIDATS:** lectura autenticada/custòdia, sense nova emissió. |
| `intranet/Uc001InvoicePageCutoverGate.php`, `Uc001LegacyLookupEndpoint.php`, `Uc001LegacyInvoiceLookup.php` | **JA CONSOLIDATS / ADAPTATS:** lectura i gates presents; no donar la pàgina completa per executable. |
| `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` | **SUBSTITUÏT:** original GET → adaptació POST a codi-drive → tombstone 410 canònic. No restaurar el writer. |
| `intranet/ajax/alumnes/anularFactura_Factures.php` | **SUBSTITUÏT:** codi-drive encara delega al mutador; el canònic retorna 410 sense dependències ni mutació. |
| `intranet/Intranet.php` | **PENDENT DE DETERMINAR:** absència canònica confirmada per 404 al SHA; no copiar el monòlit amb writers fiscals retirats. |
| `intranet/js/general.js` | **PENDENT DE DETERMINAR:** absència confirmada; falta revalidació del recurs i dependències abans de promoció. |
| `intranet/ajax/alumnes/mostraModalConsultaInformacio_Factures.php` | **PENDENT DE DETERMINAR:** absència confirmada; adaptació detall/lectura no completada aquí. |
| `intranet/ajax/alumnes/mostraModalPrevFactura_Factures.php` | **PENDENT DE DETERMINAR:** absència confirmada; no inferir preview executable. |
| `intranet/ajax/alumnes/descarregaFactura.php` | **PENDENT DE DETERMINAR:** absència confirmada; candidat codi-drive llegit, però depèn de Dompdf, context i `Intranet::generaFactura`. El temporal privat no resol aquestes dependències. |
| `documentacio/04-casos-us/UC-001/README.md` | **ADAPTAT:** vigència corregida, dossier 34 enllaçat, notes originals íntegres. |

SHA dels tres fitxers de guardar dades: original `bf502220098c3f5151bc28c80b36c27ec0dc77b2`, codi-drive `9c460c5f50cc575f85dbb93b0a492a7ce01bf812`, canònic `20548601e3e226e056567daea0d6f6125ac2d7e2`. Anul·lació: codi-drive `3b9828ad37771a1b465dd14e0188f2107472ddeb`, canònic `291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6`. Candidat PDF codi-drive `0c3c1d923331409c909684e06d8864a3e57d03c5`. Tots llegits al mateix main; original d'anul·lació no reconsultat en aquest lot. **Diferent de l'origen no és incorrecte.** Cap escriptura a `original/` ni `codi-drive/`.

## 5. Dependències reservades, sense implementació competidora

S'han consultat metadades de PR i llistes de fitxers dels fronts de codi. Els SHA són fotografies de branca, no versions integrades ni proves de funcionament; no s'ha auditat tot el seu diff. L'inventari complet de caps observats és a l'evidència JSON.

| PR / fitxers reservats | Dependència i prova que falta en el recorregut |
| --- | --- |
| #838 — `InvoiceRepository.php`, outbox/writer/projecció de relacions | Recuperació postcommit de WEB, literal `RECTIFICATIVA`, dos workers i conflicte històric. Simular fallada WEB: mateix UUID fiscal i cap nova emissió. No confondre amb migració històrica ja informada com a feta. |
| #835 — `FiscalMapper.php`, constructors CURS i repartiment de descomptes | Exactitud fins al payload fiscal i rebut mixt 50 = 30 anterior + 20 nou, amb suma d'assignacions i fraccions de cèntim. No restaurar casts antics. |
| #839 — callback/journal/`RedsysCallbackWorker.php` | Signatura, contradiccions, revocació, dos workers i recuperació de rebut. La MAC no acredita per si sola cobrament conciliat. |
| #841 — runner privat, composer i transport de notificacions | Document pendent, SMTP simulat, timeout i caiguda després d'acceptació. No repetir CHARGE; `SENDING` ambigu requereix conciliació. |
| #862 — `GroupPaymentNotificationService.php`, consumidor GRUP i runner de callback | Productor `GROUP_RECEIPT_CONFIRMED` en branca, no absent globalment. Depèn de plantilla/resolució `RESPONSABLE_GRUP` a #841: mateixa ordre, mateix outbox, cap segon moviment. |
| #861 — gate i atribució del pagador PACK/GRUP | Classificar titular/pagador abans de cobrar, no després d'un Redsys acceptat. |
| #852 — `InvoiceService.php`, client intern i assumpció escolar | No competir al servei compartit. És un procés excepcional, no un bloqueig automàtic de tot GRUP ordinari. |
| #856 — fronteres de consentiment multireceptor | No confondre guard/planificador amb executor N factures / un CHARGE; variant separada. |
| #837 — compra/bescanvi REGAL | APARCAT / NO-GO respectat; no s'han reobert proves ajornades. |

Els README globals/intranet i governança tenen fronts #843/#853/#860 i #851/#859: no s'han sobreescrit. Aquesta PR corregeix la vigència al dossier propi; no tracta aquestes propostes documentals com si fossin main. No es crea una política fiscal alternativa ni es promouen les 142 UC.

## 6. Proves realment executades

PHP CLI **8.4.24**. Mostra de fitxers reconstruïda des de lectures GitHub amb SHA blob contrastat; no checkout complet. Runtime sense `pdo_mysql`, `mbstring` ni servidor MySQL. Cap connexió externa als tests.

| Comprovació | Resultat i abast |
| --- | --- |
| Regressions noves contra política de main | **8 PASS / 3 FAIL**, reproducció esperada del defecte de frontera; les tres fallades són mètodes de prova, no factures emeses. |
| Mateix fitxer de proves amb política corregida | **11 PASS / 0 FAIL**, sis mètodes previs i cinc nous. |
| Tombstones originals de main: dos fitxers × GET/POST/PUT sintètics | **6 PASS** en processos CLI: codi 410, `ok=false`, `mutation_performed=false`. No és transport HTTP. |
| Sintaxi de política, test, runner, autoload, Assert, SifException i dos tombstones | **8/8 PASS** amb `php -l`. |
| Preservació del README | Contingut anterior recuperable byte a byte en retirar només el bloc nou i el tancament `details`. |
| Suite SIF/MySQL, concurrència, HMAC HTTP, navegador, PDF/QR, SMTP, Redsys i AEAT | **NO EXECUTAT**; cap PASS antic reutilitzat. CI del nou commit s'ha de llegir separadament. |

Ordre segura per repetir la prova del canvi, des de l'arrel d'un checkout:

```sh
php -l sif/src/Service/InternalInvoiceIssuePayloadPolicy.php
php -l sif/tests/Unit/InternalInvoiceIssuePayloadPolicyTest.php
php -l sif/tests/run-uc001-issue-boundary.php
php sif/tests/run-uc001-issue-boundary.php
```

Per reproduir el defecte anterior, en una còpia aïllada executar el mateix test/runner nou amb la política del blob `1e98f899c31ea388b243d93c73d8a7a491732401`: s'esperen tres mètodes fallits. No substituir el fitxer d'un entorn en servei per fer aquesta prova.

## 7. Pendents separats

**Codi/decisions/dependències:** integrar només després de revisió la correcció d'aquest lot; completar l'adaptació transitiva de les cinc absències de pantalla; resoldre els fronts reservats anteriors i les variants comercials/fiscals pendents. No certificar canals externs pel simple retorn de l'emissor. La manca de tota la intranet no bloqueja un recorregut P1 que no la consumeixi.

**Configuració/dades/proves posteriors:** preparar checkout i PHP amb extensions, MySQL 8 de TEST aïllat; validar contractes/esquema sense assumir migracions aplicades; clau/rols/ruta HMAC, rellotge Madrid, permisos i pins de sessió aprovats; parelles WEB/PAY del mateix entorn i separació WEB/GESTIO; custòdia privada i motor PDF/QR; cues, transports simulats i després evidències d'entorn autoritzades. No hi ha consulta live de dades ni reimportació de l'històric en aquest lot.

Proves exigides: resposta perduda després de commit amb reintent idèntic, payload diferent amb mateixa clau, pagament preexistent desaparegut, doble sessió/seqüència/canvi d'any, PDF pendent i caiguda entre publicació i registre, error WEB postcommit, SMTP acceptat amb resposta perduda, control d'accés i errors recuperables. Els scripts operatius/migracions/flags no s'han executat ni activat.

**Conclusió:** defecte acotat corregit i reproduït abans/després; dossier i índex reconciliats. Implementació de la correcció només en branca fins a fusió autoritzada. Qualificació completa i desplegament UC-001 NO ACREDITATS.


## Addenda 16/10/2026 — Reconciliació de la mateixa PR #879 amb main

**Nou tall de codi:** `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Branca #879 reconciliada mitjançant commit amb ambdós pares: `b2b1d36d32eced5956ffbd68f1e7e8b8b614bee0`. Comparació `main...#879`: **0 darrere, 2 commits per davant, exactament 6 paths del lot original**. La política modificada continua al blob `0d3e98ecfb653e4ed8fbd3c3eef3d9e2e995947e`, i les regressions al blob `ffe7fc70d523f348617a3557a510ce40b2ef84d3`; cap fitxer de SIF compartit amb #838 ni cap via rectificativa legítima substituïda.

**Abast de la verificació:** aquesta reconciliació **acredita només l'arbre i la no-pèrdua del delta**; no s'han reexecutat els 11 tests PHP sobre el nou HEAD, ni MySQL/HTTP/AEAT/E2E. Els PASS originals de 14/10 continuen com a evidència històrica del mateix blob, no CI o E2E actual. Comparat amb #936 (5 paths independents, client documental), #838 (13 paths independents, outbox WEB) i #876 (lectura UC-007 en branca); no s'ha creat cap implementació competidora.

**Pendents:** executar `php sif/tests/run-uc001-issue-boundary.php` en checkout complet; verificar `issue.php` signat, frontera `rectify.php`, classificació fiscal dels callers, MySQL/concurrència i TEST/PRE. La pantalla intranet encara manca de quatre peces requerides: `js/general.js`, `mostraModalConsultaInformacio_Factures.php`, `mostraModalPrevFactura_Factures.php` i `descarregaFactura.php`. `Intranet.php` JA està a main (#886); no comptar-la com a absent. Cap merge a main, FTP, flags, migració ni desplegament.

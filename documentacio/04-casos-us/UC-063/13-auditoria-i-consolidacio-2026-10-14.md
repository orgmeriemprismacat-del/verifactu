# UC-063 — Auditoria i consolidació del 14/10/2026

**Estat: VALIDACIÓ PARCIAL; UC no acabada.** Lot amb correcció de codi i proves, no només informe. Sense merge, desplegament, FTP, DDL ni activació de flags. El defecte d'identitat del callback queda corregit en aquesta branca; la frontera temporal de l'API genèrica queda pendent de coordinació i de contracte.

## 1. Tall, abast i governança

Base llegida i tornada a comprovar abans de publicar: `main@78e6878c15b86092f80fc294c69df74a97a77d6c`; arbre `b67889ed369c932ac3bc1830112b423cca759050`.

Abast executat: servei/repository compartits d'intenció, recuperació de `DS_ORDER` i correlació al consumidor immediat `RedsysCallbackService`. Traça estàtica addicional: preparació PAY de CURS, APIs CURS/GRUP/REGAL/genèrica, bifurcació USOC, persistència d'intenció/notificació/cua i comportament del worker. PACK és identificat al dispatch de l'API genèrica; els seus executors interns no s'han reauditat íntegrament en aquest lot. No és una auditoria completa de totes les pantalles, assets, transport HTTP o liquidacions fiscals de les UC dependents.

Lectures de governança: `AGENTS.md` (`c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), índex del registre de decisions, `PROTOCOL-DECISIONS-2026-10-11.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`, `DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md`, README d'arrel/documentació/SIF, `sif/tests/README.md`, `sif/config/ENVIRONMENTS.md` i plantilla PR. El registre extens no s'ha revalidat íntegrament: s'han contrastat les regles aplicables en els documents específics, no promocionat tot el catàleg.

Regles aplicables: protocol DEC-GOV-2026-10-11-01; DEC-FRAC-2026-10-11-01..05; DEC-INT-PACK-GRUP-2026-10-12-01; contracte `DS_ORDER` exacte del [dossier 12](12-aprovacio-integracio-condicionada-ci-2026-10-12.md). No es decideix cap nou tipus fiscal, criteri d'exempció o model de múltiples receptors. La factura única com a regla general de GRUP no es recupera.

### Integració real versus branques

La [PR #652](https://github.com/orgmeriemprismacat-del/verifactu/pull/652) és **closed/merged**: head `76f02384b849ccde4e7575cb1a52b8e86cb915c6`, merge `3fcc2ce23c20f73dc20a6128d359c41513e5b621`. El servei de main ja recupera `23000/1062` amb lectura bloquejant. No crear-ne una implementació alternativa ni continuar presentant-la com absent perquè ho digui la fitxa del 09/10.

| PR oberta al tall | Head revisat | Fitxers/frontera reservats; no implementats aquí |
| --- | --- | --- |
| #852 | `14a38ecf90262b98bfeb741b242d854d535b1302` | `RedsysPaymentIntentService.php`, `RedsysGroupPaymentIntentService.php`, assumpció escolar. El patch llegit no resol el venciment genèric. |
| #839 | `4ceea0efa037399eeabf02729420502fedf8e857` | Endpoint callback, worker, signature validator, cua, journal i pàgines de pagament. No toca `RedsysCallbackService.php` al tall. |
| #835 | `c777c30b60cd96d2d0750f12d8b59c47ff38102a` | Intenció CURS, snapshots, precisió i projecció. |
| #856 | `4a4dd6c4ee3f94cad7fee22b37b9b845ad2ec581` | Intenció PACK, confirmació PACK/GRUP, múltiples receptors. |
| #861 | `4f4e1a667b25cc95df469df938d6d3e3d5a1f507` | Gate de pagador declarat abans de cobrament compartit. |
| #837 | `38702e7f6657b93ccf4a1f5ab1c8a218c9794f5f` | REGAL, lot expressament aparcat/NO-GO. No es reactiva. |
| #838 | `a34ace7af463409bf9fb43616672c80bd8edb37b` | Writer/outbox de noves relacions WEB. No confondre amb migració històrica. |
| #841 | `a0b87f873dce7c17464d86c9dc7637a150563c91` | Worker/transport de notificacions privat; no es duplica SMTP. |

S'han llegit els llistats de fitxers de les vuit PR anteriors. El lot publicat no toca els fitxers que hi consten. Això no és una garantia contra canvis posteriors: tornar a comparar abans d'integrar.

## 2. Regla vigent i correccions d'aquest lot

### C1 — Intenció no pendent: preservar la protecció, corregir el test

El main actual rebutja amb `409` qualsevol fila que no sigui `PENDING`, tant a la lectura inicial com després de recuperar un INSERT duplicat. El test històric `testReplayReturnsWinnerStatusWithoutPrivateSnapshot` exigia, en canvi, reutilitzar `REVIEW`. Reproducció exacta del runner original: **10 PASS / 1 FAIL**.

S'ha corregit l'expectativa, no relaxat el servei. El test positiu continua comprovant el contracte de resposta i no-exposició de snapshot/PII. S'afegeixen negatives per estats no pendents/desconeguts, identitat completa en ambdues lectures, JSON no vàlid, ordre de llistes, inserció nova i propagació de la mateixa excepció d'una altra UNIQUE. Les fixtures usen ara ordres alfanumèriques amb quatre dígits inicials.

### C2 — Callback: una col·lació permissiva no acredita identitat exacta

`RedsysPaymentIntentRepository::findByDsOrder(..., true)` cerca per `DS_ORDER`. El DDL versionat defineix `utf8mb4_unicode_ci`; no s'ha inspeccionat la col·lació d'una BD remota. El productor comprova caixa exacta però el consumidor `RedsysCallbackService::assertMatchesIntent` només comparava import, moneda i terminal.

Prova sobre el comparador real de main: ordre emmagatzemada `0630race0001`, callback `0630Race0001`, mateix import/moneda/terminal → **ACCEPTED**. No és una prova de firma bancària ni d'escriptura fiscal real.

Correcció mínima a `sif/src/Service/RedsysCallbackService.php`: exigir també igualtat exacta entre l'ordre de la fila i la del payload abans de llegir/escriure notificacions o cua. Amb el delta → **REJECTED 422**. La resta del consumidor, els imports exactes, la política de callback tardà i els replays ja notificats es conserven.

Set tests nous comproven la identitat, tres divergències d'ordre i els controls existents d'import/moneda/terminal. Les negatives criden `receiveAuthorizedCallback` amb PDO simulat i exigeixen `422`, una lectura i rollback abans d'accedir als repositoris de notificació/cua. Els repositoris posteriors queden intencionadament sense inicialitzar: l'`Error` anterior al patch és el sentinella de la prova, no evidència d'una caiguda HTTP real. El cas positiu comprova només el comparador pur, no una liquidació completa.

### D1 — Frontera de caducitat genèrica: pendent, no ocultada per la suite verda

`RedsysPaymentIntentService::create` compara el venciment com a part de `sameIntent`, però no el contrasta amb el rellotge. Amb `STATUS=PENDING` i `EXPIRES_AT=2000-01-01 00:00:00`, input equivalent → reús en lectura inicial i en recuperació de duplicat.

El diagnòstic `php sif/tests/run-uc063-expiry-probe.php` dóna **0 PASS / 2 FAIL**, exit 1, sobre la base i el candidat. Usa únicament el doble PDO existent. Està separat explícitament del runner de regressió; no es compta com PASS ni com correcció resolta.

Abast del risc: falla l'exigència de vigència **si l'entrada genèrica s'utilitza com a autorització per iniciar checkout**. No s'ha demostrat que el navegador CURS eludeixi el gate: `createForPayCheckout` sí que rebutja el venciment abans del reús. Tampoc s'ha fet una petició HTTP a l'API genèrica. Cal acordar si aquesta API només retorna identitat immutable o pot autoritzar pagament, i garantir el gate temporal en tots els consumidors que iniciïn TPV. No inventar una caducitat per als NULL històrics.

Fitxer compartit amb #852: es lliura el reproduïdor i la dependència, **sense una correcció competidora**. No s'afirma que #852 ja cobreixi o hagi acceptat aquest treball.

## 3. Recorregut real identificat

| Etapa | Crida/ruta examinada | Persistència, errors i límit |
| --- | --- | --- |
| Preparació CURS | `web/pagina_efectuar_pagament_automatic.php` | Valida destins, combinació cutover/drenatge, `CourseCheckoutPostGuard` + `JasomNovicePaymentGate`, revocació quan correspon i `CourseBillingConfirmation`. Crida SIF abans d'HTML. S'han llegit els punts de crida; no totes les dependències transitives. |
| Bridge PAY | `web/SifRedsysCourseIntentClient.php` → POST `/api/redsys/course-intent.php` | Origen HTTPS estricte, HMAC de la petició, timeout 5/10 s, `PAYMENT_CHANNEL`, resposta validada per ordre/import/IDPAG/terminal. No s'ha executat cURL/HTTP. |
| API CURS | `sif/public/api/redsys/course-intent.php` → `createForPayCheckout` | Identitat d'actor del HMAC; import, terminal i confirmació acotats. TTL configurat al servidor. Connexions SIF/legacy, no autoritat comercial del navegador. |
| Wrapper CURS | `RedsysCoursePaymentIntentService` | Lock per inscripció, comprovació d'enllaç, intents no notificats CURS/USOC, venciment UTC, confirmació congelada. Saldo SIF, cobertura prèvia UC-004 i stager comercial abans d'intenció; transacció pròpia quan cal. Efectes interns de cada stager no reexecutats aquí. |
| Variants | CURS deriva USOC només segons `UsocCheckoutModelPolicy`; PACK a `intents/create.php`; GRUP a `group-intent.php`; REGAL a `gift-intent.php` | Afiliació USOC i finançament d'entitat es distingeixen al codi llegit. GRUP exigeix confirmació i cutover; REGAL confirmació, cutover i drenatge. No equival a demostrar els quatre circuits complets. |
| API genèrica | `/api/redsys/intents/create.php` | POST, HMAC, rols configurats, `created_by` imposat per actor; PACK deriva a l'orquestrador, altres tipus al servei compartit. D1 afecta aquesta frontera. |
| Intenció | `RedsysPaymentIntentService` → `RedsysPaymentIntentRepository` | Una inserció a `redsys_payment_intent`, snapshot congelat, estat PENDING. UNIQUE DS_ORDER. Recuperar només 23000/1062; lectura FOR UPDATE; fila absent → mateixa excepció; no pendent/divergència → 409. No factura, CHARGE, document ni correu en aquest servei. |
| Formulari bancari | Pàgina CURS → `inc/apiRedsys.php` | Ordre/import de SIF; import bancari en cèntims enters, MerchantData, HMAC_SHA512_V2; URLOK/URLKO sense ordre/IDPAG en query. Claus de comerciant es llegeixen després de crear la intenció: un error local pot deixar-la pendent; no s'ha certificat recuperació de navegador. |
| Recepció | `/api/redsys/callback.php` → `RedsysSignatureValidator` → `RedsysCallbackService` | POST i firma abans del servei; correlació contra fila bloquejada. C2 afegeix identitat exacta. Notificació VALIDATED encola; KO queda ERROR sense job nou; tardà/no pendent queda REVIEW amb incidència. Repetició consulta job existent, no el recrea si falta. |
| Consum asíncron | `RedsysCallbackWorker::runOne/runOneForDsOrder` → processor | Recupera claims, delega liquidació, només PROCESSED amb `ok=true`, UUID factura i pagament; fencing LOCKED_BY/ATTEMPTS. Error funcional o intents esgotats → incidència; transitori → retry 1/5/15/60 minuts. No s'han executat dues connexions ni el processor fiscal. |
| Després de liquidar | Frontera UC-003/001/002 i canals UC-014/015/016/017/019 | Factura, CHARGE, assignacions/fons, fact_rels, PDF/QR i notificació requereixen el recorregut posterior. No deduir-ne èxit d'un UUID d'intenció o de l'existència del worker. Writer WEB #838 i transport privat #841 són dependències separades, no integrades per aquest lot. |

El retorn del navegador no és l'entrada de liquidació. Retorn abans del callback, recàrrega, timeout després de persistir intenció, formulari caducat i recuperació d'una notificació sense job necessiten verificació de canal. Un correu fallit no autoritza repetir un cobrament: aquest lot no crea ni reintenta correus.

WEB-DEV → PAY-DEV i WEB-PRE → PAY-PRE són la topologia documentada. La pàgina i el bridge validen host; això no prova la configuració real de DNS, secrets, DocumentRoot ni BDs. No s'ha utilitzat un manifest FTP com a prova de funcionalitat.

## 4. Procedència i classificació de fitxers

| Fitxer o conjunt explícit | Classificació al tall | Resolució |
| --- | --- | --- |
| `sif/src/Service/RedsysPaymentIntentService.php` | Ja consolidat, amb D1 pendent de contracte/gate | Blob `a6cb0f4e8da1d1064336a1a7f35ee93e0f1983dd`; no modificat perquè #852 el porta. |
| `sif/src/Repository/RedsysPaymentIntentRepository.php` | Ja consolidat | Blob `a22cc9073b0cd692fb3f7f0d72454c9a697bfd80`; lectura bloquejant i INSERT reexecutats amb doble PDO. |
| `sif/src/Service/CourseIntentSnapshotValidator.php` | Ja consolidat | Blob `da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1`; preservat. El runner GRUP no acredita totes les branques CURS. |
| `sif/src/Domain/UuidGenerator.php`, `sif/src/Exception/SifException.php`, `sif/src/autoload.php`, `sif/tests/Support/Assert.php` | Ja consolidats | Fitxers complets, hashes comprovats, dependències locals del runner; cap còpia a codi-drive. |
| `sif/src/Service/RedsysCallbackService.php` | Adaptat en aquest lot des del canònic | Base `16705b43a1a1bb77999e1ac601057953b753d56f`; només C2. |
| `sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php` | Adaptat en aquest lot | Base `3e78bf13dcc7e812e4c607bd4d792df37c3611a9`; correcció C1 i ampliació, no eliminació de privacitat. |
| `sif/tests/run-uc063-offline.php` | Adaptat en aquest lot | Base `68fe04921d2509f903bdf5b383d0dbe6e481f5f6`; executa també el consumidor d'identitat. |
| Nou `RedsysCallbackIntentIdentityUnitTest.php` i `run-uc063-expiry-probe.php` | Nous canònics de prova | Regressió executada i diagnòstic vermell separat; no són components de desplegament. |
| `.github/workflows/uc063-offline-idempotency.yml` | Adaptat | Nous paths/lint de callback i test; recompte fix antic eliminat. Job MySQL preservat byte per byte, no executat manualment. |
| `web/SifRedsysCourseIntentClient.php` | Ja consolidat i adaptat respecte de codi-drive | Canònic `f994115f1ce14dd0022532f39d6050fe11d8182a`; origen `81b6a19ce97c2f03a161fc4fe894abb2c1cc044b`. Conserva confirmació fiscal, origen URL estricte i comparació de resposta; no restaurar la versió de tres arguments. |
| `web/pagina_efectuar_pagament_automatic.php` | Ja consolidada i adaptada; millores preservades | Canònic `ffefd4c21c226936cc280d7a35d3a0e649f93a30`; codi-drive `a3a5620864a31368edae63c0cd378f57c8ea87aa`; original `8f3487a2ecd45ba5852d6b84c693a486262fbbd0`. Contrast de segments: origen POST/float → context validat, ordre SIF i cèntims; no tornar a sobreescriure pagador amb receptor fiscal ni a posar identificadors al retorn. Fitxer reservat a #839. |
| Contraparts anteriors a `codi-drive/pay-prisma-cat-canvis-verifactu/` | Substituïdes per les versions canòniques anteriors | Fonts de procedència; no executar, editar ni promocionar literalment. |
| `original/web/pagina_efectuar_pagament_automatic.php` | Substituït funcionalment; original immutable | Només lectura de segment rellevant. Cap clau o escriptura fiscal antiga recuperada. |
| APIs `intents/create.php`, `course-intent.php`, `group-intent.php`, `gift-intent.php`, `callback.php` | Ja canòniques; lectura estàtica | Blobs respectius `5cb65378b29414193b3838c38bc632db09faf798`, `2628916530eb4f653702f71daacb7bb95e9dd9d0`, `8bc144196a0b9b109a40568703895cbadd2c4dc6`, `eb6b80e1accffde023d928d39747cf749ee8107c`, `1eebe21a123457e2281e1eb41684ea5e576356fd`. No HTTP executat. |
| DDL `2026_06_19_000002_create_redsys_payment_intent.sql` | Ja consolidat, només lectura | Blob `3f8dafc33169ead2bc64bb09292e93f2f4465f60`; cap migració executada ni editada. |
| `RedsysCoursePaymentIntentService.php`, `RedsysCallbackWorker.php` | Canònics amb trams revalidats, no modificats | Blobs `3f24c6a664bf9dd91bdc9b0fd298b096f77a3df4` i `1f98f973feb9e4025bca17912829970a1106435f`; #835/#839. |
| `web/CourseCheckoutToken.php`, `CourseCheckoutPostGuard.php`, `SifPaymentLinkStatusClient.php`, `ConnexioBBDD_PreparedStatment.php`; `web/inc/PrismaPayUrls.php`, `JasomNovicePaymentGate.php`, `CourseBillingConfirmation.php`, `apiRedsys.php` | Pendent de determinar el tancament transitiu complet en aquesta auditoria | Referències reals llegides al caller; no certificar tots els seus interns ni dependències sense revisar-los. No s'ha diagnosticat absència. |
| Includes `buscarMetaTags.php`, `buscarPaginaStmt.php`, `missatgesError.php`, `Mail.php`; JS `pay-browser-privacy.js`, `prisma-pay.js`, `mostrarEfectuarPagamentAutomatic.js` i assets de pàgina | Pendent de determinar paritat completa de canal | No es promouen a cegues ni es dóna per complet el circuit visual. Coordinar amb el front de rutes WEB/PAY. |
| Dossiers 01/02/03, evidència 07 i aprovació 12 | Històrics conservats; estat/rutes antigues SUPERADA PER aquest dossier | README reorientat; no promoció indiscriminada de documentació pendent. |

**Pendent de promoció confirmat: cap fitxer identificat amb evidència suficient en aquest lot.** Això no significa que tot WEB/PAY estigui complet: les files «pendent de determinar» són un límit real de l'auditoria. La diferència respecte de l'origen no s'ha tractat com un defecte.

## 5. Proves executades i negatives

Entorn local PHP **8.4.24 CLI**, PDO disponible, sense `pdo_mysql`; sense HTTP, Redsys, SMTP o AEAT. S'han reconstruït fitxers complets a partir del connector i comprovat els hashes Git blob abans de l'execució. Snapshot parcial, no clon integral ni prova d'instal·lació. [Manifest, stdout i resultats](13-evidencia-2026-10-14.json).

| Comprovació | Resultat executat | Interpretació |
| --- | --- | --- |
| Runner original de main | 10 PASS / 1 FAIL, exit 1 | C1 reproduït. |
| Nova bateria amb callback anterior | 22 PASS / 3 FAIL, exit 1 | C2 reproduït amb sentinelles de frontera; no atribuir l'Error del doble a producció. |
| Comparador real, caixa discordant | Base ACCEPTED → candidat REJECTED 422 | Prova local del canvi funcional. |
| `php sif/tests/run-uc063-offline.php` final | **25 PASS / 0 FAIL**, exit 0 | 18 mètodes de recuperació + 7 de consumidor; algunes proves recorren múltiples fixtures. No MySQL ni E2E. |
| `php -l` dels 12 PHP del snapshot executat | **12 PASS / 0 FAIL** | Llista exacta al manifest; no s'afirma lint de tot el repositori. |
| Mutació: retirar gate no-PENDING inicial | Detectada: 24 PASS / 1 FAIL | El test no passa si es retira la protecció. |
| Mutació: retirar gate no-PENDING rere INSERT | Detectada: 24 PASS / 1 FAIL | Segona via protegida. |
| Mutació: retirar DS_ORDER exacte del callback | Detectada: 22 PASS / 3 FAIL | Delta funcional cobert. Les mutacions no es publiquen. |
| `php sif/tests/run-uc063-expiry-probe.php` | **0 PASS / 2 FAIL**, exit 1 | D1 pendent, separat de regressió; el verd anterior no el resol. |
| YAML del workflow | Parsejat; job MySQL igual a l'anterior | Revisió local, no execució Actions. |

## 6. Pendents separats

### A. Codi, decisions, dependències i límits d'auditoria

D1: contracte/gate temporal genèric, coordinar amb #852. C2: revalidar integració amb journal/custòdia #839, perquè el rebuig `422` no ha de fer perdre evidència d'un callback signat. #839 no queda substituïda per aquest canvi.

La recuperació d'un intent no resol una notificació ja registrada sense job ni la caiguda entre transports; seguir el front UC-003/#839. Revalidar els stagers i connectors especialitzats i les dependències transitives WEB pendents de la secció 4 abans d'afirmar completitud de cada canal. Multi-receptor PACK/GRUP i assumpció escolar són processos diferenciats: no bloquejar indiscriminadament GRUP ordinari pels pendents de l'excepció escolar. No reactivar REGAL aparcat ni TALLER; el main del tall registra #842 tancada sense merge.

Les correccions d'aquesta branca necessiten revisió i autorització expressa d'integració. No s'ha fet merge. No s'ha presentat cap PR oberta com integrada.

### B. Configuració, dades i proves d'entorn posteriors

Es respecta l'ajornament explícit de [12](12-aprovacio-integracio-condicionada-ci-2026-10-12.md): dues connexions MySQL 8/InnoDB, col·lació real, instantània REPEATABLE READ, replay PACK i les set proves existents continuen **NO EXECUTADES**. El runner destructiu no s'ha llançat ni s'ha activat `SIF_UC063_ALLOW_RESET`. Requereix autorització i BD `sif_test*` descartable; mai una BD compartida amb dades a conservar.

També NO EXECUTAT: PHP 8.2/Actions amb passos reals, HMAC/HTTPS efectius, correspondència d'entorns i rutes, secrets/terminal/comerciant, drenatge autoritzat, dades comercials de fixtures, navegador→TPV→callback→worker, KO/tardà/recàrrega/timeout, document privat, projecció WEB, notificació i transports. Aquests límits no equivalen a declarar buida la migració històrica del 13/10 ni a exigir tota la intranet per validar aquest lot.

**Sortida:** consolidació parcial de codi, proves i documentació; NO-GO de qualificació completa de la UC i de desplegament. Cap resultat de la prova local autoritza emissions, cobraments, correus o canvis de BD reals.

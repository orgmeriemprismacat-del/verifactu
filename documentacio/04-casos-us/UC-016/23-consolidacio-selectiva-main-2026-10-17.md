# UC-016 — Consolidació selectiva WEB/PAY/SIF, PACK compartit i rebut GRUP · 17/10/2026

> **CANDIDATA EN BRANCA · NO MERGED · NO DESPLEGADA · NO-GO E2E/PRE/PROD.**
> Aquest document revalida un punt de tall nou. Les fotografies de les fitxes UC-016/01, /20, /21 i /22 i les declaracions de les PR propietàries es conserven, però les seves classificacions anteriors de "només en PR" poden estar **SUPERADES PARCIALMENT PER aquesta revalidació**. La prova estàtica i el manifest íntegre no són una prova d'operació.

## Baseline i fonts fixades

**Main base de la candidata:** eedccad53b4b5a67bbdd7dc786590c71ec746fcd. Governança: AGENTS.md, DEC-GOV-2026-10-11-01, [registre canònic](../../../00-control/01-governanca/registre-decisions.md), [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md) i [DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01](../../../00-control/01-governanca/DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md).

**Branca d'integració:** integration/uc016-consolidacio-selectiva-20261017, creada directament des de main. Fonts amb SHA fixats:
- [PR #1078](https://github.com/orgmeriemprismacat-del/verifactu/pull/1078), head bd599284b7afc9398840087c688266c7e233ce80: vista GRUP/PACK, escapat HTML, paràmetres SQL enters, text i transferències, tests.
- [PR #1051](https://github.com/orgmeriemprismacat-del/verifactu/pull/1051), head fbb3cb753d50af5eaabb5178d861399e1e628e77: PAY SIF-only, validació d'origen, scope, callback exacte i tests.
- [PR #1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), source head 158c7b01186dd095cd8cab6fae2ff06d7f2741c9: retorn PACK, fiscal projection read-only i empaquetat PAY. Les fonts executives principals es van recontrastar byte-idèntiques al head posterior d0e58cb003d87faa2cd4cc4b3a8d376cda1cf299 (la branca posterior incorpora altres UC, **no** arrossegar-les en bloc).
- [PR #1017](https://github.com/orgmeriemprismacat-del/verifactu/pull/1017), head 3ae9ff4e3689fe8f97bdbf068f701740d552077b: control del ledger abans del correu GRUP.
- [PR #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), head a9016ff0b36c77567936f16b18006b9ff04341a5: grup/replay/worker/manifest històrics. No s'ha copiat la branca global.
- [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856), head 622a653e53f15e000f0f438577165c8aa4d9c9ab: només guards negatius F-01 per a mapes fiscals no suportats i proves relacionades; **no** la implementació multireceptor incompleta.

## Regla canònica no modificada

La política "una sola factura obligatòria per IDPAG" de #240 està **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01**. Un cobrament real confirmat és un únic CHARGE identificat i pot requerir N assignacions i N factures legítimes, només per la cobertura fiscal real. No s'ha d'emetre dues vegades una cobertura anterior, ni crear un cobrament fictici per iniciar o acabar el curs.

Els pagadors, receptors fiscals, responsables de grup, alumnes i propietaris dels diners són identitats diferents. Si calen diversos destinataris fiscals sense el connector F-01 complet, el sistema **rebutja/falla tancat**, sense simular una factura única ni aprovar implícitament les variants internacionals. La decisió multireceptor és **ACORDADA FUNCIONALMENT / PENDENT VALIDACIÓ FISCAL**; això no autoritza emetre N F1 amb un únic CHARGE sense implementació/consentiment/verificació per inscripció.

## Recorregut de codi i recuperació

1. **Entrada WEB.** Enllaç d'accés GP2/V1 acceptat sota els controls actuals → vista PagamentGrupAutomatic / formulari. L'escapat de DNI, email i IDPAG és només HTML, no una font d'autoritat. Els imports del navegador no decideixen deutes ni destinatari.
2. **PAY-POST i preflight G/P.** web/pagina_efectuar_pagament_grup_automatic.php passa a POST-only, resol callback signat exactament al domini PAY, origen d'assets i gateway abans de crear intenció. GroupBillingScopeReader verifica un IDPAG canònic, tipus G o P inequívoc, suma/saldos i responsable; el valor brut dels camps no es converteix a float/array silenciosament. El preflight SQL falla tancat; no hi ha segon SELECT legacy posterior a l'intent.
3. **GRUP.** Confirmació server-side i nonce validats; origen same-origin; SifRedsysGroupIntentClient crea una intenció signada a SIF. Es confronten exactament ordre, UUID, tipus, IDPAG, imports, moneda, terminal, estat, SOURCE_ID i billing. Abans de reusar PENDING, RedsysGroupPaymentIntentService comprova journal signat, notificacions, claims, CHARGE i cua sota lectures de bloqueig; existeix ja a main.
4. **PACK dins la mateixa pàgina.** La confirmació PACK i la resposta signada produeixen un selector PAY de sessió privat per al mateix UUID intent. El selector es crea després del gate de SIF i únicament amb origen autoritzat. URLOK i URLKO van a respostaPagamentPack.php?view=...; és read-only, no marca cobraments. No es perd el retorn GRUP, que continua amb el seu selector groupview propi.
5. **Redsys i assentament.** El callback HMAC és sif/public/api/redsys/callback.php i la cua/worker GRUP de main. El legacy web/realitzaPagamentGrupAutomatic.php continua només custodiant proves V1 verificades per REVIEW: no s'hi restauren factures/UPDATE d'inscripcions ni SMTP.
6. **Persistència SIF.** redsys_payment_intent, journal, redsys_notifications, redsys_callback_queue, commercial_operation i línies, factura/línies/fact_rels, payment_transaction, payment_allocation, fons/procedència i notification_outbox. Cal provar l'atomicitat real i els locks a MySQL 8; la presència de classes no la demostra.
7. **Notificacions i documents.** GroupPaymentNotificationService forma outbox dins la transacció original. NotificationMailComposer canònic comprova CHARGE CONFIRMED, import, IDPAG i el tipus del rebut, rebutja UUID_FACTURA en la notificació al responsable, i GroupReceiptMailPolicy torna a llegir les assignacions reals per UUID_PAYMENT abans de preparar SMTP. Responsable GRUP rep només rebut, sense PDF d'altres alumnes.
8. **Retorn i recuperació.** PayGroupStatusClient i PayPackStatusClient consulten endpoints SIF autenticats i de només lectura. No confondre URLOK amb CONFIRMED. Quan hi ha callback tardà, notificació en cua o divergència, mostrar PENDING/REVIEW segons prova real; mai donar ordre bancària nova sense verificació ni duplicar CHARGE/F1. Si falla la projecció WEB després del COMMIT SIF, refer l'enllaç sobre el mateix pagament.

**Límit important:** la visualització de fracció en GRUP pot renderitzar-se, però la font legacy de GRUP encara no estableix automàticament fraccInsc; la política de presentació comercial queda **PENDENT DE DETERMINAR**. No s'han introduït flags per forçar-la.

## Fitxers i procedència — classificació

| Fitxers / propietari | Estat a aquesta candidata |
| --- | --- |
| Nucli GRUP: RedsysGroupPaymentIntentService, RedsysGroupInvoiceService, SharedReceiptWorkerBridge, RedsysPaymentIntentRepository, LegacyGroupSnapshotRepository, LegacyGroupInvoicePayloadBuilder, GroupPaymentNotificationService, RedsysGroupPaymentStatusPolicy/Service, SharedSingleRecipientWorkerBoundary | **JA CONSOLIDATS A MAIN**. Deu blobs principals comparats byte a byte amb #976: coincidents, no recopiats |
| web/PagamentGrupAutomatic.php, Template.php, inputText.php, plantilles grup.php/pack.php | **ADAPTATS de #1078**, preservant els canvis canònics i la procedència. No s'ha restaurat codi de codi-drive o original |
| web/inc/GroupBillingScopeReader.php, PayGroupReturnContext.php, PrismaPayUrls.php i tests | **PROMOGUTS de #1051** perquè el main base no havia canviat aquells blobs |
| web/pagina_efectuar_pagament_grup_automatic.php | **ADAPTAT manualment:** codi estricte #1051 + les dues parts de retorn PACK #1006, sense restaurar GET/POST legacy, time() ni el segon SELECT |
| Endpoint/serveis PACK read-only, PayPackReturnContext/StatusClient, JS/AJAX i rutes PAY | **PROMOGUTS SELECTIVAMENT de #1006**, sense incorporar els fronts no relacionats de la seva branca |
| sif/src/Service/GroupReceiptMailPolicy.php, NotificationMailComposer.php i proves | **ADAPTATS de #1017**. Diff del composer contra main: només nou guard UUID_FACTURA i relectura real de ledger; worker canònic byte-idèntic a main, no sobreescrit |
| GroupBillingConfirmationPolicy.php, PackBillingConfirmationPolicy.php i tests | **PROMOGUTS de #856 només com a barreres defensives**; els dos deltes respecte de main són insercions que rebutgen maps de múltiples receptors no suportats |
| Executor fiscal N F1 / un CHARGE real multireceptor, consentiment fiscal per inscripció, camps internacionals pendents | **FUNCIONALITAT NO COMPLETA**. #856 i governança fiscal; no habilitar |
| codi-drive i original de WEB/PAY | **REFERÈNCIES HISTÒRIQUES, NO MODIFICADES**. Escriptures fiscals anteriors substituïdes pel nucli SIF |

## Manifest de release sense sobreescriure main

El manifest PAY de main al punt de partida té 908 SIF / 124 WEB / 653 WEB-runtime. S'han incorporat **només cinc entrades SIF** absents: pack-status.php, PackReturnFiscalProjectionPolicy.php, PackReturnReceiptStatusPolicy.php, RedsysPackPaymentStatusService.php i GroupReceiptMailPolicy.php. No s'ha copiat el manifest obsolet de #976/#1017. Les 77 dependències privades PAY i les rutes de retorn PACK de #1006 queden declarades.

**Evidència estàtica real**: [34 PASS de contracte; 913/913 SIF, 124/124 WEB, 653/653 WEB-runtime i 77/77 PAY privades sense absències ni duplicats](../../05-proves-i-evidencies/UC-016/2026-10-17-consolidacio-selectiva-static.json). La inspecció fa lectura de blobs Git i arbres recursius, **NO** un build executat. El nou checker disponible és sif/tests/uc016_shared_consolidation_contract.test.cjs, amb workflow .github/workflows/uc016-consolidation-no-db.yml; cal executar-los en un checkout real abans de donar PASS natiu.

Els dossiers/evidències històrics no revalidats d'UC-015 continuen a la PR propietària #1006, no copiats ni convertits en font canònica del lot. S'han conservat l'històric UC-016 anterior i la regla documental **SUPERADA PER**.

## Proves i qualificació

**PASS executat en aquesta consolidació:** comparació byte-exacta dels deu principals serveis GRUP de main amb #976; conciliació de dos hunks additius al compositor; 34 asserts estructurals/contracte sobre el codi Git actual; quatre comprovacions de manifest amb fonts físicament presents, sense duplicats, més confirmació explícita dels 5 nous paths del SIF.

**NO EXECUTAT sobre la candidata completa:** CLI PHP/Node nativa del checkout, tests complets SIF/WEB, package builder --require-complete, MySQL8 i dues connexions, Redsys TEST amb HMAC, callback/queue en paral·lel, HTTP navegador, sessió PAY, SMTP sink, PDF/QR, AEAT, reconciliació de dades i entorns DEV/PRE/PROD. No atribuir a aquesta candidata els PASS offline locals de les PR font com si s'haguessin tornat a executar aquí. GitHub Actions havia informat jobs amb zero passos als fronts anteriors; aquesta nova PR requerirà evidència pròpia.

## Pendents abans de qualsevol GO

- **Codi/decisions:** executor multireceptor i consentiment fiscal F-01 per inscripció; criteris fiscals internacionals pendents; compatibilitat de destinataris i fonts de diners; decisió comercial per al selector fraccionat de GRUP; vigència de les altres PR quan avancin en paral·lel.
- **Configuració:** SIF_ENV i dominis coherents WEB-DEV→PAY-DEV, callback Redsys signat exacte, claus HMAC al gestor privat, flags de settlement i SMTP per defecte OFF, rols d'API intern i permisos de BD. Cap secret versionat.
- **Dades/entorn:** realment consultar WEB/SIF i els seus esquemes, comandes i assignacions històriques, retorn d'estat, locks, revisions de PDF i autorització de destinataris. Proves DEV i després PRE en fases aprovades.
- **Integració:** comparar de nou HEAD actual de main i PR propietàries, executar totes les suites natives i el builder complet, corregir els FAIL reproduïts. La candidatura no és un merge: no FTP, SQL, activació de flags ni desplegament.

**ESTAT FINAL D'AQUEST LOT:** DOCUMENTAT i IMPLEMENTAT **EN BRANCA D'INTEGRACIÓ**; revisió estàtica PASS, proves natives i d'entorn NO EXECUTADES, multireceptor funcional **INCOMPLET**, PRE/PROD **NO-GO**. UC-016 NO TANCADA.


## Revalidació final de la candidata #1099 — 17/10/2026

**PR publicada:** [#1099, DRAFT, NO MERGED](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099). El main ha avançat de la base eedccad53b4b5a67bbdd7dc786590c71ec746fcd fins a 8b7efc6d33391703e711e8cefd4119d20bb31c16; **117 commits i 38 fitxers diferents, 0 solapaments** amb les 84 rutes modificades per la candidata en aquesta comparació. Aquesta dada és un tall, no autoritza merge automàtic si main continua canviant.

**GitHub Actions del nou commit publicat:** [run UC-016 consolidació 39016797480](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39016797480) = **FAIL de plataforma**; job offline-consolidation 117350493454 amb **0 passos** retornats. Cap lint PHP, Node test o worker s'ha executat dins d'aquest workflow. Per tant es conserva la classificació **34/34 PASS de revisió estàtica via lectura dels blobs** i **NO EXECUTAT en CLI/CI**; no atribuir un FAIL de PHP a una execució inexistenta. Els altres workflows de la PR també informen fallada, sense prova de resultat funcional.

**Precisió documental:** els documents històrics UC-015 encara no revalidats, inclosos diversos JSON d'evidència declarada, es conserven a la PR propietària #1006. La candidata conserva només el codi i les proves de la dependència PACK, més el nou dossier compartit; no converteix l'històric en noves decisions. Els avenços paral·lels de main d'UC-063/UC-106 no s'han incorporat a aquesta branca antiga ni sobreescrit, i continuen propietat de main.

**ESTAT:** integrada selectivament **EN BRANCA** la compatibilitat de codi G/P i el guard del rebut; **NO-GO DE MERGE/DEPLOY** sense proves natives i qualificació de decisions fiscals pendents. No s'ha executat cap DDL, FTP ni activat flags.

## Continuació — UUID explícit al SIF (17/10/2026)

**Estat:** PR #1099 DRAFT i no fusionada. Main del tall: e61fb18b00840cf59219fb6d20077e73304e186c. El compare ha divergit; no s'ha fet merge ni desplegament.

**Defecte reparat:** l'endpoint sif/public/api/redsys/group-status.php utilitzava l'operador de coalescència NULL per detectar uuid_intent, cosa que confonia una clau absent (contracte signat anterior de 2 camps) amb una clau present de valor NULL. Aquest segon cas feia degradar la consulta signada a DS_ORDER + IDPAG, sense exigir UUID vàlid.

**Correcció publicada:** array_key_exists distingeix absent de NULL. Una clau uuid_intent present però null, buida o d'un altre tipus es rebutja amb validació 422. El contracte intern signat antic de dos camps manté compatibilitat; la via del navegador PAY sempre hi aporta l'UUID privat, que es compara amb el registre de la intenció SIF.

**Regressions actualitzades:** sif/tests/run-uc016-group-status-public-errors-no-db.cjs afegeix vectors null i cadena buida; sif/tests/uc016_shared_consolidation_contract.test.cjs exigeix la barrera de presència i tipus. Estat d'aquest tall: revisió estàtica PASS; aquests vectors nous NO EXECUTATS després del canvi. No es transfereixen PASS HTTP d'un blob anterior al nou.

**Pendents:** executar les suites PHP/Node sobre el HEAD actual, build require-complete, MySQL amb concurrència, callback Redsys real, SMTP capturat, PDF/QR, AEAT i validació fiscal multireceptor. No s'han executat FTP, DDL, activacions de flags ni merge. UC-016 PARCIAL / NO-GO.

## Continuació final de lectures WEB GRUP/PACK — 17/10/2026

**NOU TALL D'IMPLEMENTACIÓ EN BRANCA; les fotografies anteriors del dossier estan SUPERADES PARCIALMENT per aquesta secció.** PR #1099 DRAFT, NO MERGED. Main revisat durant la continuació: e61fb18b00840cf59219fb6d20077e73304e186c, sense solapament a la comparació inicial de fitxers amb la candidata. No s'ha fet rebase, merge ni desplegament.

### Correccions executables

- **Vista GRUP (web/PagamentGrupAutomatic.php):** les dues consultes de previsualització són exclusives de matrícules G actives (INSC CURS 0/1/M), com el preflight PAY. L'agregació principal ara retorna COUNT(*) del nombre real de participants i COUNT(DISTINCT ANY,MES,CURS) de cursos diferents, sense confondre el nombre de cursos amb el nombre de persones. Això rebutja també un grup amb un únic curs i més de 2.000 matrícules; els detalls de grup multicurs conserven el límit de 2.001 registres per detectar truncaments. Cap cobrament ni dada fiscal es modifica.
- **Identificador PACK històric:** la lectura de l'etiqueta PACK|ID_PACK d'OBSERVACIONS és ara una funció pura que rebutja absència, malformació, overflow o múltiples identitats conflictives. Els repetits del mateix identificador són compatibles. La consulta info_pack.ID_PACK utilitza mysqli i, conforme a l'esquema real.
- **Tipus de consulta d'edicions:** el bind de ANY/MES/CURS passa de dds a iss per mantenir ANY INT i MES VARCHAR(2), i els imports de preu es consulten amb ANY int/MES text; el preu.ID també és int. No es degrada el codi de curs ni el mes 03 a un paràmetre decimal.
- **Error i recuperació PACK:** si la consulta agregada no existeix, falla, el títol del PACK és buit/absent o falla la consulta de qualsevol edició, la vista rebutja el render. L'iterador distingeix final real de files (null) d'error (false), denega manca de matrícules i frena després de 2.000. Així no es reusen dades d'una edició anterior quan la consulta actual no troba resultat. El codi no crea cap intenció SIF/REDSYS en aquests casos.
- **Retorn GRUP:** PayGroupReturnContext detecta també un DS_ORDER amb IDPAG contradictori i no accepta un SOURCE_ID de sessió malformat o d'un altre grup; conserva la vinculació UUID_INTENT afegida anteriorment. El retorn del navegador continua ocultant la identitat fiscal i fa únicament consultes de lectura.

### Proves (no confondre les classes)

- **16 PASS REALS en PHP 8.4.24** del mètode de parser PACK extraït byte per byte en una classe aïllada. Hash FNV32 2274591016 i longitud 1095 bytes, idèntics a la funció del nou blob. PHP -l del fitxer de prova aïllat PASS. **No és execució del constructor complet**.
- **22/22 PASS de comprovació ESTÀTICA** sobre els blobs exactes GitHub, DDL dels camps, comprovacions dels filtres/membres/cursos, flags de fail-closed i regressions versionades; no s'han executat ni inventat proves natives.
- **Regressions versionades per executar en un checkout de GitHub funcional:** web/tests/uc016_group_pack_preview_scope_no_db.php, web/tests/uc016_group_view_methods_no_db.php, web/tests/uc016_group_return_no_network.php i sif/tests/uc016_shared_consolidation_contract.test.cjs. Els dos workflows UC-016 han estat actualitzats, però GitHub Actions havia informat zero passos reals; no s'interpreta com a PASS o error de PHP.
- **[Evidència source-exact v2](../../05-proves-i-evidencies/UC-016/2026-10-17-preview-pack-marker-source-exact-v2.json)**, que SUPERa parcialment la v1 anterior pel nou snapshot de codi; la v1 es conserva per traçabilitat.

### Límits de GO no eliminats

Encara NO EXECUTAT amb MySQL8 real ni amb les dades de l'entorn: constructor complet, concurrència i worker, callbacks signats Redsys, SMTP sink, PDF/QR, AEAT, builder require-complete, preproducció o producció. La factura multireceptor de 1 CHARGE i N F1 continua pendent de consentiment, executor i validació fiscal; els guards només permeten refusar el que no és segur. Tampoc s'ha decidit una regla nova per activar fraccionament comercial GRUP.

**CLASSIFICACIÓ:** nova part de la UC-016 IMPLEMENTADA EN BRANCA amb PASS focalitzat del parser i revisió estàtica, però UC global PARCIAL i NO-GO; sense merge, dades alterades, DDL, FTP, flags ni desplegament.

## Revalidació del HEAD al final del lot de lectures WEB

**HEAD de main contrastat:** 74d5f2ea64072ec1107b63f2e8102d63ad8cd1dc. Han avançat 87 commits des de la base de la PR #1099 en aquest tall i la comparació dels fitxers de la PR amb les rutes modificades per main detecta **0 solapaments**, encara que la branca segueix divergit/pendent d'integració. Cap merge automàtic.

**Implementació de lectura WEB actual:** web/PagamentGrupAutomatic.php@7d98917bca91dd37239fef341b2a4f81661c847d, preservada en branca i fora de main. GROUP COUNT(*) d'inscripcions G actives i COUNT(DISTINCT ANY,MES,CURS), límit de 2.000 membres inclòs un sol curs, details limitats 2001. PACK|ID_PACK validat, bind_param any/mes/curs iss i preu.ID com i, títol/edicions/llistat amb denegació si falta qualsevol lectura. El parser mateix (1095 bytes/FNV32 2274591016) manté els 16 PASS PHP 8.4.24 en classe aïllada; 22/22 comprovacions estructurals/DDL executades sobre blobs Git PASS, però la resta del constructor i MySQL no executats.

**Nou punt de comprovació pendent en MySQL8:** la consulta legacy agregada inicial del grup encara utilitza GROUP BY rg.IDPAG amb dades de curs no agrupades. Cal verificar el SQL_MODE real, inclòs ONLY_FULL_GROUP_BY, i les dades duplicades/responsables històrics en un entorn controlat abans d'un GO. No s'ha canviat aquesta consulta fiscal/legacy sense dades amb què demostrar equivalència. Les rutes de dades bancàries i els guards SIF són diferents d'aquesta vista.

**GitHub Actions:** el run de consolidació del tall de PR 61f6e8376f8ce3fb56fd7cb73ac5252c02537db1 ha reportat FAIL amb 0 passos executats; això no constitueix ni PASS ni FAIL d'un test PHP. Continuen pendents lint de tot el checkout, proves natives i E2E amb Mysql, Redsys, SMTP, PDF/QR i AEAT.

**Límit final:** només implementació publicada a #1099 DRAFT; multi-receptor amb executor/consentiment/validació fiscal pendent, selector comercial GRUP sense nova decisió. Sense alteracions de dades, DDL, FTP, flags, merge a main ni desplegament. **UC-016 PARCIAL / NO-GO**.

## Continuació de desenvolupament — consultes legacy GRUP/PACK (18/10/2026)

**Abast: només codi.** D'acord amb DEC-GOV-UC-DEV-2026-10-16-01, l'estat de desenvolupament s'avalua separadament de PROVAT, VERIFICAT i DESPLEGAT. La responsable ha demanat completar el codi abans de reprendre les proves. Aquest lot no executa suites ni exigeix cap intervenció en entorns.

**Correccions publicades a la branca d'integració #1099 (sense merge a main):**

- `web/PagamentGrupAutomatic.php`: els tres accessos legacy a `mysqli_stmt` fan servir la propietat real `num_rows`, no una crida al mètode inexistent `num_rows()`.
- La consulta inicial GRUP recupera una edició representativa de manera determinista per `i.ID`, amb imports globals de totes les inscripcions G actives obtinguts en subconsultes d'agregació. La consulta inicial PACK empra el mateix patró per DNI, correu, observacions i import. Això evita `GROUP BY IDPAG` juntament amb columnes no agrupades, una ruta amb error sota `ONLY_FULL_GROUP_BY` i no determinista en modes permissius.
- Ambdós tipus rebutgen un IDPAG que barreja matriculacions actives de tipus diferents; GRUP rebutja responsables duplicats i edicions inexistents o sense GTAF. La consulta no pot construir un resum de deute si falten cursos actius al llistat.
- El constructor GRUP comprova bind, execute, store, cardinalitat i fetch abans de fixar el tipus, i no degrada una fallada SQL cap a PACK. Els imports agregats G/P passen per una comprovació de saldo en cèntims exactes per rebutjar totals inexistents, negatius o pagaments superiors al degut. És només protecció de pantalla: PAY i SIF continuen essent les úniques autoritats fiscals i bancàries.
- Es completa el placeholder HTML d'error del nom de titular; la funció històrica de text PACK deixa d'emprar una variable dinàmica errònia i escapa les dades visibles.
- `web/tests/uc016_group_view_methods_no_db.php` queda adaptat a la propietat `mysqli_stmt::num_rows` per a l'execució de regressions quan pertoqui; no s'ha executat ara.

**Estats:** DESENVOLUPAMENT del lot de vista legacy GRUP/PACK: IMPLEMENTAT A BRANCA. Integració a `main`: PENDENT. Proves natives, MySQL, Redsys, notificacions, PDF/QR i AEAT: AJORNADES per la fase de verificació. Els casos fiscals multireceptor amb N factures i 1 CHARGE fora de la ruta segura de destinatari únic continuen requirint executor/decisions i no s'han habilitat per inferència.

**No s'ha fet:** merge a main, DDL, FTP, desplegament, canvi de flags, operació bancària ni prova d'entorn.

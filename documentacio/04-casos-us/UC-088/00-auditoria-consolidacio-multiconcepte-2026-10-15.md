# UC-088 — Auditoria i consolidació del recorregut multiconcepte (15/10/2026)


## Addenda d'implementació de la branca · 20/10/2026 (VIGENT)

**Base revalidada:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Abast d'aquest increment: només proves pures i documentació de la UC-088, **cap fitxer de runtime de #1099**.

### Incidència al runner anterior

La prova de factura amb dues línies a `sif/tests/run-uc088-multiconcept-contract-no-db.php` tenia una F1 sintètica amb `billing.name` i `billing.nif`, però no domicili. Ara `InvoicePayloadValidator::validate()` a main (blob `2cc4823726a9c9a2ef9df8c94c06f1cd80b81b83`) crida `FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration()` (blob `c70f29b89d6bd1bb99839bef04f92cd17e3bb2d5`) **abans** de comprovar els totals; exigeix nom, adreça, CP, població, país i, per domicili ES, província. **Aquest antic fixture ja no compleix les precondicions actuals.** No és un defecte a corregir relaxant el validador fiscal.

**Correcció a la mateixa branca de proves:** F1 sintètica amb `address=Carrer de Prova 1`, `cp=08001`, `city=Barcelona`, `province=Barcelona`, `country=ES` i la identitat de prova preexistent. Afegides **dues regressions negatives** (província absent i adreça buida, `422`) mentre es mantenen les proves monetàries, fraccionament, cobertura anterior i denegació multireceptor. Runner nou blob `816119e6c94dc9cb7c733cce3f82949319d157dc`.

### Recuperació selectiva de prova no competidora

Promogut a aquesta branca el test estàtic `sif/tests/run-uc088-worker-boundary-wiring-static.php` des de l'arxiu de la **PR #1144 tancada sense merge**, amb el mateix Git blob `57d55da836336543cbef5cdad3b0f2adbbee7a22`. Només es recupera **la prova**, no `SharedSingleRecipientWorkerBoundary.php` que és propietat del front integrador #1099. El runner comprova la lectura de l'intent, descodificació del snapshot, guard del receptor abans de la liquidació, única invocació de settlement i validació de tots els documents dins del callback transaccional. El workflow `.github/workflows/uc088-multiconcept-pure.yml` el llança juntament amb la prova F1; el guard de runtime actual continua denegant el multireceptor.

### Proves separades, sense atribucions indegudes

- **EXECUTAT, PHP 8.4.24:** lint de runner fiscal, runner de cablejat i bridge real, sobre bytes verificats per Git SHA; tots PASS. `php sif/tests/run-uc088-worker-boundary-wiring-static.php`: **14/14 PASS** contra `SharedReceiptWorkerBridge.php@372d83d28ca4d642f71b93898dc75a066ced5b85`. Control negatiu real sobre una còpia del bridge sense hook: **FAIL esperat**, restaurada la font exacta.
- **PASS només REVISIÓ ESTÀTICA contra fonts GitHub:** 7/7 verificacions de camps, regressions i contracte fiscal. **NO EXECUTAT** el runner complet `run-uc088-multiconcept-contract-no-db.php` amb totes les classes reals ni cap MySQL, Redsys, AEAT, PDF/QR, SMTP, HTTP o entorn; el lint PASS **no substitueix** la suite funcional.
- [Evidència estructurada amb SHA i estat precís](../../../05-proves-i-evidencies/UC-088/2026-10-20-f1-fixture-and-worker-wiring.json).

### Límit de desenvolupament — sense competir

La decisió `DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01` està **ACORDADA FUNCIONALMENT** a main (1 CHARGE/N factures legítimes), però **COM TRIAR I CONFIRMAR EL RECEPTOR FISCAL PER INSCRIPCIÓ** segueix pendent de decisió de producte i l'elegibilitat de cada emissor/receptor/règim, **PENDENT VALIDACIÓ FISCAL**. #1099 és propietari de `SharedSingleRecipientWorkerBoundary`, consentiment i runtime PACK/GRUP; no se'n promou cap implementació paral·lela. #1144, #1164 i #1174 són procedència històrica tancada sense merge, amb les defenses de #1164/#1174 ja copiades selectivament a #1099. La manca de **l'executor transaccional N F1 noves/1 CHARGE** continua sent **PENDENT DE CODI AL FRONT PROPIETARI**, no un pendent de proves; una suite verda no el converteix en desenvolupat. Amics (#948) aparcat; llibres d'altra societat històrics, fora del circuit actual.

**Estat d'aquest lot #932:** codi de prova i documentació consolidats en branca, verificacions disponibles separades, sense merge. **UC-088 global: NO-GO**, cap desplegament, FTP, DDL, secret, flag o escriptura fiscal.

> **ACTUALITZACIÓ DE PROPIETAT I NO-SOLAPAMENT (20/10/2026 · VIGENT):** la PR #1144 ha quedat **TANCADA SENSE MERGE** perquè #1099@30fb112ae7b93ad27c3da09e822980688d232770 ja és propietària de `sif/src/Service/SharedSingleRecipientWorkerBoundary.php`. El blob propietari `441af643f3fb78c0615cee60d1497c89588fa754` NO és idèntic al blob més restrictiu `4ad5a0d5d8c81117d559cb15e72971ac31a4100f` de la PR arxivada. No s'ha traslladat aquest guard de forma competidora, perquè #1099 conserva explícitament un tractament GRUP històric diferent de PACK. **Prova reproduïda sobre el blob exacte #1099, PHP8.4.24:** `items:null` i `items[*].inscription:null` són acceptats; `items:string` retorna 422; un `billing` injectat a PACK retorna 409; el mateix camp a GRUP és acceptat intencionadament segons el contracte històric pendent de contrast. El defecte de nul·litat, fitxer, escenaris i dependència s'han registrat al [comentari del front propietari #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6286328281). Els **195 PASS** del guard independent #1144 són únicament sobre aquell blob arxivat, **NO** sobre #1099. `#932`/`#961` continuen **DRAFT**, el multireceptor N factures noves/1 CHARGE no és executable i la decisió de com confirmar el receptor per matrícula segueix **PENDENT DE DECISIÓ**, amb **PENDENT VALIDACIÓ FISCAL** per als supòsits. **SUPERADA PARCIALMENT** qualsevol indicació anterior que #1144 pogués promocionar-se directament. Cap merge, flags, DDL, FTP ni desplegament.


> **REVALIDACIÓ SELECTIVA 20/10/2026 — VIGENT.** Base actual de consolidació `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. #1099@30fb112ae7b93ad27c3da09e822980688d232770 conserva en BRANCA els deltes de #1164/#1174 (sense executor N F1/1 CHARGE), i #1144@e4cd5e1ddaf5e1ee527af46a0b01ef894c3ee23f porta la defensa addicional del worker. Aquest dossier no pressuposa integrada una PR oberta, ni una classificació fiscal no aprovada. Els estats de #838, #862, #962 i altres PR ja integrades s'han de consultar sobre el SHA actual; els baselines antics d'aquest dossier són HISTÒRIC / SUPERATS PARCIALMENT pel tall present. DEC-UC088 permet un sol CHARGE amb N factures legítimes però la captura/confirmació per matrícula és **PENDENT DECISIÓ DE PRODUCTE** i el tractament fiscal **PENDENT VALIDACIÓ FISCAL**. No reactivar amics (#948 aparcada), ni venda de llibres (històrica). Reconciliació de documentació/tests, NO execució d'E2E, MySQL, Redsys, AEAT, PDF/QR, SMTP o hosting. Sense merge, DDL, FTP ni flags.


> **ADDENDA VIGENT — revalidació 19/10/2026 sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5`.** Aquesta fitxa és un antecedent versionat: qualsevol afirmació inferior que digui «només a #838», «#862 no integrat» o «#962 només en branca» queda **SUPERADA PARCIALMENT** per les integracions ja verificades a main: #806 (planner PACK), #838 (WEB.fact_rels), #835 (curs), #862 (notificació GRUP) i #962 (guard del worker i projecció de múltiples documents). Les decisions de negoci UC-088/UC-098 ja consten al registre canònic de main per #1065; **no es restaura el registre antic de #961**. El front integrador **#1099@cc51988576d526605fc10dde8fe0c9c515742c47 és DRAFT**, no és main: conté exactament els blobs de #1164 (planner/runner NIF) i #1174 (UUID_PAYMENT/runner), més desenvolupament F-01 de #856; #1144 continua independent DRAFT per als àlies del worker. #932 i #961 continuen sense merge en aquest tall. L'executor fiscal atòmic **N F1 noves/1 CHARGE és ABSENT/NO ACREDITAT**, amb receptor fiscal per inscripció i validació fiscal pendents. **NO-GO UC-088**; els tests PHP/MySQL/Redsys/PDF/QR/AEAT/SMTP/HTTP/entorn no s'han executat en aquesta reconciliació; les evidències de commits previs no s'extrapolen. Sense merge, flags, FTP, DDL o deploy.


**Estat: PARCIAL / NO-GO fiscal multireceptor.** Tall principal revisat: main@6f72def5b5b638e0582733a174190da7717bd9c6. Aquest dossier i el runner són en branca, NO integrats a main. Sense merge, desplegament, FTP, flags, dades ni migracions.

## Fonts, SHA i decisions

Revisats AGENTS.md (blob c30d3d58), registre de decisions (088fe59c), protocol 11/10 (cbaed7b4), README SIF, fitxa històrica documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md (ce69ae60) i UML històric documentacio-pendent-validacio/07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md (12dc5f63). Aplicables: DEC-GOV-2026-10-11-01; DEC-FRAC-2026-10-11-01..06; DEC-INT-PACK-GRUP-2026-10-12-01; DEC-SIF-2026-10-12 (moneda exacta). Les regles aprovades tenen precedència respecte dels esborranys històrics.

**SUPERADA PARCIALMENT** la mancança antiga «InvoicePayloadValidator no comprova que la suma de línies coincideixi amb capçalera»: main implementa assertLineTotalsMatchHeader amb cèntims exactes per import base, descompte, base imposable, IVA i total. No es promociona la fitxa antiga sencera. Això no converteix el validador en un classificador fiscal universal. **PENDENT DE DECISIÓ/VALIDACIÓ FISCAL:** separació efectiva per emissor, destinatari legal, naturalesa de servei, règim i línia en compra curs + llibre (UC-098). No assumir que tots els conceptes siguin E1. La quantitat de pagaments/IDPAG/DS_ORDER no fixa el nombre de factures.

## Traça d'entrades, serveis, persistència, documents i errors

1. **Entrades i actors.** WEB registra cursos, PACK, GRUP o descompte/compra de dues inscripcions (web/DescompteAmic.php), amb IDPAG i inscripcions. PAY/REDSYS confirma rebut; intranet té vies manuals. El responsable acadèmic, pagador declarat, titular bancari i receptor fiscal no són identitats intercanviables. No s'ha trobat una ruta pública UC-088 que classifiqui legalment tots els cistells de conceptes heterogenis.
2. **Construcció.** LegacyPackInvoicePayloadBuilder: línies per inscripció, rebutja recipients inconsistents i prefereix receptor confirmat congelat. LegacyGroupInvoicePayloadBuilder: línies de participants i dades de responsable/receptor confirmat. GroupBillingConfirmationPolicy i PackBillingConfirmationPolicy delimiten abast. SharedInstallmentFiscalLineBuilder construeix part neta no coberta a partir de línies comercials bloquejades i atribució exacta del descompte. Que un builder emeti N línies NO prova agrupabilitat legal.
3. **Routing.** ConfirmedReceiptInvoiceRoutingPolicy usa cobertura fiscal emesa + cobrat prèviament, assigna primer a factures existents i, si pertoca, proposa com a màxim UNA F1 nova. PREINVOICE_REQUIRED impedeix emetre pel cobrament si manca factura prèvia. SharedReceiptDistributionCoordinator rebutja recipients diferents amb 409; PackMultiRecipientReceiptPartitionPlanner és PUR: no factura, no cobra, no garanteix la lectura bloquejada del caller.
4. **Validació fiscal.** InvoicePayloadValidator verifica tipus/sèrie, receptor, camps fiscals, EXEMPT amb E1..E8 explícita, imports exactes i sumes capçalera/línies. No s'ha acreditat una comprovació universal multiconcepte per emissor/recipients i serveis diferents.
5. **Persistència.** InvoiceService és l'orquestrador transaccional amb idempotència, locks i replay del rebut signat; InvoiceRepository::createInvoiceGraph persisteix factura, factura_linia, factura_registres, fiscal_queue i SIF.fact_rels. En relacions amb origen únic de línia, ID_FACTURA_LINIA es pot emplenar; si el matching no és unívoc queda NULL. OperationLineInvoiceLinkRepository conserva l'assignació NET de la línia comercial. payment_transaction és el CHARGE; payment_allocation i ledger de fons reparteixen un rebut entre cobertures, sense simular càrrecs addicionals. La creació de web.fact_rels de factures noves es reserva a #838, draft.
6. **Documents i notificacions.** Document/PDF i cua fiscal parteixen de la factura SIF; avisos PACK/GRUP necessiten productor outbox i consumidor autoritzat, no solament una factura al DB. Visibilitat a alumne vs responsable/entitat s'ha de validar. La notificació nova GRUP de #882/#862 és branca, i el consumidor SMTP necessita conciliació.
7. **Errors i recuperació.** Imports, règim, receptor, relacions, cobertura o idempotència inconsistents produeixen denegació 409/422 o revisió, sense reemetre silenciosament. Callback Redsys invàlid no dóna dret a CHARGE. Replay ja confirmat ha de reutilitzar pagament/assignacions i evidència original. AEAT, PDF, correus i projecció WEB es recuperen amb cues/incidències; una fallada del writer WEB no justifica reemetre una factura. Això és traça ESTÀTICA, no prova E2E. Liquidació compartida restringida a DEV/TEST segons codi; no implica cap flag actiu.

## Matriu de consolidació (main / codi-drive / original)

| Element | Evidència SHA | Classificació |
| --- | --- | --- |
| WEB InscripcioPack.php | main = codi-drive/web-actual: b9d0109c; original 57089a8f | **Ja consolidat** com a fitxer, NO com a UC fiscal completa |
| WEB DescompteAmic.php | main 08d41817; codi-drive/web-actual 1bf9e269; original 295a83ed | **Adaptat**: URL de pagament www→PAY i manteniment d'orígens; no restaurar URL original |
| WEB PagamentGrupAutomatic.php | main b872b289; codi-drive/web-actual 36f0ad92; codi-drive/PAY 56634ee4; original 172d1d17 | **Adaptat / cutover pendent de determinar**; no recuperar callback fiscal antic |
| SIF LegacyPackInvoicePayloadBuilder.php | main 8ff7723c | **Ja consolidat**: N línies i 1 receptor consistent; no equival a multiemissor |
| SIF LegacyGroupInvoicePayloadBuilder.php | main 16c453f0; fix precís en PR #872 | **Ja consolidat parcialment**, **pendent de promoció #872**; no competir |
| SIF InvoicePayloadValidator.php | main 5d479ef1, sumes exactes | **Ja consolidat**, antiga reclamació documental superada parcialment |
| SIF InvoiceRepository.php | main a376bde; writer WEB en #838 | **Ja consolidat parcialment**, **pendent de promoció #838** per web.fact_rels |
| SIF ConfirmedReceiptInvoiceRoutingPolicy / SharedReceiptDistributionCoordinator | main 71525c2c / 9b0090e5 | **Ja consolidat** per receptor únic i cobertura existent; multi-receptor nou NO executat |
| Compra curs + llibre/múltiples emissors | sense executor transversal confirmat | **Pendent de determinar** legalment i tècnicament (UC-098) |
| Mutacions fiscals antigues WEB/original | procedència històrica, no canal SIF autoritatiu | **Substituït** per la responsabilitat fiscal SIF; no promocionar |

Una diferència de hash no és prova de defecte. Aquesta matriu és una comparació acotada de les rutes necessàries, no una afirmació d'inventari integral.

## Fronts oberts; no duplicació

- **#856** (HEAD 4a4dd6c4): guard/consentiment multi-receptor PACK, sense productor de declaració ni executor N-F1/1 CHARGE acreditat. Prova reservada PackMultiRecipientFrozenRecipientGuardTest.php. NO-GO.
- **#872** (753e44b6): LegacyGroupInvoicePayloadBuilder::money amb centims estrictes i runner run-uc016-group-payload-money-no-db.php. Defecte històric de subcèntims documentat per la PR, no reparat aquí.
- **#899** (389b28aa): precharge identitat del pagador; no substituir receptor fiscal ni prova de titularitat bancària.
- **#838** (a34ace7a): outbox postcommit writer WEB.fact_rels, draft; no crear writer paral·lel.
- **#835** (d4e8ea6d): curs, imports exactes, descomptes i rebut mixt.
- **#882/#862**: outbox de rebut GRUP en branca; consumidor i contacte pendents.
- **#858**: correcció documental de l'antiga «factura única» de UC-016 com a **SUPERADA PER** les decisions vigents de fraccionament. No atribuir aquesta PR a main.

## Canvi d'aquest lot i proves

Nou runner de regressió: **sif/tests/run-uc088-multiconcept-contract-no-db.php**. Revisa contracts purs reals: 2 línies; sumes; subcèntims/float/EXEMPT; 2 fraccions; factura prèvia; 1 rebut assignat a 2 factures emeses; 409 amb receptors diferents o PREINVOICE_REQUIRED; 422 d'import científic. No emet factures ni registra pagaments. No s'editen els fitxers de producció reservats per altres PR.

Ordre: php sif/tests/run-uc088-multiconcept-contract-no-db.php.

**PASS:** lint PHP 8.4.24 de la còpia local exacta del runner, abans de publicar. **NO EXECUTAT:** execució del runner amb l'arbre complet del repositori (la connexió GitHub permet llegir/publicar, però no hi havia checkout privat local), suite MySQL, Redsys/callback, concurrència, AEAT, QR/PDF, SMTP, CI amb runner real, navegador i PRE/PROD. No es converteix una prova redactada en un PASS.

## Pendents per GO

1. Decisió fiscal registrada i validació dels casos heterogenis i multiemissor (UC-098) amb receptors, fets imposables i impostos documentats. F3/R2/R5 són intencionadament fora d'abast; F2 requereix decisió separada.
2. Si el negoci exigeix multi-receptor: productor de consentiment congelat + connector transaccional N factures noves/1 CHARGE, cobertura per línia, idempotència i notificacions sense exposar dades alienes; coordinar #856/#679.
3. Integració selectiva i proves de #872/#899/#838/#882, sense desplegar només perquè existeixen les branques.
4. Execució dels runners UC-088 i dependències, MySQL en DEV/TEST amb casos sintètics, signatures/replay/rollback Redsys, verificació dels PDF i cua AEAT, correus i visibilitat, coherència WEB↔SIF i evidència PRE quan correspongui. Respectar proves ajornades expressament.

**Estat separat:** DOCUMENTAT en PR, no main; CODI nou = runner en PR; CODI de producció parcialment integrat o reservat a altres PR; PROVAT només lint; ENTORN NO EXECUTAT; DESPLEGAT NO. UC-088 NO COMPLETADA.


### Evidència posterior a la publicació: Actions #38810638155

El workflow **UC-088 multiconcept pure contract** s'ha llançat en obrir la PR #932, però el job **uc088-no-db** ha acabat amb conclusió de plataforma **failure**, sense iniciar cap pas: runner_id=0, runner_name buit, steps=[]. Job 116682678621, 15/10/2026 21:32:24–21:32:26 UTC. Això és **FAIL d'infraestructura / NO EXECUTAT del PHP**; no hi ha ni un FAIL funcional acreditat ni un PASS del runner. Resta pendent disposar d'un runner operatiu i executar les 14 comprovacions previstes, sense saltar les verificacions d'entorn ajornades.


## UML revalidat (19/10/2026)

El [dossier UML de seqüència, activitats, components i classes — ACTUAL vs OBJECTIU](07-uml-traçabilitat-recorrent-multiconcepte-2026-10-19.md) complementa aquesta auditoria històrica amb els SHA de main/PR posteriors i el contracte de recuperació després del cobrament. **SUPERADA PARCIALMENT** qualsevol lectura del diagrama històric que presenti l'executor N F1 noves / 1 CHARGE com a codi disponible o el número d'IDPAG com a criteri fiscal únic. El document distingeix explícitament el settlement existent del futur no implementat, i no acredita proves E2E ni desplegament.


### Extensió executable de routing independent · 20/10/2026 (evidència final del lot)

S'ha incorporat a aquesta mateixa branca `sif/tests/run-uc088-routing-corners-no-db.php` — Git blob **`55730538b9c9993780a725d94a3d980edbff9704`** — i al workflow de `UC-088 multiconcept pure contract`. Aquesta regressió **no** executa cap cobrament ni F1; utilitza la classe canònica `ConfirmedReceiptInvoiceRoutingPolicy.php` de main, Git blob **`71525c2c8c6508de45353a4d9f9cbf7589af0017`**, i els exactes `SifException.php@666b776e...` i `autoload.php@90a70691...` reconstruïts localment per Git SHA. Cobertura nova: ordre d'emissió immutable malgrat files desordenades, cap F1 nova amb cobertura existent completa, ordre/UUID de factura duplicat, pagament històric desquadrat, sobrecobrament, subcèntims, IDPAG i referència obligatoris, preinvoice incompleta, clau idempotent estable de replay i diferent per rebut diferent, i cobrament posterior sobre cobertura real pendent.

**PASS local, PHP 8.4.24:** `php -l` de runner/política/autoload/excepció i **13/13 PASS, exit 0** amb la política exacta de main. **Control negatiu reproduït:** en eliminar temporalment només la branca de detecció de `issue_order` duplicat en una còpia descartable, el runner falla com s'espera amb `UC-088 routing FAIL: accepted duplicate immutable issue order` (exit 255); s'ha restaurat el blob original `71525c2c8c6508de45353a4d9f9cbf7589af0017`. No s'ha escrit a Git cap canvi d'aquesta política.

**Resultat executat agregat d'aquest tall:** **13/13 routing + 14/14 cablejat estàtic PASS**, amb fonts i fixtures verificats byte a byte; 7/7 verificacions estàtiques del nou fixture ES i lint del runner F1 PASS. El runner fiscal multiconcepte complet continua **NO EXECUTAT** amb l'arbre real de totes les dependències, i no es confonen verificacions parcials amb E2E. Evidència [2026-10-20-f1-fixture-and-worker-wiring.json](../../../05-proves-i-evidencies/UC-088/2026-10-20-f1-fixture-and-worker-wiring.json).

**Tancament del perímetre de codi propi de #932:** el runner fiscal s'ha adaptat al validador fiscal actual, el test estàtic de cablejat s'ha recuperat byte-idèntic de #1144 tancada, el routing independent s'ha provat i versionat, el workflow inclou els tres runners i s'han actualitzat aquest dossier i l'UML ACTUAL/OBJECTIU. **No queda un canvi executable propi d'aquest lot identificat pendent de codificar**; això **NO** tanca UC-088 global: cal que el front #1099 resolgui el defecte de camps explícitament nuls, que s'aprovi com confirmar el receptor fiscal per inscripció, que es validi el tractament fiscal i que es desenvolupi l'executor N F1 noves/1 CHARGE. No fusionar fronts competidors. Sense deploy, merge, FTP, DDL ni flags.


### Consolidació addicional del perímetre executable (20/10/2026)

**Regressió específica de cobrament mixt, executada sense BD.** Afegit `sif/tests/run-uc088-mixed-receipt-no-db.php` (Git blob `877ee061344aff5788f3312db1128c925b95b6b7`), amb el codi real de `ConfirmedReceiptInvoiceRoutingPolicy.php` de main (Git blob `71525c2c8c6508de45353a4d9f9cbf7589af0017`). Escenari sintètic: contracte 80 €, una factura anterior pendent de 30 €, rebut confirmat de 50 €. La política ha d'assignar **30 € a la factura emesa** i proposar **una sola F1 nova de 20 €**, deixar 30 € pendents de pagament i de cobertura fiscal, mantenir la mateixa clau idempotent en replay, denegar `PREINVOICE_REQUIRED` sense cobertura completa (409) i subcèntims (422). **PHP 8.4.24, SHA Git exactes, lint PASS, 8/8 PASS i exit 0.** No s'han creat factures ni CHARGE, ni enviat cap notificació.

S'han afegit al runner multiconcepte principal **tres assercions** de partició mixta i replay (blob `962a8d8d379d808c61d7846e55b53ecbcfddc59b`) perquè el recorregut integrat no perdi aquest cas quan el runner complet sigui executable. No s'hi atribueix PASS fins a la seva execució integral. El workflow ja inclou tant aquest runner complet com els tres runners purs independents de routing, cobrament mixt i cablejat.

**CI de plataforma contrastat:** workflow `UC-088 multiconcept pure contract`, run `39397010419` del HEAD anterior `e2fd9d53d0340bfe3e845635a9142d6c0b87668b`. Job inicial `118542110771` = failure, 0 passos; reintent dirigit només a aquest job `118551614525` = failure, 0 passos. **FAIL d'arrencada de la infraestructura / cap PHP de CI executat**, no defecte de la suite acreditat. El HEAD actual de #932 requereix una execució CI pròpia quan hi hagi runner.

**Resum de proves locals d'aquest lot:** routing 13/13 PASS, cablejat 14/14 PASS, cobrament mixt 8/8 PASS = **35 comprovacions pures PASS**; a més, revisió estàtica del fixture 7/7 PASS i comprovació sintàctica dels scripts PHP inspeccionats. El runner fiscal multiconcepte amb totes les dependències continua **NO EXECUTAT**. Evidència estructurada [aquí](../../../05-proves-i-evidencies/UC-088/2026-10-20-f1-fixture-and-worker-wiring.json).

**Estat de desenvolupament acotat de #932:** els canvis executables, proves pures, workflow, dossier i UML propis estan codificats; no s'ha identificat cap escriptor fiscal o endpoint legítimament propietari d'aquesta branca. La UC-088 **no està completada globalment** perquè el futur executor N factures noves/1 CHARGE, el consentiment fiscal per inscripció i la validació legal continuen a #1099/#856 i a les decisions pendents. No competir amb aquests fronts, no restaurar codi-drive/original ni alterar dades reals.


## Addenda final d'evidència fiscal de diverses F1 ja emeses — 20/10/2026

**Abast real:** només contractes purs i proves sense BD del recorregut «un cobrament confirmat → múltiples factures JA emeses». Aquesta consolidació no implementa ni habilita «N factures NOVES / un CHARGE», que continua bloquejat per decisions de producte, validació fiscal i executor absent a #1099.

### Nou contracte executable incorporat en aquesta branca

- **Nou runner:** `sif/tests/run-uc088-multi-issued-invoice-projection-no-db.php`, blob publicat `b6b677c59778b93df947b87a9404d40095817a04`. Codi real carregat, amb blobs exactes de main: `SharedReceiptFiscalDocuments.php@e8e17768d123a72cb5da23ad9b0eb6661197b75a`, `DecimalAmount.php@1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`, `SifException.php@666b776e462322f5112b52908a178e9a026cc979` i `autoload.php@90a706911186688d3f4e81cdcd3ef137dddadbd8`. **PHP 8.4.24: 23/23 PASS, 0 FAIL, exit 0**, comprovant dos documents de 0,01 € i 0,02 €, estats fiscal/AEAT/pagament individuals, ancoratge escalar només compatible, idempotència de la projecció davant l'ordre de lectura, conciliació exacta, import flotant/subcèntim, F1 inexistent/no emesa, duplicats, missing visible number i UUID invàlid.
- **Runner canònic de main executat:** `sif/tests/run-uc088-fiscal-document-reader-no-db.php@2d6a6d87215aa7429511f98bcc0b2eb659ba317b` sobre el lector real `SharedReceiptFiscalDocumentReader.php@8d9536a8868a76844280c96f61b2b575a4967783`, amb PDO **simulat** i sense connexió SQL. **10/10 PASS**, incloent lectura precommit amb `FOR UPDATE`, transacció obligatòria, factures absents, duplicades i incompatibles. No és un test de deadlocks reals, ni demostra que l'ordre dels locks globals sigui compatible amb la resta de serveis.
- **Runner canònic de main executat:** `sif/tests/run-uc088-shared-fiscal-documents-no-db.php@46fdea408f1e50c411988860fe6b84b171c7da13`, mateixes classes de projecció byte-idèntiques, **21/21 PASS**. Manté la compatibilitat monofactura i rebutja exposar un estat escalar que representi falsament dues F1.
- **Control negatiu REAL:** substituïda únicament en una còpia descartable la condició `$sum !== $expectedCents` del guard de projecció; el runner nou falla en el cas d'import no conciliat (`exit 255`, `accepted receipt amount differs from sum`). Restaurada la classe exacta, `git hash-object=e8e17768d123a72cb5da23ad9b0eb6661197b75a`, regressió **23/23 PASS**. Els sis fitxers PHP addicionals passen `php -l` en PHP 8.4.24.
- El workflow `.github/workflows/uc088-multiconcept-pure.yml` observa també canvis de dependències fiscals (validator, factory, document reader, DecimalAmount, XML guards) i executa els **set runners** de contractes, inclosos el nou i els dos ja existents a main. El pas de lint també contempla aquestes classes. `Actions` encara no acredita execució PHP sobre aquesta PR perquè les proves del run històric `39397010419` van fallar amb `steps=[]`, fins i tot després del reintent. No atribuir cap PASS de CI.

**Balanç executable de les suites pures/simulades localment:** `13 routing + 14 cablejat estàtic + 8 cobrament mixt + 23 projecció múltiple nova + 10 lector PDO simulat + 21 projecció de main = 89 PASS` (amb cobertura solapada entre suites); més lints i verificacions estàtiques separades. [Evidència estructurada](../../../05-proves-i-evidencies/UC-088/2026-10-20-f1-fixture-and-worker-wiring.json). **No executat:** `run-uc088-multiconcept-contract-no-db.php` de punta a punta amb totes les dependències del repositori, MySQL8, Redsys, AEAT/XML, PDF/QR, HTTP, SMTP ni entorns. Això és bloqueig de verificació, no una prova superada.

**Ownership i NO-GO inalterats:** la PR integradora #1099 conserva el runtime PACK/GRUP i les decisions de consentiment fiscal continuen pendents. No modificar original/codi-drive ni declarar aprovat o implementat l'executor d'N F1 noves/1 CHARGE. Aquest dossier, runners i workflow sí queden codificats en la PR #932 DRAFT, sense merge ni operacions productives.


## Addenda 20/10/2026 — runner únic d'acceptació no-BD de la branca

**Canvi executable dins el perímetre propi de #932:** `sif/tests/run-uc088-all-pure-no-db.php`, Git blob `ddeee9062354794a82ccfa647761ecec12b5f266`. En un checkout PHP 8.4, una única ordre `php sif/tests/run-uc088-all-pure-no-db.php` executa, **en processos PHP independents**, les set proves pures i no-BD ja versionades: contracte multiconcepte F1, cablejat worker, routing i fraccions, cobrament mixt, projecció de diverses F1 emeses, lector precommit amb PDO simulat i regressió canònica de projecció. No crea DB, CHARGE, F1, Redsys, AEAT ni notificacions. Cada runner imprimeix sortida i estat; la suite no s'atura al primer FAIL, i retorna codi final `1` davant errors d'execució, fitxer absent o suite fallida. S'han mantingut els `php -l` individuals i de classes al workflow `.github/workflows/uc088-multiconcept-pure.yml`, però l'execució funcional ara és un únic `php ...all-pure-no-db.php`, per retenir tots els resultats.

**Proves executades realment en PHP 8.4.24 del coordinador, amb SHA Git idèntic:** `php -l` PASS. Tres simulacions dels **processos fill** (NO de les proves reals): (1) 7 scripts ficticis que finalitzen 0 → `7 PASS / 0 FAIL`, exit 0; (2) un fill fictici que acaba amb exit 9 i la resta sans → `6 PASS / 1 FAIL`, exit 1; (3) un fitxer fictici absent i un fill amb exit 9 → `5 PASS / 2 FAIL`, exit 1. Són proves del coordinador que no s'afegeixen a les **89 assercions pures/simulades reals acreditades dels sis runners anteriors**, ni autoritzen donar per superada la setena suite F1. Evidència actualitzada al [JSON de 20/10](../../../05-proves-i-evidencies/UC-088/2026-10-20-f1-fixture-and-worker-wiring.json).

**Bloqueig extern registrat:** issue [#235](https://github.com/orgmeriemprismacat-del/verifactu/issues/235), actualitzat amb el job d'Actions `UC-088 multiconcept pure contract` [run 39406132768](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39406132768), intents `118572395791` i `118572946704` amb `conclusion=failure` i **`steps=[]`**. No hi ha execució CI real a atribuir a #932 i el bloqueig d'infraestructura requereix revisió d'Actions/Billing/runners fora d'aquesta branca. El nou coordinador no soluciona per si mateix el problema d'arrencada de GitHub Actions.

**Estat de codi propi de #932:** tots els tests/runners, workflow, documentació i traçabilitat disponibles a la PR, sense modificar la classe de runtime propietària de #1099. **UC-088 global segueix PARCIAL / NO-GO** fins a decisió sobre receptor fiscal per inscripció, validació fiscal, executor N F1 noves/1 CHARGE i proves integrades. Amics #948 aparcat, llibres de la societat antiga històrics. Cap merge, FTP, DDL, flags, pagaments reals ni desplegament.


## Correcció de deadlock al coordinador de proves (20/10/2026) — IMPLEMENTADA I PROVADA

**Defecte real reproduït a #932:** el runner `sif/tests/run-uc088-all-pure-no-db.php` (blob anterior `ddeee9062354794a82ccfa647761ecec12b5f266`) llegia stdout fins a EOF abans de drenar stderr. Si el fill omplia el pipe d'errors, s'aturava esperant que es llegís stderr, mentre el pare esperava el tancament de stdout: deadlock. **Reproducció PHP8.4.24:** fill sintètic que escriu 262.144 bytes a stderr, `timeout 3 php ...` acaba amb exit **124**. No és un FAIL fiscal.

**Codi corregit:** pipes stdout/stderr en mode no bloquejant, drenatge concurrent amb `stream_select()`, emissió als canals respectius, validació de codi de sortida del fill i error explícit si falla el selector. Nou Git blob exacte **`b821157d6b0ed8d8f07b3cc28600b0bfccbefa18`**. Prova d'estrès positiva: fill sintètic que escriu 262.144 bytes tant a stdout com a stderr, sortides completes, sense bloqueig, **7/7 fills PASS**, exit 0.

**Autotest versionat:** `sif/tests/run-uc088-all-pure-runner-selftest.php` (Git blob **`841d671b9273644545b64e25ce5d27b116c2ae9f`**), amb set fills PHP sintètics en carpeta temporal privada i deadline de 8 segons per execució. Exercita stdout/stderr abundants, un fill fallit sense ocultar posteriors (6 PASS / 1 FAIL), i un fitxer absent més un fill fallit (5 PASS / 2 FAIL). El codi publicat passa `php -l` i **11/11 comprovacions PASS**, exit 0, en PHP8.4.24. El workflow `uc088-multiconcept-pure.yml` executa l'autotest abans del runner agregat de les set suites no-BD.

**Separació estricta de proves:** les **89 PASS** de sis runners fiscals purs/PDO simulat no s'incrementen artificialment amb les **11 PASS** de l'autotest del coordinador. El runner complet fiscal F1 encara NO EXECUTAT amb totes les dependències; tampoc MySQL, Redsys, AEAT, PDF/QR, SMTP, HTTP ni PRE/PROD. Evidència JSON actualitzada a `documentacio/05-proves-i-evidencies/UC-088/2026-10-20-f1-fixture-and-worker-wiring.json`. El CI d'Actions segueix bloquejat abans del primer pas (issue #235); això no indica una fallada del PHP.

**Perímetre:** el codi runtime propietari de #1099 no s'ha tocat, ni s'ha activat l'executor N F1 noves / 1 CHARGE. Pendent decisió de receptor fiscal per inscripció i validació fiscal per supòsits. Sense merge, deploy, DDL, FTP, flags, secrets, pagaments reals ni canvis a original/codi-drive.

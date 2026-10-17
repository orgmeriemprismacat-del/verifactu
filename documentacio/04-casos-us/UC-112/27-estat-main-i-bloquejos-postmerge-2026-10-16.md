# UC-112/27 · Revalidació postmerge i contractes pendents sobre main


> **SEGON TALL POSTPUBLICACIÓ — main@1253b53091fbee6b62f107f80cffe83199d0d39b (#1008 UC-107 integració, 9 commits després de cbcb547).** Revalidat sobre aquest HEAD i **no** deduït del primer tall: el manifest PAY ha canviat de blob a `a0317b3b3f541e8156ffa9c06f938b5543d73bbb` però segueix amb **857 sifFiles** i sense les **mateixes vuit peces** de retirada; els creadors GRUP `23f019d...` i PACK `fd3acea...` són blobs idèntics a la primera revisió i els dos hooks continuen absents. Per tant el resultat estàtic UC-112 **3 PASS / 10 FAIL persisteix sobre aquest segon SHA**. La inscripció WEB sí ha avançat a `web/ajax/enviarInscripcio.php` blob `1ed5040aa695d1c281ead8975a10d17ba2aa89f5`; el blob `bdf5e...` de la matriu posterior queda explícitament com a **foto anterior, SUPERADA PER aquest tall** per a aquest fitxer. No s'ha substituït ni fusionat cap font WEB; l'E2E UC106/107 no es reexecuta. La PR UC-112 continua amb base original immutable cbcb547 per preservar el contrast; la diferència amb el nou main és d'una integració d'un altre front, sense modificar els quatre fitxers d'aquesta PR.


**Tall immutable:** 16/10/2026, `main@cbcb547c31967f43592a79a1cb36bfa18f8e5565`, després del merge #862. **UC-112 PARCIAL / NO-GO d'entorn.** Les afirmacions històriques queden **SUPERADES PER aquest dossier** únicament quan diuen que #993, #998, #1001, #962 o #862 encara eren branques no integrades als dossiers 22/23/24/26. No substitueix les decisions aprovades, els proves ni el seu historial.

## Fonts consultades i decisions

- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`, README d'arrel, documentació i SIF, plantilla de PR i README de tests.
- Registre de decisions `d10891ff1df42758fd5ae174dfcb5ea90a753da7`, protocol DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01..06.
- [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md): nou intent només després de comprovació bancària **definitiva d'ordre tancada sense càrrec**, referència, hash d'evidència privada, data UTC i actor. No inferir impagament del silenci del callback.
- DEC-UC106-2026-10-16-01: matrícula ID/IDPAG persistent encara que no es pagui; UC-115 PAUSADA. El venciment del TPV no crea una baixa automàtica, factura o alliberament/reserva de plaça.
- Receptors múltiples fiscals, assumpció escolar i noves obligacions legals segueixen els fronts respectius, sense GO fiscal automàtic d'aquest dossier.

## Estat integrat, en branca i dependències

| Peça | Estat al SHA de main | Blob / procedència |
| --- | --- | --- |
| Caducitat UTC CURS/USOC, DS_ORDER literal, moneda/terminal | **JA INTEGRAT** (#981/#984) | `sif/src/Service/RedsysPaymentIntentService.php` `4c6af7971804e6a61b8742a035d6cc7db5e5b02a` |
| Reús estricte GRUP i PACK (diferent de retirar/verificar) | **JA INTEGRAT** (#981 i posteriors) | GRUP `23f019d41060a96517bb6ef98cc5192047c6617b`; PACK `fd3acea2b09ab81a5836b5e419685b688381cb32` |
| Motor i repositori de retirada, CLI privades i DDL additiva | **JA INTEGRAT** (#1001), DDL **NO EXECUTADA** | `VerifiedIntentRetirementService.php` `6e2ca59e8f9e8cc1ae9a2f76de3ae591a954f988`; `RedsysPaymentIntentRepository.php` `735edecb4cd2247693c1fd6e1a6786937d054204` |
| Lector signat CURS/USOC, conflicte/quarantena | **JA INTEGRAT** (#993/#998/#1001) | `RedsysCoursePaymentStatusService.php` `eb6c9b1e026c8592686b0b07f5cf101bdb2359b6` |
| Bridge del worker/resultat fiscal | **JA INTEGRAT** (#962) | `SharedReceiptWorkerBridge.php` `372d83d28ca4d642f71b93898dc75a066ced5b85` |
| Outbox GRUP i contacte preflight | **JA INTEGRAT** (#862) | merge `cbcb547c31967f43592a79a1cb36bfa18f8e5565`; SMTP real no acreditat |
| Reconnexió GRUP amb exclusió d'intents retirats | **PENDENT DE PROMOCIÓ**; no a main | #852 oberta `f2f4227942982356e3f63481d3d7e1eee382c88d`; #976 oberta `b10b22b6b40cc185760ac214c1a9b15a5d0c6bb0` |
| Reconnexió PACK fraccionat amb exclusió duradora | **PENDENT DE PROMOCIÓ**; no a main | #856 oberta `b60bcc7e8040c741872f428c2a6f050d4156f3a3` |
| Declaració de les peces UC-112 al paquet PAY | **PENDENT DE RECONCILIACIÓ**; #976 propietària | `sif/config/pay-domain-deployment.json` `71b839f00284cfea5b8bfb0c4879950e80cae7e1` |

#935 tancada sense merge (**SUPERADA PER #981**); #960 tancada sense merge (**SUPERADA PER #984**). #875, #900 i #838 ja fusionades. #955 és propietària del README UC-063 (intocat). #841 sobre el consumer SMTP consta tancada **sense merge**: no pressuposem que la notificació final estigui desplegada. No fusionar globalment #852 ni #856 només per importar aquests dos hunks.

## Recorregut real, persistència, errors i recuperació

1. **Entrada WEB:** `web/ajax/enviarInscripcio.php` conserva matrícula ID/IDPAG, `web/pagina_efectuar_pagament_automatic.php` revalida token, confirmació fiscal i callback, i `web/SifRedsysCourseIntentClient.php` signa HMAC. Una matrícula no es recrea per generar una intenció nova. Els accessos addicionals de secretaria i portal són contractes d'UC-106.
2. **Entrada PAY/SIF:** `sif/public/api/redsys/course-intent.php`, `group-intent.php` i `intents/create.php` autentiquen el canal. Els stagers congelen import, descomptes i fiscalitat en `commercial_operation`, `commercial_operation_line` i parts; `redsys_payment_intent` custodia `DS_ORDER`, quantitat exacta, EUR, terminal, origen, `SNAPSHOT_JSON` i `EXPIRES_AT`. No confondre congelació de dades amb plaça reservada universalment.
3. **Reús pre-TPV:** el creador només retorna una intenció encara PENDING amb dades idèntiques, rellotge UTC vàlid i ordre literal. Ordre diferent, dates malformades/caducades o contingut fiscal divergent deriven a conflicte, mai pròrroga o mutació retroactiva de snapshot. La relectura de cursa SQL 1062 comprova el guanyador.
4. **Callback bancari:** `sif/public/api/redsys/callback.php` valida signatura i arxiva el journal `redsys_signed_callback_evidence`; `RedsysCallbackService` consulta intenció i persisteix notificació/cua. Una autorització tardana, una intenció no PENDING o evidència contradictòria es quarantena/revisa, no es liquida automàticament. Un KO coherent no es converteix en cobrament.
5. **Consum:** `RedsysCallbackWorker` necessita claim, lock i custòdia coherent abans del processador. La liquidació fiscal/econòmica corresponent passa per `InvoiceService`, `payment_transaction`, `payment_allocation`, `factura`, documentació i `notification_outbox`; el bridge compartit controla la projecció fiscal. Un callback vàlid no prova per si sol ni factura, ni plaça, ni correu.
6. **Consulta d'estat:** `sif/public/api/redsys/course-status.php` → `RedsysCoursePaymentStatusService`. Identitat de canal/IDPAG aliena no exposa rebuts; quarantenes/múltiples rebuts/custòdia incoherent retornen REVIEW sense UUID com a èxit. Error SQL no es degrada a PENDING; `EXPIRES_AT=null` històric no inventa venciment, data explícita invàlida es revisa.
7. **Retirada verificada:** CLI **privades** `sif/scripts/retire-verified-course-intent.php` i `retire-verified-shared-intent.php`, preview per defecte, `--apply` **NO EXECUTAT**. `VerifiedIntentRetirementService` comprova prova real de banc, durabilitat, InnoDB, ordre i saldo congelats, locks d'operació i ordre, absència de callback/journal/claim/job/CHARGE i factures prèvies coherents. Dins de la transacció crea `redsys_verified_intent_retirement`, posa l'intent antic a CANCELLED i allibera només el punter admissible; preserva matrícula, factures i assignacions. Errors fan rollback. La nova ordre passa pels creadors habituals, on apareixen els dos pendents GRUP/PACK.
8. **Reconciliació, no renovació:** si hi ha cobrament, signatura, notificació, cua, factura inconsistent, saldo divergent o ordre concurrent, cal investigació/conciliació humana; no tornar a cobrar, emetre F1 o enviar el mateix rebut per automatismes.

Migració `sif/database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql` blob `27ad8e1933a08df99e26fd48013061e629dc9437` preparada **però no executada**. Cap nou DDL, flag, configuració efectiva, pagament, desplegament ni FTP. La migració històrica WEB del dump 13/10 no es declara absent a partir de notes del dia 11; la sincronització posterior és una dependència diferenciada.

## Defectes estàtics al main i proves d'acceptació pels seus propietaris

**UC112-C01 GRUP (fitxer propietat #852 i #976).** El creador de main crida `findUnnotifiedBySource($sifDb, 'GRUP', $eventSourceId)` sense quart argument `true` i no exclou retirades verificades. #852 ja conté el hunk `..., $eventSourceId, true`, però és anterior a #862 i #976 també edita el creador. Cal preservar preflight d'escola, UTC, outbox i avisos en una sola reconciliació. Prova: primer rebut/fracció, evidència bancària definitiva, reentrada amb DS_ORDER nova, sense duplicar factura/outbox; MySQL posterior.

**UC112-C02 PACK (fitxer propietat #856).** El ram fraccionat de `RedsysPackPaymentIntentService.php` fa `SELECT i.* ... n.ID IS NULL ... FOR UPDATE`, que inclou ordres CANCELLED retirades vàlidament. #856 conté el nou `findUnnotifiedBySource($db, 'PACK', (string)$packId, true, $idpag, true)`; comparar i promoure sense perdre guards fiscals/multireceptor. Prova: mateix PACK+IDPAG, retirada d'intent sense notificació, reobertura estricta, saldo/assignacions anteriors intactes, concurrència real.

**UC112-C03 manifest (propietat #976).** `sif/config/pay-domain-deployment.json` és JSON vàlid i conté 857 `sifFiles` al tall, però **no enumera vuit peces UC112 integrades**: `src/Service/VerifiedIntentRetirementService.php`, `VerifiedCourseIntentRetirementService.php`, `VerifiedSharedIntentRetirementService.php`, `VerifiedSharedIntentRetirementPolicy.php`; `scripts/lib/verified-intent-retirement-cli.php`, `scripts/retire-verified-course-intent.php`, `scripts/retire-verified-shared-intent.php` i `database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql`. Incloure-les al paquet no n'executa la migració. #976 ha de reconciliar també qualsevol altra entrada PAY necessària sense substituir tota la llista amb una còpia antiga.

Aquests tres problemes tenen ara un **test nou de contracte de només lectura** a `sif/tests/run-uc112-main-consolidation-contract.php`. Manté FAIL visibles fins al treball dels propietaris; **no s'afegeix al CI bloquejant** ni toca els seus fitxers.

## Contrast de procedència canònic / codi-drive / original

| Fitxer | Blobs del tall (main / codi-drive / original) | Classificació |
| --- | --- | --- |
| `web/realitzaPagamentAutomatic.php` | `25dec43354acb7d369650c93e8800129b2ee87d4` / `ac648c72925675afa451a1c80a940a9ce0329171` / `16400aaf2cd450391629a27af55cbbd1011a5bed` | **ADAPTAT**. Firma/cutover i helper PAY, amb via legacy sota controls, que no es reactiva fiscalment |
| `web/ajax/enviarInscripcio.php` | `bdf5e99a683c0d89a1effe1ff4e4435807e0b052` / `8bbb14c764ca4e576ef5da61812e7a3775a5c970` / `2c730d9193ff36b698d341e329a8f77273e3f089` | **ADAPTAT**. Validadors de preu i DEV i matrícula persistent; no copiar en bloc origen |
| Nucli SIF d'intent, callback, lector i motor de retirada | Blobs verificats a la matriu anterior; sense equivalent legacy fiable 1:1 | **JA CONSOLIDAT parcialment** |
| Hunk del creador GRUP, hunk PACK i manifest | PR #852/#856/#976 | **PENDENT DE PROMOCIÓ**, sense tercera implementació |
| Reserva universal/TTL de matrícula | DEC-UC106, UC-115 PAUSADA | **NO IMPLEMENTAR SENSE DECISIÓ** |

La divergència de codi-drive/original no és automàticament un error. Ni `codi-drive/` ni `original/` s'han modificat, ni s'han recuperat escriptures antigues de `factures`.

## Resultats per tipus de prova

**Revisió estàtica executada contra contingut GitHub del SHA exacte:** JSON/`sifFiles` PASS; guard de retirada durable al repositori PASS; lectura de journal a status PASS; **8 FAIL** per les entrades de manifest, **1 FAIL GRUP** i **1 FAIL PACK** = **3 PASS / 10 FAIL**. És verificació de text i cablejat, no execució dels serveis.

**Executat localment sobre el checker nou:** PHP 8.4.24 `php -l` PASS; proves de funcionament del detector amb fixtures **sintètics**: 13 PASS / 0 FAIL quan tots els contracts són presents i 3 PASS / 10 FAIL amb els deu defectes simulats. **No** són la base de dades, els scripts originals complets, ni una execució PHP del checkout autenticat. Les 525/372/81 execucions de les suites UC112/UC063/UC106 i les 11 proves outbox es conserven com a **evidència històrica dels seus commits** #993/#1001/#862, no reexecutades en aquest tall.

**NO EXECUTAT / ajornat expressament al final del desenvolupament:** CLI de contracte contra checkout complet, suites unitàries/integració de main, MySQL 8 de dues sessions i rollback, `--apply`, banc/signatura real, HTTP/HMAC, Redsys tardà/conflictiu, worker complet, postcommit/replay, cobertura fiscal i fraccions, SMTP/PDF/QR/AEAT, package builder i DEV/PRE/PROD. No es modifica cap flag ni DDL.

**Criteri abans de declarar UC-112 acabada:** connectar els hunks dels owners, qualificar paquet PAY, preservar #862/#962, demostrar banc/BDD/CHECKOUT/worker/reintents amb dades controlades i verificar fiscalitat segons variant. Aquest dossier i la PR de proves/documents **no** equivalen a GO ni desplegament.


### Contraprova en els HEAD exactes de les candidates obertes (16/10)

**#852@f2f4227942982356e3f63481d3d7e1eee382c88d:** el blob GRUP `45a215cb917d065950233d4fdba1d746c4129827` **SÍ** passa el patró estructural d'exclusió verificada. **#976@b10b22b6b40cc185760ac214c1a9b15a5d0c6bb0:** el seu blob GRUP `66e4c3e2f68c618e268214ae3f27e08960cb5423` **NO** conserva aquest argument; per tant no n'hi ha prou amb fusionar #976 per acreditar la reconnexió. La seva versió del manifest (blob `fddca6ce22f46de94861a63626bdbde157ec5d98`, **858 sifFiles**) **TAMBÉ** continua sense els mateixos 8 fitxers de retirada. **#856@b60bcc7e8040c741872f428c2a6f050d4156f3a3:** el blob PACK `93f639787d299f549f96533ba01f49c276f9687f` **SÍ** incorpora el lookup amb exclusió, IDPAG i FOR UPDATE. Aquestes lectures són estàtiques dels HEAD exactes; cal reconciliar canvis concurrents sense promoure #852/#856 íntegres ni substituir manifest amb versió antiga. Ni PASS d'hunk ni PR oberta acrediten MySQL o E2E.

**Evidència estructurada reproduïble:** [gates exactes dels dos main i HEAD de propietaris](../../05-proves-i-evidencies/UC-112/2026-10-16-main-postmerge-gates-readonly.json). Inclou 13 controls, 3 PASS/10 FAIL, SHA, proves sintètiques i NO EXECUTAT de manera explícita.


## Continuació de la implementació, 16/10/2026 · rere l'auditoria inicial

**Main tornat a consultar:** `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`; el manifest main blob `c1d4e4d2e8cdb4696edaf2f9117a37e2e5d70082` continua amb les vuit omissions, i els dos blobs de creador `23f019d...` i `fd3acea...` no incorporen els hooks. Aquesta és una **manca d'integració**, no de codi completament absent de tot el projecte.

**Els propietaris SÍ han implementat els tres deltes a les seves PR actualitzades:**

- #976 HEAD `37a32e004d44e8244a3d9d1f0ac8b2d44a6e1b1f`, creador GRUP blob `f0544aa21b98f279f05f8472f1892d33abbb9596` amb exclusió de retirada `true`, i manifest PAY blob `7834898f0cffdb6eb969fd3b375addb4180ac0e6` amb **879 sifFiles, cap de les vuit omissions**. Ja incorpora la reconciliació de l'hunk que abans es perdia.
- #856 HEAD `20d6c19006d14aaa048c3996a0fc064a2e4fab66`, creador PACK blob `93f639787d299f549f96533ba01f49c276f9687f` amb lookup de retirades, IDPAG i `FOR UPDATE`.
- Les proves de propietari **ja existeixen**: `sif/tests/run-uc112-grup-release-owner-no-db.php` en #976 (blob `bb21b1fec1049d0e68ffa5f10ab2fc0c93a20c24`) i `sif/tests/run-uc112-pack-retirement-owner-no-db.php` en #856 (blob `6255814a1132e6254a4cd650ce54fce8b280249f`). No se n'ha creat una tercera versió.

**Verificació PHP local disponible a l'espai de treball:** executats els dos runners de propietari sobre *còpies locals de candidat*, no contra el HEAD remot complet autenticat: GRUP/manifest **19 PASS / 0 FAIL**; PACK **7 PASS / 0 FAIL**; lint dels dos scripts i de les dues classes PHP locals PASS. Els SHA dels dos **runners** coincideixen exactament amb els blobs publicats; les còpies locals de les **classes i manifest** no coincideixen amb els blobs dels HEAD remots actuals, per tant **aquests 26 PASS no es poden atribuir als HEAD #976/#856**. La verificació dels deltes sobre aquests HEAD és inspecció estàtica dels seus blobs, no un E2E ni una suite de servei. El runner general `run-uc112-main-consolidation-contract.php` llançat en un checkout parcial de fixtures retorna 0/13 com és esperable per falta de fonts, i **no serveix com a resultat de main**; els 3/10 són controls estàtics fets amb les fonts exactes de GitHub.

**Superació precisa:** els pendents UC112-C01/C02/C03 marcats en seccions antigues com «codi no implementat» queden **SUPERATS PER els HEAD propietaris anteriors**: ara són **PENDENTS DE CONSOLIDACIÓ A MAIN**, no de creació d'una quarta implementació. No es fusionen les branques sense autorització. La resta de proves de banc, MySQL, HTTP, worker, SMTP i fiscalitat d'entorn continua diferida a la fase de proves.


## Continuació de codi després del diagnòstic · UC-112 lock reread (16/10/2026)

El **main@23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c** manté el motor de retirada, però presenta un quart gap de la UC-112: en `VerifiedIntentRetirementService` la comparació entre la lectura inicial de l'intent i la relectura `FOR UPDATE` no exigeix que **CURS/USOC** conservin el mateix `SNAPSHOT_JSON`, import, divisa, terminal i venciment. El reús per GRUP/PACK comparava `SNAPSHOT_JSON`, però no els quatre camps monetaris/temporals independents. Canviar algun d'aquests termes entre lectures podria autoritzar una retirada sobre un contracte alterat.

**IMPLEMENTACIÓ REAL al front propietari [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976)**: commit `794921c1004fd52f14c2173a58fe0a6e8755f805`, blob `1291051247c9b20071f73ee63aa9ef7917164d20`. La relectura compara els **cinc termes inalterables** en tots quatre canals, abans del ledger, de CANCELLED i del vincle comercial. No s'ha creat una altra edició d'aquest servei a #1010. Les suites originals, recuperades a #976 i ampliades, tenen **32 mètodes de curs** i **27 de GRUP/PACK**, inclosa una carrera de mutació per camp sota dobles PDO; el workflow nou cobreix PHP 8.2/8.4 i tres zones.

**Resultats correctament separats:** comparador PHP 8.4.24 **sintètic** 40 PASS/0 FAIL i lint PASS; **NO EXECUTAT sobre el HEAD original complet** per indisponibilitat de runner. [Actions `38922052057`](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38922052057) indica failure en els dos jobs amb `steps=null` i `logs=null` — **CI_BLOCKED, no FAIL del servei**. MySQL, Redsys, worker, factura, SMTP, PDF, AEAT, DEV/PRE i banc real segueixen ajornats a proves finals.

**Actualització de la matriu read-only:** el resultat del primer tall **3 PASS / 10 FAIL** queda **SUPERAT PER aquesta extensió com a cobertura**; al main posterior hi ha **3 PASS / 11 FAIL** de 14 controls estructurals, perquè aquest guard està en #976, encara no a main. No significa 11 fallades de cobrament real. [Evidència estructurada actual](../../05-proves-i-evidencies/UC-112/2026-10-16-main-postmerge-gates-readonly.json). La #976 és una branca compartida amb altres fronts i molt desfasada respecte de main; cal reconciliació controlada, sense fer merge ni assumir integració. La #856 manté l'hunk PACK separat. **Codi del nou guard implementat en branca, no main; UC-112 global encara no tancada.**

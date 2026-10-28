# UC-090 — Descompte validat després de la compra

## 27/10/2026 · Conciliació i fiscalitat sense confondre diners amb factura

[Dossier 23 — conciliació F1, lot, pagador verificat i adaptador fiscal](23-conciliacio-fiscal-i-titularitat-verificada-2026-10-27.md): `LateDiscountPostpaymentEconomicReviewService` connecta la concessió i cobertura N:M congelada al calculador econòmic de candidats; `LateDiscountChargeDeclaredPayerSource` recupera la declaració de pagador de l'intent DS_ORDER original i rebutja la substitució per punters de fraccions posteriors; `LateDiscountVerifiedReceiptPayerReader` reutilitza les fonts de titularitat bancària/proveïdor-comptable compartida; `LateDiscountFiscalRectificationHandoff` reutilitza **UC074 → UC005** per rectificar, només amb classificació humana verificable. Nova consulta HMAC `economic-review` d'Intranet amb imports candidats, sense acció de reembossament ni saldo.

**30/30 runners locals PASS, 573 comprovacions**, incloses **84 PASS dels quatre tests nous** (PDO i serveis simulats), 14 fonts/tall de fitxers publicats contrastats byte-a-byte amb GitHub. **P0-C/D/E continuen parcials:** el pagador extern verificat no és consentiment; manca classificació fiscal real per factura, re-fotografia posterior a la correcció, conciliació de multi-F1/PACK/GRUP, autenticació dels representants i executor canònic/outbox. **NO-GO**, cap DDL aplicada o desplegament.

## 27/10/2026 · Canal documental complet en branca i concessió comercial atòmica

[Dossier 22 — càrrega de justificants i concessió comercial](22-circuit-documental-i-concessio-atomica-2026-10-27.md): nou endpoint HMAC PAY/SIF amb accions de pujada privada, vinculació, descàrrega verificada i revisió humana; pantalla Intranet amb CSRF, rols independents i lliurament recent del document per sessió. Nou preflight de concessió des de preu autoritzat + prova revisada **sense escriptures** i acció `prepare-and-approve` amb preparació, concessió, cobertura i link d'intake en una única transacció.

**Proves locals:** 26 runners PHP, 489 afirmacions PASS / 0 FAIL, amb una selecció específica d'aquest increment de 125 PASS. Diverses suites fan servir PDO simulat i algunes dependències locals anteriors; **no equival a verificació d'entorn ni integració global**. Fonts modificades comprovades per SHA amb GitHub. SQL no aplicat, flags OFF, PR DRAFT/NO-GO. Continua pendent P0-B/C/D/E, històric no acumulable i retenció/purga/recuperació operativa dels fitxers.

## 27/10/2026 · Productor autenticat de preu postcobrament

[Dossier 21 — fixació del nou preu per expedient](21-productor-autoritzacio-preu-postcobrament-2026-10-27.md): servei LateDiscountPostpaymentPriceAuthorizationJournal, migració 000098 preparada i no aplicada, API signada de previsualització/autorització en PAY-DEV, pantalla de Secretaria i adaptador que llegeix aquest preu congelat des del preparador atòmic. Autorització UC090_AUTHORIZE_PRICE independent de la concessió final i reintents idempotents.

**100 comprovacions PHP locals superades, 0 errors** (79 sobre runners versionats i 21 sobre runner local encara no publicat); el servei de preu, la prova de permisos, el lector de F1 i el client HMAC s'han comprovat contra blobs GitHub exactes. Es rebutgen les normes que prohibeixen acumular descomptes mentre no hi hagi prova històrica suficient de la composició del preu original. El canal continua OFF; falta la revisió humana i vinculació del document privat, els casos complexos, la fiscalitat i l'execució del diner. **DRAFT / NO-GO global.**

## 27/10/2026 · Preparació atòmica i diagnòstic per Secretaria

[Dossier 20 — preparació del preu i del justificant més diagnòstic](20-preparacio-atomica-i-diagnostic-secretaria-2026-10-27.md) i [evidència de proves locals](../../05-proves-i-evidencies/UC-090/2026-10-27-preparacio-atomica-diagnostic.md): escriptor SIF que desa conjuntament el preu i el justificant privat a partir de dues fonts fiables independents; enllaç de preparació + concessió + cobertura dins una única transacció; acció HMAC de diagnòstic que mostra a Secretaria el primer requisit pendent sense mostrar preus ni documents.

**72 comprovacions locals superades**, de les quals 51 corresponen a tests ja versionats (incloses 16 de commit/rollback) i 21 a un test ampli que encara és només local. Els nous PHP i JS inspeccionats coincideixen per SHA amb GitHub. **La nova preparació no està connectada a cap font operativa de decisions humanes** i el journal no s'ha executat sobre MySQL real; manca tancar P0-A i P0-B/C/D/E. Flags OFF, DDL no aplicada, PR DRAFT/NO-GO.

## 27/10/2026 · Nou preu autoritzat, prova privada i concessió per Secretaria

[Dossier 19 — circuit comercial postcobrament](19-preu-aprovat-prova-privada-aprovacio-secretaria-2026-10-27.md) i [evidència local](../../05-proves-i-evidencies/UC-090/2026-10-27-aprovacio-comercial-endpoint-local.md): lector de preu nou lligat a F1 + norma i actor, verificació dels bytes del justificant amb el servei privat existent, data humana congelada per reintents, endpoint HMAC `preview/approve`, nova pantalla Intranet amb sessió/rol/CSRF i dues migracions preparades. **26 + 18 + 12 PASS exactes** en proves locals; 8 PASS addicionals de replay amb dependències preparatòries diferents del HEAD final; lints PHP/JS PASS.

**NO-GO global:** falta el productor/autoria autoritzada de preus aprovats i revisions privades, així com el tractament multipagador/multifactura, fiscal UC074/005, consentiment del pagador, executor i outbox. Cap migració aplicada ni endpoint activat.

## 27/10/2026 · Preu original de factura F1 simple

[Dossier 18 — preu original immutable](18-font-preu-original-f1-2026-10-27.md): nou reader de factura SIF F1 emesa, una línia INSCRIPCIO i relació ORIGIN, amb imports exactes i hash; rebutja factures compartides/multifactura, rectificació i dubtes de procedència. **21 PASS locals / 0 FAIL sobre blobs exactes**. No calcula la nova tarifa descomptada, ni certifica pagador, elegibilitat o fiscalitat. Manté NO-GO global.

## 27/10/2026 · Permís d'aprovació revocable i normes retroactives

[Dossier 17 — normes i drets per expedient](17-permisos-expedient-i-normes-retroactives-2026-10-27.md): nous readers SIF de rol + grant per cas i registre privat de norma comercial aprovada, integrats en el factory de decisió. 20 PASS + 11 PASS amb PDO simulat, 32 PASS a l'intake existent; 5 lints, fonts i tests verificats per SHA. La migració additiva 000095 està **preparada però no aplicada**, sense cap regla ni rol per defecte. **Falten fonts autoritatives de quote i prova privada, i no hi ha aprovació comercial operativa ni GO global**.

## 27/10/2026 · Política de concessió postcobrament

[Dossier 16 — validador comercial retroactiu i lector autenticat](16-politica-concessio-comercial-2026-10-27.md): classes noves `LateDiscountPostpaymentCommercialDecisionPolicy` i `LateDiscountPostpaymentVerifiedDecisionReader`, que exigeixen regla autoritzada, preu congelat, evidència privada i permís per expedient. Es conserva la frontera intake → concessió → fiscal → diners. **Les proves 46+16 PASS corresponen al prototip local, no als blobs nous de GitHub, que encara requereixen regressió exacta.** Productors autoritatius de regla/preu/prova pendents; sense GO, merge ni desplegament.

## 27/10/2026 · Unicitat entre fraccions i procedència de la concessió

[Dossier 15 — sol·licitud → concessió](15-procedencia-sollicitud-concessio-2026-10-27.md): una matrícula i un tipus de descompte tenen un únic origen comercial, independent del nombre de CHARGE; s'ha afegit una restricció SQL i un test de segona fracció (**32 PASS locals sobre l'intake**). Nous lectors/guards i taula de link 1:1 permeten associar de manera immutable una petició de Secretaria amb una concessió **aprovada per una font diferent i fiable**; no converteixen una petició en descompte aprovat. El test del nou enllaç està **versionat però encara no executat**. **P0-A continua parcial, PR #1295 DRAFT/NO-GO, migracions no aplicades.**

## 27/10/2026 · Tramitació de sol·licituds postcobrament des de Secretaria

[Dossier 14 — registre i recuperació de sol·licituds](14-intake-secretaria-postcobrament-2026-10-27.md) i [evidència exacta local](../../05-proves-i-evidencies/UC-090/2026-10-27-secretaria-intake-local.md): nou circuit **Intranet (sessió/rol/CSRF) → HMAC/HTTPS PAY-DEV → SIF CHARGE/atribucions → journal pendent**, amb SQL additiu preparat, reintent segur i consulta d'estat per UUID. **31 PASS SIF + 12 PASS client, 8 lints PHP i JS check**, sense MySQL/HTTP real.

**Abast completat en aquest lot:** alta i recuperació de sol·licitud `PENDING_COMMERCIAL_REVIEW`, no aprovació comercial ni factura, saldo o devolució. P0-A millora però **continua PENDENT** de productor d'aprovació amb norma/elegibilitat/retroactivitat, i P0-B/C/D/E continuen parcials o pendents. Flag DEV desactivat per defecte; migració `2026_10_27_000093_uc090_postpayment_request.sql` NO aplicada; PR DRAFT/NO-GO. No merge, FTP, AEAT, SMTP ni banca.

## Continuació addicional del 26/10/2026 — cobertura, diners exactes i ACK terminal

[Dossier 13 — pont SIF i resultat canònic](13-pont-conciliacio-i-resultat-canonic-2026-10-26.md): fix de cèntims exactes al servei de saldo canònic, nou adaptador d'evidència de lots SIF, coordinació al planificador i confirmació/recuperació immutable del resultat **ja efectuat**. Nova migració UC090 `2026_10_26_000092_uc090_canonical_outcome.sql` preparada però no aplicada. Nou codi i runners versionats; **no s'han reexecutat els tests nous en aquesta continuació**. El flux encara no és executable de punta a punta perquè resten productor de concessió, canal pagador, fiscal UC074/UC005 i executor/outbox. **PR #1295 continua DRAFT / NO-GO**.

## Continuació de desenvolupament — 26/10/2026, previsualització N:M

[**Dossier 12 — multipagador i multifracció**](12-preview-multipagador-multifraccio-2026-10-26.md): nou `LateDiscountMultiPayerSettlementPreview` integrat com a entrada de lectura de `LateDiscountUseCasePlanner::afterPaymentWithFundLots()`. Conserva els diferents `UUID_PAYMENT` per línia i no inventa quina part correspon a cada pagador si una línia té pagadors diferents. 34 comprovacions locals PASS i 3 lints, amb rutes reals i hashes exactes a l'[evidència](../../05-proves-i-evidencies/UC-090/2026-10-26-preview-multipagador-offline.md). **Només candidata, sense font autoritativa completa, sense pagador verificat, correcció fiscal ni execució.** La UC-090 segueix **DRAFT / NO-GO**.

## Actualització de codi i proves — 26/10/2026

[Reconciliació concurrent de main, dossier 12](12-reconciliacio-main-concurrent-2026-10-26.md): incorporat `main` `cf062bcf` dins la branca DRAFT; preservats els dos blocs del registre de decisions i els blobs exactes de codi i proves UC090. La PR continua sense fusionar a main.

[Dossier 11: expedient multipagament i origen del pagador](11-expedient-multipagament-i-origen-pagador-2026-10-26.md). Corregit el rebuig incorrecte de segones fraccions online; PACK/GRUP reutilitza el resolver de pagador declarat del checkout. Afegida persistència immutable de la cobertura SIF de l'expedient (factures, cobraments, rectificacions, reversions, procedència i consum de saldos), amb relectura que detecta canvis sense substituir l'històric. Connexió als journals/readers existents, no un nou executor de diners.

**Prova nativa del lot actual: 22/22 runners, 711 PASS / 0 FAIL, 41/41 lints PHP, sense warnings.** [Evidència, abast i blobs](../../05-proves-i-evidencies/UC-090/2026-10-26-cobertura-persistent-i-fraccions.md). Els resultats anteriors que consten sota aquest apartat són fotografies històriques: les noves execucions superen les mencions de runners encara no executats, sense convertir-les en MySQL/E2E ni en comprovació d'entorn.

**Continua pendent de codi:** productor autenticat de concessió, guards als emissors WEB/PAY, conciliació liquidable i selecció dels lots del titular, correcció fiscal, resposta real del client i executor/terminal/outbox. **PR #1295 DRAFT; no integrada a main ni desplegada.**

**DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01 ACORDADA:** el descompte sol·licitat durant la compra ha d'estar resolt abans de facilitar l'enllaç de pagament. Si se n'aprova excepcionalment un després de cobrar, cal conciliar les quantitats i oferir **al pagador legítim** la possibilitat d'escollir entre devolució i saldo a favor, mai per defecte. [Decisió versionada](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md).

**Estat de desenvolupament:** PENDENT de la integració funcional. Aquesta PR conté **diversos components SIF en branca**: càlcul per línia, política d'elecció, conciliació i lectors WEB/SIF/pagador, control de cobraments compartits, expedient d'aprovació comercial postcobrament i journals preparatoris. Cap d'ells autoritza una resolució econòmica per si sol. **Els lectors WEB/SIF s'orquestren des de serveis interns; la nova inspecció amb lock canònic escriu coordinació a `enrollment_payment_flow_lock`. No hi ha HTTP/experiència de client o Secretaria, ni connexió amb l'executor fiscal o de diners.**

- [Regressions postreconciliació i cobertura N:M, 26/10](../../05-proves-i-evidencies/UC-090/2026-10-26-regressions-all-payment-coverage.md): verificació d'evidències privades, tipus d'assignació, diversos CHARGE/factures, refund/crèdit anterior i fonts no relacionades; **265 PASS locals / 13 lints PASS**, sense superàvit verificat ni E2E.
- [Reconciliació de main i matriu de completitud, 26/10](10-reconciliacio-main-i-matriu-buits-2026-10-26.md): merge de main dins la PR draft, 60 blobs additius preservats i registre UC090/UC130 reconciliat; 14 trams auditats, manques P0-A..E i proves posteriors separades. **No existeix wiring WEB/INTRANET/PAY HTTP ni executor complet.**
- [Expedient d'aprovació comercial postcobrament, 26/10](09-expedient-aprovacio-tardana-2026-10-26.md): nou journal, lector i pont de cobrament compartit WEB/IDPAG–SIF de l'aprovació tardana vinculats a CHARGE confirmat, regla, prova privada i verificació SHA-256, sempre PENDING_FISCAL_REVIEW; **no** és el projector prepagament UC-116 ni un dret a reemborsament. [134 PASS PDO simulat/purs i 6 lints PASS](../../05-proves-i-evidencies/UC-090/2026-10-26-aprovacio-postcobrament-offline.md), SQL només preparat.
- [Procedència del pagador comercial, 26/10](08-procedencia-pagador-comercial-2026-10-26.md): registre PAYER, enllaç, operació i CHARGE confirmat; vinculat a la consulta GRUP/PACK, sense inferir titular bancari ni autoritzar diners. [Proves exactes PHP: 51 PASS / 4 lint PASS](../../05-proves-i-evidencies/UC-090/2026-10-26-pagador-comercial-offline.md).
- [Abast global del cobrament compartit, 25/10](07-assignacio-global-pagament-2026-10-25.md): comprovació SIF de totes les atribucions de cada `UUID_PAYMENT` i contrast amb la família `IDPAG` de WEB. [67 PASS històrics **no reproduïbles des dels runners originals**; 3 paths corregits, reexecució pendent](../../05-proves-i-evidencies/UC-090/2026-10-25-payment-global-scope-offline.md). **No acredita pagador ni superàvit disponible.**
- [Linatge econòmic de fons per inscripció](06-linatge-fons-i-pont-sif-2026-10-24.md): validació de càrrecs confirmats, reversions, crèdits i sortides registrades al SIF sense inferir un dret a devolució. [17 comprovacions estàtiques PASS; nous runners PHP NO EXECUTATS](../../05-proves-i-evidencies/UC-090/2026-10-24-linatge-fons-static.md).
- [Lector comercial WEB i pont WEB/SIF](05-lector-web-pont-sif-2026-10-24.md): contrast d'inscripcions i projecció documental UC-116 amb evidència de factura SIF, **sense** establir saldo o pagador. [Revisió estàtica 16/16 PASS; tests PHP nous NO EXECUTATS](../../05-proves-i-evidencies/UC-090/2026-10-24-web-sif-binding-static.md).
- [Lector SIF per inscripció](04-lector-ledger-sif-2026-10-24.md): consultes SQL preparades amb `FOR UPDATE` a `factura_linia`, `fact_rels`, moviments per inscripció i assignacions de pagament; **25 PASS** de contracte amb PDO simulat, cap pagador/saldo inferit. [Evidència](../../05-proves-i-evidencies/UC-090/2026-10-24-ledger-sif-reader-offline.md).
- [Auditoria inicial i addenda 24/10](01-auditoria-consolidacio-2026-10-24.md): SHA, procedència, recorregut actual i recuperació, sense donar per executables els dissenys antics.
- [Continuació de codi i límits](02-continuacio-conciliacio-eleccio-2026-10-24.md): funcionalitat nova, camps/estats del journal, locks i dependències, proves i pendents reals.
- [Consentiment, prepagament, prova i bloquejos](03-consent-prepagament-i-estat-2026-10-24.md): SHA dels components nous, proves realment executades, dependències #1296 i manques de contracte.
- [Prova inicial del càlcul de diferències](../../05-proves-i-evidencies/UC-090/2026-10-24-preview-pure.md): 21 PASS del primer lot.
- [Barrera de confirmació del pagador](../../05-proves-i-evidencies/UC-090/2026-10-24-choice-policy-pure.md): 18 PASS del segon lot.
- [Conciliació + journal](../../05-proves-i-evidencies/UC-090/2026-10-24-settlement-journal-offline.md): 26 PASS aritmètics + 25 PASS sobre PDO simulat, amb SHA exactes.

**Tres DDL només preparats**: `2026_10_24_000090_uc090_late_discount_customer_choice.sql`, `2026_10_26_000090_uc090_postpay_commercial_approval.sql` i `2026_10_26_000091_uc090_postpay_coverage.sql`, tots sota `sif/database/migrations/` i no aplicats en cap base de dades. Sense merge, FTP, flags, SMTP o trasllats de diners. No acreditar MySQL real o idempotència concurrent amb una prova PDO simulada.

**Dependència propietària:** UC-074 té la PR #1296, que no s'ha duplicat aquí. UC-019/020/116, UC-014/112, UC-015/016 i UC-028/029/105 mantenen els seus propis serveis/controls.

La UC-090 segueix **NO-GO** fins que s'hagin implementat el lector autoritatiu de WEB/SIF amb pagador i assignacions reals, autorització real de la resposta del client, classificació fiscal, execució de devolució/saldo i recuperació/notificacions. Proves d'entorn expressament posteriors.

**Històric conservat, no promogut com a vigent:** documentacio-pendent-validacio/06-fitxes-funcionals/uc-090.md i documentacio-pendent-validacio/07-uml-integrat/uc-090-descompte-validat-despres-compra.md.

**Verificació posterior del pont WEB–SIF:** 23/23 PASS PHP amb blobs exactes i 2 lints PHP PASS; el test amb PDO simulat del lector WEB encara NO EXECUTAT. [Evidència actualitzada](../../05-proves-i-evidencies/UC-090/2026-10-24-web-sif-binding-static.md).

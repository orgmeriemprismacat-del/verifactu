# UC-020b — Aplicar descompte sensible: auditoria i consolidació acotada

> **17/11/2026 · Fraccionament amb descompte documental aprovat funcionalment:** [decisió](../../../00-control/01-governanca/DEC-UC020B-FRACCIONAMENT-2026-11-17-01.md), [incident i proposta](77-fraccionament-documental-409-proposta-2026-11-16.md), PR [#1890](https://github.com/orgmeriemprismacat-del/verifactu/pull/1890). `pagFrac=yes` es registra com a preferència sense pagament ni factura fins a validació UC116. Proves E2E/hosting i desplegament encara no acreditats.

> **12/11/2026 · Correcció del 403/503 en aportar el justificant:** [dossier 76](76-custodia-accio-config-scope-2026-11-12.md). La configuració compartida sobreescrivia l’acció `submit` i el controlador executava `preview`. Àmbit de configuració aïllat, grants preservats i regressió reproduïda abans/corregida després. Implementat i provat localment; Meriem autoritza expressament integrar la [PR #1718](https://github.com/orgmeriemprismacat-del/verifactu/pull/1718), on es registra l’execució i el SHA efectius. Desplegament i comprovació real pendents.

> **03/11/2026 · Document acreditatiu des del formulari, vinculat a INSCRIPCIO:** [dossier 68](68-ingres-documental-segur-matricula-2026-11-03.md) i [decisió](../../../00-control/01-governanca/DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01.md). Codi candidat a la branca `uc020b-proof-on-original-operation-20261103` per pujar PDF/JPG/PNG tipus 5–8 amb token de matrícula original, signatura HMAC, expedient PENDING en l'operació SIF INSCRIPCIO (sense UC116_DOC nou), grant temporal només `SUBMIT_EVIDENCE` i custòdia privada UC116. Es preserven els permisos de Secretaria i la barrera de pagament. **Encara no operatiu: flags OFF, grants reals, MySQL/HTTP/FTP i prova global pendents.**

> **02/11/2026 · Catàleg únic i custòdia no simulada (branca `uc020b-integracio-dev-20261102`):** les categories 5–8 per defecte utilitzen l'abast `TOTS` de la tarifa autoritativa WEB, sense segon JSON de productes obligatori. L'actor de *staging* WEB→SIF és fix i signat; SIF continua exigint rols/flags/classificació explícits. El formulari no demana un justificant que no pot custodiar i la resposta declara `evidenceStored=false` i `reviewCaseCreated=false`. **Aquesta PR NO implementa ni habilita la pujada del justificant provisional, el grant de cas ni el GO del cobrament**; cal el pont d'UC116/UC020b autoritzat, proves MySQL/HMAC/storage/HTTP i permisos de Secretaria. [Decisió tècnica](../../../00-control/01-governanca/DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01.md) · [dossier de codi i proves](67-cataleg-unificat-i-estat-custodia-2026-11-02.md).

**26/10/2026 · [Integració revisada i autoritzada explícitament](66-integracio-main-autoritzada-2026-10-26.md)**, PR #1317. Main entrant `46da43261…`, codi combinat provat `e4bc667a6…`; 46 documentals, 16 integració, 12 UC116, 7 addicionals, 27 Node, 5 UC013/074, auditoria43/entrypoints66 i 187 lints PASS. La nova instrucció explícita «revisa si es pot integrar la pr amb el main i si es pot integra-la» supera el bloqueig anterior per manca de confirmació. L’execució efectiva i el SHA de fusió es verifiquen a la PR; les notes datades de branca inferiors són històriques. Proves d’entorn, DDL, flags i desplegament continuen separats.

**26/10/2026 · estat vigent de consolidació, [dossier 65](65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md):** provider canònic de sis hooks i lliurament UC020b pel worker existent completats al codi `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`, sobre `main@33f16191…`, PR #1317. Barrera central a banc/factura/pagament/fons; línia pública neutra del descompte. **46/46 runners documentals (provider 117), 16/16 integració (preview66), 12/12 UC116 (359), 7/7 regressions addicionals, 27/27 Node i 110/110 lints PASS.** Manifest PAY 1121 paths presents; totes les entrades de main preservades. Dels 49 paths protegits, 36 idèntics i 13 adaptats amb traça. **Desenvolupament complet en branca dins l’abast aprovat; integració a main, dades antigues i verificació d’entorn separades i pendents.** Cap DDL, flag operativa, grant real, SMTP, purga real, FTP o desplegament. Les afirmacions datades inferiors que deixaven provider/lliurament sense codi queden SUPERADES PARCIALMENT PER aquest dossier; les altres notes conserven exclusivament el seu SHA.

**26/10/2026 · correcció expressa de la responsable:** [validació sense reacceptació, IDPAG i retenció](64-validacio-sense-reacceptacio-idpag-retencio-2026-10-26.md), codi `3b7cef6d9dc2a0f739ac882c1b6697d889148bb2`. **SUPERADES PER -03** les exigències de consentiment de preu/emissor, les altes noves IDPAG=0 i el final de mes pendent dels apunts següents. Matrícula amb IDPAG canònic, denegació amb AP/ordinària sense acceptació addicional, concessions/revocacions de la responsable i eliminació sempre als tres mesos (dia homòleg o últim del mes). Checkout qualifica la procedència real; AP usa la projecció de revisió, també sota lock; recuperació després d’eliminació verificada. **44/44 runners documentals, 16/16 integració (preview66), 12/12 UC116, 27/27 Node, 65/65 lints PASS.** No s’ha fet merge, DDL, activació ni desplegament. El provider de sis callbacks i la connexió de lliurament del correu UC020b encara són treball tècnic pendent, separat de les proves d’entorn; no es declara tancada la UC.

**Notes datades següents: històric per SHA.** Les mencions de consentiment, grants per decidir, IDPAG=0, retenció/final de mes o provisional→checkout pendents queden superades en l’abast precís del dossier 64; no es donen per resoltes les connexions tècniques que el mateix dossier enumera.

**26/10/2026 · connexions de binder i outbox completades:** [dossier 63](63-binder-i-outbox-connectats-2026-10-26.md), codi `f85d80836d25b4a06f1bab4bf00c5b2cae9683e2`. Secretaria pot invocar el binder existent amb grant propi abans del preview; l'endpoint compon l'outbox existent només per a l'acció de notificació autoritzada i amb política privada explícita. **43/43 runners documentals**, fàbrica/serveis reals **59/59** amb PDO simulat, **27/27 Node**, UI **46/46**, lint **15/15**. SUPERADA PARCIALMENT la manca de connexió HTTP de l'outbox i del binder, sense donar per aprovats provider/emissor, grants o plantilla. Retenció UC116: tres mesos ja acordats; només final de mes/excepcions/detall de prova continuen oberts. Contracte provisional→checkout i validació d'entorn pendents; sense merge a main, DDL, flags o desplegament.

**26/10/2026 · main reconciliat i respostes finals vinculades:** [dossier 62](62-reconciliacio-main-i-respostes-finals-2026-10-26.md), codi `9d3280777fefc8065ffdc558cec06307c969e619`, main entrant `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. Preserva el checkout UC130 i el guard PDO UC020; WEB/DONE/outbox exigeixen la petició original fins a Secretaria. **42/42 runners PHP documentals, 27/27 Node, UI 40/40**, vuit baselines FAIL reproduïdes; reconciliació **16/16**, preview **66/66**, saldo **67/67**. Provider privat, consentiment/grants/retenció, fence intercanal, provisional→checkout i política de notificació/fiscalitat continuen condicionats; entorn no validat. Sense merge a main, DDL, flags operatives o desplegament.

**25/10/2026 · barrera econòmica implementada:** [dossier 61](61-barrera-economica-executable-2026-10-25.md), codi `308bd54d6fb5e1c737176c0d8320352ab5bc6963`. Ledgers d'intents, moviments, vincles fiscals i pagador reservat comprovats abans de repricing; PAGAMENT WEB revalidat a intake/preflight/CAS. **41/41 runners**, guard nou **105/105**, **28 FAIL de baseline corregits**. No substitueix el fence privat intercanal; IDPAG reservat sense cobrament continua suportat. Sense merge/DDL/flags/desplegament.

**25/10/2026 · continuació amb errors reproduïts:** [lectures PDO silencioses i recuperació de COMMIT incert](60-lectures-silencioses-commit-incert-2026-10-25.md), codi `de55834ef89abdb198535f1da2b9e484bdc84e13`. La suite documental passa ara **40/40 runners**; writer provisional **92/92**, journal **50/50**, finalitzador **49/49**, stager **68/68**, helper commit/rollback **23/23**. Baselines FAIL conservats; no es repeteixen escriptures automàticament davant d'un commit incert. Provider privat/decisions/provisional→checkout i validació d'entorn continuen pendents, sense activació o desplegament.

**25/10/2026 · estat de desenvolupament actual:** [consolidació sobre main i evidència nativa](../UC-020/2026-10-25-consolidacio-tecnica-main.md). Commit de codi `f1875b34bd0a11634279fd6c1ee5a2e130537711`: suite documental **39/39 PASS**, stager FakePDO **49/49**, HMAC/cURL **32+15 PASS**, Node de Secretaria **28+22 PASS**. Els «NO EXECUTAT» dels dossiers datats següents són històrics i queden superats exclusivament per aquests tests i SHA. Provider privat/consentiment/fence intercanal, qualificació provisional→checkout, decisions de documentació/retenció/grants/text i fiscalitat continuen pendents, amb desenvolupament condicionat; MySQL/hosting/E2E no verificats. No s'ha fet merge, DDL, flags ni desplegament.

> **18/10/2026 — consentiment privat ara vinculat a `request_id`:** [Dossier 48: contracte SIF de 4 arguments i regressions](48-consentiment-vinculat-request-id-2026-10-18.md). SIF i fàbrica transmeten l'identificador **idempotent de negoci**, independent del nonce HMAC; plantilla fail-closed actualitzada i proves versionades. **8/8 revisió estàtica PASS; les noves proves PHP SIF NO EXECUTADES**. Es mantenen els 21 PHP / 28 Node PASS del dossier 47. **BREAKING CHANGE** per a qualsevol futur hook privat de tres paràmetres; cap hook actiu ni política autoritzada, no hi ha GO fiscal/comercial.


> **18/10/2026 — READY replay i idempotència endurits:** [Dossier 47: binding `request_id`, reanudació de journal READY i proves offline](47-replay-ready-request-binding-2026-10-18.md). Les respostes `prepare/acknowledge` ara han de coincidir amb el request signat; `prepare` amb READY només autoritza reprendre si `idempotency_reused=true` i preflight/SIF ja havien confirmat l'oferta. **21/21 PASS PHP, 28/28 PASS Node** amb blobs Git idèntics; E2E/MySQL/CI íntegra encara **NO EXECUTATS**. Sense nova autorització comercial ni activació: **PR #973 DRAFT / NO-GO**.


> **18/10/2026 — Secretaria connectada al circuit de projecció de preu en PR #973:** [Dossier 46: UI, consentiment opac, HMAC, estats/recovery, proves i límits](46-secretaria-reconfirmacio-preu-i-recovery-2026-10-18.md). **24/24 PASS Node natiu** per al JS real, més 11 comprovacions estàtiques; restants suites i proves d'entorn NO EXECUTADES. **SUPERADA PARCIALMENT** la menció dels dossiers 44/45 de «pantalla no connectada», no l'absència de política privada i emissor de consentiment. **NO-GO, cap merge, DDL, flags ni desplegament.**


> **Reauditoria 18/10/2026 (codi + proves):** [Dossier 45 — frontera HMAC, matriu d'origen, recorregut/recovery i resultats](45-reauditoria-transport-projeccio-2026-10-18.md). Client i servidor rebutgen NUL/CR/LF en la prova de reconfirmació; nova prova offline **14/14 PASS PHP natiu** amb blobs exactes i workflow ampliat (**38 runners registrats, suite completa NO EXECUTADA**). La pantalla de Secretaria **encara no connecta** la confirmació del preu i les polítiques/permís/fiscalitat continuen pendents: **NO-GO i sense merge/desplegament**.


> **Consolidació 17/10 — consumidor HMAC ja implementat:** [Dossier 44: endpoint, aplicació, grants específics, resolver i eliminació de duplicats](44-consolidacio-consumidor-hmac-canonica-2026-10-17.md). SUPERADA PARCIALMENT la menció del dossier 43 que deia que faltava construir l'endpoint: **ara existeix a la PR #973**, desactivat per defecte. Falta la política privada aprovada i verificar permisos, entorns i fiscalitat. Suite reconciliada: **37 runners**, NO EXECUTATS íntegrament en aquest tall. Sense merge ni desplegament.

> **17/10/2026 — endpoint de projecció signat en branca:** [Dossier 44: HMAC, grants UC020B per expedient, preu només de SIF/WEB i gates de consentiment/payment fence](44-api-projeccio-signada-grants-preu-servidor-2026-10-17.md). L'API DEV és fail-closed (flag OFF, sense hooks privats/roles/grants per defecte), i no reutilitza el worker UC116_DOC. **3/3 negatives PHP local PASS** del config exacte i **23/23 controls estàtics PASS** sobre GitHub; els nous FakePDO, 37 runners totals, HMAC/BD/E2E NO EXECUTATS. La política comercial, concessió de grants i confirmació real continuen pendents, no s'inventen.

> **Consolidació 17/10/2026 — composició del consumidor:** [Dossier 43: dispatcher intern autoritzat](43-adaptador-intern-autoritzat-2026-10-17.md). La UC-116 i la barrera de pagament ja tenen blobs a main (vegeu dossier 42); no es dupliquen. S'ha publicat una frontera que exigeix autorització explícita de cas/acció abans d'encaminar les cinc fases del coordinador UC-020b; **encara falta el controlador HTTP autenticat i els resolvers aprovats**. Runner nou registrat: **35 suites offline, sense execució global certificada**.

> **Consolidació Git més recent, 17/10/2026:** [Dossier 42: integració amb main i delimitació UC-116 / UC-020b](42-boundaries-uc116-i-payment-fence-main-2026-10-17.md), [evidència SHA i CI](../../05-proves-i-evidencies/UC-020b/2026-10-17-selective-main-uc116-payment-fence-reconciliation.json). **SUPERADA** la descripció anterior que deia que el codi UC-116 o el payment fence #996 encara no eren a main: contrast Git exacte **5/5 (#958), 17/17 (#972), 7/7 (#996)**. Les PR originals continuen obertes, però llurs peces de codi ja consten a main. La PR #973 ha incorporat main via merges **no destructius** (b943e064 i 5be54819), ha preservat UC-020c/d, UC-107 i UC-116 i és **fusionable a nivell Git en el tall c2082d9, 144 fitxers de diferència**. Encara **PENDENT IMPLEMENTACIÓ** el consumidor autoritzat propi del UC-020b per a PRICE_PROJECTION: el worker UC-116 de main exigeix SOURCE_TYPE=UC116_DOC i IDPAG positiu, mentre el nou pendent UC-020b usa SOURCE_TYPE=INSCRIPCIO i no té IDPAG. **NO-GO de merge a main/activació** fins a resoldre aquest contracte i executar les verificacions ajornades; el workflow CI que va fallar retornava steps buits i logs no accessibles, no un FAIL PHP atribuïble.


> **Revalidació 17/10/2026 — idempotència UI i dependències:** [Dossier 39: recuperació estricta de Secretaria](39-secretaria-retry-idempotency-ui-2026-10-17.md) (**22/22 PASS Node 22 × 4**, JavaScript inline exacte) i [Dossier 40: forward-port de dos fixos UC-107 ja fusionats a main i porta de 34 runners offline](40-ci-offline-i-forwardport-uc107-2026-10-17.md). Mutacions documentals i fiscals continuen tancades, les PR #958/#972/#996 continuen com a dependències, i el workflow GitHub Actions **NO té un PASS acreditat**. Sense merge, SQL, FTP ni flags.

> **Revalidació 17/10/2026 — resposta autenticada de Secretaria:** [Dossier 38, decisió sol·licitada vs decisió SIF i idempotència estricta](38-secretaria-decision-response-binding-2026-10-17.md). El gate de #973 exigeix coincidència APPROVED/REJECTED i booleà de replay real a submit/resolve; el controlador passa la decisió validada. Prova local del mètode literal: **13 PASS / 0 FAIL** amb empremta coincident; runner Intranet complet NO EXECUTAT. La resposta download d'UC-116 encara no conté UUID explícit (comunicat a #972); en aquesta branca el consumidor ho compensa amb una **previsualització signada i vinculada al cas** abans de descarregar, comparant hash, MIME i mida, sense tocar el productor d'UC-116. **14/14 PASS** del nou mètode literal i **8 comprovacions estàtiques PASS**; els runners íntegres i HTTP real continuen NO EXECUTATS.

> **Revalidació 17/10/2026 — outbox després de DONE:** [Dossier 37: coordinador, encàrrec neutre i recuperació idempotent](37-coordinador-postdone-outbox-2026-10-17.md). L'outbox existent és ara injectable a `SensitiveDiscountProjectionCoordinator::fromServices()` sense enviar SMTP ni crear cap dret per defecte. **47/47 PASS PHP CLI** sobre blobs Git exactes del coordinador/runner/SifException; suite global 34 runners **NO EXECUTADA**. SUPERADA PARCIALMENT la manca de connexió descrita als dossiers 19–20; el nou `reconcileNotification()` recupera només l'encolat quan el preu ja és DONE, sense tornar al finalitzador després d'un cobrament; falta adaptador autenticat i el cutover #996/#972 i decisions pendents.

> **Revalidació 17/10/2026 — transaccions fail-closed:** [Dossier 35: writer WEB i verificador de rebut](35-projeccio-web-pdo-execute-false-2026-10-17.md) i [Dossier 36: finalització SIF i preflight](36-finalitzacio-sif-preflight-execute-false-2026-10-17.md). Quatre serveis de la #973 comproven explícitament execute(false) en les lectures i escriptures afectades. **24 regressions FakePDO noves versionades però NO EXECUTADES**; 10 comprovacions estàtiques de blobs reals PASS. No allibera cap cobrament o dret.

> **Revalidació 17/10/2026 — preflight d'esquema WEB-DEV sense mutacions:** [Dossier 34: motors, columnes i claus úniques](34-preflight-web-schema-readonly-2026-10-17.md). Inspector i CLI a la branca #973, **34 FakePDO + 10 refusos CLI PASS**; quatre lints PHP correctes. El runner agregat té ara **33 entrades registrades**, però la suite completa no està executada. El bootstrap històric continua MyISAM; no hi ha inspecció del motor físic de web_dev ni conversió de taules. Cap resultat preflight no autoritza cobrament, migració, flags o desplegament.

> **Revalidació 17/10/2026 — dependències UC-019/UC-107 i writer WEB:** [Dossier 33, forward-port de main amb matriu exacta de SHA](33-forwardport-main-uc019-uc107-2026-10-17.md). La branca #973 ja incorpora selectivament els fitxers que hi faltaven, recupera les barreres USOC integrades a main i manté només dues addicions UC020b al writer; JS preservat com a main + 34 línies. **No** és un merge ni una declaració de funcionalitat completa.

> **Revalidació 17/10/2026 — recuperació d'alta WEB pendent:** [Dossier 32, CLI DEV de conciliació del stage SIF](32-recovery-pending-web-sif-2026-10-17.md). Recuperador en PR #973: scan read-only i reintent manual opt-in amb el client HMAC existent, **33 proves FakePDO + 17 comprovacions CLI offline PASS** i cap activació. Els 31 runners agregats no s'han executat íntegrament. La fotografia de bootstrap defineix inscripcions com a MyISAM; el codi exigeix InnoDB i el motor efectiu de web_dev és **PENDENT D'INSPECCIÓ**.
>
> **SUPERADA PARCIALMENT la descripció inicial del P05 en aquest README:** a main, intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php és actualment una ruta segura **només USOC, amb gate DEV**, no un HTTP 503 incondicional. Continua **sense ser un executor dels tipus documentals 5–8**. La pantalla nova de Secretaria sensible es troba només en #973, desactivada per defecte i dependent d'UC-116.


**Data:** 16/10/2026. **Estat:** PARCIAL / NO-GO, ni implementació completa ni desplegament.
**Tall del codi comparat:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`.
**Consolidació proposada:** branca `audit/uc020b-sensitive-invoice-projection-20261016`, **encara no integrada a main**.
**Abast:** privacitat del motiu dels descomptes sensibles en la lectura fiscal, traça dels punts d'entrada i dependències imprescindibles. No s'executen ni s'habiliten cobraments, ajustos, validacions manuals, migracions, flags ni emissions.

## 1. Regla i vigència

La regla funcional de la UC-020b és mantenir **el motiu personal/prova de dret protegit** i mostrar al receptor de factura **únicament una descripció genèrica autoritzada del descompte**. La validació d'un dret no és una emissió ni un cobrament. `DESC_MOTIU_INTERN` / `discount_internal_reason` no són camps públics; ni un rol que pugui llegir la factura sencera (`FULL`) rep automàticament dret a consultar l'evidència personal.

Fonts revalidades: [fitxa UC-020b històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020b.md), [UML UC-020b històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020b-aplicar-descompte-sensible.md), [catàleg 33](../../../documentacio-pendent-validacio/04-estat-final/33-casos-us-sif.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) i [fraccionament, DEC-FRAC-03](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md). Les variants de família nombrosa/monoparental, discapacitat, violència de gènere i altres motius esmentades en decisions generals **no equivalen a un catàleg UC-020b implementat**, ni aproven per si soles percentatges, proves, retenció, combinació de descomptes o text públic.

**IDENTIFICACIÓ FUNCIONAL RECUPERADA (17/10/2026):** les categories documentals 5 (discapacitat), 6 (família nombrosa), 7 (família monoparental) i 8 (violència de gènere) consten explícitament al codi WEB/INTRANET original. S'apliquen a tots els cursos **amb tarifa vigent aplicable** de `descomptes` segons `ID_PREU`, curs/hores i edició; no cal inventar una llista de codis de curs. Vegeu el [contrast d'origen](31-reconciliacio-tipus-descompte-original-2026-10-17.md).

**PENDENT DECISIÓ FUNCIONAL / PRIVACITAT:** política detallada d'acreditació, rols i permisos per categoria, custòdia/retenció de justificants, textos fiscals genèrics aprovats, compatibilitat amb promocions i classificació de correccions postfactura. **PENDENT VALIDACIÓ FISCAL:** com reflectir cada descompte en la línia i les correccions després d'una factura emesa. Sense aquestes decisions no es pot obrir el circuit. No es declara cap nova decisió ACORDADA.

La nota `[DISSENY]` del catàleg històric és una **fotografia datada**; queda **SUPERADA PER aquesta auditoria únicament quant a l'existència de peces de transport, línia fiscal i consulta** que ja hi són a main. Continua vigent com a advertiment de l'absència d'una aplicació UC-020b autoritzada i acreditada. La documentació històrica es preserva sense promocionar-la en bloc.

## 2. Recorregut real verificat i punts de tall

1. **Entrada de validació administrativa**: hi ha JS a `intranet/js/alumnes-validar-descomptes.js`, però la pàgina `intranet/alumnes-validar-descomptes.php` no figura al canal canònic consultat. `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` respon **HTTP 503, `UNAVAILABLE`**, abans d'incloure connexions, iniciar sessió, fer SMTP o mutar inscripcions. Aquest és un **bloqueig explícit**, no un flux UC-020b usable.
2. **Antecedent llegat**: el mètode de validació a `original/intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` acceptava GET sense controls suficients; la variant `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php` hi afegeix POST/CSRF i tracking USOC però no és codi canònic. **No** s'ha copiat ni reactivat. Els tres `Intranet.php` complets s'han llegit posteriorment via blobs Git: el mètode `sendMsgValidatCurosDescomptes` existeix a `main` (des de la línia 16062, 622 línies), `codi-drive` (622) i `original` (566). A `main`, `LegacyConnexioWeb` i el fallback AP més estricte substitueixen part del llegat; el mètode **continua preparant i enviant dos correus SMTP, incloses causes personals explícites per `TIPUS_DESC=5..8`, i executant UPDATE sobre la inscripció abans del correu**. No és un executor segur ni s'ha reactivat. El GET d'original queda superat per la barrera canònica.
3. **Preparació d'import fiscal genèric**: `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php` accepta `discount_text` i `discount_internal_reason`. `sif/src/Service/InvoiceDiscountLineSplitter.php` crea línia negativa de descompte i conserva el motiu intern en el payload; això és **transport comercial**, no prova del dret, custòdia, aprovació o emissió UC-020b.
4. **Persistència fiscal condicionada al circuit que origini la factura**: quan s'emet legítimament, `factura_linia` conserva imports, text públic i camps interns. La factura, cobrament, assignacions, registre, cadena, PDF i cua AEAT pertanyen a les UC fiscals/de pagament que corresponguin; **UC-020b no produeix cap moviment per si sola**.
5. **Lectura de factura**: `POST /api/factures/query.php` valida l'autenticació interna i escollida de `FULL/MINIMAL`; `InvoiceReadRepository::findLines()` recupera la línia completa, i `InvoiceQueryService::view()` aplica `ResolvedInvoiceVisibilityPolicy`. A main, `FULL` retornava les línies sense filtrar (`DESC_MOTIU_INTERN`). **Aquesta branca** elimina `DESC_MOTIU_INTERN` i els àlies `discount_internal_reason` i `internal_reason` de les línies `FULL`, sense modificar cap registre o import. `MINIMAL` segueix sense línies.
6. **Documents**: `FiscalInvoiceDocumentModelBuilder` selecciona camps visibles i no passa `DESC_MOTIU_INTERN` al model de PDF. `VerifactuFiscalPdfRenderer` representa `concept` i imports; `InvoiceDocumentAccessService` comprova autorització, hash i registra accés. **Això no verifica tots els valors lliures de `CONCEPTE`/`DETALL`, tots els consumidors de documents, ni PDFs reals**. No s'ha regenerat ni modificat cap document fiscal.

## 3. Errors, idempotència i recuperació

- **Permís/CSRF/documentació no vàlids**: no s'autoritza el descompte ni es confon el motiu intern amb el text visible; no es fa fallback a una escriptura fiscal legacy.
- **Endpoint P05 inhabilitat**: HTTP 503 i cap efecte lateral, també per intents repetits. No equival a una comanda idempotent operativa; `requestId`/lock transaccional i reconciliació USOC s'han de provar un cop existeixi un executor segur.
- **Reintents de consultes**: projecció de lectura determinista; en aquesta branca no s'escriu a BD ni es regenera cap factura.
- **Canvi d'import o descompte després del cobrament/emissió**: derivar a UC-090 i classificació fiscal UC-073/074; cap UPDATE de factura emesa, cap `REFUND` inferit d'una casella.
- **Fallada de custòdia, SIF, BD, SMTP o consulta documental**: el futur executor ha de bloquejar/revisar amb evidència correlacionada i sense mutació alternativa. **Defecte llegat observat:** a `Intranet::sendMsgValidatCurosDescomptes` els UPDATE es poden produir abans de l'SMTP, sense outbox; si falla el primer/segon enviament, hi pot haver estat persistent amb notificació incompleta. No executar ni reintentar cegament aquest mètode; actualment P05 respon 503.

## 4. Inventari i comparació de procedència

| Fitxer / font | SHA blob a main (si inspeccionat) | Classificació i justificació |
| --- | --- | --- |
| `original/intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `69258e6048c7128a39120ce1519308b5595ae26a` | **SUBSTITUÏT com a patró**: GET sense guards suficients; no importar |
| `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `a8ff0df3782e5e2cf53400cc48f9c044804427af` | **PENDENT DE PROMOCIÓ condicionada** a executor segur, UC-019/116 i revalidació; no copiar per semblança |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `453bae55207bd2e7ab85b289fb27131342102afc` | **JA CONSOLIDAT com a barrera 503**, no com a servei activat |
| `intranet/js/alumnes-validar-descomptes.js` | `42e4823e544496cfb873edffc9143ac1da3ea516` | **JA PRESENT / PARCIAL**; PR #906 propietària d'un canvi de reintent, no duplicar |
| `intranet/alumnes-validar-descomptes.php` | No trobat | **PENDENT DE DETERMINAR** promoció de pàgina i dependències, abans de provar l'entrada real |
| `intranet/Intranet.php` | `5fbd833c4e04922101ceb49d6df71c00b67d8d7d` | **JA ADAPTAT respecte de l'origen** (connexió legacy separada i fallback AP millorat), però el mètode P05 roman **insegur/inactiu**: comunica causes sensibles, UPDATE abans de SMTP i manca d'outbox |
| `codi-drive/intranet-actual/Intranet.php` | `1c264f683a9030c3e9954e0dd69dd6b42aeeef17` | **SUBSTITUÏT PARCIALMENT per main**: mateixa lògica P05 de 622 línies, connector diferent; no restaurar |
| `original/intranet/Intranet.php` | `80ad7ade3df319607e3ce2bcf5a12d9326b4db13` | **SUBSTITUÏT com a font d'implementació**: 566 línies P05, sense enduriment AP v2; només procedència històrica |
| `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php` | `84e74296781706bf9a029667448b5d601957c046` | **JA CONSOLIDAT com a transport**, no com a verificador de dret |
| `sif/src/Service/InvoiceDiscountLineSplitter.php` | `9390cc01485662a960751a347d4fca08a9f40dd7` | **JA CONSOLIDAT**; `detail` inclou `discount_origin`: risc de divulgació indirecta pendent |
| `sif/src/Repository/InvoiceReadRepository.php` | `f6760847ad4fbcb918afe56bae35c1cf2f7c91e1` | **JA CONSOLIDAT** com a lector intern; no convertir `SELECT *` en resposta pública |
| `sif/src/Service/InvoiceQueryService.php` | `aff75c383f55279b1cbff0426cb4ba01d0ad1550` | **JA CONSOLIDAT** amb projecció de resposta posterior |
| `sif/src/Service/ResolvedInvoiceVisibilityPolicy.php` | `b93d7fc44749d679393f749b077cd68ab7f69e27` | **ADAPTAT A LA BRANCA**: ocultar motiu intern a `FULL`; no fet a main |
| `sif/tests/Unit/ResolvedInvoiceVisibilityPolicyTest.php` | `ed7aa05cf2fb38d31827c50682f81b4bef970e93` | **ADAPTAT A LA BRANCA**: regressió de filtratge i preservació de totals |
| `sif/tests/run-uc020b-sensitive-invoice-projection-pure.php` | Fitxer nou | **CREAT A LA BRANCA**: suite pura, cap connexió externa |
| `sif/src/Service/FiscalInvoiceDocumentModelBuilder.php` | `b20862cf50f831796a932f7f8abe7f328d77b2bc` | **JA CONSOLIDAT** amb selecció explícita; resultat real no validat |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php` | `62c65ba0240bb644b397237ebbda5ae774fcd814` | **JA CONSOLIDAT** com a renderitzador, no prova E2E de privacitat |
| `sif/src/Service/InvoiceDocumentAccessService.php` | `c8a81f2afa767af7e929b62eacb5a3687337d76a` | **JA CONSOLIDAT** accés/custòdia; proves de rol document pendents |
| Històric UC-020b i UML a `documentacio-pendent-validacio/` | `9a3f714f837913196a5119a0c0c3d38faad9641b`, `86ce9f3502e2c3e841f496abf2025b08166789fa` | **HISTÒRIC REVALIDAT PARCIALMENT**, preservat sense còpia canònica indiscriminada |

**No confondre canvis respecte d'original amb errors**: POST/CSRF/SIF i la barrera 503 són enduriments respecte del GET històric, encara que el flux manual continuï inhabilitat.

## 5. Propietat d'altres fronts i límits del canvi

- **#940 (draft)**: auditoria general UC-020/variants; aquesta fitxa és específica de UC-020b i no modifica el document de #940.
- **#906 (draft, UC-019)**: `intranet/js/alumnes-validar-descomptes.js`; no competir amb la correcció de `requestId`.
- **#876 (UC-007)**: `intranet/ajax/alumnes/sifFactures.php` i `PrivateDocumentStore`; no modificar la seva frontera. El filtratge nou queda al SIF, després de l'autenticació i abans de la resposta.
- **#923 (UC-036)**: `sif/public/api/documents/download.php`; no modificar descàrregues.
- **#963 (draft, UC-020/020a)**: fallback Alumne PrisMa després de denegació; no confondre'l amb la decisió de descompte sensible.
- **#967 (draft, UC-020d)**: claim atòmic de codi promocional; fora de l'abast de UC-020b.
- **#637 (tancada sense merge)**: candidat P05 legacy; no recuperar-lo directament. **#634/#112/#655** consten fusionades però no acrediten aquest executor ni una prova d'entorn.

### 5.1. Defectes concretats en codi compartit i prova pendent

- **D-020b-01: dades personals en correu llegat.** `intranet/Intranet.php`, mètode des de línia 16062: `TIPUS_DESC=5..8` genera `$textAlumne` amb justificacions específiques; en denegació, `$textIntroductori` inclou la classe de document/circumstància. Dues construccions `MailSMTPComvive` enviaven còpies a secretaria i alumne. **Prova bloquejant exigida al front P05/UC-116**: amb dades sintètiques de cada tipus aprovat/denegat, cap causa sensible o nom de justificant en HTML, headers, subject, URL o segon destinatari; enviar únicament després del commit segur i amb permisos/consentiment definits. **Estat: NO EXECUTAT / no corretgit en aquesta PR**.
- **D-020b-02: UPDATE abans de notificació sense outbox.** Mateix fitxer: `updValidDescByInscPreu` i `updValidDescByInsc`, seguits de correus SMTP. **Prova exigida al front P05/UC-019**: simulació de fallada d'una de les notificacions, reintent amb mateix `requestId`, comprovació d'una única decisió i d'una sola notificació per destinatari; conciliació USOC i estat `REVIEW_REQUIRED` sense doble efecte. **Estat: NO EXECUTAT / no corretgit aquí**.
- **D-020b-03: metadades comercials amb categoria indirecta.** `sif/src/Service/InvoiceDiscountLineSplitter.php` usa `detail = 'Descompte: ' . origin`; `CONCEPTE`, `DETALL` i `DESC_ORIGEN` es poden veure en altres lectures/exportacions. La mitigació de `FULL` d'aquest PR oculta **només el motiu intern explícit**, no la contaminació d'altres camps. **Prova exigida a UC-007/036/116**: marcador sensible sintètic en totes les sortides JSON/PDF/HTML/correu/export i en un receptor fiscal diferent del participant, sense divulgació; resoldre contracte de camps permesos abans de GO.
- **Propietat i no-duplicació:** #906 gestiona JS/reintents; #876 consulta INTRANET i el seu contracte (prova `sif/tests/run-uc007-read-boundary-no-db.php` de la PR); #923 descàrrega/document i `sif/tests/run-uc036-document-id-pure.php`; #963 decideix fallback AP de WEB. No s'ha modificat cap fitxer d'aquests lots ni s'han activat les rutes retirades.

## 6. Proves, riscos no resolts i acceptació posterior

**Proves locals executades el 16/10/2026 amb PHP 8.4.24 (CLI)**: 6 PASS, 0 FAIL, en còpia aïllada sota `/tmp/uc020b-sandbox/` amb autoload mínim local (no és el bootstrap complet del repositori). Els **tres fitxers de prova i producció són literalment idèntics als blobs del PR segons SHA Git**:

| Fitxer | SHA de contingut contrastat | Prova |
| --- | --- | --- |
| `sif/src/Service/ResolvedInvoiceVisibilityPolicy.php` | `33c6ab20ea01acfe5c9e5342629712e9ce1696f4` | `php -l` PASS |
| `sif/tests/Unit/ResolvedInvoiceVisibilityPolicyTest.php` | `e87e492bb2a51007d8ae76c537f7005fff4f0545` | `php -l` PASS |
| `sif/tests/run-uc020b-sensitive-invoice-projection-pure.php` | `16e8834a259d3ce6c62250d1d4f32b960b9e9b6f` | `php -l` PASS i execució 6/6 PASS |

Ordre equivalent a la còpia local: `php sif/tests/run-uc020b-sensitive-invoice-projection-pure.php`. Resultats exactes: `testMissingServerResolvedScopeFailsClosed` PASS; `testSpecificUuidScopeAllowsOnlyDeclaredInvoice` PASS; `testMinimalProjectionRemovesFiscalDetailsAndDocuments` PASS; `testAllScopeCanUseFullProjectionForTrustedInternalAdapter` PASS; `testFullProjectionStripsSensitiveDiscountReasonButKeepsFiscalAmounts` PASS; `testPerInvoiceFullProjectionRedactsCaseVariantWithoutLosingLineMetadata` PASS. El `sif/tests/Support/Assert.php` emprat és idèntic al blob main `d0d2e652fd7129cc9009d9fd1091e0ef1230721f`. Les interfícies/autoload es van reproduir mínimament per poder executar la suite aïllada; no es presenta això com a prova de dependències totals.

**CI de la PR**: 9 workflow-runs informen `failure`; revisats els jobs dels 9 runs, **tots tenen `steps=[]`**. És un bloqueig d'execució de CI; no hi ha cap test de CI del commit amb resultat avaluat. **NO EXECUTAT** en aquest tall: suite completa del repositori, P05 sobre hosting, MySQL, SMTP, navegadors, evidències personals reals, PDF/QR de factura UC-020b, portals, FTP, AEAT, Redsys i E2E.

**Limitació de privacitat important:** només es garanteix en el codi d'aquesta candidata l'eliminació de camps **explícits** de motiu intern a les línies retornades per `ResolvedInvoiceVisibilityPolicy::project(FULL)`. `DESC_ORIGEN`, `DETALL`, `CONCEPTE`, comentaris, rectificacions, notificacions i documents poden contenir, si la font els ha contaminat, dades indirectes o textos sensibles. Cal una política de camps visibles al punt d'origen, catàleg concret, proves de serialització i lectura per rol; no interpretar aquesta correcció com una certificació completa de confidencialitat.

**Acceptació de codi posterior**: decidir política de categories/text/visibilitat; implementar validador de dret i custòdia restringida amb UC-116; vincular decisió/actor/inscripció/versió amb locks i idempotència; confirmar el punt d'entrada canònic amb sessió/CSRF; provar preu definitiu i no-acumulabilitat si escau; verificar cap filtració per JSON, HTML, PDF, QR, correus, exports i receptor d'empresa; classificar correccions post-emissió; proves MySQL i concurrència.

**Acceptació d'entorn posterior**: contractes de BD WEB/SIF, secrets/roles separats, punt de custòdia privat, flags existents sense modificar, SMTP de prova, entorn DEV del mateix canal, dades sintètiques, proves HTTP navegador/PDF, Redsys sandbox només quan existeixi el circuit d'autorització i GO específic. `SIF_UC007_QUERY_ENABLED` no s'activa en aquesta PR. Cap publicació ni desplegament.

**Resultat actual:** mitigació a la lectura fiscal **en branca**, UC-020b **no acabada**.


## 7. Contenció de l'alta WEB (16/10/2026)

Nova correcció a aquesta mateixa PR #973, NO integrada a main: el writer web/ajax/enviarInscripcio.php rebia TIPUS_DESC=5..8 del navegador i podia arribar a INSERT/IDPAG/correus que explicaven circumstàncies personals, sense dret documental acreditat ni custòdia UC-116. La consulta de descomptes comercials no és prova del dret.

S'han afegit web/inc/UC020bSensitiveDiscountAdmission.php, web/tests/uc020b_sensitive_admission_pure.php i dos guards al writer. El primer denega 5..8 amb HTTP 503 abans de crear connexió BD, el segon repeteix el bloqueig després del recàlcul autoritatiu i abans de generar URL de pagament. Els valors no numèrics/canònics retornen 422. No canvia la regla dels altres tipus ni les factures ja persistides.

PHP 8.4.24: 20/20 casos purs PASS al sandbox, lint del helper i runner PASS. La prova de wiring en checkout complet, lint del writer i HTTP/DB/SMTP continuen NO EXECUTAT. En sandbox sense el writer la prova de wiring és SKIP (no compta com PASS). Cap DDL, flags, correu real o deploy.

Això és contenció, no un executor UC-020b: les decisions de categories, imports, compatibilitat, text genèric, custòdia, retenció i permisos continuen pendents. No copiar el P05 legacy ni reclassificar el flux USOC de la PR #987 (només tipus 4) com a implementació de tipus 5..8. Original i codi-drive queden intactes. Manté la vigència SUPERADA PARCIALMENT de la fotografia històrica només per la presència de transport i lectura fiscal, no pel circuit de decisió.


## 8. Protecció recursiva de metadades explícites de lectura

A la mateixa PR #973, ResolvedInvoiceVisibilityPolicy::project(FULL) elimina els camps explícits DESC_MOTIU_INTERN / discount_internal_reason / internal_reason i referències privades d'evidència a qualsevol nivell de l'array de resposta, no només a lines. Conserva imports, text visible aprovat i el snapshot persistent. Una regressió addicional comprova invoice, lines, rectifications, fiscal_record i documents, sense modificar l'input. El runner de la PR descobrirà el cas nou per reflexió; execució d'aquest HEAD contra PHP i tots els canals **pendent**. Els camps de text lliure CONCEPTE, DETALL, DESC_ORIGEN i serialitzacions JSON com a string continuen sense una política de confidencialitat acreditada: no es declara GO.


[Resultat reproduïble de proves PHP exactes per SHA](../../05-proves-i-evidencies/UC-020b/2026-10-16-sha-proves-pures.json): 7/7 projecció i 20/20 admissió PASS aïllat; ordre del writer verificat estàticament. No és E2E ni executa PHP de l'endpoint complet.


## 9. Reconciliació del writer amb main nou (16/10/2026)

El primer commit del guard WEB en aquesta PR partia del blob antic e07c92e348e414e16296e76194e1a8450722facd. Al main@ac7ca979, el writer ja és bdf5e99a683c0d89a1effe1ff4e4435807e0b052 i incorpora USOC_PAYMENT_MODEL / AFFILIATE_DISCOUNT (integració coordinada #900/#938) i el text de plaça no reservada. **Adaptació realitzada**: el writer candidat s'ha reconstruït sobre el blob exacte de main afegint exclusivament els dos guards UC-020b. Prova estàtica reproduïble: eliminant aquests dos fragments afegits, el fitxer resultant coincideix byte a byte amb el blob main citat. Això preserva el treball integrat i no importa codi-drive/original. La branca global continua no fusionada i requereix futura comprovació contra el main del moment d'integrar.


## 10. Verificació CI del tall reconciliat

Commit ba10bdcbea5a8dd1416bcea10b5d839290d6ef2b: onze workflow-runs GitHub Actions conclouen failure; inspeccionats dotze jobs amb **steps=[]** tots dotze. No s'ha executat cap pas de CI; aquests failures no s'han comptat com regressions de codi. Els 27 casos purs PASS són execució local aïllada de blobs SHA exactes anteriors a la reconciliació del writer; el helper i la política no han canviat durant la reconciliació. Al checkout complet i a hosting continua sense haver-hi execució acreditada.


## 11. Enduriment del test de wiring WEB

El runner `web/tests/uc020b_sensitive_admission_pure.php` ara exigeix que els guards apareguin abans de `ConnexioBBDDSTMT`, de la reserva real `reserveIdPag()` i del primer SMTP executable, no només abans de construir l'URL de pagament. Les vint entrades de tipologia del helper romanen inalterades. El test de wiring requereix el writer complet al checkout; en el sandbox limitat de PHP continua SKIP, i s'ha contrastat per separat sobre el fitxer de GitHub `9f7cfb4a...`. Les comprovacions del servei de decisió i custòdia encara resten pendents.


## 12. Nucli addicional executat i preparació d'integració (16/10/2026)

**[Dossier detallat del pont d'expedient i cotització](12-pont-expedient-revisio-projeccio-2026-10-16.md)** · **[Evidència local 88/88 PASS](../../05-proves-i-evidencies/UC-020b/2026-10-16-implementacio-pont-local.json)**.

A #973 s'han implementat quatre serveis nous amb contractes fail-closed: registrar expedient PENDING vinculat a `commercial_operation`, vincular després de UC-116 l'import APPROVED revalidat, preparar un component de factura neutre i proposar després de REJECTED la tarifa Alumne PrisMa si elegible o ordinària amb reconfirmació. **Cap nou endpoint ni activació automàtica:** les policies, cotitzacions i permisos s'han de resoldre amb dades autoritatives. PHP 8.4.24 i dependències SIF exactes: 25+27+16+20 = **88 PASS**, 0 FAIL, 8 lints PHP PASS. PDO simulat; MySQL/HTTP/E2E NO EXECUTAT.

La barrera WEB s'ha tornat a reconciliar amb `main@1253b53091fbee6b62f107f80cffe83199d0d39b`: nou blob de writer candidat `5e8d0d98d4e6823309c927ac7243968e553501c1`, igual al blob main `1ed5040aa695d1c281ead8975a10d17ba2aa89f5` si se n'eliminen exactament els dos guards UC-020b. Conserva `PublicWebMutationAuthorization`, UC-107 i els altres enduriments integrats. Comprovació estàtica PASS; execució HTTP/BD pendent.

**Estat:** IMPLEMENTACIÓ PARCIAL EN BRANCA. Falten productor d'operació sensible des del canal, integració HTTP amb UC-116 #958/#972, consumidor de `PENDING_PROJECTION`, mutació WEB/reconfirmació, comunicacions, regles funcionals i validació fiscal. No es pot declarar UC acabada ni fusionada. Els apartats previs són fotografies històriques del mateix 16/10 i queden **SUPERATS PARCIALMENT** en quant a l'existència d'aquests serveis, no en quant al GO ni a les proves d'entorn.


## 13. Preflight WEB–SIF i alliberament fiscal (16/10/2026)

[Preflight de projecció WEB–SIF i alliberament fiscal](13-preflight-projeccio-2026-10-16.md): servei read-only, 41 proves fakePDO PASS, cap preu ni cobrament habilitat. La línia pública exigeix REVIEW UC116 en estat DONE, amb 21 proves pures PASS. Total del lot actual: 134 PASS / 0 FAIL i 10 lints PHP; les proves d'entorn segueixen expressament diferides. El control de cobrament coordinat, la projecció WEB CAS i la recuperació inter-BD continuen com a dependències NO-GO.

El writer WEB posterior s'ha reconciliat també amb el parseig UC-020a de `main` i el mutex UC-107: si el tipus recalculat encara és 5–8, l'error allibera el mutex abans de retornar 503. Sense activar el circuit.


## 14. Journal, reconfirmació i recuperació inter-BD — continuació 16/10/2026

[Contractes i proves revalidats](14-journal-reconfirmacio-recuperacio-2026-10-16.md): preparació durable `PRICE_PROJECTION/WAITING_RECONFIRMATION`, confirmació server-side `READY_FOR_WEB`, payload SHA-256 canònic malgrat JSON reordenat per MySQL, política de recuperació i bloqueig fiscal fins a `REVIEW/DONE` **i** `PRICE_PROJECTION/DONE` amb rebut WEB verificat. **244/244 PASS en 9 runners i 22/22 lints PHP** sobre còpies locals de blobs exactes, sense MySQL ni HTTP. SUPERADA PARCIALMENT la descripció del factory fiscal de la secció anterior que només exigia REVIEW/DONE. No s'ha creat el projector mutador inter-BD per no obrir una finestra de cobrament sense el fence de #996. Estat UC-020b: PARCIAL / DRAFT / NO-GO; cap merge o activació.


## 15. Finalització SIF amb rebut WEB verificat — 16/10/2026

[Servei, errors, proves i dependències](15-finalitzacio-sif-rebut-web-2026-10-16.md): `SensitiveDiscountProjectionFinalizer` conclou SIF amb dos UPDATE transaccionals únicament després de verificar actor, REVIEW, proposta, **fence de tots els cobraments**, rebut WEB durable i imports exactes. Replays iguals no dupliquen; fallades parcials fan rollback SIF. **29/29 PASS** addicionals i 2 lint PHP, acumulat del lot **273/273 PASS i 20/20 lints** aïllats. El finalitzador no executa WEB CAS ni existeix encara el productor real de rebut; per això cap flag, merge o pagament s'ha activat i la UC no és finalitzada.

## 17. Verificació independent del rebut WEB — 17/10/2026

[Rebut WEB verificat de forma independent](17-validacio-independent-rebut-web-2026-10-17.md): 49 casos PHP CLI amb PDO simulat PASS; lectura WEB InnoDB bloquejada, verificació de SHA, consentiment, matrícula, import i data, sense activar el pagament. Dependència del fence compartit #996 abans de GO.


## 18. Coordinador i retorns BEGIN/COMMIT fail-closed (17/10/2026)

[Coordinació del pipeline i retorns de commit](18-coordinador-i-commit-fail-closed-2026-10-17.md): coordinador intern de prepare→acknowledge→WEB CAS→SIF finalizer i reconcile sense segon WEB write; **37/37 PASS purs** i **2/2 lint**. Writer/finalitzador tenen ara guard de false retorn de PDO amb tests fakePDO nous pendents d'execució al checkout. Cap activació de pagament ni publicació HTTP.


## 19. Bateria offline reproduïble (17/10/2026)

`php sif/tests/run-uc020b-offline-suite.php` executa en processos aïllats els **19 runners de UC-020b**, sense BD real, SMTP, Redsys ni AEAT. Admet `--list` i `--only=...` per a diagnòstic sense ocultar runners absents. **Prova local d'aquesta passada: 6/6 runners disponibles PASS** (coordinador 37 casos i verificador WEB 49 casos); la suite dels 19 al checkout íntegre encara **NO EXECUTADA**. El codi no crea cap endpoint ni activa pagaments.


## 20. Contracte neutre de notificació posterior a DONE (17/10/2026)

[Pla de notificació sense causes sensibles](19-notificacio-neutra-postdone-2026-10-17.md): prepara un envelope compatible amb `NotificationOutboxRepository` només per casos amb REVIEW/DONE i PRICE_PROJECTION/DONE i un rebut WEB verificat. **34/34 PASS, 2 lints PHP PASS**. No persisteix outbox, no envia SMTP, no crea enllaç de pagament ni defineix una plantilla comercial aprovada; deixa el cutover bloquejat.


## 20. Persistència idempotent de notificació neutra (17/10/2026)

[Outbox post-DONE verificat](20-outbox-postdone-neutre-2026-10-17.md): nou servei que rellegeix operació, decisió, REVIEW/DONE, PRICE_PROJECTION/DONE, rebut WEB i correu vigent de WEB abans d'encolar el missatge neutre en la mateixa transacció SIF. Requereix permís actual per expedient i aprovació explícita de plantilla. Sense SMTP ni enllaç de pagament.

**32/32 PASS** del servei amb PDO simulat i **37/37 PASS** del pla actualitzat (afegit hash opac del cas + hash de rebut per fer conflictius reintents de matrícula amb un altre cas). PHP 8.4.24 i 5 nous lints/fitxers verificats en aquesta passada. Bateria agregada: ara **17 runners**, dels quals **4/4 disponibles executats PASS** (total 155 casos sobre els quatre; els altres runners del checkout complet NO EXECUTATS). No es presumeix aprovació comercial del text ni activació de correus.


## 21. Pantalla i adaptador de Secretaria per a prova sensible (17/10/2026)

[Canal DEV d'evidència UC-020b](21-secretaria-documental-dev-2026-10-17.md): pantalla privada `intranet/validar-descomptes-sensibles.php`, controlador `intranet/ajax/alumnes/manageSensitiveDiscountEvidence.php` i política `UC020bSecretaryEvidenceGate`. Sessió/credencials revalidades, CSRF, rols configurats explícitament per acció i HMAC al client UC-116 propietari de #972. `preview`, `submit`, `download` adjunt verificat i `resolve` manual vinculada al hash del document; el navegador mai no envia import, causa o rol.

**NO ACTIU per defecte i DEV-only** (`SIF_UC020B_SECRETARIA_DEV_ENABLED` OFF; rols/grants sense valors per defecte). No comparteix la pantalla/codi USOC ni reobre el P05 llegat. El document descarregat es verifica amb SHA-256 al servidor i al navegador, i la decisió exigeix revisió explícita de la versió descarregada.

**38 PASS** del gate PHP i **28 PASS** de comprovacions estàtiques de la pàgina, 5 lints PHP PASS. Suite offline de la branca: **19 runners registrats**, **6/6 disponibles PASS** (221 assercions); els 13 restants i les proves HTTP/hosting NO EXECUTATS. UC-020b continua PARCIAL fins a les dependències integrades, habilitació aprovada, productor d'operació, política funcional/fiscal i payment fence #996.


## 22. Inici de sol·licitud sensible sobre operació SIF existent (17/10/2026)

[API HMAC i connexió de Secretaria per crear casos PENDING](22-intake-sif-intranet-2026-10-17.md): `sif/public/api/discount-sensitive/intake.php` i `SensitiveDiscountCaseIntakeAuthority` registren una petició sense dret, diners ni factura, després de validar rol, concessió revocable per operació/persona i regla explícitament configurada. `intranet/ajax/alumnes/requestSensitiveDiscountCase.php` i el client signat proporcionen la connexió des de la pantalla DEV; aquesta rep l'UUID de validació nou i pot continuar a UC-116 si té a més el grant d'evidència per cas. **Dues flags DEV OFF per defecte; catàleg/rols/grants no aprovats ni provisionats.** Migració de concessions additiva preparada i NO aplicada. Els tres nous runners de prova estan versionats a la suite (ara 22), però la bateria del HEAD encara requereix execució completa; no s'atribueix cap PASS nou sense prova real.

**Verificació posterior del nou origen:** 21/21 PASS FakePDO d'autorització d'operació + 20/20 PASS signatura HMAC local; 8 `php -l` PASS, i la suite offline amb **6/22 runners disponibles PASS** (196 asserts, 0 FAIL). Fitxers idèntics per SHA Git. Les proves MySQL, HTTP real i la suite de 22 segueixen pendents; cap bandera ni migració activada.


## 23. Guard WEB pendent per a l'intake existent (17/10/2026)

[Verificació de matrícula, preu i categoria abans de l'expedient](23-guard-web-pendent-intake-2026-10-17.md): lectura obligatòria de `WEB.web_dev.inscripcions` via connexió read-only i InnoDB, amb exactitud monetària i estat `VALID_DESC=0`. L'API HMAC obre aquesta connexió **després** d'autenticar la petició. **25/25 PASS** del guard, **23/23 PASS** de l'authority i **20/20 PASS** del client signat; **7/23 runners locals PASS = 223 asserts** amb PHP 8.4.24, sense MySQL real. El productor públic de nova inscripció sensible i el payment fence encara són pendents; no es retira el 503.


## 24. Lectura bloquejada WEB durant l'intake SIF (17/10/2026)

[Correcció de cursa SIF→WEB](24-lock-web-pendent-fins-commit-sif-2026-10-17.md): `assertPendingHoldingLock()` manté un `FOR SHARE` d'InnoDB de la matrícula fins que el registre SIF ha confirmat la creació del cas; després allibera la lectura. En errors, rollback i bloqueig de resposta; no activa cobraments. **36/36 PASS** al lector WEB i **28/28 PASS** a l'authority, **4/4 lints PHP PASS**, FakePDO (MySQL real pendent).


## 25. Matrícula WEB provisional sense cobrament (17/10/2026)

[Writer WEB pendent i rebut durable](25-matricula-web-provisional-sense-cobrament-2026-10-17.md): camí separat DEV-only i OFF per defecte per als tipus 5–8, que crea `inscripcions.VALID_DESC=0`, `IDPAG=0` i rebut idempotent InnoDB, sense SMTP, enllaços, plaça ni alta fiscal. 39/39 PASS FakePDO (3 lints PHP). Encara falta bridge WEB→SIF i UI de pendent; cap flag, DDL ni merge activats.


## 26. Pont signat WEB pendent → operació comercial SIF (17/10/2026)

[Staging SIF autenticat sense fiscalització](26-pont-web-sif-operacio-pendent-2026-10-17.md): nova API privada `stage-pending.php` (HMAC PAY), client WEB signat i `SensitiveDiscountPendingCommercialStager`. Reconsulta obligatòriament la matrícula i el rebut WEB amb `FOR SHARE`; crea/reutilitza idempotentment a SIF una `commercial_operation` i `commercial_operation_party` **no fiscal i no pagada**, sense crear expedient o grant per defecte. Reintents amb la mateixa petició WEB poden conciliar una resposta SIF incerta. Configuració independent DEV OFF i classificació/rol/catàleg aprovats explícitament. Nous runners FakePDO/HMAC versionats, **encara no executats** en aquesta passada; 39/39 proves prèvies del writer WEB executades. Segueix faltant el dret per expedient UC-116 i el fence de pagament #996.


## 27. Formulari WEB amb resposta pendent sense checkout (17/10/2026)

[UI WEB amb confirmació documental pendent](27-ui-web-pendent-sense-checkout-2026-10-17.md): la branca actualitza `web/js1619773569/mostrarInscripcions.min.js` **sobre el blob exacte de main** `feb655868026c16d1d29bd3666fc05ff3e924fd9`. Abans de buscar el token de confirmació UC-107, reconeix JSON `PENDING_SIF` i `SIF_OPERATION_STAGED`, valida booleans que neguen pagament/plaça/cas i mostra un missatge de sol·licitud pendent en text segur. Fa `return` abans de la pujada de carnet llegat i de la redirecció a PAY. Nou runner estàtic versionat, encara no executat; queda tot desactivat per defecte i la UI ordinària es conserva exactament com a main.


## 29. Integritat pura de l'acoblament UC-107 / WEB (17/10/2026)

Nou `SensitiveDiscountPendingReceiptIntegrity` reutilitzat per `SensitiveDiscountPendingCommercialStager` abans de qualsevol INSERT a SIF. Contrasta exactament l'academic key UC-107 i el SHA256 de la cotització provisional WEB, exigint DNI/curs/any/edició/tipus i preus decimals canònics; no inclou dades privades ni crea drets. **33/33 PASS, 0 FAIL amb PHP 8.4.24 i 2 lints PASS**, blobs `8e3db172b29df698c08ef600939259bc2997d59b` i `79c0bc1792536557648c5f618016bf6529173bb0`, comparats amb git hash-object local. El runner complet FakePDO del SIF continua versionat però no executat. [Dossier](29-rebut-provisional-hash-canon-2026-10-17.md).


## 30. Selecció documental compatible amb el formulari WEB (17/10/2026)

[Selecció de descompte sensible i compatibilitat amb el formulari](30-seleccio-web-compatible-formulari-2026-10-17.md): el Javascript WEB envia `pagFrac='no'`, que ara és acceptat sense crear fraccionament. La política pura `UC020bPendingSelectionGuard` refusa USOC, CJ, docent novell, promocions, saldo, fraccionament i altres categories simultànies. S'executa abans de qualsevol connexió o mutex. **51/51 PASS, 2 lints PHP PASS** en PHP 8.4.24 amb SHA Git coincidents. Regressions addicionals del runner FakePDO complet versionades però encara no executades.


## 28. Contracte de resposta HMAC WEB→SIF sense autorització implícita (17/10/2026)

El client `web/inc/UC020bWebStageClient.php` ara deriva totes les respostes confirmades de `verifiedResponse()`, que obliga que `idempotency_reused` sigui un booleà real, que l'estat retornat tingui format vàlid i que no sigui un estat pagat, fiscalitzat o preparat per cobrar. També revalida `id_insc`, `subject_party_key`, UUIDv4 i les tres negacions explícites `sif_case_created=false`, `payment_enabled=false` i `fiscal_authorized=false`. Nou runner amb nou casos negatius afegits, **encara no executat** en aquest tall. No s'han aprovat estats comercials nous ni activat el bridge.


## 31. Reconciliació amb el codi original i cobertura TOTS (17/10/2026)

[Auditoria de tipus 0–8 i 11–99 i validació històrica INTRANET](31-reconciliacio-tipus-descompte-original-2026-10-17.md): el criteri funcional és **5–8 per a tots els cursos que tinguin tarifa vigent aplicable**; no es crea un catàleg manual per curs ni una tarifa fictícia. Els tres serveis UC020b admeten l'abast explícit `TOTS`, mantenint consulta real de WEB, permisos revocables i bloqueig de cobrament. Tipus 1/2/3 tenen comprovació automàtica diferent; 4–8 passen per Secretaria; 11–99 i codis `promocions` són mecanismes diferenciats, amb excepció històrica TIPUS=15. Quatre asserts nous versionats, encara no executats. Sense flags, merge ni DDL.

## 32. Actualització del codi UC-020b — 24/10/2026 (sense GO)

**Estat:** desenvolupament addicional en PR #973, sense merge a `main`. La fotografia documental anterior del 17–18/10 resta històrica en els seus SHAs; no atribuir els PASS antics als blobs nous.

- [49. Reconfirmació PDO false fail-closed](49-reconfirmacio-pdo-false-failclosed-2026-10-24.md): SELECT/UPDATE `execute=false` i `fetchAll=false` són error tècnic 503. Regressió de rollback i 9/9 PASS V8 estàtic, FakePDO PHP nou no executat.
- [50. Journal PDO fail-closed](50-journal-silent-pdo-failclosed-2026-10-24.md): SELECT/INSERT `execute=false` i `fetchAll=false` no poden crear `PRICE_PROJECTION`; 10/10 PASS V8 estàtic.
- [51. Finalitzador SIF fail-closed](51-finalitzacio-fetch-failclosed-2026-10-24.md): `fetchAll=false` i errors PDO de fetch s'identifiquen com indisponibilitat 503, no com falta de REVIEW; 11/11 PASS V8 estàtic.
- [52. Stage WEB→SIF amb lectures fiables](52-staging-web-sif-fetch-failclosed-2026-10-24.md): error de lectura de la matrícula/rebut no equival a inexistència i no habilita crear operació; 11/11 PASS V8 estàtic.

**Proves d'entorn i de checkout NO EXECUTADES:** FakePDO natiu dels quatre increments, PHP lint de HEAD actual, MySQL/InnoDB/locks, HTTP/HMAC, Stripe/Redsys, SMTP, outbox, PAY/SIF, factura i AEAT. Encara hi ha **decisions i configuracions privades no resoltes** (política/rols/grants 5–8, retenció de justificants, consentiment i fonts autoritatives, payment fence de tots els canals, possible fiscalitat). No inventar aprovacions ni passar flags d'OFF a ON.

**Dependències propietàries sense duplicació:** #963 de preview AP i compatibilitat POST, #1156 d'historial WEB, #1162 de política/ledger AP, #1097 ja a main per promocions 020c/d, UC116 i UC107 integrats parcialment. La futura composició de JS #963/#973 ha superat només contrast estàtic en la PR d'auditoria #1292, no un E2E ni un merge.

Sense merge, DDL, dades reals, desplegament, flags ni FTP.

## 33. Tres fronteres PDO restants endurides — 24/10/2026

[53. Preflight, projecció WEB i outbox fail-closed](53-preflight-web-outbox-pdo-failclosed-2026-10-24.md). El tall posterior de `main` revisat és `0393b9b277791c08b3c16e25749151492b6e775a`; **aquesta correcció segueix en PR #973, no integrada**.

S'han corregit selectivament els serveis `SensitiveDiscountProjectionPreflight` (SHA `92f0960e`), `SensitiveDiscountWebProjectionWriter` (SHA `a10f9c0d`) i `SensitiveDiscountNeutralNotificationOutboxService` (SHA `2941144e`): la resposta falsa de `fetchAll` i les excepcions PDO de fetch no poden autoritzar un estat, una matrícula modificada o una notificació. Els tres runners PHP FakePDO tenen noves fallades injectades, **no executades encara nativament**. Test estructural compost **15/15 PASS V8** sobre set fonts de GitHub, però **NO** equival a PHP, MySQL, HTTP ni GO.

**PENDENTS DE DESENVOLUPAMENT I DECISIÓ:** reconciliació transversal #963/#1156/#1162/#973; política documental 5–8, rols i grants, retenció, consentiment privat, fonts autoritatives i verificació real del bloqueig de cobrament intercanal. Abans de GO: tests PHP natius, MySQL/InnoDB/dues connexions, HMAC/HTTP/CSRF, WEB/PAY/SIF, Redsys i factura fiscal. Flags OFF; cap DDL, FTP, merge ni deploy autoritzats.

## 34. Enduriment de l'import documental, intake WEB i rebut immutable — 24/10

[Nou dossier 54](54-approved-amount-pending-intake-receipt-failclosed-2026-10-24.md): `SensitiveDiscountApprovedAmountBinder` (guard de prepare/execute/fetch, inclòs UPDATE CAS), `SensitiveDiscountPendingEnrollmentGuard` i `SensitiveDiscountWebReceiptVerifier` (error de lectura PDO no és absència de matrícula/rebut). Els fitxers s'han corregit i testat estructuralment **dins la PR propietària #973**, però segueixen fora de main.

**PASS de comprovació estàtica V8 (no PHP):** 16/16 del binder i 15/15 de la prova composta amb fonts GitHub, imports Node simulats. Les tres regressions PHP FakePDO estan versionades i **NO EXECUTADES nativament**. La implementació de 020b continua sense autorització de política/documentació/retenció/grants/consentiment privat i sense prova de fence de cobrament transversal. Cap merge/DDL/flags/FTP/deploy.

## 35. REVIEW i justificant originals abans de vincular l'import aprovat — 24/10/2026

[55. SHA de REVIEW de la UC-116](55-binder-review-payload-hash-2026-10-24.md) i [56. REVIEW + evidència READY sense canvis](56-binder-review-evidence-integrity-2026-10-24.md): `SensitiveDiscountApprovedAmountBinder` ha passat a verificar la revisió canònica i la seva prova documental original (estat READY, classificació RESTRICTED, no eliminada, `CONTENT_HASH` coincident) **sota lock SIF** abans de vincular `RESULT_DISCOUNT_AMOUNT`. Cap part del codi no habilita enllaç de pagament ni factura.

**Versió executiva de #973:** binder `6add66d77061cd4509bae2c301c86c7b7fd74348`, FakePDO `85b34003e379ff09ec6ce77c4cb9957390bbad17`, i tests de contracte de font `c4f5d911...`, `fd33ae0...` i `5dee9c7...`. **Reexecució de V8 estàtic amb el HEAD actual:** 17/17, 20/20 i 16/16 PASS (total 53 assercions de font). **NO EXECUTAT:** PHP natiu del FakePDO modificat ni MySQL real. Els programes continuen en aquesta PR DRAFT; no hi ha merge ni flags.

**La UC-020b global segueix NO-GO** fins a les decisions documentals, la política de retenció/autorització, la confirmació privada i la comprovació intercanal de cobrament de [l'issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304). No atribuir autorització de negoci al SHA ni als tests estructurals.

## 36. Compatibilitat UC-020b amb els dos previews POST d'UC-020a (24/10/2026)

[57. Preview POST coherent amb la matrícula documental pendent](57-reconciliacio-preview-post-ui-pendent-2026-10-24.md): #973 incorpora l'endpoint `calcularPreu.php` idèntic al de #1306 i modifica **només** les dues peticions GET de preu dins del seu JavaScript propietari perquè enviïn `doc` per POST. La resposta `PENDING_SIF/SIF_OPERATION_STAGED`, el retorn sense token ni plaça, la pujada privada UC-116 i les promocions ACUM0/1 es conserven.

**Proves executades:** 22/22 PASS del test estructural V8 compartit de privadesa/preview i 18/18 PASS de contrast d'invariants de la UI de matrícula pendent. **No executades nativament:** 66 proves PHP del preview, runner PHP de pantalla UC020b, navegador, MySQL i E2E. Els blobs JS complets de #1306 i #973 continuen diferint per la funcionalitat UC-020b; en consolidar, portar selectivament el bloc pendent i no sobreescriure el JS de main.

Sense merge/FTP/DDL/flags/desplegament. Els gates funcionals restants segueixen a [#1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304).

## 37. Recuperació de stage WEB amb lectures PDO fiables — 24/10/2026

[58. Recuperador de matrícula pendent sense falses absències SQL](58-recuperacio-stage-pdo-failclosed-2026-10-24.md): la lectura de sessió, engines InnoDB, índexs únics i llista de candidats ara distingeix `PDOStatement::fetch/fetchAll` buit legítim de `false/PDOException` i de `PDOStatement::errorCode()` fallit, i classifica també `prepare/bindValue/execute` com a error 503 neutre. S'han incorporat proves FakePDO per a les quatre etapes, més fallades de prepare/execute i SQLSTATE.

**Codi publicat a #973, encara NO a main:** `web/inc/UC020bPendingStageRecovery.php@66aff94ef1c80742e47ee277dbd1593b6d463034`, `web/tests/uc020b_pending_stage_recovery_fakepdo.php@e5ef429b271b4da85467fd42e69bf4f1985055b3` i `web/tests/uc020b_recovery_pdo_failclosed_source.test.cjs@a7c902fb31833acde86930c505c38516254879c8`. **Evidència 20/20 PASS estructural V8** sobre blobs GitHub exactes, imports Node simulats. **NO EXECUTAT nativament:** FakePDO PHP, `php -l` d'aquests blobs, MySQL 8/locks i script DEV. No s'han activat flags ni cap reintent de matrícula real.

## 38. No duplicar el bloqueig documental de pagament ja integrat a main

L'auditoria del 24/10 comprova que el guard WEB de `JasomNovicePaymentGate` i la ruta SIF de `RedsysCoursePaymentIntentService` a `main@175bb506...` ja **rebutgen el descompte documental 5–8 pendent de validació** i la ruta SIF revalida la procedència UC-116. La PR històrica #996 figura `CLOSED`/`NO MERGED`; no cal reobrir-la ni importar el seu servei de pagament ancestral. La política privada `payment_fence` del projecte UC-020b segueix sent un callback obligatori i sense default permisiu. No s'ha certificat el bloqueig de **tots els altres canals** (intranet, portal, workers).

Contracte de codi `sif/tests/uc020b_payment_fence_existing_guards_contract.test.cjs@78c2151a3813368ab304ed2bd2180d3a0595f466`, **11/11 PASS V8 estàtic**, imports Node simulats. Dossier de [recuperació i fronteres](58-recuperacio-stage-pdo-failclosed-2026-10-24.md) ampliat; completar la prova real intercanal amb la resta de l'issue #1304, sense flags/merge/FTP.

## 39. Estat SIF pendent canònic del registre WEB signat (24/10/2026)

[59. Registre signat WEB→SIF només `PENDING_VALIDATION`](59-registre-signat-estat-canonical-2026-10-24.md): a la PR #973, el client WEB, el servei SIF i l'endpoint intern rebutgen ara estats `REJECTED/CANCELLED/FAILED/PENDING_PAYMENT/PENDING_REVIEW` encara que el resultat digui `payment_enabled=false`. Cal identitat exacta d'operació, inscripció i subjecte, replay booleà i absència de drets fiscal, acadèmic i de pagament.

**Tests:** 14/14 PASS del contracte estructural V8 sobre sis fonts exactes de GitHub amb imports Node simulats. Prova PHP 8.4 parcial del mètode extret `verifiedResponse`: 13/13 PASS, no és l'execució de la classe de transport completa. Tests PHP propietaris ampliats però encara NO executats nativament en aquest tall. Política d'estat diferent de `PENDING_VALIDATION` no aprovada i deliberadament denegada. No s'han activat flags, fet merge, DDL o desplegament.

## 40. Proves PHP natives de transport intern HMAC i cURL — 24/10/2026

El defecte de `UC020bWebStageClient::stage()` que ignorava un `curl_setopt_array()=false` ha estat corregit al blob `4980c646462724b32854be42a7a27c854ae49713`: ara falla tancat **503 abans de `curl_exec`**, preservant l'ús obligatori d'HTTPS, verificació TLS, no redireccions, timeout i límit de resposta.

**Resultat PHP real, executat amb PHP 8.4.24 i SHA Git comprovats sobre els fitxers de GitHub:**

- [Evidència HMAC 32/32 PASS](../../05-proves-i-evidencies/UC-020b/2026-10-24-client-hmac-php-natiu-32-pass.md). Codi `UC020bWebStageClient.php@4980c646...`, runner `uc020b_web_stage_hmac_pure.php@66657002...`.
- [Evidència de cURL simulat 15/15 PASS](../../05-proves-i-evidencies/UC-020b/2026-10-24-client-curl-failclosed-php-natiu-15-pass.md). Runner `web/tests/uc020b_web_stage_curl_failclosed_pure.php@1725ae1fa00da166ee33b7add0718bce0fa669d0`; utilitzar **`php -n`**, perquè declara un cURL fals condicional i no fa connexions reals.
- Bateria nova `web/tests/run-uc020b-web-stage-offline.php@9881f48d0e8a0095056c1ba4879ec93a28b30d2f`: executa els dos tests en subprocessos i exigeix els seus resums canònics. **2/2 runners PASS (47/47 comprovacions PHP)**, lints PASS; també s'han provat `--list`, `--only=hmac`, `--only=curl-mock` i la denegació de ruta arbitrària (exit 64). El SHA Git del runner coincideix amb la còpia executada.

**Limitacions:** tests PHP de la classe real, però amb transport simulat o preparació HMAC sense xarxa. La xarxa HTTPS, el servidor HMAC, el FakePDO SIF, la recuperació WEB, MySQL, payment fence, permisos/grants, retenció, consentiment privat, i la validació funcional en hosting continuen PENDENTS. Les 47 assercions no autoritzen GO ni desplegament. No s'ha fet merge/DDL/FTP/flags.

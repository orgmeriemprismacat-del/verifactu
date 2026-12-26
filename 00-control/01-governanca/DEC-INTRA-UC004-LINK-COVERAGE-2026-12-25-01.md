# DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 — Anul·lació selectiva d'enllaços per cobertura

**ACORDADA expressament per Meriem el 25/12/2026.** Desenvolupament transitori i integració main autoritzats, sense activar cap flag. Complementa DEC-INTRA-UC004-MAIL-PAY-2026-12-25-01 (la política abans pendent de confirmar queda aprovada, no es declara desplegada).

## Regla de negoci

- Per defecte anul·lar el cobrament de l'enllaç original quan la nova factura cobreix tot l'import pendent al qual aquell enllaç dóna dret. Per a factures de diverses matrícules, individualment per matrícula i quota, mai per import global. La cobertura parcial restringeix l'import del vell canal a la part no coberta.
- USOC de finançament compartit: conservar la quota de l'alumne si la factura només cobreix la quota de l'entitat. USOC afiliació ordinària: no excepció general. No inferir el model per TIPUS_DESC=4.
- No anul·lar accés acadèmic, factura, deute ni cobraments existents. No invalidar una comanda bancària amb resultat desconegut; conciliació prèvia. No retirar un canal sense un substitut autoritzat i operatiu.
- A Consulta de factures: copiar, reenviar, invalidar i regenerar l'autorització de pagament per factura i consultar intents/cobraments. Aplicar ACL d'edició i CSRF, revocació durable, token opac, destinatari verificat; no reutilitzar l'IDPAG ni un enllaç d'una altra matrícula. Aquests controls queden pendents del terminal de factura; no simular-los amb botons inerts.

## Presentació PAY

Només titular «Enllaç de pagament anul·lat», text «Aquest enllaç de pagament s’ha anul·lat. Si tens algun dubte, posa’t en contacte amb Secretaria.» i codi opac PAG-… que es correlaciona amb el registre de bloqueig al log privat. No mostrar dades de matrícula, factura, pagador, causa econòmica o accions de pagament.

Implementada la mostra per revocacions ja persistides, en invitació individual nativa firmada i handoff v1/USOC verificat al renderer privat DEV/TEST. Es conserva la resposta indistinguible dels antics locators CBC abans de verificar l'accés; no revelar l'existència/estat de matrícula a un locator no autenticat. Errors de BD/token no són anul·lacions. La referència és de suport via log, no hi ha encara cerca de Secretaria per codi.

## Estat

- Implementat: avís derivat del registre de revocacions existent, contracte pur de decisió per capacitat atribuïble i verificació de transició, manifest del renderer.
- Pendent: terminal TPV per factura amb assignacions múltiples, prova de quota USOC, aplicació automàtica de la política sota els locks compartits, exclusió d'intents Redsys i accions de gestió de l'enllaç. No s'ha escrit cap revocació addicional ni s'ha obert el TPV. El contracte pur no és autorització econòmica.
- Proves: PHP WASM lint i nou contracte pur PASS, regressió source-block PDO 19/19 PASS. HTTP/visual/SMTP/MySQL i TPV hosting NV. Cap flag, desplegament o DDL.


## Seguiment tècnic — preflight de cobrament per factura

`InvoicePaymentLinkScope` recupera l'acceptació fiscal UC004 agrupada (també la variant nova d'una sola matrícula, sense ampliar els altres consumidors), reclama els locks de matrícula per ordre, revalida els imports i lots SIF i la identitat/pendent WEB, rebutja imports amb moviments aliens i detecta intents sense cobrament i cua conciliats. Només s'accepta afiliació USOC ordinària explícita i validada; qualsevol quota de finançament USOC necessita autoritat específica i no es revoca. No hi ha encara bloqueig de tots els escriptors WEB per tota la transacció; la lectura no és autorització ni emet token. Els intents cancel·lats o denegats requereixen reconciliació conservadora; manca integrar la prova de retirada bancària. El resultat mai autoritza substitució. Cap endpoint nou, callback o escriptura de revocacions; gestió d'enllaç, cobrament TPV i projecció pendents. Prova pura i lint PHP WASM PASS; SQL MySQL, HTTP, Redsys i concurrència NV. No s'activa cap flag.

## Terminal candidat DEV, 25/12/2026

- Nou terminal PAY amb token HMAC versionat, import SIF recalculat, reserva exclusiva de comanda, processador Redsys i CHARGE sobre la factura original amb lots per matrícula. Publicació i bloqueig de l'enllaç original en una sola transacció, sota el fence compartit. No s'autoritzen nous intents amb cobrament pendent; no es reactiven els enllaços originals quan es revoca el substitut.
- Consulta de factures: lectura, generació, còpia, reenviament al contacte fiscal verificat, revocació i regeneració amb ACL i CSRF. La versió obsoleta no pot modificar una invitació.
- Quota finançada USOC, cobertures parcials, rectificacions i intents no conciliats resten fora del terminal candidat. Afiliació ordinària validada pot entrar. No s'anul·len enllaços en aquests casos exclosos. Pendent terminal especialista per quota d'entitat i retirada acreditada d'intents denegats/abandonats.
- Migració `2026_12_25_000090_invoice_payment_link.sql` pendent d'execució. `SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED` absent/OFF per defecte; clau privada `SIF_INVOICE_PAYMENT_LINK_TOKEN_KEY_HEX` (32 bytes). Requereix fence qualificat i TPV de proves. No s'han modificat flags, secrets, BD ni desplegaments. No GO de DEV/PRE/PROD.
- Validació: lint PHP/JS i proves pures de token, pla, preflight i avís; MySQL/HTTP/Redsys/SMTP i concurrència real no verificats.

## 26/12/2026 — ampliació expressament demanada per Meriem

- **USOC entitat candidat DEV:** identificar exclusivament `usoc_financing_case.UUID_ENTITY_INVOICE`, relació fiscal immutable `USOC_ENTITY` invisible a l'alumne, quota estudiant ja acreditada i model WEB explícit. L'enllaç s'ofereix a Consulta de factures i es publica postcommit en el circuit UC086 qualificat; mateix ACL/CSRF i gate. La comanda té UUID de factura i no IDPAG de l'alumne. El callback assigna el CHARGE només a la factura de l'entitat, reconcilia el cas sota SIF, no afegeix fons d'alumne ni projecta WEB PAGAMENT. No anul·la l'enllaç original d'alumne.
- **Recuperació:** ordre pendent vigent sense cap evidència de notificació pot recuperar exactament el mateix DS_ORDER (no n'emet un altre). Denegació final signada i journal únic coherent: acció autenticada de Consulta, mateix lock bancari, comprovació d'absència de diners/cua i registre immutable `invoice_payment_link_retirement`; revoca el token antic i permet regenerar després de revalidar. La prova es torna a verificar fins i tot amb el gate apagat. Absència de callback, caducitat, REVIEW o contradicció NO són prova de no cobrament; la retirada d'intents caducats sense callback segueix pendent de font bancària externa acreditada.
- **Cobertura parcial:** es calcula l'import facturat i el romanent original individual; es mostra a Consulta de factures. No es publica ni s'invalida el canal original en aquest cas: el circuit UC014 actual imposa una única reclamació UC004 que cobreixi tot el contracte, i el terminal i el callback impedeixen una nova F1 pel romanent. Cal connectar un propietari fiscal del romanent (amb per-matrícula/per-quota, exclusió de concurrència i mateixa prova al callback); no s'autoritza mitjançant una deducció de quantitats a la UI.
- **Evidència:** PHP/JS lint, quatre proves sense BD i una prova de contracte de denegació amb fixture offline; no són proves MySQL ni comprovació de Redsys. Migració addicional `2026_12_26_000091_invoice_payment_link_retirement.sql` pendent d'execució. Mateix flag `SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED`; cap activació, desplegament, correu o cobrament real. PRE/PROD no autoritzats. No es declara tancat el circuit.

## 26/12/2026 — Romanent i conciliació sense callback (ampliació demanada expressament)

- **Romanent ordinari simple candidat DEV:** per una única inscripció CURS ordinària, sense cobraments previs ni descompte dels circuits especials 1/4, es conserva l'enllaç original. El substitut cobra només la capacitat fiscal acreditada, i el propietari CURS no pot crear el segon intent fins que la primera factura s'hagi cobrat completament i el callback estigui processat. Es revalida el mateix IDPAG, filiació fiscal UC004, custòdia del token, lots, comanda i saldo; només s'emet F1 per l'import exacte no cobert. La numeració, CHARGE, idempotència i projecció WEB passen pels propietaris originals, incloent el rebut anterior sense IDPAG. L'arranjament és seqüencial, no simultani. Reutilitza el destinatari fiscal validat pel circuit de continuïtat CURS. La UI informa del romanent. Les cobertures parcials agrupades, rectificades, amb fons previs o de circuits especials segueixen excloses: evitar anul·lar el canal original o autoritzar diners sobre una topologia no acreditada.
- **Conciliació sense resposta:** reutilitza el panell privat UC112 `/sif/recuperacio-pagaments/`, mateixa ACL d'operador únic amb autenticació recent, preview i confirmació CSRF. Per una comanda caducada només s'admet comprovació externa real de no cobrament i tancament definitiu amb referència, SHA-256 i data UTC posterior al venciment; es conserva l'evidència original en custòdia privada. És una acreditació operativa manual, no consulta automàtica de l'adquirent. Sota lock bancari i transacció SIF es comprova el token/congelat i absència de notificacions, journal, cua, CHARGE, enllaç fiscal o reclamació; es retira l'intent, es revoca el token i s'audita l'actor. Una contradicció posterior impedeix nous diners; no es genera cap DS_ORDER automàticament. Migració `2026_12_26_000092_invoice_payment_link_external_bank.sql` pendent d'execució.
- **Evidència:** sis proves PHP sense BD, lint PHP/JS; MySQL, Redsys, concurrència, HTTP i projecció WEB física pendents. No s'activa cap flag ni s'executen migracions. Mateixos gates DEV; cap autorització PRE/PROD. No es declara implementat el romanent de totes les topologies.


## 26/12/2026 — Romanents UC004 per membre (ampliació expressa)

- Candidat DEV: factures UC004 agrupades amb IDPAG diferents; el terminal cobra només la capacitat fiscal pendent de tots els membres i conserva l'enllaç original del romanent. La segona operació CURS exigeix el rebut signat/projecció processada i els lots exactes del membre, no el total de la factura. S'emet només pel descobert exacte; el projector suma únicament els lots propis. Cobraments previs directament atribuïts a la mateixa arrel: CHARGE complet d'una única assignació, imports reconciliats i sense ordres bancàries obertes. Afiliació USOC explícita validada; la quota d'entitat segueix separada.
- Rectificació agrupada per diferències: cadena fiscal i imports per membre acreditats; no es transforma una reducció en deute. Si el membre reduït no coincideix amb el nou contracte WEB, es bloqueja. Es congela la capacitat fiscal corregida; l'assignació TPV només rep l'excepció durant el callback verificat. Per un membre no reduït, el romanent exigeix prova de la mateixa arrel i rectificacions verificades sense efecte en aquest membre.
- Fora de l'admissió: substitucions amb document fiscal nou, membres anul·lats/zero o amb excés, diners històrics sense atribució directa, compensacions/devolucions, altres factures prèvies, PACK/GRUP d'IDPAG compartit, REGAL, alumne USOC finançat i descompte 1. No es crea una autorització per aquests casos. La quota USOC entitat manté el seu propietari preexistent.
- Set proves PHP sense BD PASS (inclosa conservació de lots, diners previs, reduccions, separació d'afiliació/finançament), lint dels 12 fitxers PHP PASS. MySQL real, Redsys, HTTP, concurrència i projecció WEB física NV. No s'activa cap flag ni es fa desplegament o migració. No GO de DEV/PRE/PROD.

## 26/12/2026 — Substitució acreditada i quota USOC en baixa individual (ampliació expressa)

- SUPERADA PARCIALMENT l’exclusió de substitucions de l’apartat anterior: romanent seqüencial del membre no reduït, rebut original i lots acreditats, document substitutiu efectiu i destinatari revalidat sota bloqueig d’emissió. No s’amplien la resta d’exclusions ni es recupera cap import anul·lat.
- Dues quotes USOC separades en consulta de baixa individual: la quota de l’entitat no forma part del fons de l’alumne i no es pot reservar com si ho fos. No s’atorga cap autorització de devolució; pendent executor/ACK propi i custòdia independent de l’entitat.
- Ampliació sol·licitada per Meriem el 26/12. Codi transitori, cap flag activat. Evidència: [romanent i quotes](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-26-uc004-romanent-substitucio-quota-usoc.md).

### 2026-12-26 — extensió de la continuïtat en mode transitori

La substitució agrupada amb prova UC004 pot publicar i recuperar el romanent mantenint l'arrel econòmica original i congelant el document fiscal efectiu; checkout, callback, correu i consulta comproven aquesta identitat. Les intencions anteriors continuen subjectes a conciliació i no es traslladen a cegues. En DEV, els lots històrics només entren al càlcul quan tenen vinculació fiscal íntegra, exclusiva i acreditada al moviment original; no s'atribueixen per coincidència d'import. Els propietaris natius PACK/GRUP revaliden els lots previs atribuïts abans del cobrament. USOC entitat exigeix rebut exclusiu de la quota de l'entitat. No s'activen flags ni es fan migracions. Pendents: terminal agrupat amb IDPAG compartit i rectificacions PACK/GRUP, REGAL amb diversos cobraments, quota alumne USOC parcial, atribució de lots històrics encara no acreditats i fraccionaments de lots històrics. Validació MySQL/TPV posterior a migració.

### 2026-12-26 — lots originals dividits i delta d'assignació històrica

Aprovació expressa de Meriem: completar terminals i casos especials, mode transitori, cap flag. En aquesta ampliació els lectors i el propietari de cobrament natiu PACK/GRUP utilitzen la vista fiscal de fragments instal·lada, amb conservació de l'import original, identitat de propietari/rebut/matrícula, límits de línia i bloqueig del moviment físic; la recuperació històrica reconeix una assignació prèvia positiva inferior al lot fiscal acreditat i afegeix només el delta, preservant tipus i rebut originals. No es creen cobraments ni factures per reparar aquesta assignació. La prova no-DB cobreix 15 casos, més suites UC016/UC088. No s'activen flags, no s'apliquen migracions. Resten terminal d'enllaç unificat IDPAG i rectificacions PACK/GRUP, REGAL amb múltiples cobraments, quota alumne USOC parcial, historial sense evidència d'origen o amb disposicions no reconciliades. Pendent validació fiscal dels supòsits especials i MySQL/TPV físic; NO GO operatiu.

### 26/12/2026 — propietari monetari USOC entitat

[Decisió específica](DEC-USOC-ENTITY-REFUND-OWNER-2026-12-26.md): preflight i execució UC013 amb compte independent, cap lot de matrícula. Executor individual FAC044 pendent. Gates preservats, QA física NV.

## 26/12/2026 — REGAL des de factura manual (candidat DEV)

- Emissió íntegra per transferència confirmada: previsualització sense escriptures, mateix bloqueig nominal de REGAL que el TPV, propietari comercial original o preparació nativa després de la confirmació. La F1, CHARGE, assignació, dret REGAL i ACK es confirmen en una mateixa transacció SIF. Es verifica el dret i el rebut original en recuperar. Sense nova numeració en una recuperació incerta.
- Mateix gate especialista DEV i permisos d'emissió i conciliació, sense alterar flags. Qualsevol historial TPV, imports parcials, cobertura existent, propietari ambigu o contradicció queda en conciliació. Correu sota gate existent. Projecció WEB FACT_REL i proves físiques MySQL/HTTP/concurrència pendents; no GO.

## 26/12/2026 — Recuperació postcommit REGAL i comanda original USOC alumne

Petició expressa de Meriem: acabar els terminals especialistes i integrar main transitori, cap flag. S'amplia la recuperació de REGAL després de #2364: l'UUID de factura i CHARGE confirmats provenen del comandament original; UC047 i el seu journal versionat actualitzen només el resum WEB, amb compte dedicat i amb les mateixes gates d'escriptura. Si no consta un ACK versionat verificat del mateix regal, el resultat fiscal continua COMMITTED i només permet recuperar la projecció. `FACT_REL` és una referència numèrica llegat: no es grava una UUID ni un número inventat, ni es toca `USAT`. L'alternativa de reemetre factura o repetir pagament és descartada.

USOC alumne: recuperar només la tasca de cua absent del mateix DS_ORDER signat, via worker natiu USOC_ALUMNE. Sota lock original de comanda, edició, matrícula i transacció, es comproven l'import íntegre de la quota congelada, model ENTITY_FINANCING, notificació i evidència signades, zero cobrament WEB, absència de casos, fons, factures i altres intencions; no es registra CHARGE ni es toca quota entitat des de la pantalla. No s'amplia a cobrament parcial ni a incidents ja materialitzats. Es conserva el gate TPV existent, ACL i rols de conciliació/USOC.

UC047: la comprovació de grants del perfil `invoice_summary` ha d'admetre exactament INSERT per columna a les taules versionades estat/història i UPDATE només dels camps de revisió d'estat. Història append-only, sense DELETE ni UPDATE; resta de perfils no admet INSERT. Plantilla SQL comentada per DEV/PRE/PROD, no executada. Tests PHP WASM i lint PHP/JS PASS; MySQL/HTTP/TPV, permisos efectius i projecció real NV, cap GO. PACK/GRUP terminal compartit, parcials REGAL i USOC alumne, rectificatives especials i atribució històrica complexa segueixen oberts.


## 26/12/2026 — Terminal PAY compartit PACK/GRUP de factura manual

Acord exprés de Meriem: completar factura manual en mode transitori, cap flag activat. Per a REGAL fraccionat, la caducitat del dret comença quan es completa el pagament íntegre (no amb el primer ingrés). Aquesta regla encara requereix el productor REGAL parcial; no s'activa ni s'inicia cap dret en aquest increment.

- La publicació/rotació i el checkout UC004 admeten una única F1 nativa abans de cobrament que cobreixi íntegrament el PACK o GRUP, una sola operació comercial i tots els membres, sense cobrament ni intent TPV original previ. Es congelen graf, IDPAG comú, receptor, ALTA i imports nets per línia. Quota USOC i altres orígens exclosos.
- Sota FLOW i el fence existent, la substitució del vincle original compartit és atòmica amb la publicació. El guard natiu impedeix noves comandes PACK/GRUP i reusos sota la mateixa identitat; no es cancel·la una autorització bancària pendent. Cal aplicar prèviament `2026_12_26_000193_shared_invoice_payment_link.sql` al SIF (no executada).
- Checkout PAY demana document declarat de qui paga; es conserva només la classificació i hash, no es pressuposa titularitat bancària ni que pagador i destinatari fiscal coincideixin. Callback signat crea un únic CHARGE amb l'IDPAG original, assignació a F1 existent, lots i propietat nativa via SharedReceiptFundPersistenceService en la mateixa transacció. Reintent verifica el rebut original; projecció WEB absoluta compartida i resum UC047 existents, sense emissió nova.
- La factura manual compartida pot publicar el vincle postcommit quan el gate existent ho permet; una incidència de publicació no desfà la F1. Consulta de factures reutilitza les accions UC004. Cap flag, ACL, configuració ni desplegament modificats.
- Abast pendent: PACK/GRUP amb cobraments previs, parcial o multioperació, substitucions especialistes, REGAL/USOC alumne parcial i atribució històrica complexa. QA MySQL/HTTP/TPV físic i migració NV; cap GO d'entorn.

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

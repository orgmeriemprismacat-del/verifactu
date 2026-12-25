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

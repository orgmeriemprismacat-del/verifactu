# DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01 — Només PACK íntegrament actius

**ACORDADA per Meriem el 01/01/2027:** «deixa lo del repartiment dels packs antics per quan fem un canvi de curs. Ara mateix fem-ho només pels packs que estan actius perque sino tindrem problemes».

## Motiu i abast

Prioritzar l'operativa WEB/SIF sense alterar el repartiment comercial d'un pack antic abans que calgui gestionar un canvi de curs. Se supera l'excepció d'acceptar una cohort parcialment activa amb membres C/X de [DEC-MIG-PACK-ACTIVE-COMPOSITION-2027-01-01-01](DEC-MIG-PACK-ACTIVE-COMPOSITION-2027-01-01-01.md). Es difereix també la normalització històrica en bloc de DEC-MIG-PACK-FINAL-2027-01-01-01/02; els originals, la reconstrucció econòmica independent i la conciliació d'execucions ja efectuades no es cancel·len. No s'autoritza cap escriptura de producció.

- A: únicament `OPERATIONAL_UNPAID`, tots els membres no D amb estat 0/1/M, mateix titular, tipus P, composició original completa, sense C/X, PAGAMENT zero i sense factura, pagament, despesa, fons o intent. D/d segueix exclòs de l'evidència econòmica.
- Amb un membre C/X es difereix **tota** la família (`DEFERRED_HISTORICAL_MEMBERS`), fins i tot si no té imports o té marcador de pack idèntic. Cap preu o saldo dels membres es recalcula. Els íntegrament històrics queden preservats.
- Per prudència, «actiu» també requereix prova del conjunt exacte publicat pel checkout en els dos catàlegs (predicats vigents de packs/curs/informacio). Un catàleg cru exacte que ja no està ofert no és permís de recàlcul (`DEFERRED_INACTIVE_PACK / PACK_NOT_CURRENTLY_OFFERED`). No es pressuposa una data de finalització o un estat acadèmic; si un pack encara permet cobrament però ja no és publicat, queda diferit fins al contrast individual. Resoldre primer identitat original única, no preferir un altre pack només perquè estigui publicat. Les tarifes es mantenen originals a la data d'inscripció, no les d'avui.
- El propietari i la cua deneguen PREVIEW/PREPARE/APPLY històrics nous. La reconciliació de runs aplicats conserva els seus guards, empremtes i evidència; no substituir una execució en curs ni forçar la recuperació amb una versió diferent. El nou PREVIEW segella `20270101-PACK-ACTIVE-ONLY-04`; els informes anteriors no s'admeten per a PREPARE/APPLY. El pla i el writer exigeixen prova d'abast només actiu; el catàleg es rellegeix en el preflight, amb les mateixes portes de còpia i permís. Les famílies explícitament diferides es comptabilitzen separades de les incidències del subconjunt actiu.
- Es documenta la decisió futura de tractar els packs antics quan hi hagi un canvi de curs; no s'implementa aquí una regla de canvi de curs, no es modifiquen UC, checkout, factures originals o moviments de fons.

## Alternatives descartades

Repartir parcialment famílies C/X, normalitzar totes les matrícules antigues només perquè l'estat sigui 0/1/M, inferir que un pack no publicat està acadèmicament acabat, seleccionar un nou pack per corregir un antic, modificar captures de checkout o executar una normalització global. Els casos no acreditats es diferiran.

## Traçabilitat i proves

DOCUMENTAT i IMPLEMENTAT al migrador i panell mestre. PROVAT localment amb PHP 8.3 WASM, contractes d'abast, catàleg publicat/arxivat, cohort mixta, candidat i bloqueig de ruta històrica, 53 checks de workflow i regressions AUTH, panell i reconstrucció. No E2E MySQL/PROD ni FTP; no SQL d'escriptura, crons modificats, permisos, flags, cobrament o reemissió. NO GO. Sense impacte funcional en l'inventari INTRANET: només es restringeix la migració privada, no es toca el flux de canvi de curs.

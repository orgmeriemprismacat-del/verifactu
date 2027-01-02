# DEC-PAY-HISTORICAL-OTP-UI-PARITY-2026-12-30-01 · Paritat visual dels enllaços històrics de pagament

- **Data:** 30/12/2026.
- **Origen:** Meriem, conversa de revisió PAY-DEV de PrisMa: demana corregir l'aspecte de la recuperació prenent el pagament actual com a model, per a CURS, GRUP, PACK i REGAL.
- **Estat:** ACORDADA pel que fa a la paritat visual; correctiva tècnica de l'acord preexistent #2172 (no és una nova regla de negoci ni una autorització de desplegament).
- **Abast:** PAY, UC-014/015/016/017, recuperació d'enllaços antics; cap canvi funcional d'INTRANET, WEB, fiscalitat o dades.

## Diagnòstic i criteri

L'acord [#2172](../../documentacio/05-proves-i-evidencies/2026-12-11-enllacos-historics-pagament.md) del 13/12 determina que l'enllaç històric ha d'obrir el shell ordinari de PAY amb verificació OTP neutra. El controlador emetia el panell amb els IDs i classes correctes però fora de `.form-dades`. Tant `pagamentInscripcio.min.css` (CURS/REGAL) com `pagamentGrup.min.css` (PACK/GRUP) apliquen botons, colors, marges, inputs i adaptació mòbil mitjançant selectors descendents de `.form-dades`. No és una manca de dades de disseny; la limitació de dades de negoci és intencionada.

Reutilitzar l'embolcall `d-flex flex-column`, el títol `h1.mb-4` i el contenidor canònic `.form-dades`, sense CSS nou, sense formulari de cobrament buit ni placeholders econòmics. El títol deriva només de la ruta pública, ja coneguda: «Pagament d’inscripció» a `/pagament/` i `/pagaments/`, «Pagament d’un regal» a `/regal/pagament/`. PACK i GRUP comparteixen el mateix panell neutre; no es determina l'origen concret ni es consulta una matrícula històrica CBC durant el GET de presentació. No mostrar nom, document, correu, curs, participants, imports, estat o dades fiscals abans del grant.

Després de l'OTP vàlid, conservar la promoció existent al token canònic i nova vista de la mateixa ruta; les pàgines normals resolen CURS, PACK, GRUP o REGAL segons l'abast acreditat. No canviar l'enviament d'OTP, el límit d'intents, la revocació de les invitacions natives, els guards, el contracte del token, el flag, el redirect, el pagament ni l'emissió. Es conserva DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01 i DEC-PAY-ACCESS-OTP-2026-11-14-01; no es supera cap decisió.

Alternatives descartades: disseny independent amb CSS duplicat (deriva visual), renderitzar una compra amb dades no autenticades o imports ficticis (privacitat, errors i confusió). No cal modificar els templates normals ni el mirall de checkout per ajustar el controlador SIF.

## Traçabilitat i evidència

- Runtime: `sif/src/Http/HistoricalPaymentAccessController.php` (només HTML i còpia neutra).
- Test: `sif/tests/Unit/HistoricalPaymentAccessTest.php` amplia la cobertura de les tres rutes, contenidor/títol, IDs únics del client, pas ocult i absència de dades/formulari, i conserva la denegació si s'intenta usar una altra ruta.
- **DOCUMENTAT / IMPLEMENTAT:** candidat en branca. **PROVAT parcialment:** `node sif/tests/Unit/HistoricalPaymentOtpUiTest.js` PASS (3 rutes, 5 denegacions de redirect, OTP canònic i reinicialització). Comprovació estàtica local del fragment HTML del controlador i dels selectors de CSS canònics per als quatre tipus PASS; no equival a PHP executat ni render de navegador. No hi ha PHP CLI ni binari Chromium funcional en aquest executor; prova PHP ampliada i paritat visual real pendents.
- **VERIFICAT / DESPLEGAT:** no. Validar amb el runtime PHP del projecte i confirmar en PAY-DEV desktop/mòbil amb enllaços QA autoritzats de CURS, PACK, GRUP, REGAL; després de verificar OTP, comprovar que s'obre la pàgina canònica amb els imports/estat del cas. No enviar correu real, cobrar, canviar flags o desplegar sense autorització. Cap canvi fiscal ni necessitat de migració.

**SUPERADA PARCIALMENT PER [DEC-PAY-PREFLIGHT-PAGAMENT-PROD-2027-01-02-01](DEC-PAY-PREFLIGHT-PAGAMENT-PROD-2027-01-02-01.md)**: comprovar abast abans de l'OTP només per localitzadors autenticats o CBC original acreditat; usar contenidor agrupat canònic; CBC no acreditat manté resposta neutra.

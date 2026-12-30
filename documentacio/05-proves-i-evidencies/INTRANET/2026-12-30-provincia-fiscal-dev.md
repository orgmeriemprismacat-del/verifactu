# Reprova DEV · Proposta comuna de província fiscal · 30/12/2026

Àmbit: FAC-036, FAC-037/UC004, UC074, UC013/USOC i WEB/PAY (UC014/UC015/UC016/UC017/UC088), amb la decisió [província fiscal comuna](../../../00-control/01-governanca/DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01.md). Sessió autenticada INTRANET DEV i visites a WEB/PAY DEV. Mode transitori; sense canvi de flag, SQL, credencial de base de dades, accés phpMyAdmin, emissió definitiva, cobrament o enviament fiscal.

## Verificat físicament a DEV abans de les correccions d'aquesta reprova

| Circuit | Evidència | Resultat |
|---|---|---|
| FAC-036 independent | CP 17486 → Girona; 08001 → Barcelona; edició expressa Tarragona es conserva amb CP 28001; FR retira la proposta i ES la recupera | PASS proposta. En canviar modalitat de cobrament s'observa estat de data de servei residual (corregit al codi). |
| FAC-036 inscripció CURS | IDPAG de prova 3000049: receptor recuperat Girona; nou receptor 08001 → Barcelona; CP 99999 sense proposta; seleccionar de nou receptor original recupera Girona. Previsualització PDF SIF Girona, preu 70 − 14 = 56, IVA exempt E1 | PASS proposta i previsualització |
| FAC-036 PACK | IDPAG de prova 3000041: Girona al receptor original; PDF SIF preu 180 − 45 = 135, IVA 0 | PASS proposta i previsualització |
| FAC-036 GRUP | IDPAG de prova 3000045: Girona amb CP 17486 al responsable, tres participants. Previsualització rebutjada per SIF ref PAY d21a3397c9ce5f6c / INTRA 41a619cb1fef2bc1. Operació ja facturada 3000060 no es repeteix. | PASS proposta; revisió fiscal bloquejada, arrel pendent de log PAY |
| FAC-037 / UC004 | Receptor entitat d'Olot (17800) → Girona, canvi a entitat Barcelona (08028) → Barcelona; FR retira proposta ES, ES la recupera | PASS proposta en draft |
| UC013 / USOC finançament | 08001 → Barcelona; 17486 → Girona; FR neteja proposta; amb ES i província manual Madrid queda intacta quan es canvia a 43001 | PASS proposta en draft; canvi de curs no verificat físicament |
| FAC-036 correcció receptor | Formulari de rectificació fiscal accessible; província editada Tarragona conservada amb CP 28001 | PASS conservació expressa; no rectificació emesa |
| UC074 tractament factura | Pàgina retorna 503 de revisió no disponible | BLOQUEJAT, no acreditat físicament |
| WEB CURS checkout | 503 de consulta inscripció a la pàgina de curs a DEV | BLOQUEJAT; no es declara verificat WEB, PACK, GRUP, REGAL ni receptor de checkout |
| PAY recurs comú | GET /js1619773569/prisma-fiscal-province.js retorna 404 tot i que la ruta és a l'allowlist de main | BLOQUEJAT en el desplegament; no es pot confirmar el motiu del 404 sense desplegament/log |

No es declara verificació física dels subcircuits TPV, canvi de curs USOC, REGAL ni de tots els formularis WEB/PAY. Les comprovacions de codi i miralls no substitueixen una prova HTTP autenticada.

## Implementat en aquesta reprova

- En canviar explícitament modalitat de cobrament manual, netejar l'estat residual de servei completat/data; mantenir la validació obligatòria original i no esborrar una data quan només s'actualitza la mateixa modalitat.
- PAY: allowlist exacta GET/HEAD i inventari FTP per a dos JS existents que les plantilles fiscals carreguen (prisma-autocomplete-off.js, prisma-email-reentry.js), sense ampliar l'àrea privada.
- Sincronitzar dos miralls preexistents desalineats de GRUP amb la font WEB i els seus SHA256 de release, també el panell d'accés històric ja existent; no modificar els permisos ni activar gates.
- Preflight privat UC014: comprovar ruta exacta del recurs i discriminar ROUTE_NOT_READY, FILE_NOT_READY i VERSION_MISMATCH. Informar l'estat REGAL_FISCAL sense crear gate nou.
- Reprova offline de plantilles fiscals i dependències, miralls, SHA256, mètodes HTTP admesos i no exposició del helper privat.

## Provat localment

- Node: fiscal-province-proposal-no-db.cjs (52 prefixos i paritat), manual-invoice-collection-service-reset-no-db.cjs, uc088_recipient_billing_prisma_shell_no_db.cjs (34/34); sintaxi JS PASS.
- PHP WASM: run-uc014-pay-private-asset-readiness-no-db.php (13 scripts, plantilles i SHA256, abans fallava pel mirall GRUP); sintaxi preflight i plantilla GRUP PASS.
- Sense BD i sense FTP; aquestes proves no certifiquen un desplegament. No s'ha reobert cap control fiscal ni s'ha modificat un snapshot.

## Següent comprovació

Pujar els fitxers de runtime corregits a INTRANET/PAY. Verificar que la configuració de rutes i la release privada (inclòs prisma-fiscal-province.js i els dos helpers existents) corresponen al mateix main. Repetir formularis WEB/PAY quan WEB respongui correctament. Investigar la referència GRUP al log PAY original sense repetir una emissió, i UC074 amb el seu circuit autoritzat. No activar flags.

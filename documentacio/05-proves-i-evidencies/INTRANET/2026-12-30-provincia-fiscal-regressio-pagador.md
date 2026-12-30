# Regressió de facturació · província i canvi de destinatari · 30/12/2026

## Abast i contracte

Revisió de main posterior a #2877, que havia acreditat propostes a INTRA DEV i previsualització PDF CURS/PACK. Mateixa [DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01](../../../00-control/01-governanca/DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01.md), shell comú INTRANET [DEC-INTRA-SHELL-COMU-2026-12-25-01](../../../00-control/01-governanca/DEC-INTRA-SHELL-COMU-2026-12-25-01.md). No canvi de regla fiscal, flags, ACL, escriptor, BD, hash, cua o emissió; cap modificació de factura existent.

- AL-021/025: el gestor de pagador contextual tenia camps fiscals editables ZIP/país/província sense helper comú. Es vincula el helper abans del renderitzat i es reinicia la suggerència després de carregar cada destinatari. Entitat existent sense país no assumeix ES, nova entitat conserva el default original ES; una província existent o manual preval. Les dades queden al draft i segueixen el mateix circuit d'aprovació i directori; no es toca el backend.
- FAC-036: els controls fiscals de factura independent i vinculada ara invaliden la proposta en rebre també change, inclòs autocompletat natiu que no emet input. No s'invalida una comanda ja enviada/confirmada ni es modifica la lògica de recuperació. Revisió fiscal i mail finals segueixen exigint el fingerprint original.
- WEB/PAY: la proposta comuna distingeix l'edició manual change-only i sincronitza la necessitat de província amb país ES en els 5 formularis fiscals. Per altres països no imposa una província espanyola. El servidor continua autoritat, les seves validacions no canvien. Versionat dels scripts d'INTRA i checkout i SHA256 dels vuit recursos privats afectats; paritat exacta WEB/PAY i rutes originals intactes.
- UC004 i USOC/UC074: es conserva el contracte del helper; UC074/USOC reversionen el recurs comú. Es mantenen gates i el disseny existent; no es força el circuit UC074 si la lectura no està autoritzada/disponible.
- El gestor escolar FAC-022 i el contacte OTP separat AL-021 no editen domicili fiscal: no se'ls afegeixen camps ni controls.

## Provat localment

Node: helper (52 prefixos i 9 assets/paritat/deploy), payer-fiscal-province-no-db (execució dels handlers/hidratació reals amb camps dobles), UC014 província i UC088 shell (34/34), FAC036 visual parity (estils i contracte), arrencada, canvi modalitat de cobrament, tres filtres i handoff TPV, revisió final i recuperació pendent. Sintaxi de 6 JS PASS. PHP WASM: helper, UC004 prefill (7 casos), release privada UC014/UC088 (13 scripts i SHA256) i lint de les 8 plantilles PHP PASS. La prova DOM existent del pagador s'amplia amb escenaris de país, província, canvi de receptor i canvi-only; no executada perquè el binari Chromium de l'executor no està disponible. La prova Node és offline i no substitueix la DOM real.

## Verificat / desplegat

Aquestes correccions encara no s'han desplegat per FTP, no hi ha nova comprovació física DEV en aquesta iteració. Es conserva l'evidència autenticada de [la reprova anterior](2026-12-30-provincia-fiscal-dev.md). Pendents externs: previsualització grup PAY ref d21a3397c9ce5f6c (cal log original per classificar), error WEB 503, recurs PAY 404, UC074 503, i proves DEV de TPV, REGAL i subcircuits especialistes. No es declara resolució d'aquests bloquejos sense evidència, ni E2E complet ni GO de producció.

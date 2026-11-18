# DEC-UC088-RETORN-RECEPTOR-PARITAT-CURS-2026-11-18-01 — retorn de pagament per receptor coherent amb CURS

**Data:** 18/11/2026. **Origen:** petició expressa de la responsable a partir de la captura de `respostaPagamentReceptor.php` («podem arreglar la pagina ... igual que el curs?»). **Estat:** ACORDADA pel que fa a paritat de presentació i missatge; implementació i desplegament es verifiquen separadament.

## Problema i criteri

El resultat confirmat de PACK/GRUP per receptor ja consulta l'estat signat del SIF i reutilitza el CSS de CURS, però presenta sempre l'acció «Consultar el saldo restant» quan queda un token de checkout vàlid, fins i tot si encara no s'ha llegit el deute actual de la compra. No s'ha de deduir un import pendent del simple fet que aquest rebut estigui CONFIRMED.

- Mantenir els estats PENDING/PROCESSING/CONFIRMED/REJECTED/REVIEW/CANCELLED i el retorn opac; mai considerar una URL Redsys com a prova de cobrament.
- En CONFIRMED, conservar el títol «El pagament s’ha registrat correctament», el missatge «Hem rebut correctament el teu pagament» i l'avís orientatiu de correu en uns 5 minuts, sense prometre lliurament.
- Fer servir l'abast SIF autoritatiu del mateix `source_type` i `IDPAG` (consulta HMAC `recipient-scope`) només en CONFIRMED/REJECTED i amb continuació de checkout vigent. El boolean `has_pending_balance` és **només informatiu**; no és una autorització per cobrar ni una liquidació.
- Si el pendent és **zero acreditat**: ocultar l'acció innecessària. Si és **positiu**: mostrar consulta de saldo. Si el lector de saldo falla: mantenir la confirmació del rebut i oferir exclusivament una consulta neutra de la compra, sense afirmar deute. Si el token de continuació ha caducat: no mostrar formulari.
- La preparació d'un altre pagament continua sent explícita, amb POST del checkout existent, revalidació de dades fiscals i saldo al SIF. Mai repetir automàticament l'operació ni fer un nou intent bancari des del retorn.
- Presentació alineada amb l'espaiat, targeta i botons de CURS; les variacions per continuació són secundàries i no alteren els altres canals.

## Fonts i fronteres

Continuen vigents **DEC-FRAC-2026-10-11-01**, **DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01** i **DEC-PAY-RETORNS-PACK-GRUP-CORREU-5MIN-2026-11-17-01**. No es modifica cap factura, Redsys, treballador fiscal, receptor, import, preu, descompte, ni qualificació tributària.

Fitxers: `web/public/respostaPagamentReceptor.php`, `web/public/js1619773569/pay-recipient-return.js`, `web/public/ajax/consultar_estat_pagament_receptor.php`, miralls idèntics a `sif/private/checkout-release/` i les tres entrades SHA-256 de `release-manifest.json`. Prova sintètica de regressió: `web/tests/uc088_recipient_return_course_parity_no_db.cjs`.

## Estats i verificacions pendents

- **DOCUMENTAT:** aquesta decisió en branca de treball.
- **IMPLEMENTAT:** canvi candidat en branca `fix/uc088-retorn-receptor-paritat-curs-20261118`.
- **PROVAT:** no certificar fins a execució dels tests Node i comprovació de PHP sintàctic.
- **VERIFICAT:** pendent HTTP real PAY-DEV, saldo zero/positiu, entorn PRE i resposta responsive.
- **DESPLEGAT:** pendent FTP i comprovacions d'entorn.

No activar un nou cobrament per provar la pantalla. Els casos de REVIEW/callback tardà continuen fallant tancat.

# UC-087/26 · Retorn PACK de només lectura: un receptor fiscal per CHARGE (21/10/2026)

**Base canònica:** `main@d580490cbf4480d0047c556af5c6778edd0b5a9f`.  
**Front propietari:** [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), branca `feat/uc015-pack-verified-return-status-20261016` (encara DRAFT).  
**Norma:** `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01`, **ACORDADA** i integrada a main.

## Recorrregut de consulta i límit

La consulta interna protegida del retorn PACK, quan s'integri/activi en una fase autoritzada, llegirà l'intent Redsys i la notificació signada; després d'un worker PROCESSED amb CHARGE confirmat ha de conciliar les assignacions, els fons de cada inscripció, propietat econòmica i els documents immutables. Una pàgina WEB no pot classificar l'operació com a pagada perquè Redsys l'hagi retornat a una URL. Els estats públics han de continuar sent enumerats i no exposar NIF ni claus fiscals.

## Fitxers promocionats selectivament

- `sif/src/Service/PackReturnFiscalProjectionPolicy.php@6af182f937298d57a0655eb4fd9960b10ccccecf` — paritat del resultat fiscal del worker amb assignacions reals, sense SQL.
- `sif/src/Service/PackReturnReceiptStatusPolicy.php@67ee5a9ebc928e5fa8c7ef312ffa87d33ee98d7b` — comprovació de l'origen, cobrament, quotes, lots, factura i **identitat fiscal única del CHARGE**. Torna `REVIEW` per receptors diferents, absents o contradicció amb el `confirmed_billing.nif` congelat.
- `sif/src/Service/RedsysPackPaymentStatusService.php@a1cda81f02a583d0040fe388cb20e3c6fb5a2b85` — només `SELECT`, amb `f.BILLING_NIF_CIF AS FISCAL_RECIPIENT_NIF` obtingut de la factura **real del SIF**, mai del navegador ni de qui paga amb la targeta.
- Dos runners de la PR propietària: `sif/tests/run-uc015-pack-return-no-db.php@21f13db23f8f3680e9931462bc8f2f34f6fe49de` i `sif/tests/run-uc015-pack-status-service-no-db.php@df2ed4d6a8e61bf24cd8468a557fe77b9caf82a3`. Fixtures amb NIF; negatives quan dos receptors facturen el mateix CHARGE, manca el NIF, o la confirmació fiscal és substituïda.

Aquests cinc blobs són **exactes de #1006**, no desenvolupaments competidors; la resta de #1006 no es promociona en aquest lot.

## Contracte fiscal DEC-UC088

Un mateix `IDPAG` pot abastar compres diferents, però cadascun dels seus cobraments `UUID_PAYMENT/DS_ORDER` només pot satisfer factures de **un receptor fiscal**. Diferents receptors requereixen cobraments separats per receptor. Un únic CHARGE pot correspondre a més d'una factura quan el receptor és idèntic i la cobertura fiscal ho justifica. El control de lectura no determina qui és legalment destinatari fiscal: aquesta qualificació continua pendent quan escau. No es fa cap UPDATE sobre factures ni reintents bancaris; un rebut contradit es marca `REVIEW`, no es corregeix silenciosament.

## Proves i no-activació

- **11/11 comprovacions estàtiques PASS** de fonts GitHub sobre les classes i fixtures exactes del front (consulta f.BILLING_NIF_CIF, unicitat, correspondència amb confirmació congelada, absència d'UPDATE i protecció de dades).
- **NO EXECUTAT / AJORNAT EXPRESSAMENT:** runners PHP natius del checkout complet, PHP amb fake-PDO/BD MySQL 8, HTTP/TLS/HMAC real, status endpoint, Redsys/callback/worker, PDF/QR/AEAT/SMTP i hosting. Els runners estan publicats i no són una prova PASS fins que s'executin.
- **NO es promocionen ni s'activen** `sif/public/api/redsys/pack-status.php`, `web/ajax/consultar_estat_pagament_pack.php`, rutes/config/manifests o la pàgina de retorn; no existeix un camí públic nou a causa d'aquesta PR. Les rutes d'emissió i els flags continuen com a main.
- #945 UC128 i #856 fraccionament per receptor resten independents; planificador N receptors/1 CHARGE retirat per #1200.

**Estat:** codi de consulta i contracte defensiu implementats en candidata; **no està connectat a una ruta ni acreditat a l'entorn**. Proves d'entorn i autorització de desplegament separades. No FTP, DDL, secrets, migracions, càrrecs, flags o enviament AEAT.

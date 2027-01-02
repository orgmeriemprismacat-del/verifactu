# DEC-PAY-GROUPED-PROD-RENDER-OTP-2027-01-02-01 · Render OTP agrupat a PROD

Data: 02/01/2027. Correcció d'incidència reportada per Meriem, sota l'abast de la paritat transitòria ja aprovada en DEC-PAY-PROD-TRANSITIONAL-PARITY-2027-01-01-01. No s'acorda ni s'activa cap política nova.

## Evidència
PAY PROD `PAY_PACK_CONFIRMATION_FAILURE trace=afbda29e971e6901 stage=VIEW_RENDER reason=PACK_CONFIRMATION_RENDER_UNAVAILABLE site=PagamentGrupAutomatic.php line=945 class=RuntimeException`. La línia del release conté `GROUPED_OTP_NOT_AVAILABLE_IN_THIS_ENVIRONMENT`: la vista exigia development/preproduction fins i tot quan PACK/GRUP ja estaven admesos pel servei canònic PROD. Token/context/abast i construcció han superat les etapes prèvies. No canviar l'URL de confirmació v2.

## Correcció i límits
- Conservar el guard OTP global i admetre PROD només amb `GroupedPaymentAccessOtpService::productionSource('PACK'/'GRUP')` del SIF autocarregat per PAY. Si la classe no hi és o la font no està qualificada, denegar explícitament. DEV/PRE i gates de font existents intactes; TEST no admès. No reproduir els guards fiscals en el renderer ni habilitar escriptors.
- Diagnòstics privats de confirmació PACK i lectura agrupada: classificar el bloqueig d'entorn, font PROD i checkout GRUP; resposta pública neutra. Els controls SIF de token, OTP, revocació, correspondència del destinatari, checkout fiscal i saldo continuen obligatoris; fresh proof preexistent no es modifica. Cap impacte fiscal/INTRANET. No es modifica el gate fraccionat ni altres rutes.
- La política existent requereix `SIF_ENV=production`, `SIF_AEAT_ENABLED=0`, `SIF_FISCAL_QR_ENABLED=0`; `SIF_PAYMENT_ACCESS_OTP_ENABLED=1`, `SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1`, `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1`, `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1`, i secrets OTP/PACK/GRUP configurats amb almenys 32 bytes vàlids. PACK: `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=1`. GRUP: `SIF_REDSYS_GROUP_CUTOVER_ENABLED=1` i `SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=1`. Aquests valors descriuen els guards que ja existeixen, no són una instrucció d'activar flags o desactivar AEAT.
- Si la nova traça indica `GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY`, contrastar el runtime efectiu de PAY amb les precondicions ja aprovades, sense exposar secrets, ni activar res a cegues.

## FTP selectiu
PAY privat sota SIF_PAY_WEB_ROOT: `PagamentGrupAutomatic.php`, `ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php`, `ajax/mostrar_pagina_pagament_grup_automatic.php` i manifest del release. WEB canònic: `app/PagamentGrupAutomatic.php` i els dos mateixos AJAX a `public/ajax/`. No copiar fitxers a l'arrel pública PAY ni afegir AJAX arrel WEB. Reobrir el mateix enllaç de prova existent: comprovar vista, otp/fresh, import i navegador; no crear intent ni repetir cobrament de la matrícula.

## Evidència
PHP WASM 8.2: sintaxi 43 fitxers, 40 comprovacions WEB + 40 PAY privat, amb el renderer real i precondicions canòniques, negació sense SIF, flags i secrets invàlids, fonts independents, DEV/PRE, TEST denegat, OTP bloquejat, prova fresh simulada i dades personals ocultes. SHA-256 dels tres fitxers actualitzats. Advertiment legacy PHP 8.2 de propietat dinàmica fraccInsc no modificat. Cap BD/HTTP/SMTP/TPV ni desplegament real; no activar flags ni modificar dades.

# Revisió de preparació PROD: Redsys, SMTP i PDF (31/12/2026)

Encàrrec de Meriem: acabar la revisió tècnica i integrar correccions a main sense activar flags ni fer pagaments. AEAT, QR i Google Calendar fora d'abast; cap canvi de política fiscal, gates ni credencials efectives.

## Resultat i correccions

- Redsys: es conserva la passarel·la canònica de cada entorn i l'excepció CURS DEV explícita preexistent. El checkout multireceptor PACK/GRUP ara exigeix el callback natiu **exacte** i el host PAY esperat pel runtime abans de fer `create()`; abans admetia una altra ruta del mateix domini i un callback implícit. No modifica sessions, imports, identitat fiscal, signatura ni gates. La còpia privada PAY i SHA-256 del manifest coincideixen.
- La plantilla privada d'exemple PROD completa `SIF_REDSYS_TERMINAL`, `SIF_REDSYS_CALLBACK_URL`, `SIF_REDSYS_EXPECTED_PAY_HOST`, `SIF_REDSYS_EXPECTED_GATEWAY_HOST` i `SIF_REDSYS_PAYMENT_URL`. No és el runtime instal·lat. Manteniu el TPV/terminal/clau autoritzats pel banc, les claus separades per entorn i els perfils legacy que ja requereixin `REDSYS_*`; no copiar secrets DEV ni activar cap flag.
- SMTP: es conserva DEC-WEB-PAY-MAILCONFIG-2026-12-30-01 i DEC-INTRA-CORREU-WORKSPACE-AUDITORIA-2026-12-28-01. @prisma.cat és Google Workspace IP relay sense AUTH (587/TLS); @formacio.prisma.cat és Comvive amb AUTH (587/TLS). La cua de confirmació CURS requereix font PHPMailer privada llegible, TLS local i From/Reply-To/destinatari acceptats per PHPMailer **abans** del claim. Cap canvi de destinataris, arxiu resguards, disseny o comportament DEV/PRE/PROD.
- PDF: el factory fiscal tFPDF ja validava les Roboto privades; ara comprova també el mateix PNG RGBA aprovat que el renderitzador usa, abans de reclamar feina. Manté la ruta, controls de lectura, symlinks, mida/dimensions i disseny. Sense logo substitut ni nova biblioteca. Dompdf/auto no canvien. Correcció de dues assertions estàtiques obsoletes (ruta privada de preview i emissor congelat; el peu conserva «Associació PrisMa»).
- No impacte funcional INTRANET: dependències i política privada existents revisades, no es modifica el seu inventari, cap fitxer de codi INTRANET canviat.

## Transferència selectiva (només codi d'aquesta correcció)

| Host | Origen Git | Destí FTP |
|---|---|---|
| WEB | web/public/pagina_pagament_receptor.php | DocumentRoot WEB/pagina_pagament_receptor.php |
| PAY | sif/private/checkout-release/pagina_pagament_receptor.php | htdocs/private/checkout-release/pagina_pagament_receptor.php |
| PAY | sif/private/checkout-release/release-manifest.json | htdocs/private/checkout-release/release-manifest.json |
| PAY | sif/scripts/process-course-notification-outbox.php | htdocs/scripts/process-course-notification-outbox.php |
| PAY | sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php | htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php |
| PAY | sif/src/Service/TfpdfPdfEngine.php | htdocs/src/Service/TfpdfPdfEngine.php |

Revisar els destins de contracte de cada hosting, no copiar plantilles, tests, secrets ni fitxers complets d'exemple al runtime. Si només falta l'asset al servidor, l'operadora el transferirà pel seu FTP del recurs original: PAY `htdocs/resources/branding/logo_prisma_sense_subtitol.png`, `htdocs/private/assets/fonts/Roboto-Regular.ttf`, `htdocs/private/assets/fonts/Roboto-Bold.ttf`. No comprometre els bytes ni sobreescriure recursos originals en Git. El directori de documents fiscal privat configurat ha d'existir i ser accessible pels workers.

## Evidència local, sense xarxa bancària/SMTP ni BD

PHP 8.3 WASM: UC016 24/24, gateway guard 23/23, UC1764 precedència, UC004 marca i custòdia 25/25, FAC036 prerequisits logo/fonts/PDF/TLS/envelope, WEB MailConfig, UC058 perfils i gates (11/11), cron mail scopes, dependències INTRANET (14 checks i font PHPMailer). Node: UC088 paritat checkout privat i callback, MailConfig WEB/PAY i 13 hashes. No emissió de document fiscal, ni cobrament, ni correus. No prova de banc, handshake relay, credencials ni render amb el PNG/Roboto reals del hosting; cal comprovació de desplegament i recursos per operadora. La suite de bootstrap amb proc_open i la de custòdia que usa STDERR no estan acreditades en WASM; no confondre amb un NO GO de codi ni amb un GO de producció. No activació de caps.

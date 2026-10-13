# Bases de dades i notificacions — consolidació #597/#817

13/10/2026. DRAFT / NO-GO runtime. Base ad58bbf16eb2b8d30caf3462a05c2528575555a2; font #597 459d7654124badbf4ca60e5d6627fca5b9541dff; font #817 f0b24fac5f46a14b3a44ed307bf863bc15d71ead.

79 paths font: 61 blobs exactes (48 de #817, 13 de #597), 12 preservats de main i 6 reconciliats. Dos inventaris font es preserven byte a byte amb extensió .source597.txt a historic/: comencen amb <PARSED TEXT FOR SHEET>, no són CSV originals validats. README i enllaços els descriuen com a referències històriques. No es reconstrueixen dades ni es torna a certificar el recompte físic 187/141 sense exports. Els mapes, manifest DDL i documents datats 11/10 conserven la foto històrica, no són afirmacions del DEV actual.

## Un sol feed candidat

Els tres fitxers compartits client/API/servei són EXACTES a #817. El client preserva tot main més incidentSyncPage; no es recuperen clients obsolets. El feed sync_page conserva permisos, filtratge minimitzat, validació de cursor i source_environment. No s'afegeix notification_projection_page. El projector alternatiu de #597 es conserva per comparació, però el seu runner retorna incondicionalment exit 2 abans de dependències, configuració, PDO o HMAC; no hi ha segon writer activat ni flag d'activació nou.

**Delta no absorbit:** els mètodes/API notification_projection_page de #597 i el mapatge numeric INCIDENT:<ID> versus UUID continuen explícitament a #819, amb source heads/blobs al manifest. Les quatre proves Python i normalització del projector antic només validen el contracte històric; el reconciliador offline/diagnòstics s'han d'adaptar al feed UUID abans de qualificar-lo. No aprovar implícitament perdre incidents sense UUID ni monotonia d'UPDATED_AT. #311/#755 conserven gates UC111, journal, escriptor/transport SMTP, recuperació i cutover.

## Esquemes i fiscalitat

Les dues variants de migració INTRA amb prefix 000003 són alternatives històriques: no executar-les consecutivament, ni recrear taules existents. Bootstrap SIF font és una foto greenfield, no és un paquet per al DEV actual; ledger 58/60, CHECK/triggers i hashes requereixen conciliació física. Cap SQL ni DDL executat. WebInvoiceRelationProjectionPlan continua ready_to_write=false: no és un escriptor ni una nova aprovació dels tipus fiscals. Custòdia factura_log/session_log/reg_pagament i mapping de cada canal pendents a #819. Cap nova regla comercial/fiscal.

## Evidència local

PHP 8.3.6: 12 suites, 138 comprovacions PASS (102 UC111/notificacions, 14 normalització històrica, 17 planner WEB, 1 frontera del runner alternatiu, 4 Python CSV sintètics); 46 lint PHP i sintaxi JS PASS. 97 blobs font/main/base i 10 dependències descarregats i comprovats amb hash Git. Les 48 entrades #817 són exactes, el handler UC111 actual 503 es preserva. Cap MySQL/HTTP/SMTP/sync real/DDL/FTP/hosting. DOCUMENTAT/IMPLEMENTAT a candidata; PROVAT només localment; VERIFICAT cobertura i deltes; DESPLEGAT no.

#597 es pot tancar administrativament amb deltes a #819, no com a cobertura funcional completa; #817 es pot tancar per cobertura exacta després de revalidar heads i ascendència. Branques preservades. DEC-PR-HYGIENE-2026-10-12-01; candidata conjunta no equival a merge a main.

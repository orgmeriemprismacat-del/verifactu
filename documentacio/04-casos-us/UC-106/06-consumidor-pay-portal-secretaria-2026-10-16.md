# UC-106 · Consumidor PAY per als accessos de portal i secretaria

Tall previ #1004: `964b6ed3d56873d1fc829d28116d7c37d17aa736`, sobre main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.

Contribució al **mateix front propietari**, sense segona implementació del selector: `web/ajax/mostrar_pagina_pagament_automatic.php` reconeix el token `v1` existent de `CourseCheckoutToken`, en verifica signatura i venciment i rellegeix la matrícula per IDPAG. Exigeix ID d'inscripció concordant, font individual activa 0/1/M i afiliació USOC validada quan correspon; després conserva el selector d'unicitat global i els renderers actuals. Els accessos G/P/T no passen per aquesta entrada CURS.

Les branques `usoc2` i legacy preexistents es preserven. No s'emet cap token nou en aquest fitxer, no es canvia cap clau o TTL, ni es crea intenció, càrrec, factura o matrícula. `CourseCheckoutToken.php` ja és una dependència de PAY; no s'ha afegit un helper compartit al manifest de cobrament.

Productors coordinats a #998: portal autenticat per campus amb titularitat USUARI i secretaria amb permís de la pàgina original `/alumnes/mostrar-alumne/`. Enllaç nou: `/pagament/#v1.…`. La privacitat PAY ja intercanvia el fragment via POST mateix origen i cookie HttpOnly. #998 s'ha d'integrar amb aquest consumidor; cap desplegament parcial.

**PASS local PHP 8.3.6:** `php web/tests/uc106_portal_payment_selector_test.php`, **18/18**, executa el selector real amb DB/renderers aïllats: accés vàlid, signatura manipulada, expiració signada, ID canviat, IDPAG ambigu, baixa, M, T/G i denegació USOC sobrevinguda. Inclou els set casos USOC/legacy. Runner anterior `uc019_payment_handoff_selector_test.php`: **7/7 PASS**. No són proves de MySQL, HTTP, sessió real o TPV.

**DOCUMENTAT / IMPLEMENTAT / PROVAT EN BRANCA**, **NO VERIFICAT D'ENTORN / NO DESPLEGAT**. Es mantenen les proves d'entorn ajornades fins al final. Aquest increment no canvia la cobertura global parcial d'UC-019 ni d'UC-106. Cap merge, FTP, migració o flag.

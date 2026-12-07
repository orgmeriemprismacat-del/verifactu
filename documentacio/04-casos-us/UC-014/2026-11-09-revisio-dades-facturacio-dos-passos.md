> **ACLARIMENT 09/11/2026:** al formulari CURS les dades `nom-titular` i `dni` són dades acadèmiques declarades de l'alumne inscrit, **no** identificació del titular bancari. Qualsevol menció històrica de «pagador declarat» en aquest contracte té una discrepància de procedència pendent de resolució a [#1629](https://github.com/orgmeriemprismacat-del/verifactu/issues/1629). Font [DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01](../../../00-control/01-governanca/DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01.md).

# UC-014 · Revisió final de dades fiscals en dues pantalles (09/11/2026)

**Contracte canònic:** [DEC-UC014-REVIEW-2026-11-09-01](../../../00-control/01-governanca/DEC-UC014-REVIEW-2026-11-09-01.md). Confirmació funcional expressa de la responsable. **Criteris de tercera persona/escola: PENDENT VALIDACIÓ FISCAL**.

## Recorregut observable

1. Pagament curs → POST `/confirmarFacturacioAuto/` amb `checkout_token` signat.
2. **Edició/consulta inicial:** dades fiscals preemplenades, no editables inicialment amb JS; botó «Modificar dades fiscals» desbloqueja els camps. Sense JS els camps queden editables. Text legal ja acordat visible. Botó «Revisar i continuar».
3. **REVIEW a PAY:** validar el formulari fiscal (NIF/tipus, adreça, província quan ES, email), CSRF, import/inscripció autoritzats, oferta UC019 si escau; conservar en sessió només el recipient normalitzat, hash del nonce de review, pagador i alumne. En cap cas es crea una intenció de pagament o factura.
4. **Pantalla de revisió dins la mateixa URL:** seccions separades «Dades de la matrícula», «Destinatari de la factura», «Dades del pagament». Mostrar total/ja pagat/a pagar ara/pendent condicional, pagador declarat, sense atribuir al banc el pagador declarat. No fixar data de factura.
5. **Retorn a edició:** botó secundari al mateix formulari, POST a `/confirmarFacturacioAuto/` amb nonce de review. Revoca review/confirmació, rota el CSRF, conserva l'últim esborrany normalitzat.
6. **Confirmació final:** botó «Confirmar dades fiscals i continuar al pagament» envia POST a `/efectPagAuto/`, amb CSRF, nonce de revisió i identitat checkout; el servidor rellegeix autorització i crea el nonce fiscal definitiu només després de validar el REVIEW. `requireConfirmed` falla tancat sense el nonce nou. Només aleshores es crida al SIF per crear/reutilitzar intenció i construir el formulari Redsys.
7. **Cobrament/Factura:** segons callback, conciliació i decisions d'anticipaments/contractació vigents. No es dedueix cap pagament d'un clic de revisió.

## Dades i invariants

- Canònic: `web/public/pagina_confirmar_facturacio_automatic.php` i `web/app/inc/CourseBillingConfirmation.php`; consumidor `web/public/pagina_efectuar_pagament_automatic.php`; JS presentacional `web/public/js1619773569/pay-billing-confirmation-shell.js`.
- Mirall operatiu versionat a `sif/private/checkout-release/`, idèntic als arxius anteriors. La font de veritat continua sent WEB; el mirall no és un controlador independent.
- Cap dada fiscal en GET/URL, en logs ni en codi client com a input final de la confirmació. La revisió és temporal i només a sessió; la confirmació final usa exclusivament el snapshot fiscal de sessió.
- `Origin:null` només sota el guard del navegador `same-origin + navigate + document`; el footer no introdueix formularis auxiliars de newsletter.
- La fracció pendent és informativa i calculada en cèntims sencers; no crea deute nou.
- Per empresa pagadora: no s'assumeix que és titular fiscal només perquè paga; cal comprovar qui contracta el servei.

## Proves necessàries abans del GO

- PHP: `php web/tests/uc014_billing_confirmation_test.php` i `php web/tests/uc014_billing_review_test.php`.
- Node: `node web/tests/uc014_billing_checkout_wiring_test.cjs`, `node web/tests/uc014_prisma_billing_shell_test.cjs`, `node web/tests/uc014_billing_shell_contract_test.cjs`.
- Integració real WEB-DEV/PAY-DEV/BD/SIF/Redsys sandbox: editar / review / editar / review / confirmar; valors UC019/UC116/USOC, factura prèvia, fraccionament, doble clic, dues pestanyes, intent ja existent, expiració HMAC, nonce/CSRF falsos, tot amb dades sintètiques.
- No executar ni activar cap flag. **Provat només quan hi hagi rebut d'execució**. No declarar GO per fusió o comprovacions estàtiques.

**Estats a l'inici de la PR:** DOCUMENTAT en branca; IMPLEMENTAT en branca; tests natius i HTTP pendents; VERIFICAT al hosting no; DESPLEGAT no.

## Revisió de qualitat de la IU (09/11/2026)

L'evidència visual de PAY-DEV ha detectat 11 incidències de presentació i validació. Les correccions (estats i límits) estan detallades a [DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01](../../../00-control/01-governanca/DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01.md). La capçalera/footer continuen reutilitzant les rutes genèriques, no s'ha creat una segona capçalera. La font d'icones és externa i s'ha autoritzat exclusivament a les tres capes `font-src` (pàgina, política PHP i fallback Apache), sense ampliar scripts/connexions.

El primer pas ara mostra les dades fiscals com a resum de consulta i permet obrir l'editor amb botó i icona; sense JavaScript es manté el formulari de servidor. Es manté el text legal aprovat abans del botó. Una dada de matrícula insuficient (per exemple adreça d'una sola lletra i província ES buida) genera avís inicial i prevalidació UI abans del POST, i un 422 conserva el camp/edició. El nom d'alumne d'una sola lletra es rebutja al camp anterior amb `minlength=2` i avís JavaScript; el backend SIF/PAY no s'ha flexibilitzat.

L'indicador **Dades de l'alumne → Dades fiscals → Pagament** és informatiu; el retorn a l'entrada anterior només s'ofereix quan hi ha historial, sense inventar un enllaç/token PAY. Dades acadèmiques, destinatari fiscal i import es mantenen separats en el resum final. El tipus/país de document fiscal addicional només es desplega a l'editor quan correspon. L'editor no canvia el snapshot final des del navegador.

**Proves de hosting pendents:** verificar CSP i icones amb les dues capçaleres de política de seguretat, 422 fiscal (adreça curta, província ES absent), nom acadèmic d'1 caràcter abans de confirmar, estils i hover, resposta en mòbil, navegació enrere, noms d'empresa, identificació estrangera, UC019 i doble clic. **Cap GO** sense aquests rebuts.

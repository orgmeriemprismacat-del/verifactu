# UC-106/15 — Estat exacte després de la integració a main del 16/10/2026

**Main final rellegit:** `ee8a0c1db9c89a8e9158818d86420eb4440926a1`. Autorització de la responsable en aquest xat: «comença integrant». **Integració de codi, no desplegament**, sense FTP, migracions de bases, DDL, canvis de dades o flags.

## Decisions i camí canònic

La decisió **DEC-UC106-2026-10-16-01** manté la inscripció original `ID`/`IDPAG` després d'abandonar, ajornar o fallar un cobrament. No crea una altra matrícula ni caducitat acadèmica; una intenció Redsys caducada requereix tractament propi UC-112. **UC-115 PAUSADA**: cap plaça garantida. Ratificació `RAT-UC106-TRES-VIES`: còpia d'inscripció per correu amb link, secretaria autoritzada i cursos del portal Moodle. Mateix registre acadèmic; l'enllaç no és un cobrament.

**Alta i recuperació**: WEB writers amb mutex UC107, journal UC106 i receipt idempotent de #1008. El SMTP ambigu o un postcommit incert exigeix revisió sense repetir l'alta. **Accés**: portal `CampusPaymentSession` / secretaria `LegacyInvoiceReadContext` → `ExistingCoursePaymentAccess` (SELECT i comprovació de titular/deute/unicitat) → `CourseCheckoutToken` signat de 30 min → navegador `course-payment.js` → `/pagament/#v1.` → fragment/POST/cookie privats de PAY → `web/ajax/mostrar_pagina_pagament_automatic.php` → verificació HMAC, expiració, ID, IDPAG, estat/model i SELECT global d'unicitat → pagament CURS existent i guards SIF. Les comprovacions fiscals/bancàries continuen separades.

## Lots fusionats i blobs contrastats

| Peça | PR integrada | Merge SHA | Blob crític verificat a main |
| --- | --- | --- | --- |
| Autorització de titularitat WEB, IDPAG inequívoc i diagnòstic read-only | [#1012](https://github.com/orgmeriemprismacat-del/verifactu/pull/1012) | `c0982d16e30d93a559d3d1444e4f00f827b8a347` | `web/inc/ExistingCoursePaymentAccess.php` `6fbe049fec621fd87de5ddac582b6bf79a75b65c` |
| Adaptador de navegació CURS sense segrest G/P/T, origen/IDPAG validats | [#1031](https://github.com/orgmeriemprismacat-del/verifactu/pull/1031) | `5de30febb4c2ee367a876786988bafc632381a51` | `intranet-alumne/js/course-payment.js` `fa4e5a7cc6b34fc72db99083c891e6910af52924` |
| Selector PAY token CURS **promogut selectivament des del front propietari #1004** | [#1037](https://github.com/orgmeriemprismacat-del/verifactu/pull/1037) | `ee8a0c1db9c89a8e9158818d86420eb4440926a1` | `web/ajax/mostrar_pagina_pagament_automatic.php` `e5f181a4ee9bdccdcb45b7213d1609af895dadd1` |

**SUPERADA PER aquest tall** qualsevol etiqueta històrica «només en branca» dels components concrets #1012 i #1031, i del **bloc CURS** de #1004. No s'ha fusionat el seu procés USOC/secretaria, ni `UsocPaymentHandoffToken`, outbox, tarifes o DDL; #1004 continua com a propietària de la resta. #996 segueix sent propietària del bloqueig documental AP/USOC i la recuperació de confirmació V2 és al front #1034. Les versions originals dels documents es conserven com a històric.

## Evidència — què és PASS i què NO

- **PASS: GitHub**, tres merges reeixits; el HEAD de main rellegit i els tres blobs de producció exactes comprovats després de cada fusió.
- **PASS local PHP 8.4.24** sobre els **quatre blobs PHP exactes** del selector/test/token/decoder: `php -l` 4/4 i runner real del selector amb BD/renderers sintètics **13/13**, inclòs token falsificat, expirat, canvi d'ID/IDPAG, estat acadèmic, legacy i bloqueig de `usoc2`. [Evidència per SHA](../../05-proves-i-evidencies/UC-106/2026-10-16-selective-pay-selector-no-db.json).
- **PASS local V8 simulat històric** del client #1031: **47 checks** sobre el seu blob Git exacte amb URL/DOM/fetch dobles, no navegador/HTTP.
- **PASS parcials previs** del lector #1012: 15 casos PHP del predicat amb scaffold, 28 casos de model PHP i 19 de SQLite sintètic en els seus SHA. El runner complet/BD no ha quedat acreditat.
- **CI sense acreditació de suite:** workflows fallits amb `steps=[]` en proves d'aquest lot. No s'infereix una regressió demostrada ni CI verd.
- **NO EXECUTAT / expressament ajornat fins al final**: esquema físic, col·lacions/índexs, concurrència MySQL real, sessions Moodle/rol Secretaria, HTTP i cookies, SMTP real, Redsys/worker, callbacks, factura SIF/AEAT i E2E. Les 17 proves UC107-FIN no s'han accelerat.

## Dependències de canal i gates d'entorn

- `intranet-alumne/meus-cursos.php` i `intranet/alumnes-mostrar-alumne.php` encara no són fitxers canònics complets del canal; només s'han preparat overlays de `course-payment.js` i `uc106-course-payment-navigation.js` en còpies temporals. No copiar pàgines legacy amb URLs productives fixes ni desplegar un mòdul parcial com a aplicació sencera.
- `inscripcions.USUARI` de WEB (esquemes versionats `INT`) i username de sessió Moodle: predicat PHP exacte implementat; **mapatge real de comptes i esquema instal·lat NO verificats**. No buscar DNI ni alterar drets per conversió numèrica implícita.
- `intranet-alumne/config/uc106-channel-module.json` marca únicament **codi a MAIN**, no autoritza desplegar-lo. Cal configurar per entorn `PRISMA_COURSE_ACCESS_CODE_ROOT`, sessió Moodle, credencial lectora WEB pròpia, secret HMAC coherent PAY, origen HTTPS i disponibilitat real de tots els fitxers/taules.
- Taules journal/rebut UC106/107 són migracions versionades **NO aplicades en aquest canvi**; amb esquema inadequat el writer ha de fallar tancat. Executar els diagnòstics SELECT-only sobre les BDs autoritzades només a la fase corresponent.
- Cal resoldre la reclassificació documental `TIPUS_DESC=1, VALID_DESC=2` dins de #996/#1004 amb oferta immutable, sense acceptació genèrica d'estats de denegació.

**Estat final per UC:** decisió DOCUMENTADA, components troncals **IMPLEMENTATS A MAIN**, tests locals **PARCIALS**, proves d'entorn **NO EXECUTADES**, **DESPLEGAT NO**. **UC-106 PARCIAL / NO-GO operatiu**, no acabada només per aquestes fusions.

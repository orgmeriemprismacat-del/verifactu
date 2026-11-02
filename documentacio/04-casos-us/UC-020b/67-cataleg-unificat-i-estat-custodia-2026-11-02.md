# UC020b/UC116 — Catàleg únic, identitat de servei i custòdia veraç (02/11/2026)

## Tall de codi i autoritat

- **Repositori:** `orgmeriemprismacat-del/verifactu`
- **Main base:** `95a1f0f8066b29f80a3ecd32751baf44c602794e`.
- **Branca candidata:** `uc020b-integracio-dev-20261102`; NO integrada a main per l'existència de la branca.
- **Regles vigents:** [DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03](../../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md) i [DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01](../../../00-control/01-governanca/DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01.md).
- **PR anterior:** #1317, integrada. No es modifica `original/` ni es recupera el mutador GET llegat.

## 1. Contracte del formulari al main

`web/public/ajax/enviarInscripcio.php` deriva els tipus de descompte 5–8
al writer provisional NOMÉS amb `SIF_ENV=development`,
`WEB_DB_NAME=web_dev`, vhost `web-dev.prisma.cat` i
`WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED=1`. Altrament retorna 503
abans de reservar IDPAG.

El writer comprova import base i reduït a `preu/descomptes` amb
`ID_PREU`, curs, hores, edició, vigència, unicitat i imports exactes;
reutilitza la reserva canònica IDPAG. No cobra, no factura, no reserva
plaça i no genera SMTP. El pont opcional signat a PAY stageja una
`commercial_operation` de tipus pendent amb `fiscal_authorized=false`.

L'alta provisional no admet combinacions de fraccionament, saldo,
carnet jove, USOC, docent novell o promoció. Aquestes exclusions
continuen sent barreres tècniques, **no canvis de les regles comercials
definitives**.

## 2. Canvis implementats en aquesta branca

1. `web/app/inc/UC020bPendingCatalogPolicy.php` (nou) i
   `UC020bPendingEnrollmentWriter.php`: els tipus 5–8 utilitzen
   `TOTS` si el catàleg privat és absent. La variable
   `WEB_UC020B_PENDING_CATALOG_JSON` és ara OPCIONAL, i permet una
   allowlist més estricta. La tarifa autoritativa real continua
   sent obligatòria per a cada matrícula.
2. `sif/config/uc020b-stage.php`: el mapa
   `SIF_UC020B_WEB_STAGE_TYPE_PRODUCTS_JSON` també es pot ometre
   i usar 5–8/`TOTS`, subjecte al control SIF sobre la matrícula
   real, a l'HMAC, als rols i a la classificació no fiscal.
3. `web/app/inc/UC020bWebStageClient.php`: el servei públic
   només aporta el paper tècnic fix `web-uc020b` /
   `WEB_PENDING_OPERATOR`. Ja no exigeix configurar
   `WEB_UC020B_SIF_STAGE_ACTOR` o `WEB_UC020B_SIF_STAGE_ROLES`.
   SIF continua autoritzant explícitament aquest rol i la clau HMAC.
4. `web/app/InscripcioCurs.php` i JS d'inscripció: en DEV
   provisional, no mostren un selector de justificants que
   encara no té receptor segur. Informen que cal contactar
   amb Secretaria per rebre instruccions de presentació. La ruta normal UC116
   conserva els controls anteriors quan no és la via provisional.
5. `requestSensitiveDiscountPendingEnrollment.php` i JS:
   la resposta neutra declara `evidenceStored=false` i
   `reviewCaseCreated=false`, i el navegador exigeix tots
   dos camps abans de mostrar el modal. `PENDING_SIF` i
   `SIF_OPERATION_STAGED` tenen missatges diferenciats; no es
   declara cap document rebut ni es redirigeix al pagament.
6. `sif/config/pay-domain-deployment.json`: s'inclou
   `inc/UC020bPendingCatalogPolicy.php` a `webRuntimeFiles`
   perquè el PAY overlay pugui resoldre el nou include.

## 3. Runtime després del canvi

| Variable | Estatus |
| --- | --- |
| `WEB_UC020B_PENDING_CATALOG_JSON` | Opcional; ometre equival a 5–8/`TOTS`, no equival a concedir dret |
| `WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED` | Obligatòria i OFF per defecte |
| `WEB_UC020B_SIF_STAGE_ACTOR` | Retirada del consum de runtime: identificador fix |
| `WEB_UC020B_SIF_STAGE_ROLES` | Retirada del consum de runtime: rol fix |
| `WEB_UC020B_SIF_STAGE_DEV_ENABLED` | Obligatòria i OFF per defecte |
| `WEB_UC020B_SIF_STAGE_URL` | `https://pay-dev.prisma.cat/api/discount-sensitive/stage-pending.php` |
| `SIF_UC020B_WEB_STAGE_TYPE_PRODUCTS_JSON` | Opcional; política més restrictiva possible |
| `SIF_UC020B_WEB_STAGE_ROLES_JSON` | Obligatòria, independent, no es dona per aprovada |
| `SIF_INTERNAL_API_KEY_ID` i `SIF_INTERNAL_API_SECRET` | Necessàries al WEB i PAY, sense publicar ni reutilitzar fora de l'API interna |
| `SIF_UC020B_WEB_STAGE_DEV_ENABLED` | Obligatòria i OFF per defecte |

Les etiquetes de tipus d'operació, classificació, motiu, estat pendent i
beneficiari SIF continuen requerint política privada aprovada.
El SIF fa `PENDING_VALIDATION`, no `BILLABLE`. No inferir
classificacions fiscals d'aquest registre.

## 4. Proves i abast exacte de l'evidència

- `web/tests/uc020b_pending_catalog_policy_offline.php`:
  **22/22 PASS** PHP 8.4.24, sense BD, sobre blobs iguals als
  de la branca (verificació local `git hash-object`).
- `sif/tests/run-uc020b-stage-default-products-pure.php`:
  **9/9 PASS** PHP 8.4.24, sense BD, amb flags i credencials
  sintètics; proves de rol, fallback i switch OFF.
- `web/tests/uc020b_pending_receipt_truthfulness.test.cjs`:
  **24/24 comprovacions estàtiques** contrastades sobre el
  text actual dels fitxers de branca. La verificació no és
  un E2E de navegador.
- `php -l` dels fitxers PHP de política i els tests pures:
  PASS localment; la suite completa de l'aplicació WEB/PAY
  i MySQL reals no s'han executat.

## 5. Blocador tècnic que NO s'elimina canviant el runtime

El client WEB stageja la matrícula, però retorna
`sif_case_created=false`. La via documental UC116 normal
`/api/discount-evidence/enrollment.php` crea una operació
`SOURCE_TYPE=UC116_DOC`; la UC020b econòmica canònica
utilitza `SOURCE_TYPE=INSCRIPCIO`. Reutilitzar la primera
sense adaptar el vincle duplicaria operacions o saltaria
la barrera de procedència.

`/api/discount-sensitive/intake.php` crea un cas `PENDING`
només amb actor/rol i grant `REQUEST_SENSITIVE_DISCOUNT`
d'operació/persona; `/api/discount-evidence/manage.php`
exigeix un grant `SUBMIT_EVIDENCE` vàlid per carregar els
bytes en custòdia. Les credencials WEB de transport
NO són aquests grants.

Per completar l'experiència original de pujada en la mateixa
matrícula cal un pont **nou i explícitament autoritzat**:
vinculació del rebut WEB/IDPAG/operació SIF/cas documental,
ingrés físic amb prova d'integritat, grant de submissió acotat,
reintents idempotents amb COMMIT incert, consentiment i neteja
de bytes temporals. Ni una casella ni un flag poden
substituir-lo. Cal revisar-lo amb la política vigent de
concessió/revocació de permisos de Secretaria abans d'obrir
l'ingrés públic.

**NO-GO fins a:** vinculació de cas, permisos reals, storage
fora del DocumentRoot, esquema InnoDB verificat, HTTP/HMAC,
reintents i restauració, navegador i flux Secretaria,
notificacions/retenció i les proves intercanal de pagament.
Cap DDL, flag ON, FTP, document real, email, cobrament o
factura s'ha executat aquí.

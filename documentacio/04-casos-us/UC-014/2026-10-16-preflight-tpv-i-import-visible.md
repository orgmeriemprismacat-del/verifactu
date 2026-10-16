# UC-014 — preflight TPV i import visible autoritzat (16/10/2026)

**Tall base:** `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. **Abast:** únicament checkout PAY de CURS amb tall SIF, i regressió estàtica associada. **Estat:** implementat en branca, pendent de merge; cap desplegament o activació. La revisió estàtica no declara acabada UC-014.

## Contracte vigent
Són aplicables `DEC-GOV-2026-10-11-01`, `DEC-UC014-PAY-INTENT-2026-10-12`, `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` i `DEC-FRAC-2026-10-11-01..06`. L'import de checkout prové de la inscripció autoritzada a BD, el POST privat signat crea o recupera la intenció SIF i la resposta SIF validada determina import i `DS_ORDER` per al formulari Redsys. El retorn del navegador no confirma cobrament.

**Nou preflight sense efectes fiscals:** en mode SIF, després de validar passarel·la i callback i abans d'obrir la BD o crear una intenció, PAY comprova la presència de `REDSYS_MERCHANT_CODE` i `REDSYS_MERCHANT_KEY`. Si en falta algun, retorna HTTP 503 sense avançar cap a l'intent SIF. Això evita crear una intenció pendent per una manca de configuració detectada tardanament; les validacions existents durant la signatura es conserven com a defensa addicional. La via legacy no es modifica.

**Import visible:** `pagina_efectuar_pagament_automatic.php` conserva les cadenes decimals de `total_amount` i `already_paid_amount`, sense conversió a `float`. En la via no fraccionada, «Import a pagar» mostra `$importPagare`: en mode SIF és l'`amount` de la resposta estrictament validada i és la mateixa font usada per construir els cèntims Redsys. «Preu del curs» i «Import pagat» (quan es mostra el desglossament) continuen sent total i pagat, respectivament. Els imports s'escapen a HTML. Això no canvia política de preus, descomptes ni facturació.

## Recorregut, errors i recuperació
`CourseRedsysGatewayGuard` → host/callback SIF → **preflight de credencials** → `CourseCheckoutPostGuard` i consulta BD → `CourseBillingConfirmation::requireConfirmed` → `SifRedsysCourseIntentClient` (HMAC + TLS) → `/api/redsys/course-intent.php` → `RedsysCoursePaymentIntentService` → `PayCourseReturnContext` → paràmetres signats de Redsys → callback/worker SIF, ledger i projeccions → notificació.

Si la configuració del TPV falla abans de persistir, HTTP 503 amb missatge genèric. Si el servei SIF rebutja la petició, el checkout ja captura l'error abans del formulari; un error de transport amb resultat desconegut no autoritza una segona ordre sense conciliació. Errors de PHP després d'obtenir una intenció no es consideren un cobrament confirmat.

## Revalidació de la dada fiscal retornada
`RedsysCoursePaymentIntentService::createForPayCheckout` retorna `billing` en determinades vies USOC, però **no** incondicionalment al CURS ordinari. Per tant, no és correcte fer obligatori `$sifCourseIntent['billing']` al controlador de tots els CURS; la comprovació existent, quan arriba un array, es conserva. La confirmació fiscal interna i el snapshot SIF segueixen els contractes aprovats.

## Classificació de fitxers i procedència
| Fitxer | Estat |
| --- | --- |
| `web/pagina_efectuar_pagament_automatic.php` | **Adaptat**; es preserva el checkout consolidat de #904/#913; només preflight i presentació. |
| `web/tests/uc014_billing_checkout_wiring_test.cjs` | **Adaptat**; contractes de preflight previ a la intenció i formats de visualització. |
| `web/SifRedsysCourseIntentClient.php` | **Ja consolidat** a main via #913; correcció acotada de cURL en PR #947, **no integrada**. |
| `sif/src/Service/RedsysCoursePaymentIntentService.php` | **Ja canònic; no modificat**, amb precisió monetària de #835 pendent de reconciliació. |
| `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php` | Comparat; blob `a3a5620864a31368edae63c0cd378f57c8ea87aa`. Manté etiqueta antiga de total i el cast a float; **substituït selectivament** pel canònic. |
| `codi-drive/web-actual/pagina_efectuar_pagament_automatic.php` | Comparat; blob `9b291ea049abafcb4764ed295bb214669ff202b4`. Sense client SIF i amb el mateix error de presentació; **font històrica, no promocionar**. |
| `original/web/pagina_efectuar_pagament_automatic.php` | Comparat; blob `8f3487a2ecd45ba5852d6b84c693a486262fbbd0`. No té client SIF; l'etiqueta de total també hi apareix; **històric preservat**. |

La modificació de presentació aplica als dos modes com a correcció de l'etiqueta del saldo, però **no** canvia la creació/URL del callback ni la lògica del cobrament legacy. L'avaluació de credencials prèvia a SIF només s'activa en `1/1`. Cap fitxer històric es modifica ni cap dependència antiga es restaura.

Treballs paral·lels **sense duplicació**: #835 precisió/descomptes/assignació, #838 writer `web.fact_rels`, #875 correlació `DS_ORDER`, #909 preflight notificació/SMTP, #947 fail-closed cURL; #812/#898/#901/#904/#913 ja integrats segons estat consultat. El saldo històric poblat del dump 13/10 no prova la sincronització futura de noves relacions WEB–SIF.

## Verificació ajornada
**Revisió estàtica:** camins i canvi acotat inspeccionats. **Proves:** no executades per indicació expressa de la responsable mentre el codi no està penjat a l'entorn. El test queda versionat per executar-lo després (`node web/tests/uc014_billing_checkout_wiring_test.cjs`), junt amb les bateries de checkout i el PHP lint, en executor autoritzat. **Proves d'entorn:** HTTP/Apache, MySQL, Redsys sandbox, callbacks/replay, factura prèvia, fraccions, PDF, SMTP i AEAT ajornades. No habilitar flags, no importar BD, no fer FTP ni merge com a conseqüència d'aquest dossier.

**Dictamen:** la correcció evita la incoherència de visualització i els intents orfes per absència inicial de claus locals, però no acredita UC-014 acabada ni dóna GO PRE/PROD.

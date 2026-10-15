# UC-014 — auditoria postmerge: funciona una compra ordinària de CURS?

**Data:** 15/10/2026. **Tall verificat:** `main@1cb000ca7ad280925fe8afdd026760b13161458c`; integració #913 des del head `ef34447c25ff78494ffebb776787f6ef014b5ba7`. **Dictamen:** codi end-to-end localitzable i coherent per components, però **COMPRA REAL NO ACREDITADA / NO-GO PRE-PROD**. Cap canvi operatiu en entorns.

## 1. D'on surt el codi integrat?
- #913 ha fusionat #904 (rutes/retorn/càrrega de dependències i recuperació sense POST repetit) amb #874 (resposta estricte PAY→SIF) i el test creuat de #885. `git compare main anterior d2ce24a → 1cb000ca7ad280925fe8afdd026760b13161458c`: 46 paths, avenç sense divergència de base.
- Els blobs originals del client i proves es preserven; el runner `web/tests/run-pay-course-return.sh` invoca els casos offline de retorn i els tests d'intenció `uc014_course_intent_client_contract_test.php` i `course_candidate_intent_return_contract_test.php`.
- #812, #898 i #901 ja eren main abans d'aquest merge: cobertura de factura preemesa, projecció WEB, journal Redsys signat, lock DS_ORDER i worker amb fencing. No són mancances noves.

## 2. Traça del recorregut pel codi del main final
| Fase | Component | Què s'ha comprovat al codi |
|---|---|---|
| Formulari i alta WEB | `web/InscripcioCurs.php`, `web/ajax/enviarInscripcio.php` | A DEV amb `web_dev` el guard de preu s'activa per defecte; `reserveIdPag()` preserva la reserva. Els correus **interns** previs a l'INSERT són la salvaguarda acordada; la confirmació de l'alumne es prepara després d'inserir. No s'ha verificat SMTP ni transacció real. |
| Preparació del pagament | `web/PagamentCursAutomatic.php`, `web/pagina_confirmar_facturacio_automatic.php`, `CourseCheckoutPostGuard`, `CourseBillingConfirmation` | Autorització d'inscripció, import de la BD, token/CSRF i consentiment fiscal previ; no es pot deduir titular fiscal de la targeta. |
| Intenció | `web/pagina_efectuar_pagament_automatic.php`, `web/SifRedsysCourseIntentClient.php`, `sif/public/api/redsys/course-intent.php`, `RedsysCoursePaymentIntentService` | HMAC intern/TLS, compare de resposta exacta d'IDPAG, import, DS_ORDER, terminal, EUR, snapshot fiscal; lock d'inscripció i reintent compatible. |
| TPV i callback | `CourseRedsysGatewayGuard`, `sif/public/api/redsys/callback.php`, `RedsysSignedCallbackEvidenceRepository` | Endpoint de prova només DEV/TEST/PRE, signatura Redsys, evidència durable i lock d'ordre; un redirect OK no acredita càrrec. |
| Worker i fiscalitat | `sif/scripts/process-redsys-callback-queue.php`, `RedsysCallbackWorker`, `RedsysCourseSettlementHandler`, `RedsysCourseInvoiceService` | Idempotència de `DS_ORDER`, confirmació de rebut, `CHARGE`, assignació a factura vàlida prèvia i factura del descobert; conflictes a REVIEW/RETRY. Sense MySQL real no hi ha prova d'atomicitat en hosting. |
| Projecció/notificació | `CourseLegacyPaymentSyncService`, `CoursePaymentNotificationService`, `process-course-notification-outbox.php` | WEB `inscripcions.PAGAMENT` es projecta després de commit; outbox econòmica separada de l'enviament SMTP. No equival al writer `web.fact_rels` ni acredita lliurament email. |
| Retorn usuari | `respostaOkPagamentAutomatic.php` i KO, `PayCourseReturnContext`, `ajax/consultar_estat_pagament_curs.php`, `PayCourseStatusClient`, `pay-course-return.js` | Selector opac vinculat a sessió, GET autenticat intern a `course-status`, sense exposar DS_ORDER/IDPAG en URL, sense crear noves intencions al reconsultar. `CONFIRMED` només quan job està PROCESSED amb UUID_PAYMENT i UUID_FACTURA; PDF és NOT_CHECKED. |

## 3. Resultat per escenari, amb categories d'evidència
| Cas | Codi present | Provat al SHA final / hosting |
|---|---|---|
| Alta i preu WEB de CURS ordinari | Sí | No acreditat HTTP/MySQL |
| Preparar import/intent Redsys signat | Sí, després #913 | Tests originals offline, sense PHP natiu del main final |
| Pagar complet i registrar factura/CHARGE | Sí, per serveis SIF | NO executat Redsys/MySQL E2E |
| Pagar en fraccions i imputar factura prèvia/mixta | Sí, rutes i planificador | NO executable acreditat amb saldo/dues connexions; #835 pendent |
| Retorn OK abans que arribi callback | Sí, mostra PENDING/PROCESSING | Només prova històrica offline; hosting no verificat |
| Retorn KO, recàrrega, sessió caducada i temps d'espera | Política fail-closed integrada | E2E amb navegador/host NO executat |
| Callback duplicat, tardà, REVIEW/worker concurrent | Guards #898/#901 integrats | MySQL/concurrència real/TPV NO executats |
| Sincronització del pagament WEB | Sí per `inscripcions.PAGAMENT` | MySQL WEB post-commit NO executat |
| Enllaç nou `web.fact_rels` | Writer de #838 EN BRANCA | NO integrat ni validat |
| Notificació i PDF/QR | Outbox/consumer CURS presents | SMTP/PDF host NO acreditats; #909 en branca |
| AEAT | Arquitectura SIF general | NO acreditat en aquest cas |

## 4. Proves realment observades després del merge
- `main` confirmat per GitHub: `1cb000ca7ad280925fe8afdd026760b13161458c`, PR #913 estat `merged=true`.
- GitHub Actions del SHA final: UC-014 [run 38803682936](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38803682936), proves SIF [38803682921](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38803682921), rutes [38803683011](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38803683011): `failure` però **runner_id=0, steps=[]**, no s'ha executat PHP/Node/MySQL en aquests jobs. Classificació correcta: **CI no acreditada, ni PASS ni regressió de codi demostrada**.
- El client #874 original té 76/76 comprovacions PHP offline i la prova #885 50/50 **sobre els SHAs originals**, no atribuïdes al commit postmerge.
- No s'han executat des d'aquest xat tests amb bases de dades, cURL real, SMTP, HTTP/hosting, ni cap càrrec bancari.

## 5. Bloquejos i dependències amb propietari propi
1. **Codi pendents:** #835 (imports exactes/descompte/rebut mixt), #838 (writer durable WEB.fact_rels), #875 (correlació DS_ORDER de callback) i #909/UC-058 (preflight notificació CURS), sense duplicar-los en aquesta UC.
2. **Entorn:** #699 i #720 encara requereixen comprovar configuració real, WEB-DEV→PAY-DEV, `web_dev`/`sif_dev`, migracions IDPAG/journal i preflights. El dump històric del 13/10 ja és poblat; no restaurar-lo sobre dades noves ni fer un bootstrap a cegues.
3. **Habilitació:** `SIF_REDSYS_COURSE_CUTOVER_ENABLED` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` exigeixen activació explícita i drenatge; la inclusió del codi a main **no activa el checkout nou**. Les promocions fiscals no acreditades fallen tancades.
4. **Prova d'acceptació**: una inscripció sintètica i un pagament Redsys sandbox, amb ordre traçada per `DS_ORDER` a intenció, callback, job PROCESSED, `payment_transaction`, `payment_allocation`, factura i `inscripcions.PAGAMENT`; després KO, callback duplicat, recàrrega, retorn precoç, fraccions i factura prèvia. Enviar SMTP només a bústia QA amb verificació real, mai un destinatari real de l'alumne en DEV.

## Dictamen operatiu
**DOCUMENTAT:** sí. **IMPLEMENTAT en main:** el bloc de retorn i client estricte, sí. **PROVAT sobre fonts originals:** parcial offline. **VERIFICAT al hosting, MySQL i Redsys:** NO. **DESPLEGAT:** NO acreditat. **GO de producció:** NO.

Una compra de curs ordinari **pot tenir recorregut de codi completament connectat**, però no es pot afirmar que funcioni de cap a cap fins executar el smoke DEV i el cobrament sandbox. No usar `CONFIRMED` del navegador com a substitut del ledger ni forçar flags per provar-ho.

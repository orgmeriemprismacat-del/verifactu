# UC-006 / UC-021 — Release FTP i comprovacions de bloqueig d'enllaços PAY

**Data:** 12-10-2026 · **Base:** PR #747 · **Estat:** CANDIDATA parcial, NO-GO PRE/PROD.

## 1. Què s'ha construït

La revocació és de l'**autorització per pagar** una inscripció d'un curs, no del deute del curs. El servei intern signat `POST /api/redsys/payment-link/block.php` rep `action=block_original_course_link`, `source_type=CURS|USOC_ALUMNE`, `source_id=ID_INSC`, `idpag`, `reason_code` i extreu **actor_id de la signatura interna**, no del JSON. El connector d'Intranet és `SifPaymentLinkAdminService`, que requereix un objecte usuari autenticat i rol financer configurat. **Pantalla administrativa nova `intranet/facturacio-sif-bloquejar-enllac.php`** i controlador AJAX `intranet/ajax/facturacio/sifBloquejarEnllacPagament.php`, amb sessió, mateix origen, `X-Requested-With: XMLHttpRequest`, `X-CSRF-Token` (sessió específica `csrf_sif_link_admin`), permís d'edició de factura, rol financer i confirmació `confirmed=true`. La pantalla utilitza JS/CSS locals i requereix previsualització SIF abans d'habilitar la confirmació. **Encara no està desplegada ni validada al servidor** i només pot funcionar en DEV/TEST amb flags i rols explícits.

L'operació verifica l'ID d'inscripció original i l'IDPAG a WEB, amb consulta sense filtre d'inscripció activa. Sota un lock compartit amb el checkout, persisteix `payment_link_source_block` encara que encara no hi hagi `UUID_INTENT`; els intents `PENDING` sense notificació o pagament es marquen `CANCELLED` i cadascun té fila a `redsys_payment_intent_revocation`. Si un intent PENDING ja té resultat bancari o un pagament, retorna conflicte: **conciliar abans d'anul·lar**. No es canvia cap valor a `inscripcions`, `factura`, `payment_transaction`, `credit_balance` ni lots.

El checkout `RedsysCoursePaymentIntentService` rebutja un `source_id + IDPAG` bloquejat i `RedsysPaymentIntentService` no reutilitza cap DS_ORDER no pendent. El callback signat ja envia al REVIEW els intents no PENDING. Cal comprovar la carrera en MySQL i la cua real.

## 2. Configuració (cap secret al repositori)

- `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1` només quan s'han verificat les dues migracions i **únicament DEV/TEST**. Inicialment OFF. No canviar de nou a OFF després de bloquejar enllaços sense un pla de tall: desactivaria la guarda del checkout.
- `SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES`: llista no buida de rols financers autoritzats de la intranet; mai `PAYMENT_CHANNEL` com a única autorització. Sense configurar, l'API retorna 403.
- `SIF_INTERNAL_PAYMENT_LINK_BLOCK_SIGNED_PATH=/api/redsys/payment-link/block.php`.
- `SIF_PAYMENT_LINK_BLOCK_API_URL`: URL HTTPS exacta del nou endpoint al mateix host SIF del client; el client també pot derivar-la de `SIF_INTERNAL_API_URL`.
- Identitat HMAC existent: `SIF_INTERNAL_API_KEY_ID` i `SIF_INTERNAL_API_SECRET` configurats als directoris privats de l'entorn.
- `SIF_ENV=dev` amb `sif_dev` o `SIF_ENV=test` amb `sif_test*`. `sif_pre` i `factures` són explícitament denegades.

## 3. Fitxers SQL: executar només a base controlada quan estigui completa

Ordre: (1) `sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql`; (2) `sif/database/migrations/2026_10_12_000011_add_payment_link_source_block.sql`. No executar si les taules `redsys_payment_intent`, `redsys_notifications`, `payment_transaction` o `enrollment_payment_flow_lock` no estan preparades. No assumir que `sif_dev` o `sif_test` estiguin poblades. No reconstruir ni reinstal·lar l'esquema existent.

Consulta **SELECT ONLY** al phpMyAdmin després de preparar dades sintètiques: `sif/database/diagnostics/2026_10_12_pay_link_revocation_readonly.sql`. Zero files a discrepancies; els comptadors d'intent pendent bloquejat/confirmat s'han d'explicar individualment. No publicar dades de persones en evidències.

## 4. Proves obligatòries sense Bash al servidor

- Preparar fitxers de release via FTP mantenint `public/` públic i `src/`, `config/` i altres directoris privats fora de `DocumentRoot`. No pujar tests o diagnostics al web públic com si fossin endpoints.
- Amb rol correcte, bloquejar una inscripció existent amb una antiga URL basada en IDPAG *sense* intenció Redsys: la lectura del curs/deute es conserva, el checkout no crea DS_ORDER i retorna conflicte.
- Amb una intenció PENDING sense notificació: bloqueig del scope i intenció CANCELLED amb auditoria idempotent; repetint exactament el mateix bloqueig es reaprofita sense noves files. Motiu/actor diferent retorna 409.
- Amb callback bancari validat o CHARGE confirmat: no esborra l'operació, no retorna una cancel·lació neta; requereix conciliació.
- Callback Redsys signat tardà que arriba **després** de CANCELLED: REVISION/REVIEW, incidència i sense cua de factura ni doble CHARGE.
- Dos processos simultanis amb canvis d'estat, i reintent de DS_ORDER diferent sobre un source bloquejat; cap bypass del lock.
- Flag OFF / rol absent / request sense HMAC / origen diferent / base PRE-PROD: errors tancats sense mutacions.
- Consultar SIF read-only del curs de baixa, amb actiu/inactiu, devolució, rectificativa i crèdit. El camp WEB `A_PAGAR-PAGAMENT` no substitueix la conciliació.

Les **9 proves pures SIF** estan versionades a `sif/tests/run-payment-link-revocation-pure.php` (4 guarda IDPAG i 5 gates del servei). A més, hi ha **6 proves Intranet escrites, no executades**, a `intranet/tests/run-payment-link-admin-pure.php`. Les 4 de guarda han passat en un **mirall PHP local reproduït** amb stubs, sense equivalència de bytes GitHub verificada; les altres 5 encara no s'han executat. L'execució del runner complet sobre GitHub i les proves MySQL **NO estan acreditades**. Evidència: `documentacio/05-proves-i-evidencies/UC006-PAY-REVOCACIO-PROVES-LOCALS-2026-10-12.md`. El servidor de l'usuària no requereix ni admet Bash: només FTP, navegació i phpMyAdmin quan existeixin els entorns necessaris.

## 5. Circuit pendent d'Intranet/PAY

- **Fet a nivell de codi:** controlador AJAX `intranet/ajax/facturacio/sifBloquejarEnllacPagament.php` amb sessió, CSRF, mateix origen, rol i confirmació. **Pantalla connectada en codi:** `intranet/facturacio-sif-bloquejar-enllac.php` amb `csrf_sif_link_admin` i peticions JS locals a l'AJAX. **Pendent:** instal·lar l'overlay d'Intranet, provar sessió/rol/origen en l'entorn efectiu; cap POST real executat.
- Crear una **autorització nova de cobrament** diferenciada de la URL anul·lada, després de consultar el pendent real SIF. No reutilitzar `IDPAG` com a prova d'autorització ni modificar l'intent original.
- Després de baixa, mantenir `ID_INSC` i curs d'origen com a deute, sense una matrícula activa fictícia.
- Quan una escola assumeix un GRUP, la retirada dels múltiples enllaços individuals ha de ser **atòmica** conjuntament amb l'assumpció del saldo del grup. L'endpoint individual rebutja per ara `PAYER_TRANSFER` (409). Falta resoldre factures ja emeses als particulars i el destinatari fiscal de l'escola.
- Confirmar dades fiscals al pas intermedi aprovat abans del TPV (PR #713). Cap bypass amb token antic o sessió oberta.

## 6. GO/NO-GO

**Només codi preparat i diagnòstics escrits.** El bloqueig com a primitiu no equival a la funcionalitat end-to-end d'anul·lar i substituir enllaços. PRE/PROD no autoritzats, no fusionar com a feature acabada i no desplegar amb cap flag ON fins que existeixin les proves d'aquesta fitxa i la interfície operativa autoritzada. Els enllaços bloquejats s'han de mantenir bloquejats durant qualsevol rollback; desactivar la guarda per tornar a una release antiga pot reactivar-los.

**Traçabilitat:** DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01, #747, #741, #702, #713, #711, #719, UC-006/021/023.

## 7. Cobertura del manifest de release FTP

El manifest de `sif/config/pay-domain-deployment.json` inclou explícitament els **5 fitxers nous necessaris a PAY/SIF**: les dues migracions, `public/api/redsys/payment-link/block.php`, `PaymentLinkSourceBlockGuard.php` i `PaymentLinkSourceBlockService.php`. Els tres serveis ja existents modificats i `config/sif.php` continuen presents a l'inventari; aquesta comprovació és d'inclusió textual, NO una generació ni inspecció real del ZIP.

**Atenció:** aquest manifest només prepara WEB/PAY. Els fitxers d'Intranet es distribueixen per l'overlay separat inventariat a `intranet/payment-link-revocation-dev-manifest.json`, incloent `SifInternalApiClient.php`, `SifPaymentLinkAdminService.php`, controlador AJAX, pàgina i JS/CSS. Han estat connectats entre si en codi, però **no s'han desplegat ni validat amb la sessió real**. No copiar-los a `pay-dev/public`. El recompte final i hashes FTP han de regenerar-se en el paquet complet quan DEV estigui configurat; no reutilitzar el recompte anterior a #747.

## 8. Tall WEB/PAY després de l'anul·lació — continuació de PR #747

**Nou límit abans de mostrar i abans de preparar Redsys:**

- Nou endpoint privat signat `POST /api/redsys/payment-link/status.php` (SIF) i client `web/SifPaymentLinkStatusClient.php`. Incloure `payment_link_status_signed_path` i les credencials HMAC existents a la configuració privada. El nou endpoint necessita `payment_link_source_block` ja migrada; falta de taula/configuració és error fail-closed.
- Si `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1` en WEB/SIF, el checkout de curs només pot treballar amb tall canònic activat i drenatge legacy confirmat; un legacy antic no pot carregar la pàgina de pagament saltant-se el SIF.
- La WEB comprova l'origen `ID_INSC/IDPAG` a `PagamentCursAutomatic.php` **abans del formulari** i a `pagina_efectuar_pagament_automatic.php` **abans de crear intenció Redsys**. El backend SIF torna a verificar després del lock. Si el control falla, la WEB ha de mostrar missatge genèric sense retornar identificadors bancaris/fiscals.
- `RedsysCoursePaymentStatusService.php` ha de mostrar `CANCELLED` o `REVIEW` en lloc de `PENDING` per un intent anul·lat. Una confirmació bancària tardana es tramita com a incidència/conciliació.
- **Nou contingut FTP:** `sif/public/api/redsys/payment-link/status.php` i `web/SifPaymentLinkStatusClient.php`; inventaris `sif/config/pay-domain-deployment.json` i `sif/config/pay-web-dependencies.json` actualitzats. Recalcular manifest final/hash; no reciclar paquet antic.
- **Proves escrites sense execució acreditada:** 3 integracions de retorn d'estat i 5 regressions pures de `CANCELLED/REVIEW`; a més de les proves SIF/Intranet anteriors. Provar a DEV/TEST amb bloqueig de link, sessió WEB oberta abans d'anul·lar, reintent, timeout SIF, callback tardà, multisesió MySQL i absència de DS_ORDER nou.

Aquesta comprovació WEB és preventiva, **no un mecanisme per cobrar saldo de la baixa**: el nou enllaç de deute fiscalment conciliat i el canvi de pagador a escola segueixen pendents.

[Contracte complet de l'entrada WEB](../04-casos-us/UC-006/2026-10-12-pay-consulta-enllac-revocat.md).

## 9. Preparar expedient de deute d'una baixa sense iniciar cap cobrament

**NOU EN PR #747:** API SIF `/api/withdrawn-course-debt/manage.php` (`preview` / `prepare`), `WithdrawalDebtEligibilityPolicy`, `WithdrawalDebtEligibilityService`, `WithdrawalDebtAuthorizationService` i migració `database/migrations/2026_10_12_000012_add_withdrawn_course_debt_authorization.sql`. Afegits a `sif/config/pay-domain-deployment.json`.

**Paràmetres addicionals, OFF per defecte:**
- `SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED=1` només en DEV/TEST quan `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1` i els bloqueigs antics i les migracions 000010/000011/000012 ja estiguin preparats.
- `SIF_INTERNAL_WITHDRAWAL_DEBT_SIGNED_PATH=/api/withdrawn-course-debt/manage.php`; mateix secret HMAC privat de la connexió Intranet→SIF. Exigir rol financer de `SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES`; mai `PAYMENT_CHANNEL` per a aquesta gestió.
- Els nous mètodes de `intranet/SifInternalApiClient.php` i `intranet/SifPaymentLinkAdminService.php`, el controlador AJAX i la secció UI només serveixen per **previsualitzar** i **preparar** l'expedient intern. No ofereixen cap enllaç cobrable.

**Ordre per phpMyAdmin:** no executar cap script nou fins que `sif_dev` o `sif_test` i el seu registre de migracions estiguin verificats. Revisar dependències i aplicar els scripts 000010, 000011 i després **000012** de manera controlada. La taula 000012 crea una autorització `PREPARED_NOT_PAYABLE` per matrícula original com a màxim, no un cobrament.

**Proves imprescindibles:** inscripció amb `DATA_BAIXA` i link original `WITHDRAWAL` revocat; F1 vigent d'una sola matrícula, total 180€ i CHARGE original 80€ correctament atribuït => proposta 100€; idempotència; dues peticions concurrents; fingerprint obsolet; sense F1; més d'una factura; canvi de curs; rectificativa, devolució, compensació, trasllat, crèdit, lot absent, saldo zero, pagament incomplet i error de dependències => 409/rollback, mai crear un DS_ORDER. També verificar que una baixa no recrea matrícula ni canvia factura.

**Criteri GO:** cap per al checkout. L'estat `PREPARED_NOT_PAYABLE` no pot promocionar-se a Redsys per aquesta PR: falta connector fiscal de liquidació i confirmació de dades de facturació. **No enviar el UUID d'expedient a cap persona com a URL de pagament**. La família de factures rectificades després de baixa continua pendent de conciliador específic.

[Fitxa UC-006 d'aquest subcas](../04-casos-us/UC-006/2026-10-12-deute-baixa-autoritzacio-no-cobrable.md).

## 10. Enllaç nou de deute de baixa i liquidació Redsys (candidat DEV/TEST)

La PR #747 ara conté un circuit **candidat** complet en codi — enllaç nou, confirmació de facturació, Redsys, callback, CHARGE, assignació, fons i projecció WEB — però **no s'ha desplegat ni validat**. No activar encara cap flag.

**Fitxers addicionals de l'FTP:**
- Migració `2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql` **després** de 000010/000011/000012, amb digest SHA-256 del token, expiració, intent, ordre i dades de confirmació fiscal.
- SIF: `WithdrawnDebtPaymentLinkService`, `WithdrawnDebtBillingConfirmationPolicy`, `RedsysWithdrawnDebtSettlementHandler`, `WithdrawnDebtLegacyPaymentSyncService`, endpoint intern `api/withdrawn-course-debt/checkout.php`, i canvis a dispatcher/worker i configuració.
- WEB/PAY privats: `WithdrawnDebtPaySession.php`, `SifWithdrawnDebtCheckoutClient.php`, `pagina_deute_baixa.php`, `pagina_deute_baixa_confirmar.php`; rutes `deute-baixa` i `deute-baixa-confirmar` amb GET i POST respectivament.
- Intranet: canvis a `SifInternalApiClient`, `SifPaymentLinkAdminService`, AJAX i pantalla de finances. Manifestos `sif/config/pay-domain-deployment.json`, `sif/config/pay-web-dependencies.json` i `intranet/payment-link-revocation-dev-manifest.json`.

**Flags addicionals desactivats inicialment:** `SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED`, `SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED`, `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED` i el flag anterior `SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED`. Tots depenen de revocació SIF activa i resten restringits a DEV/TEST. Confirmar el valor exacte de `SIF_ENV` i la BD física.

**Configuració privada:** `SIF_WITHDRAWN_DEBT_PAY_PUBLIC_BASE_URL` només `https://pay-dev.prisma.cat` o `https://pay-test.prisma.cat`, `SIF_REDSYS_EXPECTED_PAY_HOST`, `SIF_INTERNAL_API_BASE_URL`, `SIF_INTERNAL_API_KEY_ID/SECRET`, `REDSYS_MERCHANT_CODE/KEY/TERMINAL`, `REDSYS_GATEWAY_URL`, `SIF_REDSYS_EXPECTED_GATEWAY_HOST`, `SIF_REDSYS_CALLBACK_URL`, rutes HMAC i rol financer. Les dades sensibles no van a GitHub ni a `htdocs/public`; el secret s'ha de carregar amb el runtime privat. Redsys TEST, no el banc real.

**Mínim d'evidència abans de provar cap cobrament real:**
1. PHP lint de tots els fitxers de la release i congruència dels manifests/DocumentRoot, sense Bash de servidor.
2. Schema MySQL 8 (migracions aplicades i auditat hash), que el CHECK i l'índex únic d'autorització activa funcionen en aquesta instal·lació; comprovació de permisos només a `sif_dev`/`sif_test`.
3. Intranet autoritzada, previsualització i emissió de token 256 bits un sol cop, TTL 30 min, 2 clics concurrents, token fora d'URL neta, no exposició en logs/tercers.
4. Confirmació de la factura original ja emesa, receptor fiscal immutable, pagador declarat des de PAY, pagador canviat en replay = 409; no ignorar #743.
5. Redsys TEST import exacte, callback HMAC vàlid i tardà, intent `WITHDRAWN_COURSE_DEBT`, worker especial de liquidació sobre F1 existent, cap factura nova ni import duplicat.
6. WEB `PAGAMENT` actualitzat després del commit, **sense modificar `DATA_BAIXA`, `INSC CURS`, ANY/MES/CURS ni crear inscripcions**; si WEB falla, retry del worker no duplica SIF.
7. Prova de 0,50 €, canvi entre previsualització i confirmació, refund, rectificativa, deute ja extingit, discrepància WEB/SIF, múltiples factures, rol inadequat, 2 sessions MySQL i rollback.

**Sense proves E2E verificades, els flags han de continuar OFF.** No desplegar a PRE/PROD. La migració 000013 i el nou worker no autoritzen un GO per si sols.

[Contracte UC-006 actual](../04-casos-us/UC-006/2026-10-12-deute-baixa-redsys-cobrament.md).

## 11. Anul·lació auditada d'una nova URL de deute de baixa

**Migració addicional (ordre):** 000010 revocació de l'intent, 000011 bloqueig del link original, 000012 expedient de deute, 000013 token/ordre Redsys i **000014** `withdrawn_course_debt_link_cancellation` abans de provar l'anul·lació nova. No s'ha executat a cap BD.

**Fitxers:** `sif/src/Service/WithdrawnDebtLinkCancellationPolicy.php` i migració 000014 incorporats a `sif/config/pay-domain-deployment.json`; el mètode `WithdrawnDebtPaymentLinkService::cancel()`, `/api/withdrawn-course-debt/manage.php`, `intranet/SifInternalApiClient.php`, `intranet/SifPaymentLinkAdminService.php`, AJAX i pantalla de gestió ja són part dels mateixos paquets SIF/Intranet.

**Escenaris de prova per FTP/navegador i MySQL en DEV/TEST:**
- Token nou sense intenció bancària: cancel·lació confirmada -> estat CANCELLED, token anterior deixa de funcionar, audit amb actor i data.
- Intent Redsys PENDING, sense notificació ni CHARGE: cancel·lació conjunta en una transacció, intenció CANCELLED i dues auditories; callback posterior validat -> REVIEW, sense job/factura/càrrec automàtic.
- Intent amb notificació, pagament registrat, ordre d'un altre expedient, REVIEW o SETTLED: 409, cap mutació.
- Cancel·lació i callback simultanis amb dues connexions MySQL; replay idempotent mateix actor, motiu immutable; actor/UUID de matrícula diferents -> conflicte.
- Verificar la relectura de saldo abans de reutilitzar una ordre PENDING i les línies fiscals compatibles amb `CourseEnrollmentFundAllocationService`.
- Quan hi ha pagament confirmat que requereix devolució, seguir el procediment econòmic/fiscal: mai marcar-lo com a no existent pel fet de cancel·lar una URL.

**Operació de seguretat:** mentre hi hagi links/ordres publicats, no desactivar flags per saltar els guards, no eliminar la taula d'auditoria ni restaurar una release vella que torni a validar `IDPAG` com a URL activa. No confondre aquest subcas amb el canvi atòmic de pagador del grup a escola.

**Estat:** funcionalitat versionada però NO provada en BD real, Redsys TEST, navegador ni FTP. NO-GO PRE/PROD i cap activació d'enllaços.

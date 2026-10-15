# UC-024 — Auditoria nova i consolidació selectiva (15/10/2026)

**Abast exclusiu:** registre d'un cobrament ja confirmat després d'una reclamació, sobre factura SIF existent, i dependències immediates UC-002/UC-012. **Estat: NO-GO d'activació, migracions, preproducció i producció.** Auditoria estàtica i un lot de precisió monetària **en branca**, no fusionat.

## 1. Tall, fonts i vigència

- Main llegit: `d2ce24affc851bea13b449323e6aaa77aab842ba` (15/10/2026). `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`.
- Governança de main: `00-control/01-governanca/registre-decisions.md` blob `088fe59cccbf3d1bdc1db92927956c9ff2f41dad`; protocol de decisions blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`; decisions de fraccionament blob `1138901b8c50c0509c0cb8d7f348af2787dd7a06`.
- PR #174: font històrica CLOSED **sense merge**, head `7fb7b7e94928b4e6936f3b348d5b34ab3ddbf8d1`, seguiment **#717**. No es considera descartada ni absorbida del tot.
- PR #393: font de lifecycle UC-012 CLOSED sense merge, head `1a30673c76bed3bdcb316fbb3a8d2e83ea020695`. PR #821, head `9baf448df4af147f068d327e3b1cfd8a9b2aa96f`, **ja MERGED a main** quan es consulta aquesta auditoria: incorpora peces seleccionades però manté fronteres 503. Descripcions antigues de #821 que diuen «draft/no merge» són fotografia anterior i **SUPERADES PER la comprovació de l'estat real de la PR i main d'aquest tall**, únicament quant a la integració del codi.
- PR #651/#643 incorporades a main: saldo i precisió del guard. PRs **obertes i no fusionades #903** (`intranet/SifPaymentWorkspace.php`, UC-002) i **#865** (`sif/src/Service/DebtClaimPolicy.php`, UC-012): cap canvi sobre aquests fitxers.
- Referents històrics conservats, no promocionats automàticament: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-024.md`, `documentacio-pendent-validacio/07-uml-integrat/uc-024-registrar-cobrament-reclamacio.md`, `original/intranet/` i `codi-drive/intranet-actual/`.
- Decisió funcional vigent ja registrada al registre (14/06/2026): pagar un import reclamat sobre factura existent registra `CHARGE` + `CLAIM_PAYMENT`, **no** emet factura ni rectificativa nova. DEC-FRAC-2026-10-11-01/05 distingeixen cobertura fiscal, pagament confirmat, inscripcions múltiples i procedència; UC-012 governs d'avisos/fases i UC-005/baixes són operacions separades. No s'aprova cap regla fiscal nova.

## 2. Ruta real i punts de bloqueig

### Entrada des d'intranet

- Font preparada `codi-drive/intranet-actual/ajax/facturacio/registerClaimPaymentSif.php` (blob main `c2e235eace0eacd3ab5f7a11517077c1609b0209`) i `codi-drive/intranet-actual/js/claim-payment-sif.js` (blob main `060cef72242e7d1f430b089e478f3613e095e34c`). La font #174 difereix: blobs `5316efb14e64244c3d0b171d3430502dd72b1d5d` i `c2c2699d13ac61247dc3967088641fe35069e417`. **No són l'entrada canònica desplegable**: no hi ha promoció acreditada de l'AJAX ni JS a `intranet/ajax/facturacio/registerClaimPaymentSif.php` / `intranet/js/claim-payment-sif.js`.
- Contrast físic de pantalles: `original/intranet/facturacio-control-morosos.php` blob `b009b0715a4f48a9f4a9e04e1abec24c3fd92b0f` i `original/intranet/facturacio-primera-reclamacio-pagament.php` blob `49a2ad6d88364efd669caa4216f991e49c5df3df` **no** inclouen `claim-payment-sif`; les variants `codi-drive/intranet-actual/` són blobs `41ca680671335e2e5c8ed3fa1054a11d04dd63a2` i `3d87fad335f7b7a01e86b1fae012f21db9807af3` i **sí** incorporen el JS. Les dues rutes corresponents `intranet/facturacio-control-morosos.php` i `intranet/facturacio-primera-reclamacio-pagament.php` **no existeixen en aquest main**. `codi-drive/intranet-actual/SifInternalClaimPaymentClient.php` blob `40d36ebb25baf01c20c6b49f3ef0041c4f072a6d` tampoc no és a `intranet/SifInternalClaimPaymentClient.php`. Això demostra un tall de promoció; no s'infereix que copiar les pantalles sigui segur.
- Les pantalles de reclamació d'`original/intranet/` representen el llegat, no un consumer SIF integrat. Cal reconciliar sessió/rol, Same-Origin, CSRF, autenticació interna signada i camps resolts al servidor; no desactivar el bloqueig del runtime.
- L'entrada `sif/public/api/claim-payments/register.php` (main blob `333cdf18caf958ebac647332b0adf0c53a006aec`) retorna **503 incondicional abans d'autoload/config/auth/BD**. Els quatre punts protegits de la #821 (pàgina/AJAX workspace i APIs claim-payments/debt-claims) no són prova de circuit obert. La bandera d'UI no està activada.

### Codi de domini preparat, avui inaccessible per HTTP

1. POST signat HMAC amb antireplay: `InternalApiAuthenticator` + `InternalApiRequestRepository`, identitat i rol **server-side**; selecció `uuid_factura` / `num_visible` o origen inscripció.
2. `ClaimPaymentInvoiceLinkRepository` consulta `factura` i `fact_rels` ORIGIN; exigeix IDPAG autoritatiu, un origen únic, **409** en factura amb múltiples inscripcions (no repartir arbitràriament). Guarda factura original.
3. `ClaimPaymentExternalReceiptRepository` i `ClaimPaymentReceiptResolver`: comproven referència `BANK_REFERENCE`, `DS_ORDER` o `PROVIDER_REF`, pagament CONFIRMED, import imputat a la factura, IDPAG i moviment positiu; coincidència -> reutilitza UUID_PAYMENT sense un altre CHARGE; conflicte -> 409. Només BANK_REFERENCE pot crear un moviment nou en aquesta ruta; DS_ORDER/PROVIDER_REF nou s'ha de registrar pel canal autoritatiu.
4. `ClaimPaymentBalanceGuard`: saldo confirmat, no sobrepagament; `ClaimPaymentLegacySyncService::assertBaselineSynchronized()` exigeix conciliació del llegat prèvia. `PaymentActionGateway` obre transacció SIF i audita `LINK_CLAIM_PAYMENT`; `ClaimPaymentPayloadBuilder` construeix CHARGE/CLAIM_PAYMENT; `ClaimPaymentService` delega a `PaymentService` / `PaymentRepository` per persistir `payment_transaction`, `payment_allocation` i estat de cobrament de `factura`.
5. Si `debt_claims.enabled` és true en configuració real, `DebtClaimLifecycleService::resolveAfterPayment()` intenta relacionar l'expedient/cobrament. Reutilització amb saldo històric només si la comprovació de rebut existent s'ha acreditat **al servidor**; el JSON del navegador no pot atorgar-la. `DebtClaimCaseRepository` i `debt_claim_case/event` són de **l'expedient UC-012**, no ledger universal. `DebtClaimNotificationService` / `notification_outbox` gestionen notificacions de reclamació separades; UC-024 no envia SMTP directament.
6. Després de persistir SIF, `ClaimPaymentLegacySyncService::syncAfterSifSuccess()` fa projecció a `inscripcions` llegat (`PAGAMENT`, `DATA PAG`, `INSC CURS`, `OBSERVACIONS`) i `payment_action_event` `SYNC_LEGACY`. No hi ha transacció distribuïda SIF+legacy. En fallada, resposta dissenyada **409, payment_persisted=true, requires_reconciliation=true**; **mai** repetir el cobrament amb una nova referència. Revisar primer UUID_PAYMENT i reintentar projecció idempotent.
7. No es genera `factura_registres`, numeració fiscal nova, PDF/QR ni enviament AEAT per aquesta operació d'imputació a factura ja emesa; una nova cobertura fiscal no es dedueix d'UC-024. Els documents existents només es consultaran sota el model d'autorització de l'altra UC.

### Errors i recuperació a verificar

- 503 de frontera: avui operació deshabilitada, sense iniciar sessió ni mutacions.
- 401/403 signatura/rol; 422 identificadors, data, mètode o import; 409 factura multi-origen, referència intercanal contradictòria, rebut no CONFIRMED, IDPAG incorrecte, saldo insuficient o baseline legacy divergent.
- Replay bancari idèntic: mateix moviment i UUID; comprovació d'assignació sense crear CHARGE. Replay amb pagaments posteriors: validar snapshot històric UC-012, sense recalcular el hash des del saldo actual.
- SIF persistit + lifecycle/outbox o legacy fallit: marcar conciliació, no tornar a cobrar; distingir audit `SYNC_LEGACY` REQUESTED/FAILED/SUCCEEDED i reconstruir estat amb consulta segura.
- L'escriptura del camp `INSC CURS` d'`inscripcions` de 'M' a '1' en cobrar el total és **un acoblament acadèmic observat** que requereix decisió/validació funcional específica. No s'ha canviat en aquesta PR, ni la conclusió que pagar sempre s'ha de traduir automàticament en canvi acadèmic.
- Validar concorrència entre dos POST, rèplica Redsys/transferència, dades multiinscripció, pagament parcial i devolucions/canvis de curs. No donar GO pels tests d'inspecció de strings.

## 3. Contrast selectiu ORIGINAL / codi-drive / main

| Peça / fitxer | Main d'aquest tall | Dictamen / acció |
|---|---|---|
| `sif/src/Service/ClaimPaymentService.php` | Existeix, blob `fde1f5a894b1570c70d4d1e07376a925b9f5ea33` | **Ja consolidat**, no es restaura la font antiga. |
| `sif/src/Repository/ClaimPaymentInvoiceLinkRepository.php` | Blob `d9f8d50a307c799fb3fdf43cdf248ce1d29bb1ec`; font #174 `2fa3d6fc3c2df31637a4bd44fd68ff90c98498c0` | **Substituït/adaptat**; main té 409 explícit multi-origen. Diferència de hash ≠ defecte. |
| `sif/src/Service/ClaimPaymentBalanceGuard.php` | Main `9ce93f599d01c81b05032716e0ecec99b9e98e66`; #174 `436b96d40c7e43bd4ea29f88df68aa9b05c5eb62` | **Ja consolidat amb millores posteriors** (#643/#651), CONFIRMED i cèntims exactes; no recuperar la versió antiga. |
| `sif/src/Service/ClaimPaymentPayloadBuilder.php` | Main `fe585e70f6b60cb7588853c1bd243a95c4c90e98`; #174 `44a5e4b010858a7515b31df5313081e2869773a5` | **Adaptat en aquesta branca**, `StrictMoneyCents` en imports i clau idempotent; resta del builder de main intacte. |
| `sif/src/Service/ClaimPaymentReceiptResolver.php` | Main `7293939b58fa6dafaf25487d7ea33f2f57ac1003` | **Adaptat en aquesta branca**, comparació d'imports com enters exactes. |
| `sif/src/Repository/ClaimPaymentExternalReceiptRepository.php` | Main `4c890c9b6d2f35ad4fd34af6bf35ddb6cb931f88` | **Adaptat en aquesta branca**, evita float en SUM i rebutja subcèntims. |
| `sif/src/Service/ClaimPaymentLegacySyncService.php` | Main `c85edfef9787656bd17e6d2106820364164a3466`; font #174 `e43fee096e19de53bd13eca04b3f630f57beed89` | **Pendent de determinar/reconciliar deltes** de tall temporal, baseline i `isValidSifProjectionPoint` (#717). No copiar l'antic, per preservar altres canvis. |
| `sif/public/api/claim-payments/register.php` | Main `333cdf18caf958ebac647332b0adf0c53a006aec`; #174 `5a549231e260671aad55f02aaefa7f2ba943bd20` | **Substituït per frontera 503** (#821), NO promocionar la ruta antiga sense cutover. |
| `sif/tests/Integration/ClaimPaymentLegacyRecoveryTest.php` | **Absent a main**, existent a #174 blob `8921e51548696b71147fd5c0d37f008df22e2539` | **Pendent de promoció/adaptació** via #717 amb test de reutilització sense doble CHARGE; altres tests actuals cobreixen parts però no absorció acreditada. |
| `codi-drive/intranet-actual/ajax/facturacio/registerClaimPaymentSif.php` | Referència `c2e235eace0eacd3ab5f7a11517077c1609b0209`; font #174 `5316efb14e64244c3d0b171d3430502dd72b1d5d` | **Pendent de promoció/adaptació** a intranet canònica i auth/sessió/CSRF. No s'edita codi-drive. |
| `codi-drive/intranet-actual/js/claim-payment-sif.js` | Referència `060cef72242e7d1f430b089e478f3613e095e34c`; #174 `c2c2699d13ac61247dc3967088641fe35069e417` | **Pendent de promoció/adaptació**, UI/menu i POST real no verificats. |
| `original/intranet/` pantalles de reclamació | Llegat conservat immutable | **Substitució progressiva pendent**, no restaurar escriptures fiscals ni SMTP llegat. |
| Fitxa/UML `documentacio-pendent-validacio/...` UC-024 | Històric present, base antiga | **Revalidat selectivament aquí**, font preservada sense copiar-la com vigent. |

## 4. Correcció pròpia publicada només en branca

**Defecte constatat per lectura del codi de main:** `ClaimPaymentPayloadBuilder::amount()` i `ClaimPaymentReceiptResolver::money()` acceptaven valors via `float`/`number_format(2)`; `ClaimPaymentExternalReceiptRepository::allocatedAmountForInvoice()` convertia SUM monetari via float. Això pot arrodonir silenciosament un subcèntim en un rebut o perdre precisió en imports grans. `ClaimPaymentBalanceGuard` i `PaymentRepository` ja tenen millores exactes en main.

**Solució selectiva:** fer servir `Prisma\Sif\Domain\StrictMoneyCents::parse()` ja existent; manté la semàntica de l'assignació i canvia només la representació/validació dels imports a enters; valors amb més de 2 decimals reben 422. Es mantenen idempotència, classificació, orígens, guards i configuració actuals. Cap DDL/secret/flag/modificació de `original/` o `codi-drive/`.

Fitxers de codi adaptats:
- `sif/src/Service/ClaimPaymentPayloadBuilder.php`;
- `sif/src/Service/ClaimPaymentReceiptResolver.php`;
- `sif/src/Repository/ClaimPaymentExternalReceiptRepository.php`.

Proves afegides en aquest mateix canvi:
- `sif/tests/Contract/uc024-exact-money-no-db.php`: classes reals i fake PDO de **només SELECT**; 4 imports vàlids inclòs valor alt, 8 invàlids, SUM exacte/zero/subcèntim i validació/reutilització de rebut per import correcte, arrodoniment rebutjat i cèntims diferents;
- `sif/tests/run-uc024-exact-money-no-db.sh`: lint dels 3 fitxers i execució aïllada, **sense MySQL**, sense vies productives, sense alteració de taules.

**Resultats executats i límits (15/10/2026):** comprovació aïllada de la **fórmula monetària** en PHP CLI 8.4.24: **16/16 PASS** després de corregir la fixture que, amb `strict_types=1`, convertia la clau associativa PHP `'80'` a enter; prova de compatibilitat de signatures `PDO`/`PDOStatement` **PASS**; sintaxi del runner Bash **PASS**. Aquests probes locals **NO són** execució del test complet versionat amb les classes autocarregades del checkout. Aquest test de regressió versionat continua **NO EXECUTAT** en un checkout complet en aquesta sessió. El primer HEAD de la PR #911 va generar nou workflows marcats `failure`, sense passos observables ni logs disponibles (404 BlobNotFound); no atribuir-los a cap asserció fallida o a un PASS. El test de GitHub també s'ha corregit per forçar `(string) $raw` a la fixture de clau numèrica. MySQL, HTTP, HMAC, intranet, PRE, notificacions i concurrència continuen **NO EXECUTATS**. La verificació de hosting expressament ajornada no es reactiva.

## 5. Dependències i sortida NO-GO

1. **#717**: reconciliar els deltes de #174, especialment prova de recuperació, versió del legacy-sync, mapatge del JS/AJAX, autoritzacions/CSRF, i reconciliació cross-case; no duplicar PRs d'altres fronts.
2. **#903 (UC-002)**: correcció de saldo pendent a `intranet/SifPaymentWorkspace.php` en PR independent; no integrada a main i no tocar aquest fitxer aquí. **#865 (UC-012)**: política/guàrdies de deute en PR independent; no tocar `DebtClaimPolicy.php`.
3. Validar esquemes reals i migracions preparades UC-012, `fact_rels`, receipts i auditories; aplicació SQL **no autoritzada**. Identitats HMAC, separació de credencials per BD/entorn, RBAC i rol emissor; cap secret a repositori.
4. E2E DEV/PRE controlat: primer cobrament parcial, liquidació total, un segon cobrament posterior, reintent de rebut, import diferent amb referència igual, rebut de Redsys ja aplicat, fallada de projecció legacy després del commit, dos POST simultanis, factura compartida amb 409, outbox/avisos i correus de reclamació després de cobrar, sense nova factura fiscal.
5. Decidir expressament si el pagament permet modificar automàticament `INSC CURS` de 'M' a '1' i com resoldre una reclamació lligada a factura parcial/múltiple; això no és una decisió implícita d'aquesta auditoria.

**Estats independents:** documentació i correcció de cèntims en BRANCA (no `main`); validació d'execució de test de repo **pendent**; API accessible **NO** (503); migracions aplicades **NO ACREDITADES**; flags activats **NO**; despliegament **NO**. Cap merge, FTP, DDL o activació s'ha fet en aquest lot.

**Execució futura segura des d'un checkout de la branca:** `bash sif/tests/run-uc024-exact-money-no-db.sh`. No executar scripts de DB/destructius contra DEV.

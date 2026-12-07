# UC-019 · Integració selectiva WEB → PAY/SIF candidata a main (17/10/2026)

**Objectiu explícit de la responsable:** començar a integrar el cas d'ús, sense esperar altres auditories documentals. **Integració efectivament feta en branca comuna**, sense alterar directament `main`.

## Identitat Git i propietat

- **Repositori:** `orgmeriemprismacat-del/verifactu`. **`main` de partida:** `489c2bcff4a1dae1b95c369c171e817f199a1142`, arbre `6b63c58c6790446503d573c97bab01126779d1b1`.
- **Branca nova:** `integration/uc019-postmerge-20261017`. **PR de composició:** [#1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076), `DRAFT`, cap merge a main.
- **Primer commit atòmic d'integració:** `16eefcae2894f11316d4e248d5e9ae9ac2774ca1`, arbre `68b3aef4f260e62e85d818df1a214c54a3392e13`. Un únic pare `main@489c2bc`; diferència GitHub **43 fitxers**, no carpetes ni blobs base copiats de `original/` o `codi-drive/`.
- **Provenances revisades:** #1060 HEAD `a9a72df8a4a2b494e997d7db0d061e40039e751f` (35 blobs revisats); #996 HEAD `614d63495a1b1b2b3b2c53487b61b3b7900912be` (6 blobs selectius); #978 HEAD `7f9eb09f08472143f1d75efd0938ad343b3aaa51`, writer WEB `web/ajax/enviarInscripcio.php` blob `39c849d3d60f07cd167a683d0b1a27ed6b0b577b` (només fragment UC019, no els 64 fitxers UC020c). Contrastos amb `AGENTS.md` i decisions canòniques `DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01`, `DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01`, `DEC-FRAC`.

## Què està integrat en aquesta branca — codi, no hosting

1. **Afiliació ordinària:** el writer WEB de main ara força `CourseRegistrationPriceGuard` per tipus4 amb independència del flag de preus general; dins el mateix bloc UC107, després d'INSERT de matrícula, crida `Uc019AffiliateEnrollmentPriceFreeze::freeze` abans d'`$uc107Attempt->complete` i `commitTransaction`. El helper comprova InnoDB, unicitat de curs/edició i base+net amb SELECT FOR UPDATE; lector SIF `UsocAffiliateDiscountSnapshotReader` només consumeix `usoc_affiliate_enrollment_price_snapshot`, no la tarifa mutable.
2. **Secretaria/denegació:** les decisions integrades a main per #1004 continuen vigents; `VALID_DESC=2`, `TIPUS_DESC=0` o `1`, mateixa matrícula, alumne assumeix tot el net, USOC zero. `UsocDeniedOfferCheckoutProof` llegeix última decisió SIF COMMITTED i oferta WEB immutable, exigeix curs únic i imports/identitats íntegres.
3. **Cobrament target0/target1:** `RedsysCoursePaymentIntentService` de #996 amb barreres de denegació abans de DS_ORDER, plus `UsocDeniedOrdinaryPricePolicy`, `UsocDeniedPrismaStudentDecisionPolicy`, `UsocPrismaStudentCheckoutStatePolicy` i protecció dins `PrismaStudentCourseCheckoutService` contra bypass dels callers interns. Es conserven de main els dos `findUnnotifiedBySource(..., true)`, validació de DS_ORDER sense retallar i guard documental 5–8.
4. **WEB/PAY:** `JasomNovicePaymentGate` requereix estat explícit per tipus4 i prova immutable DEV-only per a denegats 0/1; selector bloqueja tokens v1/legacy per a denegació, admet `usoc2` només amb matrícula/quote comprovats. La pàgina de pagament presenta la tarifa substitutòria sense TPV legacy; la confirmació de facturació exigeix acceptació expressa de l'oferta, amb nonce vinculat a requestId, target i preu íntegre.

**Manifest de release acotat a fonts presents, no al paquet hipotètic de les tres PR:** `sif/config/pay-domain-deployment.json` declara **904 SIF + 124 WEB + 653 WEB runtime** (main + exactament 4 classes SIF i 3 helpers WEB de la nova ruta). Verificació real contra l'arbre Git del primer commit: **904/904, 124/124 i 653/653 paths existeixen**, sense truncament de l'arbre o claus duplicades. No s'han incorporat les 5 classes SIF ni els 3 helpers WEB d'UC020c que romanen a #978; no s'ha aprovat un desplegament conjunt UC020c.

## Evidències distingides sense declarar PASS inexistents

**COMPROVAT sobre el primer commit d'integració**: GitHub compare = 43 fitxers, ahead 1, behind 0; PR #1076 `mergeable=true` a nivell de conflictes però `mergeable_state=unstable`. Lectura estructural dels **16 fitxers crítics** integrats: **34/34 comprovacions PASS** de guards, ordre freeze/commit, DS_ORDER, comprovació d'oferta i UI (no equival a executar PHP, MySQL o HTTP). Comprovació de tots els paths del manifest: 1681/1681 fonts físiques presents. S'ha versionat `sif/tests/uc019-integration-code-ownership.test.cjs`, el runner `sif/scripts/preflight-uc019-integration-offline.cjs` (16 lints PHP + 15 proves PHP offline + 4 Node, tots en processos aïllats) i el workflow `.github/workflows/uc019-integrated-offline.yml` (PHP 8.4/Node, sense serveis MySQL ni SMTP).

**CI NO PASS / NO EXECUTADA:** després d'obrir la PR, GitHub Actions registra diversos check-runs **`completed/failure` abans de registrar cap step**. Els jobs de mostra `UC-019 secretaria offline`, `SIF checks`, `PAY domain`, `Reviewed course installment` tenen `steps=[]`; la petició dels seus logs respon `BlobNotFound`. També el nou `offline-integration-contracts` ha fallat al cap d'uns segons sense output útil. **No interpretar-ho com una prova PHP de codi fallida ni com a PASS**; cal recuperar runners/logs, reexecutar els jobs i veure els resultats abans d'autoritzar un merge.

**NO EXECUTAT:** lint de tots els fitxers de la PR en un checkout local complet, suites PHP integrades, MySQL8 amb dues sessions, locks/GRANT/trigger DDL, reintents SIF/worker i event_ids, PAY HTTP, HMAC/CSRF, SMTP fake QA, Redsys sandbox/callback, factura/PDF/QR/AEAT, DEV/PRE E2E; no s'ha aplicat cap migració ni activat cap flag. Les evidències de 19/36/14 PASS documentades a #1060 són d'un lot anterior, **no acrediten aquest commit integrat**.

## Bloquejos abans d'integrar main i abans de GO

- **Abans de merge main:** CI funcional sobre #1076 sense errors de runner, revisar els canvis guardats a main des d'aquest baseline, reconciliar els tests UC116/UC019 i comprovar el feedback de PR #978/#996/#1060. No reobrir el llegat, no perdre progrés de l'altre front.
- **Abans de desplegar/activar:** autorització separada per migració `usoc_affiliate_enrollment_price_snapshot`, 5 taules WEB InnoDB, triggers immutable, permisos WEB INSERT/PAY SELECT, flags d'entorn DEV/SIF; els historics sense quote fiable han de romandre en quarantena sense backfill des de `preu/descomptes`. Proves HTTP, Redsys, factura, AEAT i PRE. Fiscalitat de multireceptor USOC manté **PENDENT VALIDACIÓ FISCAL** quan escau.
- **SUPERADA PARCIALMENT:** el bloqueig documental «fragments UC-019 encara no reunits en cap branca» queda superat per #1076. **No queda superat** l'estat `PROVAT/VERIFICAT/DESPLEGAT`, ni el NO-GO operatiu, ni equival a merge de les altres PR senceres.

**Cap merge a main, FTP, deploy, DDL, dades, bandera activa, SMTP, cobrament o factura real s'ha efectuat en aquesta integració.**

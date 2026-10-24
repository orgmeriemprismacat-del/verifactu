# UC-019/019a/019b · Revalidació 18/10/2026 i prova de packaging additiu

**Abast:** únicament el recorregut USOC aprovat en DEV, les seves dependències immediates i la prova d'integració. **No s'ha fet merge, desplegament, FTP, DDL, migració, activació de flag, SMTP ni cobrament.** No es reobre la decisió comercial ni es declara GO operatiu.

## Pin de fonts, precedència i governança

- Tall inicial revisat: `main@f6bb6fc926494f4ce4bb77bff9c37a749f186116`; tall actualitzat just abans de la branca: `main@59e0ef56ade92a3cc46469a287441e8de6736ce9`. Entre aquests dos SHAs: 5 commits i només 4 rutes documentals UC-087/governança; cap fitxer executiu UC019.
- `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, `PROTOCOL-DECISIONS-2026-10-11.md@cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da` i `registre-decisions.md` contrastats. Decisions vigents: `DEC-UC019-SECRETARIA-DEV-2026-10-16-01` (DEV-only/QA-only), `DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01` (oferta ordinària/AP ratificada), `DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01` i `DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01`. Cap decisió nova aprovada en aquest canvi.
- PR [#1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076) **MERGED** (`013171efcc02ba0974211900107cf104375399a1`); #1004, #1057, #1033, #1036, #1025, #991, #985, #938, #818 **MERGED**. La informació antiga que els deixava «només en branca» queda **SUPERADA PER** les integracions comprovades. [Reauditoria funcional postmerge](2026-10-17-reauditoria-main-estat-implementacio.md) preservada.
- PR [#1060](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060) **DRAFT, no fusionada**: conté fonts solapades amb #1076; p. ex. `UsocDeniedOfferCheckoutProof.php` té el mateix blob `631b23cd21405b3f99bafd503f5824c96b7edac4` a `main` i #1060. El manifest de #1060 és anterior a altres integracions: **no copiar-lo**.
- PR [#996](https://github.com/orgmeriemprismacat-del/verifactu/pull/996) i [#978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978) **DRAFT, no fusionades** en conjunt, però les porcions explícites d'UC019 ja es van compondre a #1076; continuen propietàries de la resta de UC116/UC020c. **No duplicar fitxers.**
- PR [#906](https://github.com/orgmeriemprismacat-del/verifactu/pull/906) i [#907](https://github.com/orgmeriemprismacat-del/verifactu/pull/907) **DRAFT**: tracten el consumidor legacy, no la pàgina nova. Conservar com a fonts i no promoure automàticament; issue [#708](https://github.com/orgmeriemprismacat-del/verifactu/issues/708) manté els deltes històrics de terms i snapshot. Issue [#1081](https://github.com/orgmeriemprismacat-del/verifactu/issues/1081) és de futura promoció PRE/PROD, no autorització.

## Traça executiva comprovada per lectura de les fonts

1. **WEB alta / classificació:** `web/ajax/enviarInscripcio.php` usa `Uc019AffiliateEnrollmentPriceFreeze::freeze` dins la transacció UC107 per a `AFFILIATE_DISCOUNT`; `web/ajax/enviarInscripcioAfiliat.php` crea el cas `ENTITY_FINANCING`, model explícit i quote finançada. `WEB.inscripcions`, `preu`, `descomptes` i snapshots de matrícula són les fonts autoritatives; els imports de l'entitat no provenen d'un POST. Quotes antigues sense origen immutable no es reconstrueixen del catàleg actual.
2. **Secretaria autenticada:** `intranet/alumnes-validar-descomptes.php` carrega exclusivament `js/uc019-secretaria.js` per a UC019, no el JS legacy; rols/sessió/CSRF i AJAX mateix origen `ajax/alumnes/sendMsgValidatCurosDescomptes.php` → `SifInternalUsocClient` HMAC → `sif/public/api/usoc/manage.php`. Política DEV-only amb flag absent/0 → 503; `sif_dev/web_dev` explícits.
3. **Decisió i recuperació:** `UsocSecretaryValidationService` journal SIF `REQUESTED` per requestId/actor/inscripció/sentit → `UsocSecretaryLegacyWriter` WEB InnoDB/UPDATE CAS → `COMMITTED`. Timeout entre commits es recupera amb el **mateix** requestId; decisió o actor discrepant no es poden reaplicar lliurement. Denegació real guarda l'oferta immutable `usoc_secretary_denial_offer`, reclasifica a `VALID_DESC=2/TIPUS_DESC=0|1`, alumne assumeix net íntegre i deute USOC zero; efectes SIF previs bloquegen canvi per conciliació.
4. **Notificació i accés:** `UsocSecretaryNotificationService` crea `notification_outbox` post-COMMITTED; worker privat de secretaria fa preflight i reenviament controlat **només a QA DEV** sota gates. `SENDING` després d'acceptació SMTP incerta demana revisió, no segona notificació automàtica. `UsocSecretaryPaymentAccessService` emet accés `usoc2` temporal i vinculat a identitat/estat, **no** una autorització de cobrament.
5. **Checkout i efectes econòmics:** selector WEB + `Uc019DeniedWebOfferGuard` + consentiment lligat a `CourseBillingConfirmation` → PAY `UsocDeniedOfferCheckoutProof` (journal COMMITTED i matrícula/edició iguals), `UsocDeniedOrdinaryPricePolicy` o `UsocDeniedPrismaStudentDecisionPolicy`, `RedsysCoursePaymentIntentService` (panys d'intents, DS_ORDER exacte) i services independents `RedsysUsocInvoiceService` / `UsocEntityInvoiceService` per a les potes fiscals. La ruta genèrica d'intent rebutja les fonts USOC dedicades.
6. **Fallades delimitades:** 401/403 de sessió o rol, 405 de mètode, 422 d'entrada i 503 d'entorn/config; 409 per col·lisió, journal discordant, tarifa/quote/offer no verificable o estat financer previ. Cap fallback a escriptura fiscal legacy, cobrament implícit, `mail()` o tarifes comercials inventades.

Aquesta traça és **revisió de fonts**, no prova de transaccions SQL, concurrència real o HTTP; la reauditoria 17/10 ja diferenciava implementació DEV de verificació d'entorn.

## Comparació selectiva i estat dels fitxers

| Ruta de destí | Font de procedència / blob | Classificació | Acció d'aquest canvi |
| --- | --- | --- | --- |
| `intranet/alumnes-validar-descomptes.php` | `original/intranet/` blob `07cabc76...`; `codi-drive/intranet-actual/` blob `7921d955...`; canònic `1900b980...` | **Adaptat, consolidat**: nova sessió/rol i vista UC019+UC116 | Cap |
| `intranet/js/uc019-secretaria.js` | JS legacy `original/intranet/js/alumnes-validar-descomptes.js@4788bb36...` i `codi-drive/...@dce06c04...`; canònic nou `590e086f...` | **Substituït** per controlador separat amb requestId persistent | Cap |
| `intranet/js/alumnes-validar-descomptes.js` | `main@42e4823e...`; #906 proposa `8e80c516...` | **Llegat no consumidor de la pàgina canònica**; candidat antic pendent de decisió de tancament | No promocionar #906 |
| `intranet/LegacyDiscountValidationLookup.php` | `codi-drive@d101b978...`; #907 adapta `6c64ea01...` | **Pendent de promoció només per consumidor legacy**: la ruta nova usa SIF→WEB, no aquest lector | No afegir codi mort |
| `web/ajax/enviarInscripcioAfiliat.php` | `codi-drive/web-actual/ajax/...@73ea0d64...` → canònic `29e34c92...` | **Adaptat, consolidat** amb models/snapshot i guard UC107 | Cap |
| `sif/src/Service/UsocDeniedOfferCheckoutProof.php` | #1060 i `main` comparteixen `631b23cd...` | **Ja consolidat** per #1076 | Cap |
| `sif/config/pay-domain-deployment.json` | `main@2baaa37e...`; #1060 `a3a19906...` | **Main més actual; branch substituïda**, no inferir error per diferència | Cap còpia |
| `sif/tests/uc019-integration-code-ownership.test.cjs` | `main@fb1614c9...` | **Adaptat**: corregida asserció numèrica obsoleta per contracte UC019 | Únic canvi de codi/prova |

No s'ha modificat `original/`, `codi-drive/`, el writer fiscal, els endpoints de pagament, ni cap migració. Les fitxes històriques es conserven; **SUPERADA PER #1076** la seva situació «pendent d'integrar» quan pertoca.

## Defecte reproduït i correcció publicada a la branca

- Fitxer: `sif/tests/uc019-integration-code-ownership.test.cjs`, blob anterior `fb1614c96a1853a6f6d2c7695c80475b815b03d2`.
- Asserció antiga: `m.sifFiles.length===904 && m.webFiles.length===124 && m.webRuntimeFiles.length===653`.
- Manifest actual `sif/config/pay-domain-deployment.json@2baaa37e0c4ff285035df63fb8f01d74091ce966`: **963 SIF, 124 WEB, 673 WEB-runtime**. Aserció antiga → **FAIL lògic reproduït estàticament**, perquè hi ha altres UC integrades; no és un defecte de pagament.
- Correcció: les tres matrius segueixen exigint entries úniques i paths físics, però el test ara exigeix a més **13 dependències concretes UC019** repartides entre PAY, WEB i WEB-runtime; la resta de files d'altres UC són permeses. No es lliga el test a una mida de manifest ni s'exigeix l'absència futura d'UC020c.
- **Verificació estructural d'aquesta tanda:** asserció antiga `false`; les 13 entrades UC019 actuals `true`; simulació d'eliminar una entrada obligatòria `false` (és detectada). **Això NO és executar el test Node natiu ni la suite PHP.**
- **GitHub Actions:** HEAD #1076, workflow UC019 `39010519199` / job `117331892964` i secretaria `39010519175` / job `117331892869`: `conclusion=failure`, `steps=null`. No considerar-los tests funcionals FAIL ni PASS; el motiu concret d'infra no està acreditat.
- **NO EXECUTAT expressament:** `node sif/scripts/preflight-uc019-integration-offline.cjs` (15 runners PHP, 4 Node i lints), PHP/MySQL reals, HTTP, SMTP, Redsys, factures, AEAT, PDF/QR, PRE i PROD. Falta un checkout complet executable del SHA revisat / servidor de CI amb passos disponibles. Consultar [registre de proves ajornades](../../05-proves-i-evidencies/UC-019/2026-10-17-proves-pendents-postpublicacio.md).

**Separació d'estats:** implementació UC019 DEV integrada a main; correcció de regressió de prova **publicada en branca, pendent d'integració**; proves natives i QA d'entorn pendents; PRE/PROD exigeixen decisió i cutover separats. No declarar UC019 desplegada ni funcionalment acceptada per aquest document.

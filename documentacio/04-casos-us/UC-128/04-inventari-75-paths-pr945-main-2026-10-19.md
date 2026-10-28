# UC-128 · Inventari exhaustiu dels 75 paths de #945 contra el main actual (19/10/2026)

> **FOTOGRAFIA HISTÒRICA (19/10/2026), SUPERADA PARCIALMENT** quant al conjunt actual de deltes de #945: el **20/10/2026** el propietari ha reconciliat `#945@b015068327b19a1a1f7dab1ed946dbbddf67fcfc` sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5`. El nou `compare_commits` dona **55 paths nets, 0 behind**; cinc fitxers PHP de la correcció del límit AEAT a 120 Unicode i una regressió WEB són ara **diferents de main i pendents de promoció**, mentre que el registre/decisió i el README tornen a ser el main. **Consulteu l'[inventari vigent de 55 paths](05-reconciliacio-owner-945-main-2026-10-20.md)** abans de qualsevol integració. Els 75 de sota són el tall antic verificat, **no** un certificat actual de 22 blobs encara idèntics a la font actual.


> **Tall de GitHub**: `main@2e896a69ed75921cf65d157b1264f8590341eec5`, PR font `#945@23902df5ad53ba7a24cdbb60f2a638305459caaf`, PR d'aquest lot `#1182` (DRAFT). Comparació per inventari de directoris i Git blob SHA, no només per nom. `codi-drive/` i `original/` NO EDITATS. La diferència respecte de l'origen no converteix un fitxer canònic en incorrecte; no restaurar PHP fiscal antic.

## Resultat per estat

| Estat | Nombre | Decisió |
| --- | ---: | --- |
| JA CONSOLIDAT (blob main = #945) | 22 | No duplicar |
| ADAPTAT A MAIN (no copiar l'origen) | 3 | No copiar en bloc |
| ADAPTAT EN PR #1182 (encara no main) | 2 | Testar i mantenir draft |
| PENDENT DE PROMOCIÓ VIA #1006/#1099 | 1 | No copiar en bloc |
| PENDENT D'ADAPTACIÓ / NO EXECUTAR FINS FASE ACORDADA | 2 | No copiar en bloc |
| SUBSTITUÏT PARCIALMENT / NO PROMOCIONAR L'ANTIC | 1 | No copiar en bloc |
| HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) | 44 | Conservar font i historials |

**Total: 75 fitxers.** Al main hi ha 22 blobs exactes i 3 documents de governança/índex adaptats. A #1182 es recuperen els dos scripts Python i es reforça el control de decisions; PACK, dos tests de quatre formularis i el workflow complet antic tenen propietaris/dependències no integrats. 44 dossiers o evidències històriques resten a #945 per revalidació individual, no per una promoció documental automàtica.

## Llistat individual (cada path de la font propietària)

| Path de #945 | Classificació |
| --- | --- |
| `.github/workflows/uc128-minimum-fiscal-address.yml` | SUBSTITUÏT PARCIALMENT / NO PROMOCIONAR L'ANTIC |
| `00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md` | ADAPTAT A MAIN (no copiar l'origen) |
| `00-control/01-governanca/registre-decisions.md` | ADAPTAT A MAIN (no copiar l'origen) |
| `documentacio/04-casos-us/UC-015/44-pack-confirmacio-post-shape-2026-10-18.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/01-auditoria-limit-postal-2026-10-16.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/02-coordinacio-uc087-csp-2026-10-16.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/03-consolidacio-head-i-proves-2026-10-16.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/04-reauditoria-main-i-delegacio-2026-10-16.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/05-recuperacio-formularis-i-estat-implementacio-2026-10-16.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/06-fase-minima-implementada-i-unicode-2026-10-16.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/07-uc087-captura-identificacio-2026-10-16.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/08-ordre-autenticacio-abans-recuperacio-2026-10-16.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/09-reauditoria-presencia-unicode-i-fonts-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/10-revalidacio-formularis-tipus-i-integracio-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/11-paritat-presencia-unicode-operador-pay-sif-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/12-pagador-visible-recuperacio-pack-i-limits-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/13-runners-purs-executats-237-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/14-tipat-pagador-coordinacio-pack-i-evidencia-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/15-extracte-historic-registre-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/16-gate-integracio-registre-main-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/17-integracio-propietaris-uc069-v2-i-multireceptor-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/17-uc087-text-xml-confirmacio-i-propietat-pack-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/18-preservacio-oferta-usoc-i-sessio-fiscal-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/19-paritat-unicode-limits-format-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/20-estat-final-paritat-utf8-i-dependencies-2026-10-17.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/21-csrf-tipatge-formularis-2026-10-18.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/22-revocacio-nonce-correcio-fiscal-422-2026-10-18.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/04-casos-us/UC-128/README.md` | ADAPTAT A MAIN (no copiar l'origen) |
| `documentacio/05-proves-i-evidencies/UC-087/2026-10-16-connexion-pay.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-csrf-order-static.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-fase-minima-unicode.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-reauditoria-delegada.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-recuperacio-formularis.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-uc128-head-945-php-real.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-validacio-minima-pay-sif.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-decision-registry-gate.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-paritat-unicode-caracters-pagador.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-paritat-unicode-cf-estat-final.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-payer-shape-239-pass.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-payer-visibility-and-pack-template.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-post-shape-and-render.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-presencia-format-unicode-php.md` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-runners-php84-237-pass.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-runners-reals-sif-pay-php84.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-uc019-denied-offer-fiscal-session-parity.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-uc019-main-refresh-governance.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-unicode-categories-parity.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-18-revocacio-nonce-correcions-422.json` | HISTÒRIC NO PROMOGUT (revalidació abans de reutilitzar) |
| `sif/scripts/check-uc128-decision-register.py` | ADAPTAT EN PR #1182 (encara no main) |
| `sif/src/Aeat/AeatRecipientCountryCatalog.php` | JA CONSOLIDAT (blob main = #945) |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | JA CONSOLIDAT (blob main = #945) |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` | JA CONSOLIDAT (blob main = #945) |
| `sif/tests/run-uc128-delegated-fiscal-address-pure.php` | JA CONSOLIDAT (blob main = #945) |
| `sif/tests/run-uc128-fiscal-address-pure.php` | JA CONSOLIDAT (blob main = #945) |
| `sif/tests/test-uc128-decision-register.py` | ADAPTAT EN PR #1182 (encara no main) |
| `web/inc/CourseBillingConfirmation.php` | JA CONSOLIDAT (blob main = #945) |
| `web/inc/FiscalRecipientIdentification.php` | JA CONSOLIDAT (blob main = #945) |
| `web/inc/GiftBillingConfirmation.php` | JA CONSOLIDAT (blob main = #945) |
| `web/inc/GroupBillingConfirmation.php` | JA CONSOLIDAT (blob main = #945) |
| `web/inc/Uc019DeniedOfferConsentPolicy.php` | JA CONSOLIDAT (blob main = #945) |
| `web/inc/uc087/AeatRecipientCountryCatalog.php` | JA CONSOLIDAT (blob main = #945) |
| `web/inc/uc087/FiscalRecipientIdentificationBoundary.php` | JA CONSOLIDAT (blob main = #945) |
| `web/inc/uc087/SifException.php` | JA CONSOLIDAT (blob main = #945) |
| `web/pagina_confirmar_facturacio_automatic.php` | JA CONSOLIDAT (blob main = #945) |
| `web/pagina_confirmar_facturacio_grup.php` | JA CONSOLIDAT (blob main = #945) |
| `web/pagina_confirmar_facturacio_pack.php` | PENDENT DE PROMOCIÓ VIA #1006/#1099 |
| `web/pagina_confirmar_facturacio_regal.php` | JA CONSOLIDAT (blob main = #945) |
| `web/tests/uc014_group_billing_confirmation_test.php` | JA CONSOLIDAT (blob main = #945) |
| `web/tests/uc017_gift_billing_confirmation_test.php` | JA CONSOLIDAT (blob main = #945) |
| `web/tests/uc019_denied_offer_consent_pure.php` | JA CONSOLIDAT (blob main = #945) |
| `web/tests/uc087_checkout_identity_test.php` | JA CONSOLIDAT (blob main = #945) |
| `web/tests/uc128_billing_forms_csp_test.cjs` | PENDENT D'ADAPTACIÓ / NO EXECUTAR FINS FASE ACORDADA |
| `web/tests/uc128_billing_minimum_test.php` | JA CONSOLIDAT (blob main = #945) |
| `web/tests/uc128_form_recovery_test.py` | PENDENT D'ADAPTACIÓ / NO EXECUTAR FINS FASE ACORDADA |
| `web/tests/uc128_pay_session_smoke_no_db.php` | JA CONSOLIDAT (blob main = #945) |

## Adaptacions i propietat del delta

- **Scripts Python:** #945 tenia `check-uc128-decision-register.py@b74507cde597899067dd5a362aabf263231af883` i `test-uc128-decision-register.py@903c54ba98d73322e3a8695debc5fbf2e0b85950`. #1182 els va promocionar per blob exacte i ara **els ha adaptat**, afegint l'exigència que l'ajornament aparegui dins la secció DEC-UC128 i quatre regressions. No substituir-los després amb els blobs antics.
- **Governança:** `registre-decisions.md` i `DEC-UC128-MINIM` de #945 provenen d'un main més antic; els blobs del main actual (`fd9149ae82170c54cc174c7e6f7acbd4b96b0712` i `898e89228101ed05b3019f1452acf93488367a8d`) preserven decisions més recents. La #1182 **no** restaura aquest registre.
- **Runtime PACK:** `web/pagina_confirmar_facturacio_pack.php` de main és `4d517d68adae86808e430b8ad4b6e66b76f64576`; #945 `daa7bdfb8f7c3777da582cc6c270361de382e48f` no és la pantalla pròpia reconciliada. #1006 ja porta `7509c012d0391acb295c96a947b8bbd811f8158d` i confirmador PHP `7ae552373cf04f981f6d4a3782d21846d178e9d5` a la seva branca. **No copiar cap de les versions en competència; el propietari #1006/#1099 ha de conciliar el main vigent.**
- **Tests amb PACK:** `uc128_billing_forms_csp_test.cjs` exigeix els quatre formularis complets; `uc128_form_recovery_test.py` renderitza quatre variants amb sessions PHP reals i dobles. Promoure'ls al main actual faria confondre el PACK incomplet amb els tres canals consolidats. `web/tests/uc087_uc128_three_checkout_static.cjs@5619f2669c145660642f0780bc98dd945f9bc3ac` ja cobreix **30 controls estàtics dels tres canals**; **no equival** al render complet ni tanca les proves de quatre pantalles.
- **Workflow:** `.github/workflows/uc128-minimum-fiscal-address.yml` de #945 assumeix checkout dels quatre formularis i és del propietari; les tres captures disposen del workflow selectiu #1160 a main, i el control **exclusivament de decisions** es fa a `.github/workflows/uc128-decision-preservation-no-db.yml` de #1182. No substituir treball fiscal pendent per un test de governança.
- **Documentació antiga:** les 23 fitxes UC128, les 19 evidències UC128, 1 fitxa PACK UC015 i 1 evidència UC087 resten en la PR històrica #945 i no s'han mogut a main. El dossier canònic independent d'aquest lot i la nova fitxa/UML tornen a inspeccionar el codi vigent, i conserven enllaç a les fonts i a les referències `SUPERADA PER` pertinents.

## Defectes pendents a fronts propietaris (sense duplicació)

1. `web/inc/PackBillingConfirmation.php` de main normalitza abans del CSRF i no revoca nonce en error; #1006 conserva l'ordre CSRF → revocació → normalització, amb àmbit per IDPAG; l'execució real de les regressions continua ajornada.
2. `web/pagina_confirmar_facturacio_pack.php` main no mostra identificació condicional ni recuperació 422; #1006 `7509c012...` prepara aquestes peces.
3. `CourseBillingConfirmation` i `CourseBillingConfirmationPolicy` main permeten 150 caràcters de receptor fiscal, però el mapper AEAT `NombreRazon` imposa 120. #1179 reforça emissió; #945 és propietari de CURS/GRUP/REGAL abans del cobrament; #1006 ja prepara el límit del PACK. Cas a reproduir: 120 accents vàlid / 121 rebutjat **abans de crear intenció** sense limitar indegudament el pagador declarat.
4. Multireceptor F-01 i executor N F1/1 CHARGE encara no són main ni tenen GO fiscal (#856/#1099). Mantindre fail-closed i IDOtro OFF.

## Proves i límits

- **Comparació estàtica GitHub:** 75/75 paths classificats per presència i blob; això no és el mateix que 75 tests passats.
- **Scripts Python de #1182:** comprovació local de blobs actuals i **16/16 regressions sintètiques PASS**. No executar suites PHP/Node/HTTP d'entorn ajornades com a part d'aquest lot.
- **Sense merge, FTP, DDL, migracions ni flags.** Reconsultar SHA abans d'integrar; `main` no acredita desplegament. Estat UC-128: **PARCIAL / NO-GO**.

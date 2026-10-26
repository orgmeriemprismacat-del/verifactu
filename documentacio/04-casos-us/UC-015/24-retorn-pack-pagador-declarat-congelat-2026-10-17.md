# UC-015 — Verificació del pagador declarat a la intenció SIF congelada

**Identificador:** UC015-FROZEN-PAYER-01 · **Data:** 17/10/2026 · **PR candidata:** [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) · **HEAD d'origen:** `f3939e5c0964101205610a26fee0975a2f96393a` · **Main de contrast:** `489c2bcff4a1dae1b95c369c171e817f199a1142`.

## Fonts i governança

S'han consultat `AGENTS.md`, el registre de decisions, les decisions de fraccionament DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01, els dossiers UC-015 i les PR #856/#976/#945. No s'introdueix una decisió fiscal nova.

El productor `RedsysPackPaymentIntentService` congela `SNAPSHOT_JSON` i la confirmació PAY abans de Redsys. El liquidator/worker atòmic calcula `payer`, `owners` i `EVIDENCE_REF` amb **`SharedReceiptCheckoutPayerResolver::fromFrozenIntent()`**, que valida `confirmed_pack_scope`, `declared_payer`, `billing_confirmed_at`, import, matrícules i UUID_OPERATION. `SharedDeclaredPayerIdentityPolicy` classifica el document del pagador com a PERSON/ENTITY i en genera `DOC-SHA256`; el justificant de pagament congelat té la forma `PAY_CHECKOUT_DECLARED|SHA256:...`. El replay compara exactament el pagador, propietari i evidència del rebut sota la transacció de liquidació. No s'infereix mai el receptor fiscal a partir del pagador.

## Defecte reproduït

El lector read-only `PackReturnReceiptStatusPolicy` de #1006 ja exigia un CHARGE Redsys real, assignacions `INVOICE_PAYMENT`, lots i propietaris estructuralment vàlids, un sol pagador consistent entre lots, referència DS_ORDER i matrícula/operació congelades. Però **no comparava el pagador ni el hash de `OWNER_EVIDENCE_REF` amb la confirmació immutable del mateix intent SIF**. En una prova sintètica, es podia substituir coherentment el `OWNER_PAYER_REF` i `OWNER_FUND_REF` de tots els lots i conservar import, UUID_PAYMENT i altres proves: el lector antic donava un fals `CONFIRMED`.

**Regressió executada contra el blob antic** `c6b8441361dd242ef289c465160473d451f7ca58`: **FAIL esperat**, `Expected REVIEW got CONFIRMED for case 120`. No és una incidència observada a producció.

## Implementació a la mateixa PR, sense crear un segon classificador fiscal

Després de reconciliar la suma per factura, `PackReturnReceiptStatusPolicy` detecta si el snapshot SIF té **qualsevol** camp de confirmació `confirmed_billing`, `declared_payer`, `confirmed_pack_scope` o `billing_confirmed_at`. Quan n'hi ha algun, reconstrueix l'abast llegit de les inscripcions atribuïdes i crida el **mètode pur existent** `SharedReceiptCheckoutPayerResolver::fromFrozenIntent()` amb ordre, import, IDPAG i UUID_OPERATION congelats.

Exigeix, **per cada lot**, coincidència exacta de `OWNER_PAYER_TYPE`, `OWNER_PAYER_REF`, `OWNER_FUND_TYPE`, `OWNER_FUND_REF`, `OWNER_BASIS` i `OWNER_EVIDENCE_REF` amb el resultat SIF validat. Una confirmació parcial, una substitució de pagador, un hash aliè, un PACK o matrícula alterats o un document no classificable retornen `REVIEW`. El mètode permet una fracció assignada a un subconjunt legítim de les matrícules. Per als rebuts històrics **sense cap d'aquests quatre camps**, preserva el contracte original d'ownership verificat: no exigeix una confirmació PAY que mai no va existir.

No s'ha modificat `SharedReceiptCheckoutPayerResolver` ni `SharedDeclaredPayerIdentityPolicy`, el productor, el registre immutable, l'emissor de factures, el worker, el model multireceptor, el manifest de release, `original/` o `codi-drive/`. La verificació és **només lectura**, sense INSERT/UPDATE/DELETE, reintents ni creació de CHARGE.

## Proves locals realment executades

PHP **8.4.24**, Node **22.16.0**, subconjunt local de fonts del repositori amb PDO simulat, sense secrets, base de dades ni xarxa. Els fitxers de política i tests executats tenen els mateixos blobs Git que els publicats; el classificador de pagador existent es va utilitzar amb blob byte-idèntic. El mètode pur `fromFrozenIntent()` s'ha executat en una **còpia local acotada dels mètodes inalterats** del component existent, no en una instal·lació sencera del projecte; això no es presenta com a prova independent del conjunt complet d'aquest component.

| Runner original | Resultat |
| --- | --- |
| `php sif/tests/run-uc015-pack-return-no-db.php` | **130/130 PASS** |
| `php sif/tests/run-uc015-pack-status-service-no-db.php` | **73/73 PASS** |
| `node web/tests/uc015_pack_return_browser_test.cjs` | **30/30 PASS** |
| `php sif/tests/run-pay-web-dependencies-parser-test.php` | **16/16 PASS** |
| `node sif/tests/run-uc015-pack-release-no-db.cjs` | **15/15 PASS** |
| **TOTAL** | **264/264 PASS** |

`php -l` dels PHP modificats i dels mètodes auxiliars locals, `node --check` dels JS: PASS. Casos positius: dues matrícules amb el pagador exacte i hash SIF, fracció vàlida d'una sola matrícula, rebuts històrics amb propietat de tercer acreditada. Casos negatius: pagador consistent però substituït, hash d'evidència canviat, propietat THIRD_PARTY en lloc de la derivació DIRECT del checkout, confirmació parcial, matrícules en ordre diferent, PACK/quantia alterats, consentiment mal format i document ambigu.

**NO EXECUTAT:** checkout complet, execució nativa de la classe auxiliar sencera, GitHub Actions amb passos executats, MySQL8, dues connexions, Redsys sandbox/HTTP signat, SMTP/outbox, PDF/QR/AEAT, navegador real, DEV/PRE/PROD. La prova de l'abast acotat no substitueix cap d'aquests requisits.

## Integració, GO / NO-GO

**DOCUMENTAT:** sí · **IMPLEMENTAT:** en PR #1006 · **PROVAT:** 264 comprovacions locals, no E2E · **INTEGRAT a main:** no · **DESPLEGAT:** no · **GO:** NO.

Bloquejos separats: executor fiscal N F1 / 1 CHARGE i validació multireceptor (#856/#778/#679), els tres components PACK absents de `sif/config/pay-domain-deployment.json` (front #976) i comprovació física de migracions i permisos del journal i propietat dels lots. No s'ha fet merge, FTP, DDL, activació de flags, cobraments ni desplegament.

[Evidència de SHA i proves](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-frozen-declared-payer-no-db.json).

## Dependències a CI incorporades en aquesta continuació

El workflow UC-015 `.github/workflows/uc015-pack-verified-return.yml` també queda actualitzat perquè els canvis del classificador compartit `SharedDeclaredPayerIdentityPolicy.php`, el verificador immutable `SharedReceiptCheckoutPayerResolver.php`, el productor `RedsysPackPaymentIntentService.php` o `PackBillingConfirmationPolicy.php` activin els tests del retorn PACK, a més de les modificacions de la pròpia política. El workflow fa lint de les dues classes reutilitzades i del runner de política, i executa els runners natius existents.

**És un canvi de cobertura de CI, no un nou PASS:** la comprovació de l'estructura YAML és estàtica i no substitueix l'execució a GitHub Actions. El resultat actual pot continuar `failure` amb `runner_id=0` i `steps=[]`; cal acreditar un runner real abans d'acceptar el gate. El nou workflow queda en el mateix commit d'aquesta PR i no modifica els fronts compartits.

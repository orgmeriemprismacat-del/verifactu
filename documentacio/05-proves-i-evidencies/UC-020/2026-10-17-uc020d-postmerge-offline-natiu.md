# UC-020d · Evidència postmerge — proves disponibles, estàtica i límits

**Data:** 17/10/2026 · **repo:** `orgmeriemprismacat-del/verifactu` · **baseline auditat:** `main@2257d198e81bf408697a80a2d7fa8530ca269153`.  
**Avenç concurrent de main verificat:** `999286dba23351ee60692858e8bd337fc643520b` (+7 commits UC-106 sense modificar els fitxers UC-020d revisats al comparador GitHub).  
**PR documental d'aquest lliurament:** [#1127](https://github.com/orgmeriemprismacat-del/verifactu/pull/1127), branca `docs/uc020d-postmerge-contract-20261017`.  
**Nota metodològica:** el checkout complet del repositori privat no era disponible al runtime PHP/Node aïllat. Els tres tests PHP executats s'han reproduït en una jerarquia local mínima amb contingut exacte de GitHub, comprovat per SHA de blob `git hash-object`. **No són simulacions: és el PHP original del commit**, amb les dependències pures originals, però no es presenta això com a execució de la suite completa. La verificació estàtica dels guard i writer s'ha fet sobre el text real dels blobs de GitHub.

## PASS — execució nativa PHP 8.4.24 (selecció aïllada, sense BD)

| Comanda executada sobre còpia exacta del test | PASS | SHA test GitHub confirmat | Dependència verificada |
| --- | ---: | --- | --- |
| `php web/tests/uc020d_atomic_coupon_fingerprint_test.php` | **24/24** | `f0fc8e3d2bd260f8ecb354ebcf02123058ff561f` | `CoursePromotionClaimFingerprint.php@133cccc06099b726816b802cb5e5f01d4801b94d` |
| `php web/tests/uc020d_timestamp_zone_model_test.php` | **4/4** | `8c1cd31efeb3b55ffcafb13b973cf8035f8ab587` | Sense dependències de fitxer |
| `php web/tests/uc020d_promotion_mail_description_pure_test.php` | **28/28** | `6d90db4bf3db9da6d8516056a81f19fc3fb4a11b` | `CoursePromotionMailDescription.php@cb129abf22014b3857dadae6de76ac12a4f86edf` |

**Resultat consolidat del subconjunt:** **56/56 PASS**, zero fallades. `php -l` dels tres tests i dos helpers: **5/5 PASS**. Els SHA dels cinc fitxers executats/compilats coincideixen amb els blobs del repositori.

**Sortida nativa literal:**

~~~text
UC020dClaimFingerprint: 24 PASS
UC020dTimestampZoneModel: 4 PASS
UC020dPromotionMailDescription: 28 PASS
~~~

## PASS — sintaxi JS i contracte documental, de font

- `node --check web/tests/uc020d_postmerge_documentation_contract_test.cjs`: **PASS** sobre còpia exacta del blob nou `f37f07a42fb997beb4970c50ecbcfb8c7bea955e` (coincidència `git hash-object`). Això valida sintaxi **del nou test**, no execució de les seves assertions amb tots els fitxers reals.
- Comprovació estàtica programàtica (entorn JS V8) dels blobs reals WEB/SIF de main: **25/25 PASS**. Contractes revisats: lectura exclusiva del codi, comparació de tarifa, prova titular/scope i SQL clock, `FOR UPDATE`/`FOR SHARE`, fingerprint/CAS `USED=0 AND ACUM=?`, ordenació de transacció UC107, rollback, rebuig preu sense prova, flags SIF, preview privat.
- Comprovació estàtica programàtica dels documents i migracions de la branca: **23/23 PASS**, 1 PlantUML + 9 Mermaid (3 flowcharts, 3 seqüències, classes, estats i ER), blocs `alt/opt/end` equilibrats, camps de fingerprints reals `RULE_FINGERPRINT` / `COUPON_ROW_FINGERPRINT` i enllaços des del README.
- Comparació de fonts `original`, `codi-drive` i main: l'`UPDATE promocions SET USED=1` legacy sense CAS/lock és una via **substituïda**, no promocionable al codi canònic.

## NO EXECUTAT — suites, entorns i gates ajornats

1. **Checkout complet Node/PHP:** execució completa de `node web/tests/uc020d_postmerge_documentation_contract_test.cjs` i `php web/tests/run-uc020d-pure.php`; simuladors HTML/AJAX i contractes WEB/SIF conjunt; no es pot computar el mateix PASS de la prova estàtica com una execució nativa de Node.
2. **MySQL físic:** `web_dev`/`web_pre`, esquema de `promocions`, duplicats i índex, InnoDB de `curs/inscripcions/preu/trobades/snapshots`, aïllament de sessió, tests en dues connexions (claim competidor, canvi/expiració sota lock, rollback), grants, triggers i SELECT de PAY, import de les migracions (requereix autorització).
3. **WEB autenticada, privadesa i correu:** POST personal, recuperació de tarifa/preview, precedència `TIPUS=15`, avís modal ACUM0, versionat AJAX, consentiment i `doc` de `calcularPreu`, idempotència UC106/107 i fallada SMTP sink.
4. **Cobrament i fiscalitat:** Redsys OK/KO i callback duplicat, no alliberar `USED` automàticament, SIF lectura immutable PAY/WEB, `contract_total` / `paid_before` de fraccions, línies fiscals negatives, factura real, PDF/QR, AEAT, E2E DEV/PRE i desplegament.
5. **PR propietàries no fusionades o pendents de conciliació:** #956 (auditoria read-only), #978 (temporal), #1052 (preflights/test ampliat), #1089 (regressions de cobertura), #1115 (orquestració conjunt UC117/UC020cd). No s'han sobreescrit ni executat versions d'aquests fronts com si estiguessin integrades.

**Classificació:** no hi ha **FAIL de prova executada** en aquest lot; les absències d'execució són **NO EXECUTAT**, no un PASS inferit. GitHub Actions sense passos no s'usa com a evidència. No s'ha fet merge, FTP, deploy, migració de BD ni activació de flags. **Codi main implementat ≠ qualificació funcional/fiscal final**.

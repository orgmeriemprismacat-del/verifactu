# UC-069/23 · Consolidació selectiva del receptor V2, NIF històric i registre de decisions

**Tall 17/10/2026.** Projecte `orgmeriemprismacat-del/verifactu`, main revisat `eedccad53b4b5a67bbdd7dc786590c71ec746fcd`. **Candidata conjunta propietària de la integració:** [PR #1067](https://github.com/orgmeriemprismacat-del/verifactu/pull/1067), branca `integration/uc069-v2-atomic-sif-20261017`; fonts #944 (UC069), #852/#1064 (signador V2), #942/#1063 (identificació fiscal) i #945 (formulari/confirmació PAY). Cap merge ni deploy autoritzats en aquesta continuació.

> **Àmbit i precedència.** Aquesta nota AMPLIA / SUPERA PARCIALMENT el tall de [UC-069/17](17-integracio-v2-atomica-sif-hmac-2026-10-17.md) per al fallback NIF no comprovable al receptor i per la reconciliació nova del registre. Els dossiers de font #944/00–/19 i el material de #1064/#1067 continuen vigents en allò no contradit. **No** es crea cap implementació paral·lela del receptor, ni es promou un conjunt complet de 98 fitxers de la #944.

## 1. Integració executiva contrastada, no només comparació documental

Recorregut que ha de preservar-se:
1. INTRANET UC004 resta darrere de les **sis barreres HTTP 503 incondicionals** de #1067; el cutover només serà una feina posterior expressament autoritzada. Sessió, operador/rol, CSRF i llista JSON tipada no poden derivar-se de dades del navegador.
2. La previsualització fiscal és només consultiva. `SifUc004IssueRequestValidator` normalitza país/identificador fiscal, província i document declarat. `SifUc004IssueCommand` exigeix capacitat **`UC004_RECIPIENT_CONTEXT_VERSION >= 2`** quan apareixen dades V2 o confirmació: un client V1 no pot signar una confirmació que descartaria camps. Es manté el camp província de preview V1 on ja era compatible.
3. El client intern V2 signa HMAC sobre el cos exacte i envia el consentiment literal `confirmed_fiscal_snapshot === true`; el receptor SIF #1067 revalida actor, rol, país/document, consentiment, fingerprint i abast abans de recuperar fonts legacy. Dades materials divergents → denegació/reconfirmació, mai reescriptura d'un intent o factura.
4. La confirmació només materialitza historial fiscal, auditoria i factura sota les transaccions ja previstes. Errors abans de commit i replay incomplet són fail-closed; l'entrada directa `InvoiceService` conserva el guard UC069 perquè no es pugui esquivar des d'un altre caller PHP.
5. No hi ha CHARGE, renovació Redsys, multireceptor inferit, ni política internacional nova creada per aquest contracte.

## 2. Defecte real corregit al candidat #1067

`sif/src/Service/InvoiceBeforePaymentRecipientInput.php` de #1067 era blob **`2bed651071642983cbf3b33d5d26fd29eb814a6e`**, anterior a la correcció de l'owner #944, **`e0b099062de927610ecf9712731f6d4d2661aa0c`**. En absència del classificador UC087, la branca antiga permetia un NIF històric ES buit/mal format sense la comprovació de forma de nou caràcters ASCII. Això és una ruta de fallback per a desplegaments parcials, no acreditació censal d'un NIF i no afirmem que hagi passat en producció.

**Canvi efectiu:** es reemplaça únicament el fragment de fallback amb la versió propietària de #944, comprovant que el **resultat complet del fitxer és byte a byte exactament `e0b099062de927610ecf9712731f6d4d2661aa0c`**. Manca de classificador amb país no-ES, document nou/IDOtro o procedència incompatible continua retornant 409; NIF ES històric de forma invàlida retorna 422. No s'inventa cap tipus documental ni es modifica `entitats.CIF`.

El nou `sif/tests/run-uc087-owner-fallback-no-db.php` de #1067 prové literalment de #944, blob `0ec09a4f1b759ceafd7c8e1273558f91a41db713`; la prova `run-uc087-missing-legacy-cif-no-db.php` (blob `bafc09e6bcdb976615ce1ca6b4e2f2ef00f1644c`) conserva les vuit regressions de lectura. El selector d'entitat INTRANET ha incorporat la prova estàtica pròpia `test-uc087-entity-cif-selector-static.php` (blob `fa8b4c5f00043218eacd45b7a3cd0f2fd93f15bb`), sense tocar la ruta d'entitats. S'han afegit els tres runners al workflow existent `uc069-v2-atomic-integrated.yml`, preservant tots els runners anteriors. El runner amb classes `PDO` s'executa amb `php`, **no `php -n`**, perquè aquest entorn sense extensions no ofereix PDO.

## 3. Proves executades sobre fonts GitHub exactes (no E2E)

| Tipus | Estat / prova |
| --- | --- |
| `php -n` PHP 8.4.24 · recipient real + `SifException` real · sense autoload UC087 | **28/28 PASS**, amb bytes i SHA Git exactes. |
| `php` PHP 8.4.24 · repositori legacy real + autoload/excepció reals + PDO/Statement simulats | **8/8 PASS** sense connexió MySQL. |
| Control negatiu amb blob antic #1067 `2bed651...` | **FAIL esperat** (exit 255) en la primera comprovació NIF històric curt; el codi antic perdia el guard. |
| `php -l` sobre sis arxius locals byte idèntics als originals | **6/6 PASS**. |
| Contracte selector d'entitats de la #1067 (estàtic sobre blob `1d84ea01...`) | **6/6 PASS estructural**; el runner PHP de selector queda versionat però no s'ha executat localment sobre la pàgina completa. |
| CI de la candidata, MySQL, concurrència, HTTP/HMAC/TLS real, XML/XSD AEAT, PDFs i emails | **NO EXECUTAT/NO ACREDITAT** al HEAD nou. Cap afirmació de PASS CI de GitHub Actions. |

Fonts i ordres verificables a [evidència JSON de la integració](../../05-proves-i-evidencies/UC-069/2026-10-17-integracio-nif-cif-36-pass.json).

## 4. Conciliació real del registre compartit

La decisió funcional **DEC-UC069-CONFIRM-2026-10-16-01**, la parcial **DEC-UC087-DADES-FACTURACIO** i la de perímetre **UC088** ja són al registre de `main` per [#1065](https://github.com/orgmeriemprismacat-del/verifactu/pull/1065). El nucli pur UC087 i el catàleg AEAT ja són a `main` per [#1063](https://github.com/orgmeriemprismacat-del/verifactu/pull/1063). **#1067 no modifica ni introdueix una còpia del registre.**

Durant la revisió, main ha incorporat una nova línia de seguiment de la UC112 després del merge [#1077](https://github.com/orgmeriemprismacat-del/verifactu/pull/1077). La branca font #944 no tenia cap línia exclusiva; el seu registre s'ha actualitzat **complet i literal** des de main. Ambdós tenen ara blob **`3bec19bac4effc3b2b12569475ad79b7a05c624a`** (conciliació acotada de documentació). Aquesta igualtat **no equival a reconciliar tots els 138+ commits nous de main amb el codi de #1067**.

## 5. Dependències no inventables

- **#942 / #1063:** nucli tècnic NIF/IDOtro i catàleg pur a main, però els mappers i les decisions internacionals no estan tancats; **IDOtro OFF**, tipus 07, comprovació censal NIF i tractament fiscal del CP no-ES requereixen criteri autoritzat i paritat de PAY/SIF/PDF/XML.
- **#945 / UC128:** confirmadors PAY i camps fiscals mínims encara en branca. La geonormalització postal avançada és **AJORNADA EXPRESSAMENT**, no es poden completar dades declarades per inferència.
- **#856 / F-01:** guards de consentiment congelat PACK/GRUP i preflight només; **encara no existeix** el productor autoritzat per receptor/inscripció, stager `BILLING_RECIPIENT` per línia ni executor atòmic **N F1 legítimes / 1 CHARGE** amb assignacions i rerelectura postcommit. La decisió funcional no autoritza inferir receptors ni la qualificació fiscal completa.
- **#944 / #1067:** el successor és la única candidata conjunta que s'ha d'integrar quan hi hagi autorització; les diferències intencionades de validator V1 (més estricte a #1067) i els sis HTTP 503 incondicionals **no s'han substituït** pel codi antigament activable de #944.
- **Releases i entorn:** els detalls del manifest, esquemes, migracions, worker fiscal i hosting són fronts propis. Les proves MySQL8/conciliació/concurrència i Redsys/AEAT només es faran a l'etapa acordada. Mai sobre dades reals sense validació i permisos.

## 6. Estat verificable

**DOCUMENTAT:** sí, noves notes i evidència; registre canònic de main intacte. **IMPLEMENTAT EN CANDIDATA:** correcció del receptor, HMAC/consentiment preexistent, tests i CI additiva de #1067. **PROVAT:** 36 proves PHP natives amb fonts byte exactes i dobles no-DB, més control negatiu; no representa la suite completa. **INTEGRAT A MAIN:** #871, #1063, #1065 i #1077 només segons els seus respectius perímetres; **#1067 no integrada**. **VERIFICAT E2E/DESPLEGAT:** NO.

**UC-069 global continua PARCIAL / NO-GO** fins a integració de codi autoritzada, confirmadors PAY i decisions fiscalment pendents. Aquesta nota no aprova una regla fiscal, no retira el 503 d'INTRANET i no confon la preparació de proves amb la seva execució real.

## Addenda de revisió del main i Actions — 17/10/2026

Revisió de diferència de rutes a partir de la base immutable de #1067 `489c2bcff4a1dae1b95c369c171e817f199a1142`: entre aquesta base i el `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd` hi ha 138 commits i 134 fitxers llistats; el candidat conté 125 commits i 96 fitxers canviats en la comparació equivalent. **Intersecció exacta de paths de les dues comparacions: 0**. Això descarta un solapament de rutes detectat en aquest tall; **no acredita** que les dades dels serveis, la compatibilitat semàntica, l'ordre d'integració ni les transaccions estiguin verificades. Tornar a llegir refs abans del merge que s'autoritzi.

La [CI UC069 V2 conjunta, run 39013410691](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39013410691) es registra `completed/failure` per PHP 8.2 i PHP 8.4, però tots dos jobs tenen `runner_id=null` i `steps=null`: **CI_BLOCKED / cap test natiu acreditat per Actions**; no sumar-ho com PASS ni imputar FAIL al codi. Les 36 proves PHP d'aquest lot **sí que s'han executat localment** amb les fonts exactes, com detalla el JSON d'evidència; la resta dels runners importats queden pendents de prova amb checkout complet.

Per al consumidor posterior: #944 continua com a branca de procedència, **#1067 és la candidata conjunta**, #1064 ha estat SUPERADA PER #1067 sense merge, les decisions del registre són a main, #942/#945 conserven els seus altres components i #856 no incorpora encara emissió transaccional plural. Els 503 literals d'INTRANET i `IDOtro OFF` es conserven; cap DDL, FTP, flag, merge, cobrament o deploy.

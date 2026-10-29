# UC-106 — Evidència local de lectura de matrícula pendent de pagament

**Data:** 16/10/2026. **Abast:** lector `LegacyCourseSnapshotRepository` i verificació de la preservació d'ID_INSC/IDPAG en relectures; control de capacitat UC-115 **PAUSAT**. Cap accés a WEB/INTRANET/SIF de DEV, PRE o PROD; cap secret, SMTP, Redsys, migració, FTP, merge ni flag.

## Codi auditat per blob Git

Els fitxers s'han reproduït en una carpeta temporal local i s'ha contrastat cadascun amb `git hash-object` i el blob obtingut de la branca de la PR #933:

| Fitxer | SHA de blob verificat |
| --- | --- |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | `06cdb4f2bfb550e9d1c205778849028de2807ce4` |
| `sif/tests/Unit/Uc106PersistentEnrollmentReadTest.php` | `8f8da239e6ea5112dbf9058281459d94b04dfe9f` |
| `sif/tests/run-uc106-persistent-enrollment-offline.php` | `d41d40e20419043ec18e495a9d876eb2a266772e` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/tests/bootstrap.php` | `09006c1a13385290e249d24cc0f7306fc6c3b98f` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |

## Execució real

**Runtime:** PHP CLI 8.4.24 (Linux). `PDO` disponible; `pdo_mysql` i `pdo_sqlite` no instal·lats. Comprovació de sintaxi (`php -l`) de repositori, test i executor: **PASS**.

```text
php sif/tests/run-uc106-persistent-enrollment-offline.php
[PASS] testUnpaidEnrollmentSurvivesRepeatedCheckoutReads
[PASS] testAmbiguousIdpagFailsClosedBeforeCourseRead
[PASS] testInactiveSiblingDoesNotBlockPendingEnrollment
[PASS] testExistingMStatusRemainsEligible
[PASS] testMissingAndInvalidIdpagFailClosedWithoutWriting
[PASS] testMissingCourseDoesNotChangeOrDeleteEnrollment
6 passed, 0 failed
```

La ruta de l'executor s'ha invocat sobre la reproducció local exacta dels fitxers versionats (identitats de blob confirmades), no sobre cap desplegament. Els PDO doubles intercepten SELECT i simulen les files: acrediten el **contracte PHP**, el predicat de detecció d'IDPAG ambigu, la relectura de dades i l'absència d'escriptures en aquest lector; **no executen el motor SQL de MySQL**, no acrediten bloquejos transaccionals ni cobraments reals.

## Verificacions pendents, no confondre amb PASS

- `sif/tests/Integration/Uc106UnpaidEnrollmentLookupTest.php` i el conjunt de regressions MySQL: **NO EXECUTAT**. Requereixen `sif_test*` aïllada, `pdo_mysql` i fixtures reals de base de dades.
- Reintents concurrents de POST WEB sobre una sola matrícula: **NO EXECUTAT**, responsabilitat UC-107.
- Correus SMTP, situació de COMMIT fallit i recuperació posterior: **NO EXECUTAT**, fronts WEB/UC-014.
- Intenció Redsys vencuda i conciliació segura mantenint l'alta: **NO EXECUTAT**, fronts UC-112/014.
- Reconeixement del cobrament, factura correcta i sincronització WEB/SIF: **NO EXECUTAT** en entorn.
- Revisió transversal dels processos que podrien donar de baixa una matrícula per impagament: **PENDENT**.

Aquesta evidència no modifica la decisió DEC-UC106-2026-10-16-01 ni autoritza fusió o desplegament.

## Contrast del resultat virtual de fusió (lectura només)

Consulta GitHub de `refs/pull/933/merge` sobre el `main` vigent en aquest tall: `sif/src/Repository/LegacyCourseSnapshotRepository.php` té blob **`3acc4a837aa66ed69fc1d0e42ba477a7bb0856ab`**, que conté tant el `NOT EXISTS` d'UC-106 com el `DecimalAmount::cents()` de precisió ja integrat a main. **No és cap merge real**; només es llegeix la referència sintètica d'avaluació de GitHub.

S'ha reproduït també exactament aquest blob virtual (verificat amb `git hash-object`), mantenint iguals els blobs de test i executor de dalt, i s'ha executat de nou el runner PHP 8.4.24:

```text
php -l sif/src/Repository/LegacyCourseSnapshotRepository.php
No syntax errors detected
php sif/tests/run-uc106-persistent-enrollment-offline.php
6 passed, 0 failed
```

**Resultat:** PASS 6/6 en el guard després de la combinació virtual; **no acredita** que el codi s'hagi fusionat realment, ni l'execució MySQL, ni el comportament del pagament de principi a fi. Les proves es van executar en una reproducció local dels blobs; no hi ha una còpia íntegra del repositori ni credencials de cap entorn al contenidor.

## Comprovació complementària del predicat SQL amb SQLite en memòria

S'ha extret el SELECT de lectura de `inscripcions` del fitxer de branca (blob `06cdb4f2bfb550e9d1c205778849028de2807ce4`) i s'ha executat amb paràmetre `IDPAG=700` i registres sintètics en una SQLite temporal en memòria. Un primer intent de preparar la cadena SQL del *harness* va donar «incomplete input» perquè l'extractor havia omès l'últim parèntesi; corregit l'extractor, la consulta extreta ha retornat:

```text
[PASS] pending-only [710]
[PASS] two-eligible []
[PASS] inactive-sibling [710]
[PASS] M-status [710]
[PASS] missing []
5 passed, 0 failed (SQLite in-memory SQL predicate; not MySQL)
```

Aquest segon contrast comprova la semàntica del predicat correlacionat en SQLite; **no substitueix** la prova MySQL InnoDB ni el contracte d'idempotència/concurrència dels escriptors WEB.

## Tall addicional — IDPAG compartit amb inscripció inactiva (16/10/2026)

**SUPERADA PARCIALMENT l'evidència anterior:** els 6/6 PHP i 5/5 SQLite de les seccions precedents corresponen al lector que només rebutjava *altres inscripcions elegibles*. El contracte de seguretat s'ha endurit: una ruta CURS individual no pot reutilitzar un IDPAG que consti també en una altra fila d'`inscripcions`, encara que aquella fila sigui inactiva. PACK/GRUP poden compartir IDPAG legítimament, però han d'utilitzar els seus circuits específics. L'eventual reutilització aprovada entre matrícules (p. ex. canvi de curs) requereix reconciliació operativa, no un selector arbitrari. Aquest canvi **no dóna de baixa ni modifica cap matrícula**.

- Producció en PR #933: `sif/src/Repository/LegacyCourseSnapshotRepository.php` blob `567c51bf7b68518bf5ee51673c1ceaf8b52052e7`; canvi commit `882d13cba0da01706f55a8c7936a03ca94870ee7`. La subconsulta `NOT EXISTS` busca *qualsevol* segona fila amb el mateix IDPAG, independentment d'`INSC CURS`.
- Unitari PHP: `sif/tests/Unit/Uc106PersistentEnrollmentReadTest.php` — **8 mètodes**, inclosos alta impagada antiga de 2018, segona inscripció inactiva compartint IDPAG i una única inscripció inactiva. Afegits en commits `48ce172a` i `4975fce8`. **NO EXECUTAT sobre el nou HEAD**, en absència d'una execució exacta del runner amb aquests nous blobs.
- Integració MySQL: `sif/tests/Integration/Uc106UnpaidEnrollmentLookupTest.php` — **6 mètodes**, fixtures TEMPORARY, data antiga configurable; commits `bc9f24a1`, `7444e36c`. **NO EXECUTAT**. No executar el runner destructiu de la suite contra cap BD WEB/SIF real.
- Diagnòstic addicional `web/database/diagnostics/UC106_SHARED_IDPAG_READ_ONLY.sql` (commit `342897ee`): agregats per classe, sense DNI ni llistat d'IDPAG. No és una migració i **NO EXECUTAT contra dades del projecte**. Les compres PACK/GRUP compartides s'han de separar dels incidents CURS individuals abans de determinar si hi ha registres que requereixen revisió.

**Comprovació independent del predicat en SQLite temporal en memòria (no PHP, no MySQL):**

```text
PASS pending-only [710]
PASS two-eligible []
PASS inactive-sibling []
PASS M-status [710]
PASS missing []
PASS inactive-only []
6 passed, 0 failed
```

El SELECT comprovat utilitza la forma `NOT EXISTS (... other.IDPAG = inscripcions.IDPAG AND other.ID <> inscripcions.ID)`, sense filtrar per estat la segona inscripció. El diagnòstic agregat s'ha validat també amb dades sintètiques en SQLite: tres classes esperades, quatre IDPAG compartits i vuit files, **PASS**. És contrast del predicat, no d'execució del PHP o comportament de MySQL InnoDB.

**Gates pendents:** executar vuit regressions PHP exactes sobre aquest HEAD i les sis MySQL en entorn de test aïllat quan es permeti; verificar el pla SQL/índexs IDPAG reals; classificar els IDPAG compartits amb titular/operació comercial, sense exposar dades personals; comprovar reintents TPV/SMTP i concurrència d'alta WEB. No interpretar aquesta evidència com un GO de la UC-106.

## Tall WEB/PAY — prova estructural i fusió virtual (16/10/2026)

- Nou fitxer de prova `web/tests/uc106_course_idpag_uniqueness_test.cjs`: blob `a4b7c74a642d2af5600102cf0ae15e5dd6a3b7f3` verificat idèntic localment amb `git hash-object`; `node --check`: **PASS**.
- La mateixa bateria de **14 assercions estructurals** (consulta preparada, estats elegibles, subconsulta `NOT EXISTS` sense filtrar el segon estat, branca de duplicat i absència de DML) s'ha executat sobre el contingut de GitHub de `web/PagamentCursAutomatic.php`, branca blob `eea9f2e90757e18aa9e790454e20d8e73d362500`: **14/14 PASS**.
- Sobre el fitxer `web/PagamentCursAutomatic.php` retornat per `refs/pull/933/merge` (blob `06239cf7605bfb7492a5d74c87584b0d4b6de5f9`): **14/14 PASS**. El blob virtual manté també el `bind_param("s", $idPag)` de `main` i la defensa de la PR #947. **No s'ha executat un merge real.**
- `web/database/diagnostics/UC106_SHARED_IDPAG_READ_ONLY.sql` s'ha contrastat en SQLite en memòria amb 3 classes i 4 IDPAG compartits sintètics (8 files), resultat **PASS**. No és un EXPLAIN ni una validació en MySQL.
- Revisió de `original/web/PagamentCursAutomatic.php` (blob `8d3191940ecbd5f4c3b271fe8ef713ef38caa15c`) i `codi-drive/web-actual/PagamentCursAutomatic.php` (blob `28a14e4c864350b2281ecd0fc958c798b6d9b54e`): cap dels dos contenia el guard `NOT EXISTS`. **No** restaurar les versions antigues sobre el WEB actual.

**Estats diferenciats:** Node `--check` executat sobre l'arxiu exacte; els 14 checks de contracte executats sobre el contingut PHP real obtingut de GitHub en JS de verificació; el nou fitxer de test Node no s'ha executat contra una còpia íntegra del repositori. El test PHP actualitzat (8 mètodes) i els MySQL (6 mètodes) segueixen NO EXECUTATS en el nou HEAD. No presentar les verificacions estàtiques com a prova d'HTTP, concurrència o cobrament.


## Revalidació posterior del nou HEAD — PHP, POST directe i selector AJAX (16/10/2026)

**SUPERADA PER AQUEST TALL** la declaració anterior que les vuit proves PHP actualitzades no s'havien executat. S'han reproduït els fitxers de GitHub amb els blobs exactes a una carpeta temporal local, sense usar dades operatives ni connexions externes.

| Fitxer | Blob SHA de GitHub verificat localment amb git hash-object |
| --- | --- |
| sif/src/Repository/LegacyCourseSnapshotRepository.php (branca) | 567c51bf7b68518bf5ee51673c1ceaf8b52052e7 |
| sif/src/Repository/LegacyCourseSnapshotRepository.php (fusió virtual) | afd48e9aff68c4fa8d9a017eacc255e3f2afaaa5 |
| sif/tests/Unit/Uc106PersistentEnrollmentReadTest.php | 393bae1edac9dad4ea1ac654ea8d8dd161a8b34b |
| sif/tests/run-uc106-persistent-enrollment-offline.php | d41d40e20419043ec18e495a9d876eb2a266772e |
| web/tests/uc106_course_idpag_uniqueness_test.cjs | 2ab5f75ad6c6d4fae5ff892a6949e05c33f0176a |

**Execució real amb PHP CLI 8.4.24:** php -l de repositori i test: **PASS**. Runner PHP independent, sense MySQL/SMTP/Redsys, sobre la branca: **8/8 PASS**. Repetit sobre el blob exacte de fusió virtual afd48e9: **8/8 PASS**.

~~~text
[PASS] testUnpaidEnrollmentSurvivesRepeatedCheckoutReads
[PASS] testAmbiguousIdpagFailsClosedBeforeCourseRead
[PASS] testInactiveSiblingCannotRebindOriginalIdpag
[PASS] testExistingMStatusRemainsEligible
[PASS] testVeryOldUnpaidEnrollmentDoesNotExpireOnRead
[PASS] testInactiveEnrollmentAloneIsNotPayable
[PASS] testMissingAndInvalidIdpagFailClosedWithoutWriting
[PASS] testMissingCourseDoesNotChangeOrDeleteEnrollment
8 passed, 0 failed
~~~

**Execució sintàctica Node.js v22.16.0:** node --check sobre el fitxer de prova amb el blob exacte 2ab5f75: **PASS**. S'han avaluat directament les **33 condicions estructurals** sobre el contingut dels fitxers PHP retornats per GitHub, en branca i fusió virtual: **33/33 PASS** en ambdues referències.

Fonts examinades:
- WEB PagamentCursAutomatic.php: branca 299182103cf28044531237cc8b41d5e3ec147574 / fusió virtual a9e06c1bf4f70e909088ceb853166d0acdba2b8d;
- WEB inc/JasomNovicePaymentGate.php: e92d580c5f312649620f9b947c02b9f3b20a5be8;
- WEB ajax/mostrar_pagina_pagament_automatic.php: f1625b199c13b688af8e9946b28ca786a34f285d.

Les 33 comprovacions cobreixen consulta preparada, unicitat d'IDPAG davant germanes inactives, tipus CURS/TALLER no arbitrari, barrera del POST directe i absència de promeses de plaça reservada. **El script Node complet NO ha estat executat amb una còpia íntegra del WEB**: els 33 checks s'han executat per separat sobre els arxius exactes obtinguts de GitHub; això és revisió estructural, no una prova HTTP.

**Segueixen NO EXECUTADES:** sis proves d'integració MySQL sobre sif_test*, dues sessions concurrents, Redsys sandbox i worker, SMTP, rollback/postcommit WEB–SIF, diagnòstic sobre dades reals i E2E DEV/PRE. La referència de fusió virtual és només lectura: cap merge ni desplegament real.

## Tall 16/10/2026 — coherència de l'estat M al selector AJAX de pagament

**Defecte reproduït en revisió estàtica:** `web/ajax/mostrar_pagina_pagament_automatic.php` només consultava les files `INSC CURS=0/1`. En canvi, `web/PagamentCursAutomatic.php`, `web/inc/JasomNovicePaymentGate.php` i el lector PAY/SIF admten també `M` com a estat elegible de CURS individual. La pantalla podia retornar un error de matrícula inexistent per un IDPAG d'estat M malgrat admetre'l les etapes següents.

**Correcció selectiva en branca:** commit `5ea95daec45dbc1cb39b1dbc4946b47f28405c17`, `web/ajax/mostrar_pagina_pagament_automatic.php` blob `368c09bffa4c1e2bd1229f4675fcbf2cbd81d1b4`: s'inclou l'estat `M` **només quan `TIPUS_INSC <> 'T'` o és NULL**, preservant la ruta legacy CURS i sense activar TALLER M. Els estats 0/1 mantenen el comportament anterior. El `NOT EXISTS` contra *qualsevol segona fila del mateix IDPAG* i `num_rows !== 1` es conserven. Cap INSERT, UPDATE, DELETE o facturació.

**Regressió estructural:** `web/tests/uc106_course_idpag_uniqueness_test.cjs` ampliat (commit `616fab0aebb999c42e762979188624054eb209bb`, blob `69692704641b69fdb938016c8fdc3269f8a9427b`), comprovant específicament la branca M/CURS i l'exclusió TALLER. Relectura del SELECT real de GitHub: 9 condicions de contracte (limit, M/CURS, anti-TALLER, NOT EXISTS, IDPAG, fila diferent, sense filtratge de segon estat, unicitat de resultat, paràmetre string): **PASS 9/9** en revisió JS de contingut.

**Execució del SELECT en SQLite en memòria amb dades estrictament sintètiques:** **9 PASS / 0 FAIL**:
- M/CURS, M amb `TIPUS_INSC=NULL`, CURS ordinari 0: retorn permès.
- M/TALLER: sense resultat (UC-014a continua ajornada).
- TALLER ordinari 0/1: comportament anterior conservat.
- M amb matrícula germana inactiva, M amb germana elegible, matrícula només inactiva i IDPAG inexistent: sense resultat.
  
Aquesta és una prova independent del predicat SQL en SQLite; **no** és el test MySQL, ni el test Node complet contra un checkout local, ni una prova d'HTTP, Redsys, SMTP o dades reals. No s'ha desplegat ni activat cap flag.

## Regressions de pagament posterior (UC-106) — 16/10/2026

**Nou test exclusiu:** `web/tests/uc106_deferred_course_payment_policy_test.php`, blob Git `40820c8144a55871f37c37d8208f95f3616f1430`. **Servei real provat:** `web/inc/JasomNovicePaymentGate.php`, blob `e92d580c5f312649620f9b947c02b9f3b20a5be8`, recuperat de la PR #933. Tots dos blobs reproduïts localment i comprovats amb `git hash-object` abans de l'execució. No s'ha modificat el servei ni el POST compartit.

**Entorn:** PHP CLI 8.4.24, sense `mysqli` o PDO MySQL; el test invoca exclusivament `JasomNovicePaymentGate::authorizeEnrollment()` (política pura), no `assertCanPrepare(mysqli)`, ni DB, HTTP, Redsys o SMTP.

**Execució real (fitxers exactes):**
```text
php -l web/inc/JasomNovicePaymentGate.php
No syntax errors detected
php -l web/tests/uc106_deferred_course_payment_policy_test.php
No syntax errors detected
php web/tests/uc106_deferred_course_payment_policy_test.php
[PASS] unpaid_years_old_keeps_original_enrollment
[PASS] repeat_preview_keeps_same_enrollment_and_data
[PASS] unapproved_partial_charge_rejected
[PASS] authorized_fractional_charge_uses_current_debt
[PASS] fully_paid_cannot_generate_another_payment
[PASS] wrong_course_and_noncanonical_idpag_rejected
[PASS] pending_novice_validation_not_bypassed_by_later_payment
[PASS] unvalidated_prisma_student_discount_not_bypassed
8 passed, 0 failed
```

**Lectura correcta del PASS:** la política pura del PAY WEB permet preparar un pagament més endavant per la inscripció original, sense derivar-ne una caducitat acadèmica de `enrolled_at`, i no elimina els guards econòmics, de JASOM ni de descompte. No és prova del selector MySQL `assertCanPrepare`, del token del navegador, de l'obertura de la intenció Redsys, de la seva caducitat, del cobrament o de la reconciliació. La continuïtat després d'un intent bancari expirat continua **PENDENT** del front UC-014/112.

**Dependència documental sense competir:** `web/ajax/enviarInscripcio.php` (propietat de la PR #900) conserva a la variant novell el text «acabarem el procés de reserva de la plaça», contrari a la pausa UC-115. S'ha notificat a #900 amb les línies, el text i una prova suggerida; no s'ha modificat el seu writer SMTP.

## Tall executable del 16/10/2026 — propietat mysqli i tipus CURS/TALLER (COMPLEMENT, NO substitueix MySQL)

Després de revalidar `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` i les PR #933 i #938, s'han publicat a #933:

| Fitxer canviat | SHA del blob verificat a GitHub després del canvi |
| --- | --- |
| `web/PagamentCursAutomatic.php` | `3bb9fbf764b85d2d14ff53052fe03b339562d1e9` |
| `web/inc/JasomNovicePaymentGate.php` | `dc32241a09fa1151f700bf829ce205d3066af662` |
| `web/tests/uc106_course_idpag_uniqueness_test.cjs` | `c2cafdb3b2bb78888b4e56d732f2662126b97948` |
| `web/ajax/mostrar_pagina_pagament_automatic.php` (ja en #933, sense alteració al nou lot) | `368c09bffa4c1e2bd1229f4675fcbf2cbd81d1b4` |

**Resultat executat en aquest tall: 39/39 assercions PASS**. S'ha recuperat el contingut exacte del fitxer `.cjs` i els tres PHP de la branca amb el connector GitHub i s'ha executat el programa JavaScript en V8, substituint exclusivament els mòduls `node:fs`, `node:path` i `node:assert/strict` per adaptadors d'execució, de manera que `readFileSync` rebia els continguts exactes recuperats de GitHub. Missatge del programa: `PASS UC-106 WEB COURSE IDPAG cross-status uniqueness contract (structural)`. Els 39 controls inclouen els guards d'IDPAG compartit encara que la matrícula germana sigui inactiva, el selector de M només per CURS, la prohibició de TALLER en vista/POST CURS, `num_rows` com a propietat de `mysqli_stmt`, `bind_param("s", $idPag)` i absència d'`echo $idPag` executiu.

**Limitació explícita:** no és execució Node CLI en un checkout local; s'ha executat el mateix contracte JS amb els tres mòduls substituïts per doubles. El PHP de producció no s'ha invocat; tampoc MySQL, HTTP, banc o dades operatives. La incompatibilitat de `$stmt->num_rows()` amb l'API nativa `mysqli_stmt` s'ha deduït de l'API i del codi revisat, **no** reproduït amb una connexió MySQL. Els 16/16 PASS de PHP offline dels apartats anteriors corresponen a un altre tall previ, i no els reatribuïm als commits nous.

**Integració SIF encara sense correcció competidora:** el lector `sif/src/Repository/LegacyCourseSnapshotRepository.php` és solapat amb la [PR #938](https://github.com/orgmeriemprismacat-del/verifactu/pull/938); incidència publicada amb prova requerida de TALLER únic i conciliació del guard #933. Fins a validar aquest lector, els dos guards WEB no constitueixen cobertura E2E.

**NO EXECUTAT:** PHP CLI del nou HEAD, Node CLI complet, sis proves MySQL InnoDB, execució de diagnòstic read-only contra dades de l'aplicació, HTTP/SMTP, Redsys, worker, AEAT, cron/hosting i E2E DEV/PRE. **CI global sobre el HEAD anterior `5195ef1`: FAIL** (13 checks acabats en 1-2 s; sense acreditar execució efectiva de les suites). Revisar la causa amb els logs abans de qualsevol GO. Sense merge, deploy, migració, FTP ni flags.

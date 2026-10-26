# UC-020 / 020a / 020b / 020c / 020d — auditoria de convergència i consolidació selectiva (24/10/2026)

**Estat:** AUDITORIA AMB PROVA EXECUTADA I BARRERES OBERTES. **No** és el tancament de desenvolupament de totes les variants, ni una autorització de merge, DDL, FTP, flags, Redsys o desplegament.

**Abast:** descomptes/Alumne PrisMa, Carnet Jove/Jornada, justificant documental pendent, temporal i codis promocionals; només les dependències necessàries d'UC-019/116/106/107/014/003 i consum fiscal. Altres pantalles i usos queden fora.

## SHA exactes i governança

- `main` llegit: `62755589d449ea8ba2ce49a43f37bf2987e4bd74` (24/10/2026), sense canviar-lo.
- Revisats `AGENTS.md`, `README.md`, `web/README.md`, `sif/README.md`, `documentacio/README.md`, `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`, `registre-decisions.md` i dossier `documentacio/04-casos-us/UC-020/`.
- Decisions: `DEC-UC020C-2026-10-17-02` està a main (blob `e4f8d67a837febb5a8ec2193986eb5d3e5b61a20`): `ACUM=1` sobre net previ i `ACUM=0` substitutiu sobre base; `descomptes.PERCENTATGE` sobre base. L'epígraf d'«implementació pendent» d'aquest document és una fotografia anterior al merge #1097, **SUPERADA PER #1097** quant al codi, no quant a proves d'entorn. La proposta de fallback `DEC-UC020-FALLBACK-2026-10-16-01` consta a #963, no com a fitxer canònic de decisió a main: no se'n declara autoritat integrada.
- Fitxes/UML revalidats de UC-020c (#1121) i UC-020d (#1127) a main. #1137 conserva en branca la revalidació posterior de 13 UML de d; no copiar-la sense contrast. Els UML/fites històriques de `documentacio-pendent-validacio/` es conserven com a antecedent; el consum després del callback bancari proposat a l'UML històric d queda **SUPERAT PER #1097/#1127** (claim en COMMIT WEB, sense alliberament automàtic pel KO de Redsys).

## Recorregut d'extrem a extrem (codi efectivament revisat)

1. **Entrada de previsualització (no autoritativa).** JS `web/js1619773569/mostrarInscripcions.min.js` envia context de curs, hores, edició, document i opcions a `web/ajax/calcularPreu.php`; per UNIQUE consulta `obtenirDadesPromo.php` via POST privat, i per MEETING `obtenirCodisPromo.php`. `calcularPreu.php` encara rep `doc` per GET: risc de rastre de document en logs/URL, pendent propietat #963.
2. **Elegibilitat.** `buscarAlumnePrisMa.php` cerca inscripcions que compleixen pagament positiu, regal o `GENERAT=1`, excloses D/M; no acredita AP una factura simplement emesa. Carnet Jove usa SOAP HTTPS i boolean explícit, quan és habilitat; error o resultat indeterminat no és denegació. Jornada consulta inscripcions pertinents. El fallback CJ/Jornada denegat → AP → ordinari és propietat de #963; el tall CJ→AP/POST base és a main per #1013.
3. **POST d'alta i preu autoritatiu.** `web/ajax/enviarInscripcio.php` exigeix POST. `CourseRegistrationPriceGuard::validate` consulta `preu`, `curs`, `descomptes` i `promocions`; compara tipus i import de navegador amb el que recalcula servidor en cèntims, rebutja promocions incompatibles i exigeix reconfirmació `COURSE_PRICE_CHANGED_RECONFIRM` quan canvia l'oferta. Fallades de preflight/engine/esquema i d'autorització són 503; canvis comercials recuperables es comuniquen com a conflictes, sense prendre el preu del navegador com a veritat.
4. **Variant temporal 020c.** `TIPUS 11..99` i precedència particular de `TIPUS=15`; prova WEB `CourseTemporalPromotionEnrollment`. Codi UNIQUE amb `ACUM=1`: primer net temporal, després `CoursePromotionSequentialQuote`, snapshot temporal i `course_enrollment_stacked_coupon_snapshot`. Amb `ACUM=0`: la reducció temporal es descarta, `TIPUS_DESC=0`, es congela només el cupó aplicat a la base. No és correcte bloquejar globalment TYPE15 quan les cinc caselles incompatibles no estan seleccionades.
5. **Variant codi 020d.** `CourseRegistrationPromotionGuard` llegeix codi, titular, curs, edició, `USED`, vigència, `ACUM` i `TIPUS_CALC=0/1/2` del servidor. Preflight InnoDB + esquema i aïllament; en la transacció d'UC-107 revalida `preu`, `curs`, codi `FOR UPDATE` i fingerprints, aplica un únic CAS `USED=1`, insereix matrícula i snapshot(s), completa rebut UC107 i COMMIT. MEETING es tracta separadament i no es fa claim UNIQUE d'un codi reutilitzable.
6. **Errors/recuperació.** Error abans de la transacció → sense claim ni INSERT; fallada CAS/INSERT/snapshot/rebut abans del COMMIT → rollback de l'alta i `USED` dins la mateixa transacció. IDPAG/SMTP externs anteriors no es desfan amb rollback SQL: UC106/107 gestionen recuperació/replay. Després de COMMIT, SMTP KO o resposta incerta exigeixen consultar rebut, no fer un segon claim a cegues. Redsys KO **no** torna `USED` automàticament a zero.
7. **Consum i fiscalitat.** PAY/SIF, després d'intenció/cobrament vàlid (UC014/003), consulta snapshots WEB immutables mitjançant `LegacyCourseSnapshotRepository`, valida components via `TemporalCourseStackedSnapshotPolicy` i guard fiscal, i deriva a `LegacyCourseInvoicePayloadBuilder`, línies de descompte/fraccions i emissió/documents fiscals SIF. La previsualització o la inscripció **no** són una factura ni proven cobrament. Prova discrepant/absent, flags SIF OFF o import inconsistent → cap factura fictícia amb «net» sense desglossament. PDF/QR/AEAT i notificacions de cobrament són dependències, no verificades aquí.
8. **Justificant 020b / Secretaria.** El punt canònic `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` és actualment **UC019/USOC** amb `UC019SecretaryAccess::assertEnabled()`, POST/CSRF/actor i fallada tancada per configuració; no és el writer genèric documental. #973 prepara la nova admissió provisional, expedient SIF, confirmació/reconfirmació de preu, projecció signada WEB, Secretaria, outbox de notificació neutra i recovery post-commit, **tot no fusionat**. Amb descompte documental pendent no autoritzar cobrament. La consulta/vetllada de documents i permisos pertany també a UC116. No activar aquesta pantalla recuperant `codi-drive` literal.

## Estat individual: codi, documentació i proves

| Variant | A main (implementació comprovada a fonts) | En branca / bloqueig de codi | Proves en aquesta auditoria |
| --- | --- | --- | --- |
| **UC-020** AP general | Policy, històric, staging `PrismaStudentCourseCheckoutService`, operacions/discount_validation/intent; tram comercial existent | #1162: paritat real SQL, lectura/SQLSTATE, persistència PDO, guards de saldo/lock; #1156: historial WEB fail-closed; #963: fallback/UI; no certificar completitud | **FAIL** 5/7 paritat policy a main; **PASS** 7/7 mateixa reproducció amb blob de #1162; revisió estàtica PASS parcial |
| **UC-020a** CJ/Jornada | #1013 fusionada (`b3673d625adf2ded061e26f5eda278ae0b26a674`); SOAP HTTPS amb resposta explícita i revalidació POST base | #963/#974/#1009 i #1156 sense integrar globalment; resposta SOAP real i historial amb errors pendents | PASS estàtic parcial; SOAP/HTTP/POST real **NO EXECUTAT** |
| **UC-020b** documental | Guards de UC019 i part comuna UC116; **no** considerar pantalla b implementada perquè hi ha classes | #973 DRAFT `800de420437c7e12373d36d13033baaf119933ae`, 174 fitxers, API SIF/WEB/Secretaria/recovery en branca | NO EXECUTAT runtime b; dependències i gates revisats estàticament |
| **UC-020c** temporal | #1097 merge `951ab95ad370c952e0da47983b0f9afeaa68876b`; fitxa i UML #1121 merge `2257d198e81bf408697a80a2d7fa8530ca269153` | #978/#1089 contenien proves/deutes; #1097 ja va promocionar el nucli; revisar només deltes útils | PASS revisió estàtica del camí i flags; MySQL/HTTP/PAY fiscal **NO EXECUTAT** |
| **UC-020d** UNIQUE/MEETING | Claim/CAS i snapshots #1097; fitxa/UML #1127 merge `f76463b7fedddbd566518c9fcb2b9967f3ba12f6` | #1052/#967/#956 no fusionar en bloc; #1137 owner de revalidació documental; #1113 UC117 promocions/manifest no fusionada | PASS revisió estàtica del claim; dues connexions MySQL/HTTP/SMTP **NO EXECUTAT** |

`#973`, `#963`, `#1156`, `#1162`, `#1052`, `#978`, `#1137` són propietaris d'altres deltes encara no consolidats. Aquesta PR no modifica els seus fitxers, ni es presenta com a port de la seva feina.

## Contrast real de blobs canònic / codi-drive / original

| Fitxer | Main | codi-drive | original | Classificació i acció |
| --- | --- | --- | --- | --- |
| `web/ajax/calcularPreu.php` | `52702a7` | `fd75ef9` | `8f53230` | **Adaptat**, #963 propietària de GET/denegacions; NO copiar legacy |
| `web/ajax/enviarInscripcio.php` | `1268f89` | `8bbb14c` | `2c730d9` | **Adaptat/ja consolidat**; preserva UC107, guard fiscal i CAS; #973 propietària de b |
| `web/inc/buscarAlumnePrisMa.php` | `e4daa46` | `6ee42e2` | `5f2639b` | **Adaptat**, SQL AP canònic però gestió d'errors **pendent #1156** |
| `web/inc/buscarAlumneCarnetJove.php` | `f74ba24` | `e83205b` | `e83205b` | **Substituït/hardened**; no restaurar SOAP HTTP ni credencials antigues; owner #963 |
| `web/js1619773569/mostrarInscripcions.min.js` | `3307e29` | `b425a4b` | `73368bf` | **Adaptat/consolidat** en el tall ACUM; conflictes amb #963/#973: no reemplaçar |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `dc336e9` | `a8ff0df` | `69258e6` | **Substituït** per porta UC019 restringida; b nova **pendent #973** |
| `web/inc/CourseRegistrationPriceGuard.php` | `a93838b` | sense homòleg verificat | sense homòleg verificat | **Ja consolidat**, amb millores de #1097; #963 propietària de fallback |
| `web/inc/CourseRegistrationPromotionGuard.php` | `dafb92f` | sense homòleg verificat | sense homòleg verificat | **Ja consolidat** claim; no reviure `USED` fora de transacció |
| `sif/src/Domain/PrismaStudentDiscountPolicy.php` | `23919c1` | no és la policy SIF canònica | no és la policy SIF canònica | **Adaptació necessària propietat #1162** (candidat `a72acee`) |
| `sif/src/Repository/LegacyPrismaStudentHistoryRepository.php` | `8df99ce` | no homologat | no homologat | **Pendent de revalidació amb #1162**, no promoció legacy |

SHAs de la taula abreujats per llegibilitat; tots són blobs obtinguts amb `fetch_file` sobre el mateix `main` fixat, i la parella de fonts llegat corresponent. Diferència de blob respecte a origen **no** és defecte per si mateixa. Cap arbre `codi-drive` ni `original` modificat.

## Defectes, prova reproduïble i propietaris

1. **AP WEB/SIF mismatch — #1162.** A main `sif/src/Domain/PrismaStudentDiscountPolicy.php@23919c1fef8d3241b7a12611864f878bbc67005c` accepta `GENERAT=2`, `-1`, `'false'`, `'no'` i `INSC_CURS=NULL` amb `GENERAT=1`, tot i que SQL `web/inc/buscarAlumnePrisMa.php` exigeix `GENERAT=1` i descarta estats NULL. Prova PHP 8.4.24 de 7 casos amb el fitxer original recuperat i **verificat amb `git hash-object` idèntic a GitHub**: **2 PASS / 5 FAIL** sobre main. Mateixos 7 casos sobre `#1162@a72aceebd29f68f9892ae95603147948897c6713`, també validat per blob: **7 PASS / 0 FAIL**. `php -l` d'ambdós: PASS. Cap canvi competidor en aquest lot; la unitat nativa reproduïda és aïllada i no és suite SIF/BD.
2. **Historial WEB silenciós — #1156.** `buscarAlumnePrisMa.php@e4daa46` i `buscarAlumneJornada.php@56b0519` fan `execute/store_result` sense qualificació explícita dels errors retornats; el mateix resultat de «no trobat» no pot representar fallada de consulta. Prova propietària `web/tests/uc020a_history_lookup_failclosed_offline_test.php`, només en #1156; no duplicar fitxer.
3. **Preview i dades personals — #963.** `web/ajax/calcularPreu.php@52702a7` usa `$_GET['doc']`; risc de document als registres/URL. També s'han de reconciliar el fallback CJ/Jornada i errors indeterminats amb el JS actual i #973 abans de promocionar #963. Verificar request HTTP/privacitat en front propietari.
4. **UC-020b no integrada — #973.** Les rutes `web/ajax/requestSensitiveDiscountPendingEnrollment.php`, `sif/public/api/discount-sensitive/stage-pending.php` i `intranet/validar-descomptes-sensibles.php` no són a main en el tall; sí a la PR. Prova nativa de recovery + HMAC/consentiment i BD pendents. El guard canònic d'UC019 no és la substitució genèrica.
5. **Deute documental — #1137/#978/#1052.** La revisió de 13 UML i els deltes postmerge tenen propietaris; no tornar a publicar antecedents històrics com a fitxa vigent. `DEC-UC020C-2026-10-17-02` conserva text de baseline premerge, supersat *només quant a estat d'integració* per #1097, sense alterar la regla.

## Verificador nou d'aquest lot

`web/tests/uc020_cross_variant_readiness_audit_20261024.cjs` és una inspecció **read-only**, sense BD, sense SMTP i sense HTTP. Combina 8 comprovacions transversals que no confonen codi parcial de main amb el codi pendent en una altra PR. Es pot executar amb:

```bash
node web/tests/uc020_cross_variant_readiness_audit_20261024.cjs --self-test
node web/tests/uc020_cross_variant_readiness_audit_20261024.cjs
node web/tests/uc020_cross_variant_readiness_audit_20261024.cjs --require-code-ready
```

El report normal emet JSON amb `source_gate=NO_GO` quan falta algun dels contractes; `--require-code-ready` retorna exit 1. `environment_gate` resta **NO_EXECUTAT** fins i tot si tots els contractes de codi passen. Aquest verificador complementa però **no substitueix** les suites d'UC020c/d, els tests PDO de #1162, les proves de dues sessions de #967, ni l'acceptació HTTP/funcional.

**Evidència d'aquest lot:** [matriu i registre verificable de paritat PHP, V8 i blocs](../../05-proves-i-evidencies/UC-020/2026-10-24-cross-variant-parity-main.md). PHP 8.4.24: main 2/7 PASS, candidat #1162 7/7 PASS, blobs exactes. Script nou: 6/6 comprovacions V8 d'autotest (imports Node simulats); sobre 10 fonts reals de main: 5 PASS / 3 BLOCK, source_gate NO_GO. **NO EXECUTAT:** Node natiu en checkout, suites completes, MySQL/HTTP/entorn. No comptar com a PASS tests de PRs antigues ni GitHub Actions amb `steps=[]`.

## Configuració, dades i proves pendents d'entorn

- Només sota futura autorització: comparar dades reals de `descomptes`, `promocions`, `trobades`, `preu`, `curs`, `inscripcions`, `discount_validation`, `commercial_operation`, `course_enrollment_pricing_snapshot`, `course_enrollment_temporal_snapshot` i `course_enrollment_stacked_coupon_snapshot`; duplicats/collation, tipus 15, vigències, `GENERAT`, FK i impostos.
- Qualificar DDL/triggers write-once, InnoDB, índexs, grants de lectura WEB per PAY, MySQL 8 dues connexions amb `REPEATABLE READ`, rollback i crash/replay UC107, SQLSTATE i permís real de Secretaria; sense aplicar DDL durant aquesta auditoria.
- WEB exemple amb `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=0`, `WEB_COURSE_TEMPORAL_PROMOTION_ENABLED=0`, `WEB_COURSE_STACKED_PROMOTION_ENABLED=0`; SIF exemple amb flags de lectura promo/temporal/stacked a `0`. **És configuració exemple, no comprovació de flags desplegats.** Cap flag activat.
- Diferides per acceptació conjunta: suites PHP/Node sobre checkout natiu, SOAP Carnet Jove controlat, navegador/HTTP/CSRF/modal i request race, SMTP sink i recuperació d'errors, Redsys sandbox amb KO/retries, PAY/SIF, fraccions/rebuts, factura PDF+QR i AEAT, DEV/PRE amb evidència de versions. No afirmar que aquestes proves han PASSAT.
- Sense merge, sense modificació de `main`, sense migracions, sense canvi d'entorn, sense FTP, sense flags, sense restauració d'escriptures fiscals legacy. El resultat aquí és **consolidació additiva d'auditoria/verificador en branca**, no la consolidació executiva dels deltes propietaris.

**Prioritat de consolidació sense competència:** #1162 + #1156 per paritat/errors AP, #963 per preview/fallback, #973 per documental, i contrast puntual de #1052/#978/#1089/#1137 amb el codi ja integrat per #1097. Les categories DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT i DESPLEGAT continuen separades.

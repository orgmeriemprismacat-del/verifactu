# UC-020c — Estat actual i consolidació selectiva (17/10/2026)

**ESTAT VIGENT, SUPERADA PARCIALMENT L'AUDITORIA HISTÒRICA QUE SEGUEIX.** Aquest apartat actualitza la fotografia de les branques. Els paràgrafs inferiors sobre "encara falta la connexió de claim + doble INSERT" o "el tiquet de #1089 és la via a integrar" són **HISTÒRICS I SUPERATS PER #1097**, però es conserven per traçabilitat. La fórmula ACUM de DEC-UC020C-2026-10-17-02 continua vigent (ACUM1 sobre net preexistent, ACUM0 sobre tarifa original sense acumular); no s'ha aprovat una nova prioritat per a TIPUS15.

- **Main** revisat: `c0f89f37e07c8784fd18b080a992276b56eab98a`; NO conté aquesta funcionalitat integrada.
- **#1097 candidata d'integració, només branca DRAFT:** `b7b2235078154bdc8fbe24d9a3370585e80c1241`, preparada sobre main, reuneix WEB PriceGuard/claim/fingerprint, recalculador ACUM1, handler UC107, dues proves InnoDB immutables i lectura fiscal PAY/SIF. Codi de branca; cap merge ni desplegament.
- **#1052** propietari UC020d: `3cc3ca979daa028c8fa508ef91bd934ad2791d7b`, DRAFT; **#978** propietari temporal PAY/SIF: `f56790d5cdfd714546105b45bc5055d719bd98a9`, DRAFT. #1097 és la composició, no copiar les PR origen en bloc; preservar els canvis UC019/106/107/117 i manifests additius.
- **#1089 (aquesta PR)** ha quedat **reduïda a proves complementàries, preflight i documentació**. Les classes WEB `CourseTemporalClaimedCouponQuote.php` i `CourseTemporalStackedClaimTicket.php`, i els tres tests associats, s'han **retirat del HEAD**, perquè la #1097 ja executa el recorregut complet amb el guard i writer de les PR propietàries. **SUPERATS PER #1097**, amb blobs/commits i resultats històrics preservats en aquest dossier i en Git. No conservar un segon CAS ni un tiquet innecessari en runtime.

## Codi i proves diferencials que aquesta PR sí que aporta

1. `sif/tests/Offline/Uc020cStackedFixedAndAmountParityOfflineTest.php`: paritat amb classes reals de WEB/SIF en mode import fix i preu final fix (casos 100→80→75 i 100→80→70), més alteracions negatives. Test natiu de la revisió anterior **19/19 PASS** als SHA dels blobs indicats al seu apartat històric.
2. `web/tests/uc020c_coupon_amount_fixed_property_offline_test.php` (blob GitHub exacte `160a7d5382379f6d160d57da823806311714c0b1`): propietats de `CoursePromotionSequentialQuote.php` (blob exacte `f6741feec6675bfd846b310fa14b742205ae68d6`) en ACUM0/1 i TIPUS_CALC1/2. **2.100 parelles de quotes i 23.103/23.103 comprovacions PASS en PHP 8.4.24 natiu**, lints 2/2 PASS i hashes locals de git coincidents amb els remots. Cap consulta a BDs ni emissió de factura; el hash és comparatiu, no autorització. Prova diferent de les regressions percentuals de #978.
3. `sif/scripts/preflight-uc020c-code-release.cjs`: corregida la coma absent al parser V8; deduplicada la suite PDO de snapshot compost; els duplicats del mateix executable fan `DUPLICATE_OFFLINE_EXECUTOR` (FAIL explícit), no s'inflen recomptes. Inclou proves independents noves i conserva el plan pre-IDPAG de #978. **Node preflight conjunt NO EXECUTAT** al checkout complet.
4. Workflow `.github/workflows/uc020c-temporal-offline.yml`: lints i tests independents, incloent la property nativa nova i les cinc línies additives del plan #978; cap execució acreditada de GitHub Actions ni activació d'entorn.
5. `sif/tests/Offline/README.md` actualitzat amb l'estat i la justificació dels executors independents.

[Evidència nativa de la prova de propietats](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-amount-fixed-property-native.md)\n\n## Defecte/decisió del front propietari, sense patch competidor

**#1097, possible regressió de precedència TIPUS15:** `web/inc/CourseRegistrationPromotionGuard.php` admet dins `validateStackedUnique()` 11..99, sense exclusió del 15. `CourseRegistrationPriceGuard::assertEntitlement()` denega tipus 15 només quan es marquen opcions documentals; el front #1052 sí que conté una prohibició explícita `COURSE_TEMPORAL_TYPE15_PRECEDENCE_UNRESOLVED` per al 15 amb UNIQUE. **No es pot considerar validada la prioritat TIPUS15; cal un test negatiu amb TIPUS15 sense checkboxes, UNIQUE ACUM1, sense IDPAG/SMTP/claim, i una decisió comercial expressa**. Defecte, fitxer i prova requerits comunicats en [comentari a #1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097#issuecomment-6234574713). No modificar els propietaris #1097/#1052/#963 des d'aquesta PR.

## Nou test PHP de fraccionament SIF, amb FAIL de codi reproduït

La #978 ha publicat un guard fiscal reforçat `TemporalCourseInvoiceSnapshotGuard.php` blob `59ba2ae17ef1d43b268d4928d2fb8d1cc3ca24b6` que exigeix import de rebut positiu i ≤ net72, i presència de `contract_total` + `paid_before` per una fracció. Això no equival a validar el valor monetari de `paid_before`.

**Aquesta PR #1089 ha afegit dues proves executables amb el guard real i SHA exactes**:
- `sif/tests/Offline/Uc020cStackedReceiptCoverageGuardOfflineTest.php` blob `7af59c92f3564b02a3cf7889280b6546f051e3cd`, **16/16 PASS PHP 8.4.24 -n**, part vàlida i imports/contracte incomplets rebutjats. S'afegeix a preflight/workflow.
- `sif/tests/Offline/Uc020cStackedLedgerCoveragePendingOwnerTest.php` blob `d5150717a9a2525a7a1bd2cf1852f236378f9507`, **FAIL reproduït (exit 1)**: `paid_before` `not-an-amount`, `null`, `-1.00`, `999.00`, `60.00` en una fracció36 de contracte72 passen incorrectament aquesta barrera PHP. Fitxer del guard propietat de #978; **no se'n fa patch competidor** i la prova queda documentada però no inclosa al preflight verd fins a correcció propietària.

El defecte s'ha notificat a [#978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978#issuecomment-6234814951). Dins un recorregut complet altres guards/ledger podrien impedir aquesta combinació; la prova acredita només la manca de verificació al guard final, no una vulneració d'AEAT, de PAY ni de la BD. **Aquesta és una dependència de codi, no una prova d'entorn ajornada per la responsable.**

[Evidència PHP exacta i classificació PASS / FAIL / NO EXECUTAT](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-stacked-receipt-coverage-native.md).

## NO-GO que roman

- **Codi integrat a main:** NO. #1097 i PR origen continuen DRAFT; cal reconciliació additiva sobre el main al moment efectiu i revisar el manifest.
- **Decisions:** TIPUS=15 i precedència documental, política de codis històrics/duplicats, baixa/TPV KO i eventual alliberament de USED, visibilitat fiscal del codi a PDF. ACUM0 que substitueix el descompte temporal és fórmula acordada però checkout amb reconfirmació encara **no implementat a #1097**; es manté fail-closed.
- **Proves d'entorn no executades:** MySQL8/InnoDB dues sessions, CAS i rollback real, triggers i GRANTs efectius, idempotència UC107, SMTP sandbox, Redsys KO/replay, WEB/PAY/SIF/factura PDF-QR-XML/AEAT, E2E DEV/PRE. Sense autorització no executar DDL/flags/FTP/desplegament, ni tocar original/codi-drive.

---

## Històric de la revisió anterior — SUPERAT PARCIALMENT PER LA COMPOSICIÓ #1097

# UC-020c — Auditoria independent i paritat complementària de codis de preu fix

Tall: 17/10/2026. Main: eedccad53b4b5a67bbdd7dc786590c71ec746fcd. PR propietària #978, head revisat 4e12c5269980f487ced77c22a27c768768c73bb9, després de nou commits nous sobre 17ec91b85f9be2a772fe78be8225d7e746ab1c8b. Aquest canvi és complementari, apilat sobre la branca propietària i sense integració a main.

## Regla i històric

DEC-UC020C-2026-10-17-01 fixa que descomptes.PERCENTATGE és sobre preu.IMPORT original. **SUPERADA PARCIALMENT PER DEC-UC020C-2026-10-17-02** la frase antiga de fórmula pendent: promocions.ACUM=1 aplica el codi sobre el net després dels descomptes; ACUM=0 substitueix el descompte anterior sobre tarifa original. 100 € − 20 % − 10 % acumulable = 72 €; el mateix codi no acumulable = 90 €. TIPUS_CALC=0 és percentatge, 1 import de reducció fix i 2 preu final fix. TIPUS=15 és una categoria de descompte, no un percentatge; la prioritat davant d'altres opcions documentals segueix pendent de decisió.

## Recorregut real i límits

1. WEB preview i PriceGuard validen la tarifa i la selecció; el front #963 és propietari de la reconfirmació i de TIPUS15.
2. A la branca #978, web/ajax/enviarInscripcio.php comprova la petició temporal i CourseTemporalPromotionAccumulationPolicy llegeix promocions.ACUM de servidor, però rebutja deliberadament el cas acumulat amb COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY abans d'IDPAG, SMTP o alta.
3. #967/#1052 és propietari de la relectura de la mateixa fila de codi sota lock, comparació de fingerprint i claim únic CAS. Encara no està connectat al calculador CoursePromotionSequentialQuote ni al writer dual dins la transacció UC107. No crear implementació competidora.
4. CourseTemporalPromotionProof, CourseTemporalStackedEvidence i CourseTemporalStackedSnapshotEnrollment a #978 preparen les dues files WEB amb el preu de base, primer descompte, codi, segon descompte i net final; falta connectar el productor real. Els hashes comercials comparatius no són signatures.
5. A PAY/SIF, LegacyCourseSnapshotRepository, TemporalCourseStackedSnapshotReader/Policy, TemporalCourseInvoiceSnapshotGuard i LegacyCourseInvoicePayloadBuilder protegeixen lectura de les dues proves i projecció de dues línies negatives, subjectes a flags explícits. No s'ha validat la intenció Redsys, els reintents, el PDF/QR o l'AEAT amb una matrícula real.
6. Els errors de validació i de preflight fallen tancat. Un segon INSERT fallit ha de revertir les dues proves, el claim i la matrícula dins UC107; el SMTP previ a INSERT no es desfà amb rollback SQL, i l'aïllament/journal UC106/107 necessita verificació operativa.

## Comparació i classificació de fitxers

| Fitxer o grup | SHA o referència revisada | Classificació |
| --- | --- | --- |
| web/ajax/enviarInscripcio.php | main 31d3dcfc6195232a8b50dab12d74b49c3f5fec5e; #978 87129ff59021332650e20e680344ea4052c68574; codi-drive 8bbb14c764ca4e576ef5da61812e7a3775a5c970; original 2c730d9193ff36b698d341e329a8f77273e3f089 | Adaptat a main, pendent de promoció UC020c selectiva. Fragment UC019 ja integrat via #1076; no reemplaçar la versió main amb el fitxer sencer #978. |
| web/ajax/calcularPreu.php | main 52702a7beecc9ce38b3e78281520047e7d711304; codi-drive fd75ef966e3e46aeb01c3976e94d4d0c8fbb4653; original 8f532306a16cbaa97684c0286ba89afbfb0f9ab3 | Adaptat, owner #963; discrepància conservadora TIPUS15 pendent. |
| web/ajax/obtenirCodisPromo.php | main ef1bca7bc4c567a5c64de909a6338e138545d83d; codi-drive/original 89a7788773248f5b717df682ee159339ef5ad26a | Adaptat; no restaurar el legacy; front propi UC117/#953. |
| Nous helpers WEB CourseTemporalPromotionProof, CoursePromotionSequentialQuote, CourseTemporalStackedEvidence i CourseTemporalStackedSnapshotEnrollment | #978; sense equivalents històrics a codi-drive/original | Pendent de promoció amb integració i proves transaccionals. |
| Lector/política de prova composta i guards PAY/SIF | #978, no són el PAY legacy de codi-drive | Pendent de promoció i validació fiscal/operativa. |
| Manifest sif/config/pay-domain-deployment.json | branques #978/#1060 i main concurrrents | Pendent de determinar el manifest additiu final; no esborrar UC019 ni classes UC020c. |
| Migracions i triggers WEB de snapshots | DDL additiu #978 no aplicat | Pendent de promoció i autorització de migracions; no s'ha fet cap SQL. |

Diferent de codi-drive/original no implica incorrecte. Original i codi-drive romanen immutables i no es recuperen escriptures fiscals legacy.

## Codi i proves d'aquest complement

Fitxer nou sif/tests/Offline/Uc020cStackedFixedAndAmountParityOfflineTest.php: prova les classes reals pures WEB i SIF amb dades sintètiques. Complementa el test percentual de #978 (TIPUS_CALC=0) amb **mode 1 import fix**: 100−20−5 = 75, dues components 20+5; i **mode 2 preu final fix**: 100−20−10 = 70, dues components 20+10. Acredita l'estructura esperada de la prova immutable, modes AMOUNT/FIXED sense percentatge inventat, fingerprints coincidents i rebuig d'import, A_PAGAR o prova de fila manipulats. També diferencia el cas ACUM1 amb preu fix que augmentaria el net (denegat) del cas ACUM0 que substitueix el preu previ i exigeix reconfirmació, sense crear prova dual falsa.

**Verificat 17/10/2026:** prova funcional PHP 8.4.24 **19/19 PASS** en un paquet local acotat, amb el fitxer de test i les sis dependències productives recuperades per GitHub; cada fitxer coincideix byte per byte amb el blob GitHub via `git hash-object`. Sintaxi PHP `php -l` **7/7 PASS**. Blobs: test `c3e503308ef4442bc049d139d6af89da9bd057ce`; `SifException` `666b776e462322f5112b52908a178e9a026cc979`; `TemporalCourseSnapshotPolicy` `a39dbf52ba7077297c275905a443e13ee74a72ce`; `TemporalCourseStackedSnapshotPolicy` `3de289317aed66d69daee8670c945caa03b1079c`; `CourseTemporalPromotionProof` `6bd0a3ec2954b480bf28404fa54d1c6e6ff07178`; `CoursePromotionSequentialQuote` `f6741feec6675bfd846b310fa14b742205ae68d6`; `CourseTemporalStackedEvidence` `57aa2b7fb892fb852dd2537c0bfde8e5d47cc498`. Prova autònoma offline sense SQL, Redsys ni factura. **No equival a executar la suite completa del HEAD.** No s'han reproduït els 18.729 PASS històrics de #978 en aquest HEAD; són evidència de blobs d'altres talls. Sense prova nativa de MySQL, Redis, SMTP, Redsys, ni facturació.

Execució ajornada al checkout complet de la branca: php sif/tests/Offline/Uc020cStackedFixedAndAmountParityOfflineTest.php . La PR #1089 també corregeix una coma absent que invalidava la sintaxi del preflight de #978; inclou el nou test i quatre suites de lectura/ruta/guard que estaven versionades però no convocades, més el contracte estructural PAY/SIF. Afegeix el test al workflow i amplia la comprovació d'aïllament dels runners. La compilació de sintaxi JavaScript amb V8 sobre el blob actual de preflight és PASS; l'execució completa de Node i d'Actions continua NO EXECUTADA.

## Criteris de tancament

Pendents de **codi**: claim CAS #967/#1052, preview/reconfirmació #963, inserció dual en la matrícula UC107, prova WEB de confiança a la intenció i replays PAY, fraccionaments, conciliació manifest compartit i promoció selectiva de #978 sobre main actual. Pendent de **decisió**: prioritat TIPUS15 davant dels documentals; la fórmula ACUM ja és acordada. Pendents de **configuració i entorn**: DDL/triggers/permisos SELECT-INSERT, dades i índexs WEB, MySQL8/InnoDB dues sessions/rollback, idempotència, SMTP sandbox, Redsys i callbacks KO/duplicats, factures PDF/QR/XML, AEAT i E2E DEV/PRE. Cap activació de flags, FTP, merge, migració, deploy o factura.

Estats: documentat parcial i implementat per peces **EN BRANCA**, recorregut integrat **INCOMPLET**; proves de versions antigues parcials; en aquest complement PASS 19/19 PHP natiu, 7/7 lints i concordança de blobs; preflight V8 sintaxi PASS però tota la suite NO EXECUTADA; entorn NO VERIFICAT; NO DESPLEGAT.


## Nova evidència nativa i controls del preflight

També s'ha reconstruït el conjunt acotat, amb **blobs exactes GitHub**, de `sif/tests/Offline/Uc020cPercentageParityPropertyOfflineTest.php` (blob `2714b042452edb6bf1528f486d3f82988c26f21e`) i les classes `CourseTemporalPromotionProof`, `TemporalCourseSnapshotPolicy`, `SifException` descrites abans. Execució **PHP 8.4.24: 14.343/14.343 PASS**, un lint addicional PASS. És una prova unitària pura de cèntims i percentatges amb dades sintètiques, no un E2E. Amb la nova prova TIPUS_CALC=1/2: **14.362 comprovacions PHP PASS en aquests dos executors**, amb els seus SHA exactes; no sumar els tests històrics d'altres HEAD.

Inspecció V8 dels blobs actuals de `sif/scripts/preflight-uc020c-code-release.cjs` (`d1d467cb90853cf275174161f6d6bbb91a0a03d0`), workflow (`6dc1ace5da1fcb273b2e6f7159dc2dfe4b8e8478`) i test d'aïllament (`5b0f16fa2d3eae0e549906ba8f3b18b631318277`): **18/18 controls estructurals PASS**, inclosa compilació de sintaxi V8 de dos scripts i verificació de quatre noms de suite, comandaments workflow, triggers de fitxers i test de contracte. Aquesta comprovació **no equival a executar el preflight complet ni GitHub Actions**.

La coma absent en una entrada del preflight original era un error de sintaxi real i reproduïble per inspecció del text, corregit en aquest lot. Cap canvi fiscal, de preu, claim, schema o flag.


## Adaptador executable cap al contracte de claim UC-020d (#1052), sense substituir-lo

**Implementació publicada a #1089, en branca i no en main:** web/inc/CourseTemporalClaimedCouponQuote.php. Enllaça el resultat SERVER-side ja verificat de CourseRegistrationPromotionGuard::fromUnique() via CourseRegistrationPriceGuard (kind UNIQUE, acum exacte 1, id/codi, row_fingerprint, base_price_proof, base_price_id, base_price_cents, mode PERCENT/AMOUNT/FIXED, pct i net_cents del codi sol) amb la prova temporal original de CourseTemporalPromotionProof. Traducció estricta al format del motor CoursePromotionSequentialQuote: conserva el preu base i la primera reducció, comprova preu original i ID de tarifa, verifica el preu del codi en modalitat no acumulada contra el preu base i calcula la segona reducció sobre el net temporal. Exposa quote, coupon_row_fingerprint i base_tariff_proof.

**Límit de confiança**: això és una transformació pura de dades prèviament validades, sense consultar ni bloquejar la fila real, ni comprovar USED o VALID_NOW de nou; els flags que introdueix al contracte pur no representen cap lectura nova. **NO s'ha connectat al checkout ni al CAS**. Per autoritzar una alta, el front propietari #1052 ha de revalidar i consumir la **mateixa** identitat/fingerprint de fila sota FOR UPDATE i CAS en la transacció UC107, després invocar CourseTemporalStackedEvidence::freeze i CourseTemporalStackedSnapshotEnrollment::insertPair abans de COMMIT, assegurant que el total navegador/WEB/PAY és el mateix. El hash per si sol no autentica origen. Fins llavors CourseTemporalPromotionAccumulationPolicy continua denegant el checkout combinat. No s'ha creat un segon claim ni s'ha tocat el CourseRegistrationPromotionGuard de #1052.

**Proves publicades:** web/tests/uc020c_claimed_quote_bridge_offline_test.php, blob 37c81fe6a0aec363bd7718e379c941f1432e20e3; adapter 6e0ed0f4b737c53c1fb13e1f68a5e171acca102a. Executades contra fonts originals de producció de #978: **27/27 PASS PHP natiu 8.4.24**, lints dels dos fitxers PASS i coincidència exacta dels hashes git locals/GitHub. S'hi verifiquen PERCENT (72), AMOUNT (75), FIXED (70), doble prova immutable i lector pur SIF. Negatius: ACUM=0, codi de procedència MEETING, fonts sense fingerprints, ID o preu base diferents, percentatge mal calculat, mode no autoritzat, codis no canònics, net no cobrable i discrepància de prova temporal. No hi ha MySQL ni un claim real a aquestes proves.

**Automatització del test:** incorporat al preflight offline de #1089 i com a step a .github/workflows/uc020c-temporal-offline.yml, amb lints i path trigger per la classe. El workflow és font versionada; la CI real d'Actions no està acreditada com a executada. El manifest de desplegament ha d'incorporar aquesta classe WEB **quan realment tingui un consumidor executiu**, reconciliant additivament la versió owner #1060 i mai substituint-la anticipadament. La prova offline no requereix ni concedeix desplegament d'aquesta classe.

**Total executat en aquesta continuació:** 19 + 14.343 + 23 = **14.389 comprovacions PHP natives offline PASS**, dins de tres executors independents i amb fonts SHA fixes; no inclou ni pressuposa tests MySQL, Redsys, AEAT, E2E ni preflight complet.

### Revisió de fonts de l'adaptador (tall posterior)

Després d'afegir l'adaptador i el seu test al preflight i workflow: **23/23 controls estàtics PASS** sobre blobs exactes de GitHub, incloent V8 de preflight i aïllament, 5 suites PHP convocades en preflight/workflow, paths/lints, absència de consultes SQL dins l'adaptador, integritat de la referència hash, i ús de les classes reals WEB/SIF al test. SHA del preflight: `2edb2149dffa6191041e4c115405eeaddb15e8ce`; workflow: `7b21da10ab222464a475d84736e0ee787a82b51c`; adapter: `6e0ed0f4b737c53c1fb13e1f68a5e171acca102a`; test: `37c81fe6a0aec363bd7718e379c941f1432e20e3`. Aquesta és una revisió estructural de fonts i sintaxi, **no equival** a un CI verd ni a executar la suite completa.


## Continuació de codi: tiquet de transacció UC-107 i dues proves (17/10/2026)

**Fitxer nou** WEB `web/inc/CourseTemporalStackedClaimTicket.php` (Git blob `d852bfaab5f011ce444308c4df146e1944500cb2`) i **test nou** `web/tests/uc020c_claim_ticket_transaction_offline_test.php` (blob `fd21138b881cffbc01d8e7612b90c60f7d8be205`). PR complementària #1089, apilada sobre #978: **NO A MAIN**, sense invocació al POST real.

Aquest és un **adaptador d'ordenació**, no un nou motor de descomptes ni un segon CAS. El mètode `assertBeforeReservation($db)` delega la comprovació READ-ONLY d'les taules transaccionals del claim UC020d i les taules transaccionals UC020d i ambdós esquemes WEB a `CourseTemporalPromotionEnrollment::assertAvailable` i `CourseTemporalStackedSnapshotEnrollment::assertAvailable`, que l'owner UC107 ha de cridar **abans d'IDPAG i correu**. Les comprovacions d'índexs, transaccions i permisos reals segueixen pendents d'entorn.

Amb la transacció UC107 ja començada, `claim($db, $validatedUniquePromotion, $temporalProof, $confirmedFinalNet)` crida primer el calculador i compara el preu exacte, després **invoca exclusivament** `CourseRegistrationPromotionGuard::claimUnique($db, $validatedUniquePromotion)` de l'owner #1052 (fila bloquejada/validada i CAS). Si falla no es crea cap tiquet. El tiquet queda vinculat a **la mateixa instància mysqli** i al preu confirmat. Després que el writer UC107 inseresqui `inscripcions` amb aquest net, `insertPair($db, $idInsc, $idpag, $enrollmentNet)` crea el snapshot compost amb `CourseTemporalStackedEvidence::freeze` i delega **les dues escriptures immutables** a `CourseTemporalStackedSnapshotEnrollment::insertPair` de #978. `assertPairWritten()` ha de passar abans de `Uc107EnrollmentReceipt::complete` i del commit extern. Un tiquet no admet dos intents, encara que el primer hagi fallat: l'owner ha de fer rollback, no repetir la segona inserció o alliberar el codi amb un nou UPDATE.

L'ordre previst, només quan les altres PR propietàries reconciliïn els seus canvis, és:

`preflight schema → PriceGuard/quote i confirmació → UC107 mutex + beginTransaction → owner claimUnique FOR UPDATE/CAS → INSERT inscripcions amb net aprovat → insertPair(snapshot temporal + compost) → assertPairWritten → receipt UC107 → COMMIT`.

**Limitació conscient:** el tiquet PHP no pot demostrar tot sol que hi hagi una transacció MySQL activa, que el compte tingui GRANT correctes ni que una fila promocional mutable hagi estat revalidada per la base de dades; depèn del CAS real de #1052 i de la transacció UC107. No autentica un fingerprint extern, no obre ni tanca una transacció, no reserva IDPAG, no envia SMTP, no emet factures i no activa flags. **Encara NO s'ha connectat a `web/ajax/enviarInscripcio.php`**; el gate de `COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY` continua intacte perquè preview/PriceGuard #963 i claim #1052 encara no admeten l'alta dual real. No copiar el writer d'aquestes PR ni tornar a obrir escriptures fiscals legacy.

**Proves natives realment executades:** `php -n web/tests/uc020c_claim_ticket_transaction_offline_test.php` en PHP 8.4.24: **55/55 PASS** amb classes reals pures WEB/SIF, `mysqli`, claim i dues escriptures **simulats**. Prova tres modes 72/75/70, ordre de claim/alta/dos INSERT, connexió exacta, preflight de dues taules, absència de segon ús, preu reconfirmat, claim fallit, ID_INSC/IDPAG invàlids, absència de transacció simulada, error al segon INSERT i propagació a un rollback **simulat pel caller**. `php -n -l` dels dos fitxers PASS; tots dos blobs són idèntics al `git hash-object` local. **No és MySQL/InnoDB de dues sessions, ni demostra un rollback real de BD.**

La prova del tiquet queda inclosa tant al preflight (`php -n`) com al workflow offline de la PR #1089; GitHub Actions no acredita execució amb passos en aquesta continuació. Total de quatre executors PHP natius executats ara: **14.343 + 19 + 27 + 55 = 14.444 PASS**. Cap migració, flag, deploy, FTP, dades reals ni emissió fiscal.

## Revalidació amb nou HEAD del propietari #978 — conciliació sense merge (17/10/2026)

Durant aquesta continuació, #978 ha avançat de `4e12c5269980f487ced77c22a27c768768c73bb9` a `f56790d5cdfd714546105b45bc5055d719bd98a9` (5 commits nous). Incorpora `web/inc/CourseTemporalStackedCheckoutPlan.php` (blob `cd816ed99b21d870baa8595597a5751dc3e8ae1c`), la prova propietària `uc020c_stacked_checkout_plan_pure_test.php` (blob `8d7d7ca22f241bce3c6e0b31c1a0d22b2b6e125b`), canvis al manifest i 5 línies additives al workflow.

**Comparativa:** l'owner `CourseTemporalStackedCheckoutPlan::quote` accepta una fila del catàleg promocional ja validada i `freezeAfterClaim` emet la prova; el nostre `CourseTemporalClaimedCouponQuote` accepta el resultat comercial normalitzat `fromUnique` de #1052, no consulta el catàleg; `CourseTemporalStackedClaimTicket` només ordena el **claim CAS únic** i els dos INSERT dins de UC107. Són fronteres diferents. Cap servei crea un claim alternatiu. El preflight del nostre tiquet afegeix el guard de taules transaccionals d'UC020d al preflight dels dos snapshots.

**Prova de paritat PURE local:** sobre el blob exactament recuperat de la nova classe propietària (hash local Git igual a GitHub `cd816ed99b21d870baa8595597a5751dc3e8ae1c`), les crides a `quote` i `freezeAfterClaim` produeixen dades idèntiques a l'adaptador de #1089 i `CourseTemporalStackedEvidence` en els modes percentatge, import fix i preu final fix: **9/9 PASS**. Aquesta prova s'ha executat només sobre mètodes purs en un directori local; els dos fitxers de dependència de BD requerits per `require_once` s'han representat amb placeholders inerts. **No és prova d'InnoDB, de writer real ni un test versionat a CI.** No s'inclou en els 14.444 casos PHP natius principals.

**Workflow:** s'han incorporat **additivament les cinc línies** aportades al workflow per #978 (path, 2 lints i test del nou plan), mantenint els runners d'aquesta PR. No s'ha copiat el fitxer comercial o el manifest de l'owner a #1089. El merge-base segueix essent `4e12...`: a la reconsulta #1089 estava 5 commits per darrere i 32 per davant del nou HEAD propietari, per tant **cal conciliació selectiva abans de fusionar**, sense fer merge o rebase automàtic ni declarar que els nous fitxers de l'owner estiguin a la branca head de #1089. La composició de PR GitHub s'ha de provar quan els owners aturin la divergència.

**NO-GO real sense canvis:** el checkout acumulat no està connectat a la matrícula; #1052 i #963 conserven claim i price/preview; la verificació física de DB/SMTP/RedSys/SIF/AEAT està ajornada. Sense merge, DDL, flags o desplegament.

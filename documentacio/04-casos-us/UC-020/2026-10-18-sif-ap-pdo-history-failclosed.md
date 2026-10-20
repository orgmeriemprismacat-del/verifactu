# UC-020 — consolidació selectiva de consultes SIF Alumne PrisMa (18/10/2026)

**Tall de codi:** main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919. **Abast d'aquesta PR:** consultes PDO SIF d'historial/tarifa AP, paritat de la política AP amb SQL WEB, dues regressions offline i un workflow de proves aïllat. **Estat:** codi en branca DRAFT, no fusionat, NO-GO d'entorn. Cap merge, flags, migració, SMTP, cobrament, FTP, AEAT ni desplegament.

## Decisions i regla vigent

Lectures obligatòries: AGENTS.md, registre-decisions.md, PROTOCOL-DECISIONS-2026-10-11.md, DEC-UC020C-2026-10-17-02.md i DECISIONS-FRACCIONAMENT-2026-10-11.md. DEC-UC020-FALLBACK-2026-10-16-01 està incorporada a main per #1013: descompte sol·licitat denegat definitivament -> comprovar AP -> si no és elegible, tarifa ordinària. **Error tècnic o document pendent NO són una denegació comercial**. #1097 ja va integrar el codi UC020c/d, amb ACUM=1 sobre net, ACUM=0 substitutiu i prova fiscal separada; no reintroduir el criteri superat del llegat ni fusionar #978/#1052 en bloc. No s'aprova cap decisió fiscal nova aquí.

AP V2: pagament positiu d'una inscripció amb A_PAGAR positiu, curs regal o GENERAT=1; excloure inscripcions D/M. Una factura només emesa, no cobrada, no acredita AP. L'historial s'avalua amb document, exclusió de la mateixa matrícula i DATA_INSC congelada; el SIF conserva decisió, traça i import autoritatius. La tarifa històrica ha de ser única i quadrar amb A_PAGAR. Un resultat SQL correcte i buit continua sent un NO elegible real o conflicte de tarifa (409), segons frontera. En canvi, qualsevol false de PDO prepare, execute o fetchAll és indisponibilitat tècnica i es classifica **503**, no historial inexistent ni descompte denegat.

## Recorregut real inspeccionat i recuperació

1. WEB: web/js1619773569/mostrarInscripcions.min.js -> web/ajax/calcularPreu.php -> web/inc/buscarAlumneCarnetJove.php, buscarAlumneJornada.php o buscarAlumnePrisMa.php segons el cas; un fallback només segueix una denegació definitiva, no errors SOAP/SQL. La previsualització no és prova fiscal.
2. POST: web/ajax/enviarInscripcio.php invoca web/inc/CourseRegistrationPriceGuard.php i exigeix reconfirmació si canvia tipus o import abans de crear IDPAG, enviar correus o gravar la matrícula. Després hi intervenen UC106/107, claim promocional i integracions WEB/PAY; la seva propietat no és d'aquest lot.
3. PAY/SIF AP: sif/src/Service/PrismaStudentCourseCheckoutService.php obre circuit autoritatiu, llegeix historial amb sif/src/Repository/LegacyPrismaStudentHistoryRepository.php, aplica PrismaStudentDiscountPolicy, valida saldo/cobertura, bloqueig i idempotència i, només amb dret vàlid, crea operació comercial, discount_validation, traça operational_event i intenció Redsys. La consulta d'historial ocorre abans de la transacció SIF; el 503 no ha de generar aquests efectes.
4. El lector sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php reconstrueix preu històric amb preu/descomptes; la branca específica de denegació USOC rellegeix inscripcions i valida l'oferta congelada. Les tres consultes retornen 503 quan PDO indica fallada tècnica i preserven 409 si SQL ha funcionat i les files realment no existeixen, són ambigües o incoherents. Sense recalcular descomptes a partir de navegador.
5. Redsys/callback, pagament SIF, factura i línies amb prova congelada, documents PDF/QR, registre AEAT i notificacions són consumidors posteriors/dependències. **No** s'han exercitat ni alterat en aquesta PR. La recuperació d'error de consulta passa per reintentar el procés autoritzat després de restablir BD, sense crear una matrícula, claim o intenció compensatòria sobre un false. Les operacions ja confirmades es reconcilien pel ledger, mai recreant fiscalitat antiga. P05 documental de la INTRANET manté el gate canònic 503 i depèn d'UC019/UC116.

## Promoció selectiva i procedència dels fitxers

| Fitxer | Main d'origen (Git blob SHA) | Estat i acció |
| --- | --- | --- |
| sif/src/Repository/LegacyPrismaStudentHistoryRepository.php | 8df99cead0deba4b0dfdcf2df09ffed7135d8792 | ADAPTAT, nou b418a79e9117e2dc7e0f755541e42b98e5849788, comprovació strict de prepare/execute/fetchAll, mateixa SQL/parametres |
| sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php | 3c2cd55b51ec10d9c0f28a24c8900071e4d6b561 | ADAPTAT, nou 18dd3c3e41153f4d53a299e855728198eb19e596, comprovació a base, descompte i font denegació USOC |
| sif/src/Exception/SifException.php | 666b776e462322f5112b52908a178e9a026cc979 | JA CONSOLIDAT; reutilitzat SifException::unavailable(503), sense canvi |
| sif/src/Domain/PrismaStudentDiscountPolicy.php | 23919c1fef8d3241b7a12611864f878bbc67005c | ADAPTAT, nou a72aceebd29f68f9892ae95603147948897c6713: `GENERAT=1` estricte i `INSC_CURS=NULL` no elegible; versió V2 i resta d'ofertes intactes |
| sif/tests/run-uc020a-history-pdo-failclosed-offline.php | nou | TEST NOU amb 20 casos PDO sintètics; no SQL MySQL real |
| sif/tests/run-uc020a-policy-sql-parity-offline.php | nou | TEST NOU amb 29 casos de paritat de la regla de SQL WEB, PHP pur, sense BD |
| .github/workflows/uc020-ap-sif-offline.yml | nou | CI PROPOSADA: lints, dues regressions i classe Unit sense BD; Actions pendent |
| sif/tests/Unit/PrismaStudentDiscountPolicyTest.php | 317ec40cf5acc36f2a18ecdc3811e1538bba0c93 | ADAPTAT, nou d0dd9d199198f59dbd3e99d1c54e3d5649190209, dos mètodes per al runner general SIF |
| web/inc/buscarAlumnePrisMa.php; web/inc/buscarAlumneJornada.php | e4daa463f1afaba259fe459237a0429c7205d1c6; 56b0519073b469a1e5aab221fd8178f13d861a8e | PENDENTS DE PROMOCIÓ de la correcció pròpia #1156; NO TOCAR |
| web/ajax/calcularPreu.php; CourseRegistrationPriceGuard.php; web/js1619773569/mostrarInscripcions.min.js | 52702a7beecc9ce38b3e78281520047e7d711304; a93838b21c45f6adc4bb965477bf85d80811e935; compareu el fitxer WEB a main | JA ADAPTATS A MAIN; possibles deltes oberts #963/#1052, NO DUPLICAR |
| web/ajax/enviarInscripcio.php; fitxa/UML/README UC-020 | 1268f890a1018eb9e694fc6420eb4a186c57c9d9; veure #1137/#973 | JA CONSOLIDATS PARCIALMENT; PENDENTS DE RECONCILIAR AMB FRONTS PROPIS |

Contrast d'origen sobre el mateix commit: codi-drive/web-actual/inc/buscarAlumnePrisMa.php=6ee42e205412a3cc925f22a262ab527cf2558749; original/web/inc/buscarAlumnePrisMa.php=5f2639ba7f60ce243bd48b128cb3875410ee628f. Jornada a original i codi-drive comparteix SHA 2ee29171f4732864d910081f929bdaffd2bb2efc; el canònic main ja divergeix. El preview canònic també divergeix del codi-drive (fd75ef966e3e46aeb01c3976e94d4d0c8fbb4653) i d'original (8f532306a16cbaa97684c0286ba89afbfb0f9ab3). Diferent d'origen NO implica incorrecte. No existeix un SIF class homòleg a la ruta consultada codi-drive/pay-prisma-cat-canvis-verifactu/src/Repository/LegacyPrismaStudentHistoryRepository.php; no s'ha copiat cap arbre històric ni secrets.

## Regressió executable i evidència

Comandament: **php sif/tests/run-uc020a-history-pdo-failclosed-offline.php** (CLI PHP 8.4.24; subclasses de PDO i PDOStatement, sense connexió real).
- Baseline exacta main de les dues classes: **8 PASS / 12 FAIL**, exit 1: prepare retornant false causa Error; execute false es pot confondre amb absència de files/409; fetchAll false causa TypeError. Fallada reproduïda, no és prova que la BD real hagi fallat.
- Amb les dues classes corregides, fitxers PHP hash byte-a-byte igual als Git blobs a publicar: **20 PASS / 0 FAIL**, exit 0; **3/3 php -l PASS**. Inclou resultats vàlids, filtres de document/data/matrícula, 503 de prepare/execute/fetchAll a tres fronteres i 409 per manca real de tarifes.
- Hash del test executat: **5e9d119162acddef55002c984426249ee4c01081**. Dels fitxers de producció: **b418a79e9117e2dc7e0f755541e42b98e5849788** i **18dd3c3e41153f4d53a299e855728198eb19e596**.
- **NO EXECUTAT:** test MySQL real, transaccions de dues connexions, connexió WEB/SIF a hosting, tota la suite integrada SIF/WEB, CI del HEAD, HTTP, SOAP, SMTP, Redsys, PAY/SIF invoice, PDF/QR, AEAT, DEV/PRE/PROD. Les verificacions finals d'entorn es conserven expressament ajornades per a la fase conjunta. PASS offline no és GO.

## Altres fronts, defectes i límits sense duplicació

- #1156 DRAFT: hardening mysqli de WEB buscarAlumnePrisMa/Jornada, test propi de falsos retorns; aquesta PR SIF no hi competeix.
- #963 i #1052 DRAFT: preview WEB, PriceGuard, reconfirmació i claims. Comprovar al seu front el tractament HTTP 503 de les consultes WEB quan mysqli retorna false; no alterar aquí web/ajax/calcularPreu.php o PriceGuard.
- #973 DRAFT: expedient documental UC020b, projecció signada, Secretaria/WEB/PAY i notificacions neutres; no restaurar P05 ni tocar fitxers compartits. #1137 DRAFT: documentació/UML/índex de 020d; per això aquesta evidència va a un dossier nou, sense reescriure README dels altres fronts.
- #978/#967/#1052 i #1089 són fonts/complements; #1097 ja és la integració selectiva real de part de 020c/d. Revisar només deltes encara absents i conflictes semàntics, no copiar antics HEADs sobre main.
- #1060 propietari de PrismaStudentCourseCheckoutService.php (UC019); no modificar-lo ni substituir-lo amb aquest lot.
- Pendent d'entorn final conjunt: esquema i permisos de WEB/PAY, dades històriques i índexs, decisions fiscals pendents d'altres UC, flags OFF i contractes autoritzats, prova de reconfirmació i idempotència, Redsys/PDF/QR/AEAT i reconciliació de notificacions. No autoritza cap migració ni activació.


## Addenda de consolidació — paritat SQL WEB / política AP SIF (18/10/2026)

**Reconsulta main:** `ad46034fa540eb50013149d2db46b833623e7eac` (115 commits després del tall anterior). Els dos blobs originals dels lectors PDO no han canviat. `PrismaStudentDiscountPolicy.php` continuava a `23919c1fef8d3241b7a12611864f878bbc67005c`; no hi ha cap front propietari obert identificat que en modifiqui directament el fitxer. El canvi s'ha afegit a la PR #1162 existent, sense crear un altre candidat competidor ni reobrir #1097.

**Defecte reproduït sobre exactament el blob de main** (PHP 8.4.24, `git hash-object` verificat): el SQL llegat a `web/inc/buscarAlumnePrisMa.php` exigeix `GENERAT=1` i `UPPER(INSC CURS)!='D' AND !='M'`. Amb SQL, `INSC CURS=NULL` fa la condició UNKNOWN i NO passa el WHERE. En canvi, la política SIF original utilitzava `truthy()` (acceptava `GENERAT=2`, `-1`, `no`, `false`, etc.) i convertia `INSC_CURS=NULL` en cadena buida, acreditant un dret AP inexistent. També s'acceptava un resultat sense cap clau d'estat. **No s'ha canviat el significat aprovat de `ALUMNE_PRISMA_WEB_LEGACY_V2`**: se n'ha corregit la implementació per reproduir la condició SQL efectiva.

**Correcció selectiva:** `sif/src/Domain/PrismaStudentDiscountPolicy.php` blob nou `a72aceebd29f68f9892ae95603147948897c6713`. `generatedEqualsOne` només accepta 1 com a valor numèric (o booleà cert); no interpreta com a dret qualsevol valor no buit. Una columna SQL d'estat `NULL` o absent es descarta sense atorgar AP; s'admet la cadena buida no nul·la, que SQL original no exclou per `D/M`. Es conserven pagament parcial positiu, curs regal, filtre D/M, import i identificador d'evidència; una factura només emesa continua sense acreditar el dret. Les decisions del registre de 16–17/10 i #1097 no queden substituïdes.

**Prova nativa nova:** `php -n sif/tests/run-uc020a-policy-sql-parity-offline.php`, PHP 8.4.24, 29 escenaris amb dades sintètiques.
- Baseline exacta `main`: **20 PASS / 9 FAIL**, exit 1; errors reproduïts per `GENERAT` no equivalent a 1, estat NULL/absent i precedència d'alias.
- Amb la correcció: **29 PASS / 0 FAIL**, exit 0; `php -l` del codi i test **PASS**.
- Blobs del **mateix** fitxer PHP i test executats localment, contrastats amb Git: `a72aceebd29f68f9892ae95603147948897c6713` i `08bf90566743a43db30259cd03eb529a7ef5bae6`.
- Workflow nou `.github/workflows/uc020-ap-sif-offline.yml` **HEAD** blob `fbba3a407cbf3eb4c9c5f985d698b8f88278c5f7` programa lints, ambdues regressions i execució de la classe unitària sense MySQL, HMAC, SOAP, enviaments ni credencials. **SUPERADA PER** aquesta revisió la versió intermèdia del workflow `cbc5610315ecda085d1551b018c41af3e13e854e` sense unit class. Els dos nous mètodes del runner general SIF a `sif/tests/Unit/PrismaStudentDiscountPolicyTest.php` (`d0dd9d199198f59dbd3e99d1c54e3d5649190209`) comproven `GENERAT=1` i estat `NULL`/absent. **Prova nativa complementària executada localment en PHP 8.4.24: 9/9 PASS**, tota la classe unitària amb el codi de producció i l'`Assert.php` reals, blobs exactes `a72aceebd29f68f9892ae95603147948897c6713`, `d0dd9d199198f59dbd3e99d1c54e3d5649190209` i `d0d2e652fd7129cc9009d9fd1091e0ef1230721f`; `php -l` de la classe PASS. És un harness local sense BD, **no** l'execució de tota la suite MySQL.
- **NO EXECUTAT:** PHP amb MySQL real / `GENERAT` físic, suite íntegra SIF, Actions sobre el nou HEAD, WEB HTTP, Redsys, SIF factura, AEAT, PRE/PROD, E2E conjunt.

**Propietats conservades:** els lectors WEB mysqli pertanyen a #1156; `CourseRegistrationPriceGuard`/preview a #963 i #1052; UC020b documental a #973; UML/índex a #1137; `PrismaStudentCourseCheckoutService` a #1060. No s'han tocat. La paritat de la policy només corregeix el resultat intern de SIF quan rep una fila llegida, i no obre cap via fiscal ni desbloqueja P05. Si es revisen dades històriques atípiques en entorn real, distingir discrepàncies de qualitat de dades de decisions funcionals aprovades; cap normalització de registres s'ha executat.

**Traça del transport/error:** `sif/public/api/redsys/course-intent.php` (`main@ae658a01e82964281ab362dd01c89dd441b589c4`, blob `8e69e167f7a1c452c6b13c8667bc4d9889d587ce`) instància explícitament els dos lectors AP i la política en el servei, conserva el 503 de `SifException` en HTTP i retorna un codi genèric al client sense SQL ni detalls interns. **Només revisió estàtica** d'aquesta frontera: no s'ha executat HTTP.

**CI de la branca:** Actions `UC-020 AP SIF history and SQL parity offline` [run 39150794929](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39150794929), `head=fac79405e07e45380b687d06efcc7133978ca945`, `conclusion=failure`, job `ap-sif-pure` ID `117743847729` amb **`steps=[]`**. Igual patró als jobs SIF general i checks en aquest SHA. **NO EXECUTAT/NO VERIFICABLE a Actions**, no és prova PHP FAIL; conservar el PASS local separat.

**Dependència sense implementació competidora:** `sif/src/Service/PrismaStudentCourseCheckoutService.php` `main` blob `a13b4367e1ce4ac15c7ca38256e2b12e1e0ada48`, `#1060` blob `d8871388e88477fb67ade709b1cf09e71cafe353`, encara no comproven tots els `prepare/execute/fetchAll` a `assertNoUnsettledIntent()` i helpers `one/execute`. S'ha [comunicat al front propietari #1060](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060#issuecomment-6253100848) amb reproducció PDO sintètica requerida i gate de no crear intenció davant retorn fals. **No s'ha modificat aquest servei aquí**. La possibilitat de fals negatiu de conciliació prové de revisió estàtica; no s'afirma cobrament indegut reproduït.

**Estat:** política i recuperació PDO implementades únicament a la branca #1162; verificació parcial offline, **NO-GO** de l'UC-020 completa. Les proves conjuntes segueixen expressament ajornades.

**Conclusió local:** defectes de consulta PDO i paritat SQL/AP V2 corregits i provats offline en branca sense canviar les decisions de negoci. UC-020 global segueix **PARCIAL / NO-GO**, no certificada ni desplegada.

## Addenda de robustesa — PDO amb excepcions (18/10/2026)

**Nova baseline de lectura**: `main@2e896a69ed75921cf65d157b1264f8590341eec5`. Els lectors canònics PDO de main mantenen les versions anteriors a #1162, i la #1060 continua propietària del servei de checkout i conciliació. `AGENTS.md`, el registre de decisions i `DEC-UC020C-2026-10-17-02` s'han reconsultat; aquest lot no canvia cap regla de preu, descompte, facturació o dret documental.

La correcció de la primera versió de #1162 classificava `false` sota `PDO::ERRMODE_SILENT` com a **503**. Amb `PDO::ERRMODE_EXCEPTION`, `prepare/execute/fetchAll` poden llançar `PDOException`; el controlador d'intenció pot enviar 500 genèric, i el consumidor necessita reconèixer tots dos modes com a indisponibilitat tècnica, **mai** com a historial buit.

**Modificació additiva del mateix front SIF (sense tocar cap PR propietària):**

- `sif/src/Repository/LegacyPrismaStudentHistoryRepository.php`: bloc `try` al voltant de la lectura i `catch (PDOException)` que produeix `SifException::unavailable(503)`. SQL, filtre `DNI`, `ID` exclosa i instant històric inalterats.
- `sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php`: mateix tractament a les consultes de tarifa base, tarifa AP i expedient de denegació USOC; consulta correcta amb zero files segueix sent conflicte 409 quan correspongui. El `catch` és només PDO: no intercepta ni altera els conflictes de negoci `SifException`.
- `sif/tests/run-uc020a-history-pdo-failclosed-offline.php`: ampliació de 20 a **32 escenaris definits** (12 de `PDOException` sintètica a `prepare/execute/fetchAll` en quatre punts), sense BD ni xarxa. La mateixa suite es manté al workflow offline ja publicat.
- La projecció HTTP `/api/redsys/course-intent.php` emet l'estat 503 sense exposar SQL intern; comprovació estàtica. Cal provar HTTP real en fase conjunta, no inventar execució.
- **No implementat en aquest lot:** `PrismaStudentCourseCheckoutService::assertNoUnsettledIntent/one/execute`; fitxer propietat #1060, defecte i prova documentats a [#1060](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060#issuecomment-6253100848).

**Evidència:** validació del diff i dels blobs GitHub quan es publiqui el nou commit; els resultats anteriors 20/20 i 29/29 conserven els seus SHA i **no acrediten automàticament** la nova ampliació de 32 proves. Executar `php sif/tests/run-uc020a-history-pdo-failclosed-offline.php` i `php -l` sobre el HEAD final quan hi hagi un checkout local o runner funcional. MySQL/HTTP/SOAP/Redsys/PDF/AEAT/DEV/PRE romanen NO EXECUTATS i expressament ajornats.

**Estat d'aquest lot:** correcció de codi preparada per PR, **NO-GO operatiu**; no merge ni configuració.

## Tancament de la verificació offline d'aquest lot (18/10/2026)

**SUPERADA PER aquest tall** l'afirmació de l'addenda anterior que els 12 casos nous de PDOException estaven només preparats sense execució. S'ha publicat una **segona prova exacta i independent** `sif/tests/run-uc020a-pdo-modes-offline.php` (blob `1fa4b48fa5f82a3b8a0c157304b79826b086959d`) i executat contra els blobs de producció del HEAD (`7b6c74447d21c9277f27c229567c216c8764ee33` i `5a4fe6ad7cbd590bc73a72d1588b8fe683495047`): **32/32 PASS**. En paral·lel, el test versionat de paritat de policy `08bf90566743a43db30259cd03eb529a7ef5bae6` executat nativament: **29/29 PASS**. Lints PHP de fonts i runners PASS. No s'ha reexecutat nativament el runner preexistent ampliat a 32 casos i no se li trasllada el PASS del nou runner.

[Evidència amb SHA, comandes, manifest, resultats i límits](../../05-proves-i-evidencies/UC-020/2026-10-18-ap-sif-pdo-modes-execucio-offline.md). El manifest `sif/config/pay-domain-deployment.json` de main conté exactament una vegada els set paths crítics del circuit AP, amb endpoint `/api/redsys/course-intent.php`; PASS de revisió estàtica, no de desplegament.

**LÍMIT:** una comprovació offline de lectors no valida ni substitueix MySQL real, HTTP/Carnet Jove, concurrència Redsys/SIF, PDF/QR/AEAT o DEV/PRE; les dependències #1156/#963/#1052/#973/#1060 es mantenen en propietat i pendents segons els seus estats reals. Cap merge, FTP, DDL, flag ni notificació real.


## Persistència de `discount_validation` — correcció additiva (18/10/2026)

Durant el seguiment de l'UC-020 s'ha reproduït un **segon error directe de la ruta AP** sota `PDO::ERRMODE_SILENT` al repositori SIF comercial: les lectures idempotents i l'`INSERT` de `sif/src/Repository/DiscountValidationRepository.php` podien interpretar `execute=false` com una fila absent o retornar un resultat d'alta no persistida. La correcció exigeix els resultats de PDO i normalitza `PDOException` a 503; conserva SQL, claus, 16 bindings i `FOR UPDATE`. Aquesta peça no estava en els deltes dels fronts #963/#973/#978/#967/#1052/#1060/#1089/#1137/#1156 contrastats.

**Origen main** `3d542df687dd55359582a85f4c74cc24624bba8f`; **nou blob preparat** `eff5f15d9e105df873b32e1cb81e3869768b4d56`. **Regressió nativa executada** amb `SifException.php` real i doble PDO: **8 PASS / 16 FAIL** en origen (exit 1), **24/24 PASS** amb el fix (exit 0), PHP 8.4.24, blobs exactes; el codi i la prova passen `php -l`. [Evidència i matriu de proves](../../05-proves-i-evidencies/UC-020/2026-10-18-discount-validation-pdo-offline.md).

El canvi no substitueix el servei propietari de #1060 ni prova operacions de BD reals. El workflow offline de #1162 executa la prova nova; cal verificar-ne els passos abans de marcar CI PASS. Altres repositoris comercials compartits requereixen auditories pròpies abans de tocar-los, per evitar canvis competidors en altres UC. La UC-020 continua PARCIAL/NO-GO.


## Addenda SQLSTATE PDO a la validació AP (18/10/2026)

**SUPERADA PARCIALMENT** la cobertura anterior que tractava `errorCode() === null` com a consulta correcta sense files i rebutjava `02000`. El repositori `DiscountValidationRepository.php` s'ha ajustat al mateix contracte `00000/02000` emprat pel lector comercial compartit; la resta d'estats i l'errorCode desconegut són **503**, mai nova operació assumida segura. Blobs corregits i proves: [evidència nativa SQLSTATE, 20/20 PASS](../../05-proves-i-evidencies/UC-020/2026-10-18-discount-sqlstate-20-pass.md). La regressió completa existent de 24 comprovacions continua PASS. No s'han tocat el checkout propietari #1060, WEB ni SIF factura; els E2E i MySQL romanen ajornats.


## Tall postreproducció SQLSTATE — 18/10/2026

La correcció final del lector `discount_validation` és `137fa459d1b941d248175d4ac183ea6815fef3b0` (PR #1162, commit `b462e7c24ec22161f054025d50c77aa7469bda59`). **SUPERADA PARCIALMENT** la versió intermèdia `eff5f15d...` quant a l'acceptació de `02000` com a absència legítima i el rebuig de SQLSTATE `null` com a indeterminat. La prova específica reprodueix quatre fallades originals (16/20 PASS), ara **20/20 PASS**; també es reexecuten els tests dels repositoris comercials (110/110) i de validació (24/24). Dossier d'evidències: [SQLSTATE i estat CI](../../05-proves-i-evidencies/UC-020/2026-10-18-discount-sqlstate-20-pass.md). Ni el codi ni la prova han estat desplegats ni fusionats; falta l'orquestració propietària #1060 i les verificacions d'entorn ajornades.


## Addenda 20/10/2026 — identificadors `ID_PREU` desbordats en reconstrucció històrica

**Correcció tècnica additiva a #1162, encara NO INTEGRADA A `main`.** El mètode `LegacyPrismaStudentPriceSnapshotResolver::positiveInt()` anterior acceptava decimals textuals superiors a `PHP_INT_MAX` després de convertir-los a `(int)`, saturant-los a un ID diferent. La ruta especial USOC denegada també feia el cast independent. Ara la comparació dels dígits canònics amb `PHP_INT_MAX` es fa abans de consultar; **422 abans de qualsevol SQL** a les dues rutes, amb mateixa política de preu, instant històric i fiscalitat. L'ID `0005` vàlid continua significant tarifa 5.

**SHA origen en aquesta PR:** `5a4fe6ad7cbd590bc73a72d1588b8fe683495047`; **SHA corregit:** `2eda2cef8e9e93d2de567f2accf1e2140abb29f1`. **Prova sobre la classe sencera byte-idèntica**, runner `6d198f6880269ec91d3975798ad36cbe1d9c85cd`, PHP CLI 8.4.24: baseline **16 PASS / 6 FAIL**, corregit **22/22 PASS**, `php -l` 3/3 PASS. [Dossier](2026-10-20-historical-tariff-id-bounds.md) i [matriu amb fonts i límits](../../05-proves-i-evidencies/UC-020/2026-10-20-ap-price-id-boundary-22-pass.md). No s'atribueix al test una execució MySQL ni el flux de factura. Cap merge, DDL, flags ni deploy.

**SUPERADA PARCIALMENT** la revisió que considerava suficient comprovar només `ctype_digit` i `(int)>0`; es mantenen les decisions de negoci i els altres tests PDO i promocions.

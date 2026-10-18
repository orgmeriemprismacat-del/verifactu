# UC-020 — auditoria i consolidació de l'historial AP/Jornada (18/10/2026)

**Actualització de codi i proves (18/10/2026):** 114/114 PASS PHP 8.4.24 amb els dos lectors de la mateixa branca executats i comparats per SHA: AP `72f2ddb5686634431c126a3218ee30dbc771d0e8`, Jornada `6720e1ca5ea1ad96d13cc1ee58ec7466ede4e6cc`, test `1b92a2197e0e7c636253eb8d7f537da17d890bad`. Els 40 asserts nous proven també el comportament de `mysqli_sql_exception` en prepare/bind/execute/store; els 74 previs es conserven com a tall anterior **SUPERAT PARCIALMENT** en cobertura, no com a FAIL. El `finally` tanca statements preparats; el `catch` preserva la causa internament però emet el codi propi i estable 503. DDL, HTTP, MySQL real, flags i desplegament NO executats.

**Actualització de dependència:** la [PR #996](https://github.com/orgmeriemprismacat-del/verifactu/pull/996) consta ara **CLOSED / NOT MERGED** (comprovat el 18/10); la protecció UC-116 de cobrament no es pot donar per integrada per aquesta PR. Conservar-la com a procedència pendent de reconciliació del front propietari; no aplicar-la dins #1156.

**Baseline auditat:** main@f6bb6fc926494f4ce4bb77bff9c37a749f186116. **Branca de publicació:** nascuda de main@b1b9acfac895a47557c546e4523c90d322a1cde6, amb els dos fitxers PHP d'origen comprovats byte a byte. **Abast:** UC-020 Alumne PrisMa, UC-020a Jornada/Carnet Jove i les dependències necessàries per comprendre denegació, alta WEB, pagament i prova fiscal. No constitueix una reauditoria ni certificació completa de les UC adjacents.

**Governança consultada:** AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef; registre de decisions, protocol de 11/10, regla de fallback de 16/10, DEC-UC020C-2026-10-17-02 i dossiers UC-020; README de WEB, SIF i Intranet; PR #112, #129, #655, #818, #1004, #1013, #1097, #963, #973, #978, #996, #1052, #1089 i #1137. Estats verificats al servei GitHub, sense deduir integració de cap branca oberta.

## Recorregut inspeccionat, errors i recuperació

1. **Selecció/preview WEB.** El formulari i `web/js1619773569/mostrarInscripcions.min.js` invoquen `web/ajax/calcularPreu.php`, que llegeix `preu` i `descomptes`. El tipus 1 comprova historial AP amb `buscarAlumnePrisMa.php`: inscripció anterior pagada, regal o `GENERAT=1`, excloent D/M. El tipus 3 usa `buscarAlumneJornada.php`: mateix document i patró de curs, historial abonat/regal, excloent D. TIPUS 15 manté l'exclusió dels cinc checks documentals, no és el percentatge 15.
2. **Fallback aprovat.** Carnet Jove denegat explícitament → consulta AP → tarifa ordinària únicament si AP també és inelegible. Una fallada SOAP, manca de configuració, document pendent o error SQL NO equivalen a denegació. El servidor `CourseRegistrationPriceGuard::validate` aplica la mateixa política de denegació de Carnet Jove i Jornada; canvi de tipus: `COURSE_DISCOUNT_CHANGED_RECONFIRM`; canvi d'import: `COURSE_PRICE_CHANGED_RECONFIRM`. Cap import del navegador és autoritat fiscal.
3. **Alta WEB i recuperació.** `web/ajax/enviarInscripcio.php` conserva el mutex/rebut idempotent UC-107, preflight de tarifa abans de reservar IDPAG i enviar comunicacions, locks de curs/preu i transacció amb `INSERT inscripcions`. Claim de cupó i snapshots es confirmen a la mateixa transacció o es reverteixen. Reserva IDPAG i correus previs al COMMIT no es desfan amb ROLLBACK: els seus reintents es regeixen per UC-106/107 i no autoritzen un segon cobrament.
4. **Promocions 020c/d.** Temporals TIPUS 11..99; UNIQUE `ACUM=1` aplica el codi al net previ (100→80→72), amb dos snapshots immutables WEB; `ACUM=0` aplica el codi a la tarifa base i substitueix el descompte previ (100→90), amb reconfirmació i una sola prova. `promocions.USED` s'actualitza amb lock/CAS dins de l'alta i no s'allibera automàticament per Redsys KO. `trobades` MEETING és un cas diferent. PAY/SIF llegeix prova WEB per matrícula/IDPAG, valida reduccions i separa línies fiscals/fraccions sense confiar en el POST.
5. **Cobrament i saldo.** La política SIF d'AP i l'operació comercial ja consten a `PrismaStudentCourseCheckoutService`. Cobrament, Redsys i factura pertanyen a serveis posteriors que han de verificar fons i idempotència. `CourseLegacyPaymentSyncService.php` de main ja exigeix lectura SIF fresca, mutex SIF i bloqueig WEB abans de projectar saldo de `payment_transaction` cap a `inscripcions.PAGAMENT`. La projecció no emet una factura nova ni ressuscita el callback antic.
6. **Resolució intranet.** `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` a main té accés restringit a DEV amb habilitació expressa, POST, sessió/rol/CSRF, `requestId`, decisió SIF `COMMITTED` i errors de reconciliació `REVIEW_REQUIRED`; no fa l'escriptura/SMTP legacy directa. L'expedient documental UC-020b complet continua en #973 DRAFT i el gate de pagament UC-116 de #996 encara és un front diferent.

**Defecte reproduït i corregit aquí:** els dos lectors d'historial confonien `execute()` / `store_result()` falsos amb resultat buit si MySQLi retornava errors sense excepció; `prepare()` o `bind_param()` fallits tampoc tenien tractament estable. Es comproven ara els quatre retorns, es llança `COURSE_AP_HISTORY_QUERY_FAILED` o `COURSE_JORNADA_HISTORY_QUERY_FAILED` (codi 503) i es tanca qualsevol statement preparat amb `finally`. SQL, elegibilitat, preu i estats de matrícula no s'han modificat. El fallback mai no pot concedir tarifa ordinària interpretant un error SQL com una denegació legítima.

## Fitxers i procedència, SHA de blob (Git)

| Fitxer canònic | Main revisat | codi-drive / original | Estat |
|---|---|---|---|
| `web/inc/buscarAlumnePrisMa.php` | `e4daa463` | `6ee42e20` / `5f2639ba` | **Adaptat en aquesta PR**, error SQL fail-closed; política AP moderna preservada |
| `web/inc/buscarAlumneJornada.php` | `56b05190` | `2ee29171` / `2ee29171` | **Adaptat en aquesta PR**, retorns comprovats, `num_rows` com a propietat |
| `web/ajax/calcularPreu.php` | `52702a7b` | `fd75ef96` / `8f532306` | **Ja consolidat i adaptat**; compartit amb #963, no sobreescrit |
| `web/inc/buscarAlumneCarnetJove.php` | `f74ba247` | `e83205b7` / `e83205b7` | **Ja consolidat i adaptat**: SOAP segur, valors estrictes |
| `web/ajax/enviarInscripcio.php` | `1268f890` | `8bbb14c7` / `2c730d91` | **Ja consolidat i adaptat**: UC-106/107/019 i #1097 |
| `web/js1619773569/mostrarInscripcions.min.js` | `3307e296` | `b425a4bf` / `73368bf3` | **Ja consolidat i adaptat**, concurrència AJAX i imports |
| `web/inc/CourseRegistrationPriceGuard.php` | `a93838b2` | nova font canònica | **Ja consolidat**, defecte compartit pendent #1052 |
| `web/inc/CourseRegistrationPromotionGuard.php` | `dafb92f3` | nova font canònica | **Ja consolidat**, ACUM/CAS; flags OFF |
| `web/inc/CoursePromotionSequentialQuote.php` | `f6741fee` | nova font canònica | **Ja consolidat** per #1097 |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `dc336e97` | `a8ff0df3` / `69258e60` | **Substituït** el mutador legacy, no reintroduir-lo |
| `intranet/js/alumnes-validar-descomptes.js` | `42e4823e` | `dce06c04` / — | **Adaptat a main**, no reposar el JS antic |
| `sif/src/Service/PrismaStudentCourseCheckoutService.php` | `a13b4367` | nucli SIF | **Ja consolidat** a main |
| `sif/src/Service/CourseLegacyPaymentSyncService.php` | `496bb255` | nucli SIF | **Ja consolidat**: mutex i saldo SIF rellegit |
| Projecció documental completa UC-020b | no integrada | #973 HEAD `800de420` | **Pendent promoció per altre front**, sense duplicació |
| Paritat diferencial ACUM modalitats fixes | parcial a main | #1089 HEAD `9d103fb6` | **Pendent de promoció del front propietari** |

**No confondre diferència amb l'origen i defecte:** els originals conserven una via antiga d'elegibilitat i mutacions obsoletes. `original/` i `codi-drive/` no es modifiquen ni es converteixen en runtime. Es mantenen les millores recents de main i els anteriors documents històrics.

**Side effect d'error del preview a revalidar:** quan una excepció no és de Carnet Jove, `calcularPreu.php` acaba cridant `missatgeError(...)` (`web/inc/missatgesError.php@c669d678`). Aquest helper legacy construeix HTML, **envia correu al suport i escriu fitxer de log** dins d'un error AJAX, mentre que el `catch` no assigna HTTP 503 en aquest camí. Cal que el propietari #963 qualifiqui la resposta HTTP, el fall-back del navegador i els efectes SMTP/log sota reintents. **NO s'ha executat SMTP en aquesta auditoria**; no assumir que el codi nou és un avís transaccional ni que el ROLLBACK pot revertir correus.

## Altres fronts: defectes i dependències sense implementar-los dues vegades

- **#963 / `web/ajax/calcularPreu.php`:** el `catch` distingeix explícitament errors SOAP/Carnet Jove, però encara no mapatge específic dels nous errors d'historial a HTTP 503. Test pendent: statement que retorna `false` → HTTP no satisfactori i cap preu ordinari habilitat al JS. La comprovació del nou helper no és prova HTTP.
- **#1052 / `web/inc/CourseRegistrationPriceGuard.php`:** `assertEntitlement` comprova `prepare`, però no comprova els booleans de `execute`/`store_result` de l'historial. Amb MySQLi configurat per retornar `false` això podria semblar `COURSE_DISCOUNT_NOT_ELIGIBLE`. Cal afegir prova de rebuig i evitar fallback, preservant el preu i la revalidació UC107. No crear un guard alternatiu.
- **#973:** flux documental sensible (intake, consentiment, pricing WEB/SIF, recuperació) encara DRAFT, no main. **#996:** antic candidat de bloqueig de cobrament documental ara TANCAT SENSE MERGE (HEAD `ad00255b382b47468746385e26e1f59923e79ceb`); implementació no acreditada a main, reconciliació pendent del front UC-116. **#1137:** fitxa/UML/índex UC020d, fitxers no tocats. **#1089:** proves de paritat d'import fix i preu fix, sense atribució a main.

## Proves i estats independents

- **FAIL reproduït al baseline:** mateix test sobre els dos blobs exactes de main (AP `e4daa463f1afaba259fe459237a0429c7205d1c6` i Jornada `56b0519073b469a1e5aab221fd8178f13d861a8e`): error `UC020_HISTORY_FAIL: ap/prepare: error is explicit and retryable`, exit 255.
- **PASS local 74/74:** PHP 8.4.24, `php -n web/tests/uc020a_history_lookup_failclosed_offline_test.php` executant els dos fitxers de producció adaptats amb dobles de statement. 0/1/2 files, SQL/bindings, errors prepare/bind/execute/store i tancament garantit. **3/3 lints PHP PASS**. [Evidència offline](../../05-proves-i-evidencies/UC-020/2026-10-18-historial-ap-jornada-offline.md).
- **PASS revisió estàtica** de SHAs, PR, docs i frontera; no substitueix suites del checkout complet.
- **NO EXECUTAT / ajornat:** tot el conjunt PHP/JS, MySQL 8 real i concurrència, SOAP extern, HTTP navegador/CSRF, SMTP, SIF/PAY, Redsys sandbox/replay, DDL/grants, factures/PDF/QR/AEAT, E2E DEV/PRE i activació de flags. GitHub Actions no es declara PASS. No s'ha fet merge, deploy, FTP, migració ni activació.

**Lliurament segregat:** les integracions #112/#129, #818/#1004, #1013, #655 i #1097 preexisteixen a main; aquesta PR només adapta dos helpers i aporta test + dossier + evidència. La UC-020 global **NO es declara acabada**. Els apartats històrics que proposaven mutadors de cupons després del callback estan **SUPERATS PER #1097**, però la validació fiscal i el P05 continuen pendents. Els índexs `UC-020/README.md` i `documentacio/README.md` són propietat de #973/#1137 i no s'editen concurrentment.

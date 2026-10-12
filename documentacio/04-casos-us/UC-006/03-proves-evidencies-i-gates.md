# UC-006 — Registre de proves, evidències i gates d'integració

> **Nota 12/10/2026:** l'avís següent recupera una revalidació històrica de #656. #655 ja consta fusionada; consultar els estats actuals abans de reutilitzar els pendents del tall antic. No acredita E2E ni desplegament.

> **AVÍS DE VIGÈNCIA (11/10/2026):** Aquest document descriu una baseline històrica i conserva les troballes de la data del seu títol. Les frases «l'executor econòmic no existeix a main», «`ECONOMIC_PENDING`/acció `economic_complete` només #217», «migracions només PR» i les corresponents etiquetes `ACTUAL/FINAL` **han quedat superades** per codi present a `main@2dcee01273b6525941218bbf787ad373ee3d2eb1`. Abans de concloure sobre UC-006, llegir la [revalidació del HEAD de l'11/10](07-revalidacio-baseline-main-2026-10-11.md). Implementat a main no vol dir provat, verificat ni desplegat. L'auditoria històrica es conserva íntegra.

**Tall estàtic:** `main@6912af0207c4125d2244aacb022a9bba4e628d25` · PR #217 `92c232a06dbc3f8ca504b4afbc281e79dd043251`. No convertir presència de tests en proves superades.

## 1. Evidència observada (NO és un test funcional superat)

| ID | Font exacta | Fet observat | Interpretació |
|---|---|---|---|
| E-006-01 | GitHub Actions [run 37808891351](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37808891351) del commit #217 | Workflow `UC-006 SIF economic flow checks`: `completed/failure`; job `uc006-tests`: `completed/failure`; resposta de GitHub sense detalls de passos | CI **no verificada**; no concloure que els tests PHP hagin fallat |
| E-006-02 | `.github/workflows/uc006-sif-checks.yml` a main, blob `b16c1c8aea6c9b93b1580d5eff3643293c776150` | workflow configurat per MySQL 8.4 + PHP 8.4, lint i `php sif/tests/run-uc006-tests.php`; filtres de documentació vells | Configuració present; execució no acreditada |
| E-006-03 | `sif/tests/run-uc006-tests.php` main blob `8ff5383cb2e3cfa73ae3ae26ca161038a3bde845` | runner carrega suites de fons per inscripció, transfer, refund, saldo, compensació; exigeix MySQL i bloqueig exclusiu de BD | **Tests definits**, no resultat |
| E-006-04 | Comparació main↔#217 | branca #217 afegeix `CourseChangeEconomicExecutionServiceTest` funcional indirecte dins `CourseChangeCommandServiceTest`, tests de binding destí i boundary legacy, i amplia runner | Tests candidats no substitueixen E2E |
| E-006-05 | GitHub directament (lectura original/main/#217) | Diferència real dels blobs i rutes de codi, amb línies a auditoria | Evidència **estàtica**, no de comportament runtime |
| E-006-06 | Entorn `sif_test`, `sif_pre`, producció | Cap execució ni manifest desplegat verificat en aquesta auditoria | **NO VERIFICAT** |

No s'ha executat cap ordre PHP/SQL, cap navegador, cap càrrega de dades ni cap deploy. No hi ha capturats logs privats, captures, intents Redsys o credencials.

## 2. Matriu de proves d'acceptació pendents

| ID | Prova concreta | Dades i assert obligatori | On executar | Estat |
|---|---|---|---|---|
| T006-01 | Sintaxi PHP, estils/JS, verificació Mermaid | `php -l` per paths UC-006 i dependències + lint JS + render UML | checkout de branca reconciliada | PENDENT |
| T006-02 | Suite unitària i integració SIF | `php sif/tests/run-uc006-tests.php`; anotar passed/failed, durada i SHA | MySQL aïllat, BD de proves | PENDENT |
| T006-03 | Migracions en ordre #217 | aplicar `2026_10_04_000034`, `2026_10_08_000001..000003` i prerequisits sense errors DDL/FK, proves de snapshot, no perdre cap fila | MySQL 8.4 disposable | PENDENT |
| T006-04 | Idempotència baixa | dues confirmacions `request_id` igual → mateix fet, zero moviment duplicat; actor diferent → 403 | API/BD integració | PENDENT |
| T006-05 | Cap dret duplicat | dues sessions transfer/refund/saldo sobre el mateix fons; mai total consumit > atribució real; lock DB i rollback | MySQL dues sessions | PENDENT |
| T006-06 | `RETURN` Redsys sense verificació externa | `refund_confirmed` sol no permet registrar refund de Redsys no contrastat; queda PENDING/REVIEW | integració amb proveïdor de prova | BLOQUEJANT |
| T006-07 | `RETURN` transferència/manual | banc si transferència, referència/data i confirmació; evitar duplicació entre canals per mateixa referència | integració | PENDENT |
| T006-08 | `CREDIT` i `COMPENSATE` | titular fiscal, saldo disponible, destí diferent, duplicat/replay, parcial i rollback | integració | PENDENT |
| T006-09 | Canvi de curs amb factura i efecte fiscal | `FISCAL_PENDING` no permet curs acadèmic; productora UC-074 + evidència rectificativa UC-005 abans de diners/Moodle | integració/PRE | BLOQUEJANT |
| T006-10 | Canvi de curs amb fons | preview; `ECONOMIC_PENDING`; reserva inactiva; executor amb `PLANNED→COMMITTED`; origen disponible = 0; després academic | integració/PRE | BLOQUEJANT |
| T006-11 | Canvi amb factura compartida/ledger insuficient | resposta fail-closed REVIEW, cap sortida econòmica, cap canvi Moodle | integració/PRE | PENDENT |
| T006-12 | Error després commit SIF abans Moodle | `ACADEMIC_PENDING`, reintentar amb mateix `UUID_EVENT`; cap doble refund/transfer/saldo, destí immutable | E2E PRE | BLOQUEJANT |
| T006-13 | Actor/rol/CSRF/HMAC/same-origin | GET → 405; absència sessió 401; sense rol 403; token invalid 403; HMAC/replay refusats; cap escrit | API + intranet | PENDENT |
| T006-14 | Regressions UC-013 / UC-016 / UC-005 | patches compatibles de `Intranet.php`, endpoint canvi, `EnrollmentFundMovementRepository`, `sif/config/sif.php`; USOC i GRUP no perden garanties | suite combinada main + PR candidates | BLOQUEJANT |
| T006-15 | Feature flags + assets carregats | `SIF_COURSE_CHANGE_UI_ENABLED`, `SIF_ENROLLMENT_CANCELLATION_UI_ENABLED`, `SIF_COURSE_CHANGE_ORCHESTRATOR_ENABLED` i scripts exactes disponibles | PRE, captura shell i network | PENDENT |
| T006-16 | Codi original versus candidata definitiva `intranet/` | inventari includes/autoload/assets/config i `diff` per fitxer; cap còpia innecessària; proves d'entrada AJAX | checkout + navegador PRE | PENDENT |
| T006-17 | Canals fora baixa/canvi | pantalla `A TORNAR`, UC-028/029/029a: auditoria del consumidor i prova que no bypassa ledger | PRE | PENDENT |
| T006-18 | Manifest de producció | SHA desplegat, hash de fitxers PHP/JS, flags, BD/migracions, data, pla de rollback | després d'autorització externa; **sense desplegar** aquí | NO VERIFICAT |

### Ampliació del 09/10/2026 — 32 escenaris cumulatius

Els casos T006-19…T006-30 figuren a `04-p1-vinculacio-factura-desti.md` i `05-pantalla-factures-a-tornar-legacy.md`; inclouen el writer `Intranet::anularFactura`, flag SIF i prova de fallada parcial. S'hi incorporen els següents sense modificar ni renumerar els 18 escenaris originals:

| ID | Prova concreta | Assert obligatori | On executar | Estat |
|---|---|---|---|---|
| T006-31 | Evidència fiscal persistent del binder | Sense efecte, `STATUS=PENDING` o `UUID_FACTURA_REEMESA` diferent → 409 sense `fact_rels` nou. Amb `VERIFIED`+UUID exacte → relació i reús. No existeix cap bool de caller per saltar comprovació. | Suite MySQL UC-006 (PR #312) | DEFINIDA, NO EXECUTADA |
| T006-32 | Compensació simultània i rollback | Dos `completeEconomic` del mateix event i factura: una única relació `fact_rels`, un únic consum de saldo, mateixa resposta recuperable, sense lligams a factures alienes després d'una excepció intermèdia | MySQL 8.4 amb dues sessions + PRE | DEFINIDA, NO EXECUTADA |

**Evidència actual:** PR #303 fusionada només com a documentació. La PR #312 continua apilada i DRAFT (diff net 2 fitxers), sense execució acreditada. La matriu **no** marca cap prova nova com a passada.

### Ampliació 09/10/2026 · handshake de reserva destí (PR #361)

Les proves **T006-33…T006-38** es defineixen íntegrament a [06-reserva-desti-pre-commit-economic.md](06-reserva-desti-pre-commit-economic.md). Resum: cap economia sense target SIF reservat, reassignació de target prohibida, comprovació dels camps legacy i indicador d'inactivitat, tancament acadèmic sense economia també protegit, exclusió de dos events sobre un mateix target, i recuperació després de fallada o retards de xarxa entre BD web/SIF/Moodle. La suite candidat inclou nous mètodes `CourseChangeCommandServiceTest` i verificació estàtica del flux legacy, però **cap execució MySQL/CI/E2E acreditada**.

**Registre cumulatiu:** 38 escenaris numerats T006-01…T006-38 (18 a la matriu original + 12 als dos fitxers P1/P03 + 2 al catàleg de binding fiscal + 6 a la reserva de destí). És catàleg de proves, no 38 passes. `main` només incorpora documentació; la funcionalitat resta en #217 + #312 + #361, totes tres DRAFT i sense merge.

### Ampliació 09/10/2026 · Factura llegat de la reserva acadèmica

| ID | Prova concreta | Resultat esperat / prova obligatòria | Entorn | Estat |
|---|---|---|---|---|
| **T006-39** | Reserva SIF no hereta `FACTURA_RELACIONADA` de la inscripció origen | `realitzarCanviCurs_modalCanviCurs(sifManaged=true,sifPrepareOnly=true)` ha de crear destí inactiu amb pagament inicial zero i `FACTURA_RELACIONADA=NULL` malgrat que l'origen tingui factura relacionada; en mode legacy fora de staging ha de conservar el comportament anterior; no duplicar relacions fiscals, ni perdre vinculació rectificada UC-005. Validar constraints/NULL, packs/grups i retry a BD test | MySQL aïllat, PRE i regressió UC-005 | **DEFINIDA, NO EXECUTADA** |

**Fonts de codi candidat:** [PR #370](https://github.com/orgmeriemprismacat-del/verifactu/pull/370), apilada sobre #361; `codi-drive/intranet-actual/Intranet.php` i `sif/tests/Integration/LegacyPrismaStudentCourseChangeBoundaryTest.php`; consulta SQL real `insertRegInscCanvi` a `codi-drive/intranet-actual/IntranetProva.php`. L'única integració executable independent ja feta és la [PR #377](https://github.com/orgmeriemprismacat-del/verifactu/pull/377) sobre el client de `intranet/`; els altres serveis i l'adaptador encara no són a main.

**Total acumulat: 39 escenaris definits T006-01…T006-39, cap resultat PHP/MySQL/CI/E2E nou acreditat.** Els 38 primers continuen als apartats d'aquesta fitxa i dels documents de superfície UC-006.

### Ampliació 10/10/2026 · Columnes reals d'inscripcions i marcadors SIF (#426 / #427)

**Fonts d'autoritat del contracte legacy:** `codi-drive/intranet-actual/IntranetProva.php`, SQL `insertRegInscCanvi` i `buscarInfoInscCurs`. Els valors es guarden a `inscripcions.OBSERVACIONS`, i l'estat d'inscripció és `INSC CURS`. Les lectures candidates de `OBS` i `INSCRIT` no són les de les consultes base. `LIKE` amb el nom `SIF_EVENT` usa `_` com a comodí i no és una comparació literal.

| ID | Prova d'acceptació | Passa només si… | Estat |
|---|---|---|---|
| **T006-40** | Buscar o reutilitzar la projecció per `UUID_EVENT` | El codi usa `OBSERVACIONS` i `LOCATE` literal amb `COALESCE`; retorna un sol ID, cap duplicat; un text semblant però no idèntic al marcador (p. ex. `SIFxEVENT`) **no** es confon amb l'UUID correcte; es pot recuperar la mateixa reserva després d'un retry | Test estàtic afegit #426; MySQL + retry **PENDENTS** |
| **T006-41** | Validar la fila inactiva abans de `target_reserve` | L'adaptador selecciona `ANY`, `MES`, `CURS`, `DNI`, `OBSERVACIONS`, `INSC CURS` i `A_PAGAR`, amb 7 valors lligats; rebutja cursos/imports/NIF/marcadors discordants i `INSC CURS` diferent de `'0'`; cap transferència econòmica si falla | Test estàtic afegit #426; MySQL / casos negatius **PENDENTS** |
| **T006-42** | Projectar economia i finalitzar Moodle sense camps inexistents, amb finalització idempotent | Els mètodes de `Intranet.php` consulten `OBSERVACIONS` i `INSC CURS`, prohibeixen activar un estat diferent de `'0'`; el marcador `SIF_ACADEMIC_COMPLETE` s'escriu a `OBSERVACIONS` exactament una vegada, fins i tot amb el valor previ `NULL`; reintents no dupliquen la fase o el marcador | Tests estàtics #426/#427; MySQL, Moodle i error injection **PENDENTS** |

**Integració:** [#426](https://github.com/orgmeriemprismacat-del/verifactu/pull/426) i [#427](https://github.com/orgmeriemprismacat-del/verifactu/pull/427) són **DRAFT apilades** sobre #370 → #361 → #312 → #217; no han anat a `main`. El client `intranet/SifInternalApiClient.php` i el runner UC-006 sí que estan integrats mitjançant #377, #400 i #410. **Catàleg acumulat 42 escenaris definits T006-01…T006-42, no 42 proves superades.** No hi ha evidència PHP/MySQL/CI/E2E validada per aquests nous casos.

### Ampliació 10/10/2026 · Reintents després de l'efecte econòmic (#465 i #470)

| ID | Prova concreta | Criteri d'acceptació | Estat |
|---|---|---|---|
| **T006-43** | `confirm` repetit després del traspàs de fons | Amb la mateixa petició de negoci, la clau idempotent i el fingerprint original, retorna **el mateix UUID**, `ACADEMIC_PENDING` i `idempotency_reused=true` encara que el saldo origen hagi passat a zero. No torna a previsualitzar, moure diners, escriure fases ni emetre documents; un canvi a imports, decisió o motiu retorna 409. Repetir després de `COMPLETED` torna a recuperar el mateix UUID i estat. | Prova MySQL escrita a #465; **NO EXECUTADA** |
| **T006-44** | `COMPLETED` retornat a la intranet | L'adaptador només respon `OK|IDEMPOTENT_REUSE` si l'event SIF apunta al mateix origen i target i existeix **una única** projecció de destí amb `[SIF_EVENT:UUID]` i `[SIF_ACADEMIC_COMPLETE:UUID]`. Matrícula absent, marcador absent, target diferent o target igual a origen → 409, incidència de divergència i cap falsa confirmació. | Test estàtic escrit a #470; MySQL + timeout + incidència real **PENDENTS** |
| **T006-45** | Reentrada completa des de la interfície després de completar la baixa de l'origen | Repetir el POST després que el legacy hagi canviat `PAGAMENT`, `INSC CURS` i `MOTIU_BAIXA` no ha de reconstruir una *nova* petició amb saldo zero ni perdre la traça original. El backend recupera l'UUID des del marcador de l'origen; la consulta HMAC al SIF valida fingerprint, source, target, curs i `COMPLETED`; consulta de només lectura la matrícula destí i els marcadors finals, després retorna el mateix esdeveniment. No omet actor, CSRF ni guard USOC. | **CANDIDATA #475 (DRAFT), TESTS ESCRITS; MySQL/E2E/PRE PENDENTS** |

Les [PR #465](https://github.com/orgmeriemprismacat-del/verifactu/pull/465) i [#470](https://github.com/orgmeriemprismacat-del/verifactu/pull/470) continuen **DRAFT** i apilades sobre la #427 → #426 → #370 → #361 → #312 → #217. La #465 afegeix a `DECISION_JSON` la signatura SHA-256 de 19 camps de la petició confirmada, sense migració de BD; els events previs sense signatura conserven la validació anterior. La #470 evita el `OK` prematur d'`COMPLETED` quan manca la comprovació de la matrícula llegada. **45 escenaris acumulats definits T006-01…T006-45; cap PASS de proves noves PHP/MySQL/CI/PRE acreditat.**

**Actualització T006-45 (PR #475, 10/10/2026):** el prototip apilat amplia `statusResult` amb `preview_fingerprint` i `target_course` persistits i recupera l'esdeveniment des d'`inscripcions.MOTIU_BAIXA` **abans** de rellegir imports de l'origen. Exigeix exactament un UUID de `SIF_COURSE_CHANGE_COMPLETE`, consulta `courseChangeStatus` signada, estat `COMPLETED`, fingerprint del formulari original, matrícula origen, curs, target vàlid, i marcador acadèmic al destí amb any/mes/curs coincidents. És un camí read-only; davant qualsevol divergència → 409. **Limitació intencionada:** el guard USOC continua en vigor; el prototip no prova cap readmissió USOC bloquejada. Cap test de MySQL real ni E2E complet acreditat; `main` conté únicament la documentació, el client i el runner, no el prototip.

## 3. Com registrar evidències abans d'aprovar

Conservar per cada prova: ID, entorn (unit/local/Test/PRE/PROD), SHA exacta del repositori, versions PHP/MySQL, fixtures anonimitzats, ordre/comanda reproduïble, data i hora amb zona, resultat esperat/real, log o artefacte redaccionat, autor/validador i incidències. Separar test local superat d'estat CI i d'acceptació PRE. No incloure secrets, dades personals ni credencials.

### Invariants de decisió (gates)

1. No marquem `ECONOMIC=COMMITTED` només perquè l'orquestrador hagi creat registres `PLANNED`.
2. No canviar `Moodle`, inscripció origen ni destí actiu fins que els moviments econòmics exigibles estiguin confirmats.
3. Una inscripció no pot donar lloc a un dret econòmic superior als fons atribuïts, fins i tot amb dues sessions, reintents, reversions i canal compartit.
4. No acceptar evidència declarativa com a prova del retorn Redsys; confirmar amb font autoritativa.
5. No assignar factura ni creditor ambigu; rectificació/classificació abans de tancar l'efecte fiscal.
6. Un reintent posterior al commit no pot recrear pagament, saldo o refund i ha de recuperar la fase acadèmica sense duplicats.
7. No promoure `codi-drive` a `intranet/` sense rastrejar includes i assets exactes; no tocar `original/`.
8. PR #217 s'ha de reconciliar selectivament amb les PR #223 i #234; una fusió directa avui és NO-GO.

## 4. Decisions d'aquest avanç

- **Auditoria estàtica**: documentada, fonts consultades i SHA registrats.
- **Implementació existent**: baixa al `main`; canvi de curs econòmic complet només a #217.
- **Proves**: només configuracions i suites identificades; **cap test executat** en aquest avanç.
- **Integració funcional**: **BLOQUEJADA**, sense promoció ni desplegament.
- **Documentació nova**: incorporada en branca independent basada en main del 09/10/2026, sense copiar històrics.

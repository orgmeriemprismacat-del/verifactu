# UC-014 · WPS-03 — Concurrència de la projecció SIF → WEB (12/10/2026)

**Referències:** [auditoria #773](https://github.com/orgmeriemprismacat-del/verifactu/pull/773), [incidència #786](https://github.com/orgmeriemprismacat-del/verifactu/issues/786).
**Estat:** CORRECCIÓ PREPARADA A BRANCA / VALIDACIÓ MYSQL I E2E PENDENT / NO-GO PRE-PROD.
**Abast:** `CourseLegacyPaymentSyncService` per al cobrament Redsys CURS; no afirmar que resol totes les projeccions PACK, GRUP, baixes o devolucions.

## Risc verificat per inspecció

El servei anterior consultava la suma fiscal SIF fora de cap mutex de projecció i escrivia després un valor absolut a `web.inscripcions.PAGAMENT`. Això admetia l'ordre: A llegeix 50, B llegeix i escriu 100, A escriu 50. El saldo fiscal confirmat continuava sent 100: era una regressió de lectura WEB, **no** una duplicació acreditada del cobrament o de l'emissió.

## Mesura tècnica (proposta implementada, NO equival a decisió fiscal nova)

1. Mateix mutex MySQL GET_LOCK per ID_INSC que `RedsysCourseSettlementHandler` (`SIF.CURS.` + SHA-256 truncat de l'ID).
2. El worker adquireix aquest mutex **abans** de consultar el total SIF i el manté fins després del commit WEB. La liquidació també utilitza el mutex, així que l'ordre d'emissió/cobrament i de projecció queda serialitzat per inscripció.
3. Refusa utilitzar connexions amb transaccions ja obertes; així no hereta una instantània antiga sota MySQL REPEATABLE READ.
4. `BEGIN` a WEB; lectura `inscripcions` amb `FOR UPDATE`; comprovació de la inscripció i preu; lectura SIF fresca; `UPDATE` de PAGAMENT i notes; `COMMIT`. Si hi ha error: `ROLLBACK`; sempre intentar alliberar mutex.
5. Els bloquejos que caduquen o no es poden alliberar llancen excepció reintentable del worker, en comptes de convertir una contenció transitòria en conflicte funcional definitiu.
6. Es conserven els imports DECIMAL/cèntims i la possibilitat de reduir el pagat quan existeixen REFUND/ajustos confirmats (no s'usa `GREATEST` ni `MAX`).

### Condicions i límits

- Els writers SIF de CURS han d'utilitzar **el mateix servidor MySQL i nom de mutex**; si hi ha diferents servidors primaris, el mutex local no n'és una garantia distribuïda.
- Els altres mutadors legacy que calculen saldos fora del lock compartit no queden automàticament arreglats, malgrat que WEB ara aplica `FOR UPDATE`.
- El total SIF actual es calcula per `payment_transaction.IDPAG`; no s'ha redissenyat la imputació multinscripció o l'obertura històrica, que requereixen auditoria pròpia.
- Cap canvi d'import fiscal, cap migració o nou CHARGE/F1, cap ajustament de flags, cap desplegament.

## Proves creades i pendents d'execució

- `sif/tests/Unit/CourseLegacyPaymentSyncServiceTest.php`: ordre mutex → WEB row lock → saldo SIF → update/commit; lock no disponible; rollback/release; valor descendent justificat.
- `sif/tests/Unit/RedsysLegacySyncingProcessorCourseTest.php`: actualització del doble PDO per al nou mutex i transacció.
- `sif/tests/Integration/RedsysCourseEndToEndSimulatedTest.php`: actualització de la simulació WEB per a la transacció.
- `sif/tests/Integration/course-legacy-projection-mysql-race.php`: prova CLI **només opt-in** amb dues connexions MySQL 8 i un segon procés PHP. Reprodueix l'intercalat anterior amb un escriptor vell simulat, comprova exclusió mútua real i espera que la nova projecció publiqui 100, sense crear pagaments addicionals.

Per executar-la, preparar dues BD **descartables, noves i locals** `sif_test_course_projection` i `web_test_course_projection`. Aleshores configurar les variables indicades a la capçalera del script i executar `php sif/tests/Integration/course-legacy-projection-mysql-race.php`. **La prova fa CREATE TABLE/DELETE sobre aquestes dues BD exactes**, mai sobre DEV, PRE o PROD. El test general de curs és `php sif/tests/run-uc014-tests.php`, sobre `sif_test*` segur i aïllat.

En aquesta sessió **no s'han executat PHP lint, tests unitaris del repositori, MySQL 8, ni E2E**. El contenidor disponible té PHP CLI però no exposa `pdo_mysql` ni servidor MySQL. No hi ha evidències PASS, ni autorització de promoció a PRE/PROD.

## Acceptació abans de fusionar/desplegar

- Confirmar `php -l` de tots els PHP afectats i executar suites unitàries i UC-014.
- Executar la prova opt-in amb dues sessions MySQL i conservar logs; comprovar el reintent tardà d'un DS_ORDER antic i que no apareguin CHARGE/F1 duplicats.
- Verificar 50→100 i 100→50 quan hi ha ajust fiscal real, conciliant `enrollment_fund_movement` quan correspon.
- Auditar writers alternatius de `inscripcions.PAGAMENT` i la convivència amb PACK/GRUP, baixa/canvi i devolució. No afirmar GO global només amb la cursa CURS.
- Registrar evidència, commit, versió MySQL, DSN anonimitzat, estat i decisió final a GitHub.

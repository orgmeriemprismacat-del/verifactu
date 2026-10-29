# UC-044 · Carregador aïllat i comparació global amb main — 26/10/2026

## Resultat

La continuació «continua» aborda el bloqueig que impedia obtenir els resultats
de regressió globals. La suite ara intenta tots els fitxers i arriba al recompte
final. **Candidata: 2.963 PASS / 389 FAIL. Main instrumentat: 2.960 PASS / 389 FAIL.**
El conjunt de noms de les 389 fallades és idèntic: **cap fallada nova** en aquesta
comparació. Les tres proves afegides del planner/writer #1293 passen.

Aquest resultat **no és una suite global satisfactòria**. Els errors de les
altres UC continuen registrats, inclosa la dependència USOC absent; els casos
d'un fitxer que no pot carregar-se no s'executen ni compten com a superats.

## Correcció del carregador

La càrrega original s'aturava a `LegacyUsocCourseChangePricingResolverTest`.
Les seves dependències continuen només a l'històric pendent de reconciliació
#826, segons el manifest de #223/#475. No se'n promou codi a producció per
fer passar una prova. Un primer catch de l'error permetia continuar, però va
revelar una redeclaració fatal: dos tests incloïen les versions canònica i
legacy de `SifAuthenticatedActor` dins el mateix procés PHP.

- `run-tests.php` manté comprovació d'extensions, guard de BD/entorn, migracions,
  neteja inicial i lock MySQL global. Executa els fitxers seqüencialment.
- Cada fitxer s'executa en un procés PHP propi, mitjançant `run-test-file.php`.
  El worker valida el path local, el nom de fitxer, la BD de proves i el
  propietari del lock del pare abans de carregar-lo.
- Errors de càrrega, sintaxi, constructor, fatal no capturable i sortida
  prematura continuen causant FAIL/exit 1. El pare continua amb els altres
  fitxers i rebutja resultats incomplets. No s'infereix èxit del simple exit 0
  ni es calculen recomptes a partir del text que imprimeix un mètode de prova.
- Només s'executen classes Test declarades al fitxer seleccionat. Les classes
  carregades com a dependència d'un altre test no es tornen a executar en aquell
  procés; el seu fitxer té el seu propi torn de la suite.
- `Uc112VerifiedSharedIntentRetirementTest` ara declara explícitament el seu
  `require_once` del doble PDO de `Uc112VerifiedCourseIntentRetirementTest`.
  Això recupera les 26 proves compartides que depenien de l'ordre global de
  càrrega, amb les mateixes assercions i dades. No modifica el servei UC112.

## Validació

[Comparació completa, hashes i 389 fallades correlacionades](../../05-proves-i-evidencies/UC-044/2026-10-26-full-suite-comparison.json).
[Log candidata](../../05-proves-i-evidencies/UC-044/2026-10-26-full-suite-candidate.log).
[Log main instrumentat](../../05-proves-i-evidencies/UC-044/2026-10-26-full-suite-main-instrumented.log).
[Contractes del runner i sintaxi](../../05-proves-i-evidencies/UC-044/2026-10-26-suite-runner-contract.log).

PHP 8.4.27 / MySQL 8.4.13. Dues instàncies MySQL descartables i independents,
cadascuna amb `sif_test`, `sif_legacy_test` i `sif_legacy_intranet_test`.
Cap contacte amb hosting, dades reals, AEAT, Redsys o SMTP operatiu.
Les dues suites retornen **exit 1**, amb el mateix conjunt de fallades.

La comparació no executa el runner antic de main, que s'atura amb exit 255.
Executa `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` amb aquests quatre
fitxers d'infraestructura idèntics a la candidata: `run-tests.php`,
`run-test-file.php`, `TestRunnerFailureIsolationTest.php` i el `require_once`
explícit del test compartit UC112. **El codi d'aplicació de main es conserva.**
La candidata hi afegeix el codi UC044 i les seves regressions. El manifest
registra les ordres Docker, els hashes i el conjunt exacte de fallades;
les fonts es conserven durant la validació final.

`php sif/tests/run-test-runner-no-db.php`: **12 PASS / 0 FAIL**, amb bootstrap
sintètic. Prova càrrega parcial, ParseError, constructor, asserció, fitxer vàlid,
classe abstracta, suite buida, infra no disponible, classes globals duplicades
entre fitxers, fatal intern, exit prematur, lock del pare absent i dependència
explícita sense execució duplicada (alguns escenaris comparteixen un cas).
Sintaxi dels cinc PHP modificats/afegits i parseig YAML: PASS.
El workflow UC044 inclou aquest runner i les extensions que requereix.
Les proves focals i natives anteriors del dossier 09 continuen vinculades als
seus bytes de codi d'aplicació, que no s'han modificat en aquest increment.

## Estat i abast

**SUPERADA PARCIALMENT** la descripció del dossier 09 «suite global aturada
abans dels tests»: ara s'obté un resultat complet d'intent de càrrega/execució
amb errors explícits, sense fals PASS. La dependència USOC continua fallant
com a fitxer i no es declara resolta ni descartada funcionalment.

El [README de proves](../../../sif/tests/README.md) explica el nou comportament.
La [PR #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329)
incorpora aquest increment de diagnòstic. Es mantenen les fallades globals de
main i els bloquejos de CI/hosting del dossier 09. **No merge, no desplegament**.
No s'ha canviat cap regla fiscal, cap servei de negoci ni original/codi-drive.

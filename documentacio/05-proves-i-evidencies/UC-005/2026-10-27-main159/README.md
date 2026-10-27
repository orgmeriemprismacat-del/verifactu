# Evidència UC005 — main159 i deltes selectius dels propietaris

27/10/2026, Europe/Madrid. Base remota `1597450897953a9b8f4252aebec943292a21376b`; les quatre fonts anteriors a l'increment són a `reviewed-refs.json`. [Recorregut, classificació dels deltes i límits](../../../04-casos-us/UC-005/2026-10-27-reconciliacio-main159.md).

**43 runners finals PASS, 0 FAIL funcionals finals.** PHP 8.4.27 de la imatge local `verifactu-php:8.4` (`8edcd39082e7`), Node 24.19.0 i Chromium local. Persistència SQL modelada o SQLite en memòria; transport HTTP/HMAC real únicament en loopback amb identitat i SIF de fixture; Chromium amb HTTP sintètic. Cap MySQL/hosting/servei operatiu.

| Fitxer | Què acredita |
|---|---|
| `final-results.json` i els 43 logs referenciats | Ordres executades i exit0 sobre aquesta composició; els recomptes de casos poden solapar-se. |
| `first-final-pass-results.json` | Passada inicial42/43: fixture HTTP UC076 no arrencada dins 2 s amb wrapper Docker. |
| `uc076-http-readiness-wrapper.log` | Error de preparació local anterior. La mateixa prova, sense canvis, passa amb Python/PHP dins el contenidor network-none; log final `test-uc076-common-entry-http.py.log`. |
| `approval-race-baseline.log` | Contraprova abans del fix: 39 PASS/1 FAIL, escriptures d'aprovació després de canviar la font abans del lock. |
| `run-uc074-case-executor-no-db.php.log` | Fix final:40/40; rebuig409 sense aprovació escrita. Modela l'ordre de lectures, no concurrència MySQL. |
| `main159-ui-baseline.log` | Chromium sobre assets exactes de main: falla perquè hi ha dos formularis actius. |
| `invoice-fiscal-case.test.cjs.log` | Formulari seleccionat únic, represa aprovada i recuperació comuna:16 grups PASS. |
| `invoice-treatment-workflow-browser.test.cjs.log` |24 comprovacions, incloent incertesa independent de l'esborrany, bloqueig de neteja i sortida i recuperació sense reenviament. |
| `run-uc005-confirm-path-no-db.php.log` |183 comprovacions del command/emissor/mapper/RecordFactory reals amb SQL modelat: R1/R3/R4 I/S, mixt, data original, replay, PDF únic, drift i error terminal. |
| `static-checks.json`, `php-lint.log` | 27 PHP lint, 4 JS syntax, 1 Python syntax i diff-check PASS. Les proves MySQL definides es linten, no s'executen. |
| `executed-all-php.json` | Blobs exactes dels includes PHP observats; separa runtime i fixtures/runners. |
| `confirm-runtime-sources.json` |55 `sif/src` carregats al confirm:51 de main159, 4 deltes explícits. |
| `executed-runtime-sources.json` | Unió de 112 `sif/src`:105 de main159, 7 deltes explícits. No és un manifest de desplegament. |
| `candidate-matrix.json`, `reviewed-refs.json` | Comparació completa dels arbres i llistes paginades;274 registres PR/path, incloent discrepància96/45 del llistat #1333. |
| `provenance.json` | Origen/destí/blobs, homòlegs Drive/original, dependències, classificació i acció selectiva. |

Les ordres són portables des de l'arrel composta amb `php`, `node` i `python3`. Per reproduir-les, consultar `final-results.json`: en aquesta sessió el wrapper PHP usa Docker sense xarxa per als runners purs; els tests Python que inicien PHP usen només loopback sintètic. La prova HTTP UC076 s'executa íntegra dins `uc005-php-python:8.4`, `--network none`, per evitar incloure l'arrencada del contenidor dins la finestra de 2 s del servidor. L'extensió d'imatge només instal·la Python; no hi ha MySQL ni configuració operativa. El codi i els tests no es canvien per fer passar el harness.

No atribuir els PASS locals a la CI de les branques antigues ni al main sense aquests deltes. Publicació, verificació de blobs remots i CI es documenten separadament després dels commits.

**NO EXECUTAT/AJORNAT:** `TestDatabase::fresh`, migracions/truncats, MySQL real/locks/concurrència/constraints/durabilitat/crash, SIF HTTP+BD, hosting/login/RBAC/HMAC TLS reals, PDF final/QR òptic/AEAT/SMTP/banc, gate global i desplegament. No s'han activat flags/pins ni actualitzat main.

`baseline-format.json` fixa el hash del stdout original de la contraprova i del log amb només espais finals de línia normalitzats per diff-check; assertions i valors preservats.

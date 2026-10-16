# UC-087 · Evidència de control matemàtic NIF independent del cens

**PHP CLI 8.4.24 Linux, 16/10/2026, NO-DB.** Sense PHP web, BD, AEAT, navegadors, flags ni secrets.

| Font provada exacta | Blob GitHub i `git hash-object` local |
|---|---|
| `sif/src/Service/SpanishNifControlDiagnostic.php` | `7c58ccee07ae73fe7e8cf7ee73f387bc2ee47113` |
| `sif/tests/run-uc087-nif-control-diagnostic-no-db.php` | `dfc859b3f90b541c55949e7b61a38bd48b84bc42` |

**Resultat:** `php -l` dues fonts **PASS**; runner **28/28 PASS / 0 FAIL** en un arbre temporal només amb autoload minimal equivalent. Tests: DNI, NIE X/Y/Z, NIF d'entitat, dígit/lletra erroni, caràcters invàlids, casos K/L/M no classificats, entrada no-string i absència del número original a la resposta. **`census=NOT_CHECKED` a tots els resultats**.

El classificador és una funció pura no activada en cap emissor o validador executiu. El càlcul correcte no comprova existència censal ni titularitat ni admissibilitat fiscal. **NO EXECUTAT:** suites de repositori completes, servei AEAT, MySQL, HTTP, CI amb passos acreditats, controls fiscals externs i hosting.

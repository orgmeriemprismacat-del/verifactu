# Evidència de revisió CI: rutes codi-drive, web/intranet i UC-108

Data: **2026-10-11**. Estat: **VALIDACIÓ LOCAL LIMITADA — CI REAL PENDENT**.

## Procedència

Repositori: `orgmeriemprismacat-del/verifactu`; branca: `fix/ci-route-coverage-uc108-2026-10-11`.
Base: `main` a l'inici d'aquest lot. La PR #478 es va tancar sense merge; els canvis equivalents ja incorporats a `main` s'han conservat sense sobrescriure'ls.

S'han examinat les definicions YAML i les rutes de l'arbre Git de `main`: els fitxers invocats directament amb `php -l`, `node --check`, `bash`, `sh` o `python3` existeixen. Això és verificació d'existència, **no** de resultat dels jobs.

## Canvis de cobertura

- La suite de canals a `.github/scripts/run-channel-route-checks.sh` exigeix i executa la frontera backend de `web/tests/run_uc108_backend_boundary_checks.sh`, a més del transport UC-108.
- La prova sintètica `.github/scripts/test-channel-route-checks.py` detecta falta del runner backend o codi de sortida fallit.
- UC-006, UC-010 i UC-015: nous triggers per als fitxers UML encara a `documentacio-pendent-validacio`. UC-006 també per a fitxa/evidències consolidades.
- UC-111: triggers `push`/`pull_request` acotats per rutes de codi i documentació; PHP 8.4 com als altres jobs.

## Proves reproduïdes aïlladament

S'han executat els dos scripts **copiats byte a byte** de la branca i comparats els SHA de blob Git amb l'origen:

| Fitxer | Blob Git SHA contrastat |
| --- | --- |
| `.github/scripts/run-channel-route-checks.sh` | `53c405bed6fdb555124a19eb73fea40146f2285e` |
| `.github/scripts/test-channel-route-checks.py` | `8d816ea9a594793d57e5246c42acbf54fb6d8008` |

Entorn: PHP **8.4.24 CLI**, Node **22.16.0**, Python **3.13.5**; dades sintètiques en directoris temporals. Comanda:

```bash
python3 .github/scripts/test-channel-route-checks.py
bash -n .github/scripts/run-channel-route-checks.sh
python3 -m py_compile .github/scripts/test-channel-route-checks.py
```

Resultat **10/10 PASS**:
1. fixture de codi vàlid;
2. sintaxi PHP invàlida;
3. sintaxi JavaScript invàlida;
4. cap font PHP a un canal;
5. runner absent;
6. directori de checkout absent;
7. error enumerant fonts;
8. suite subordinada que falla;
9. runner UC-108 backend absent;
10. suite UC-108 backend que falla.

La fixture de fallada retorna codi no-zero *com s'espera*; no significa que la suite real hagi fallat.

## Limitacions i estat

- **NO executat:** tests backend UC-108 sobre les fonts completes del repositori; MySQL, integració HTTP, servidor real, AEAT, E2E o preproducció.
- **NO confirmat:** cap PASS del workflow GitHub Actions sobre aquest commit; la incidència [#235](https://github.com/orgmeriemprismacat-del/verifactu/issues/235) descriu els jobs sense runner ni passos.
- **NO-GO** per desplegament o promoció de codi per aquesta evidència. `codi-drive/` i `original/` continuen sense alterar-se.

# Workflows de CI

Índex dels workflows presents a `.github/workflows/` en aquest tall del repositori. Aquest inventari descriu fitxers existents, **no** afirma que tots els checks hagin passat.

## SIF i control transversal

- [`sif-checks.yml`](sif-checks.yml): controls generals del SIF.
- [`sif-tests.yml`](sif-tests.yml): suite PHP/MySQL del SIF.
- [`original-immutability.yml`](original-immutability.yml): control de preservació de les còpies `original/`.

## Integracions i casos d'ús

- [`intranet-ao-checks.yml`](intranet-ao-checks.yml): comprovacions específiques d'intranet.
- [`uc-009-audit.yml`](uc-009-audit.yml): auditoria dirigida d'UC-009.
- [`uc004-sif-checks.yml`](uc004-sif-checks.yml): validacions d'UC-004.
- [`uc005-rectification.yml`](uc005-rectification.yml): validacions de rectificació UC-005.
- [`uc006-sif-checks.yml`](uc006-sif-checks.yml): validacions d'UC-006.
- [`uc010-sif-checks.yml`](uc010-sif-checks.yml): validacions d'UC-010.
- [`uc014-sif-checks.yml`](uc014-sif-checks.yml): validacions d'UC-014.
- [`uc015-sif-checks.yml`](uc015-sif-checks.yml): validacions d'UC-015.
- [`uc111-integration.yml`](uc111-integration.yml): integració dirigida d'UC-111.

## Criteri

Cada execució de workflow valida el **commit exacte** sobre el qual s'ha executat. Un check verd antic no s'ha de reutilitzar com a prova de canvis posteriors.

Quan una UC crítica necessita una porta pròpia, el workflow ha de complementar —no duplicar de manera divergent— la suite general. Cal contrastar els triggers, paths, jobs i resultats del workflow real abans d'atribuir-li cobertura, i separar en qualsevol cas CI, preproducció i autorització de producció.

## Cobertura de rutes reorganitzades (10/10/2026)

- `codi-drive/` conserva còpies *legacy* o candidates per contrast; no és una carpeta de desplegament i no s'ha de substituir per `web/` o `intranet/` sense reconciliar cada fitxer.
- `web/` i `intranet/` allotgen codi preparat/reorganitzat, no necessàriament desplegable. El workflow `channel-route-checks.yml` reacciona als canvis d'aquestes carpetes i executa `.github/scripts/run-channel-route-checks.sh`.
- Aquest runner fa lint del codi preparat i del candidat de pagaments, executa proves aïllades de `intranet/tests/` i `web/tests/` i contrasta runners de referència de `codi-drive/`. Una ruta de runner desapareguda és un error, no una prova omesa.
- Els workflows específics d'UC continuen validant les còpies de `codi-drive/` quan les seves dependències encara hi viuen. No s'ha de moure una ruta als filtres sense moure i adaptar també les comandes de prova.
- Els filtres poden conservar una ruta prevista de `documentacio/` que encara no existeix, **sempre que** també incloguin la fitxa real de `documentacio-pendent-validacio/` mentre estigui pendent. L'absència d'una fitxa validada no s'amaga amb un canvi de CI.
- `sif/scripts/validate-consolidated-main.php` ara requereix les quatre fonts de comparació grupals de `codi-drive/`: si manca cap fitxer, la validació estàtica falla en lloc d'ometre'l.

Execució local del nou smoke, des de l'arrel del repositori amb PHP 8.4 i Node disponibles:

```bash
bash .github/scripts/run-channel-route-checks.sh
```

Aquest smoke **no valida** tots els endpoints, secrets, MySQL, AEAT ni la paritat amb el servidor real. No acredita desplegament a preproducció o producció. Els resultats només són vàlids per al commit exacte comprovat.

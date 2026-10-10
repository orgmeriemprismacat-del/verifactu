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

## Comprovació de canals reorganitzats (candidata)

- [`channel-route-checks.yml`](channel-route-checks.yml) executa [`../scripts/run-channel-route-checks.sh`](../scripts/run-channel-route-checks.sh) en canvis de `web/`, `intranet/` o còpies de referència `codi-drive/`.
- La suite diferencia codi preparat/reorganitzat de còpies llegades; una comprovació superada no implica desplegament ni paritat amb servidor.
- Requereix PHP 8.4 i Node. Comprovació local: `bash .github/scripts/run-channel-route-checks.sh` des de l'arrel.
- La prova aïllada `python3 .github/scripts/test-channel-route-checks.py` valida el comportament del runner amb fonts sintètiques (PASS i errors esperats), però **no** executa les suites reals d'UC.
- La primera validació en GitHub Actions segueix bloquejada per la incidència #235, fins a evidència efectiva dels passos.

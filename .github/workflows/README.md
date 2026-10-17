# Workflows de CI

Índex dels workflows presents a `.github/workflows/` en aquest tall del repositori. Aquest inventari descriu fitxers existents, **no** afirma que tots els checks hagin passat.

## SIF i control transversal

- [`sif-checks.yml`](sif-checks.yml): controls generals del SIF.
- [`sif-tests.yml`](sif-tests.yml): suite PHP/MySQL del SIF.
- [`original-immutability.yml`](original-immutability.yml): control de preservació de les còpies `original/`.

## Integracions i casos d'ús

- **UC-020b:** la porta [uc020b-offline-no-db.yml](uc020b-offline-no-db.yml) incorpora el controlador PAY signat, el config DEV/OFF, verificacions de grants/preflight i **37 runners** PHP (sense executar MySQL, Redsys ni serveis externs). El workflow és versionat a #973; **sense resultat CI del HEAD** no és un PASS. La configuració nativa PHP s'ha provat per defecte en 3 escenaris de denegació i la inspecció estàtica exacta en 23 comprovacions. 

- [`intranet-ao-checks.yml`](intranet-ao-checks.yml): comprovacions específiques d'intranet.
- [`uc-009-audit.yml`](uc-009-audit.yml): auditoria dirigida d'UC-009.
- [`uc004-sif-checks.yml`](uc004-sif-checks.yml): validacions d'UC-004.
- [`uc005-rectification.yml`](uc005-rectification.yml): validacions de rectificació UC-005.
- [`uc006-sif-checks.yml`](uc006-sif-checks.yml): validacions d'UC-006.
- [`uc010-sif-checks.yml`](uc010-sif-checks.yml): validacions d'UC-010.
- [`uc014-sif-checks.yml`](uc014-sif-checks.yml): validacions d'UC-014.
- [`uc015-sif-checks.yml`](uc015-sif-checks.yml): validacions d'UC-015.
- [`uc111-integration.yml`](uc111-integration.yml): integració dirigida d'UC-111.
- [`uc020b-offline-no-db.yml`](uc020b-offline-no-db.yml): porta UC-020b **sense base de dades ni entorns**, 34 runners PHP (amb comprovació de registre), 16 lints, regressions UC-107 ja integrades i JS real de Secretaria amb DOM/HTTP sintètics. Disponible en PR #973 en esborrany; cap PASS de GitHub Actions fins que hi hagi una execució del HEAD. El bloc de la pantalla s'ha verificat localment amb 22 PASS, però això no equival a la suite completa ni a un E2E.

## Criteri

Cada execució de workflow valida el **commit exacte** sobre el qual s'ha executat. Un check verd antic no s'ha de reutilitzar com a prova de canvis posteriors.

Quan una UC crítica necessita una porta pròpia, el workflow ha de complementar —no duplicar de manera divergent— la suite general. Cal contrastar els triggers, paths, jobs i resultats del workflow real abans d'atribuir-li cobertura, i separar en qualsevol cas CI, preproducció i autorització de producció.

## Comprovació de canals reorganitzats

- [`channel-route-checks.yml`](channel-route-checks.yml) executa [`../scripts/run-channel-route-checks.sh`](../scripts/run-channel-route-checks.sh) en canvis de `web/`, `intranet/` o còpies de referència `codi-drive/`.
- La suite diferencia codi preparat/reorganitzat de còpies llegades; una comprovació superada no implica desplegament ni paritat amb servidor.
- Requereix PHP 8.4 i Node. Comprovació local: `bash .github/scripts/run-channel-route-checks.sh` des de l'arrel.
- La prova aïllada `python3 .github/scripts/test-channel-route-checks.py` valida el comportament del runner amb fonts sintètiques (PASS i errors esperats), però **no** executa les suites reals d'UC.
- La primera validació en GitHub Actions segueix bloquejada per la incidència #235, fins a evidència efectiva dels passos.

## Revisió de filtres i UC-108 backend (11/10/2026)

- `channel-route-checks.yml` invoca **tant** `web/tests/run_uc108_transport_checks.sh` com `web/tests/run_uc108_backend_boundary_checks.sh`, a més de les suites de `intranet/` i dels checks de les còpies de referència `codi-drive/`.
- El runner `run-channel-route-checks.sh` falla si no existeix el nou runner backend, i `test-channel-route-checks.py` comprova explícitament les regressions "missing UC-108 backend runner" i "failed UC-108 backend suite".
- Els workflows específics UC-006, UC-010 i UC-015 escolten també UML a `documentacio-pendent-validacio/07-uml-integrat/`; UC-006 incorpora les evidències del seu dossier integrat.
- `uc111-integration.yml` s'ha acotat a les rutes de codi i documentació rellevants (abans s'executava per canvis de qualsevol fitxer) i s'ha alineat amb PHP 8.4.
- Comprovació reproduïda **fora de GitHub Actions**: `python3 .github/scripts/test-channel-route-checks.py` ha passat 10/10 casos sintètics contra els scripts amb SHA de GitHub contrastat. No és un PASS dels tests UC-108 reals ni dels jobs Actions.
- Les execucions Actions que acaben abans d'assignar runner continuen recollides a [incidència #235](https://github.com/orgmeriemprismacat-del/verifactu/issues/235). Aquestes fallades no permeten concloure que el codi PHP/MySQL hagi fallat, ni autoritzen un desplegament.

## Comprovacions aïllades dels canals desenvolupats

- [`developed-channels-checks.yml`](developed-channels-checks.yml): *lint* PHP 8.4, Node 22 i runners CLI dels canals `intranet/`, `intranet-alumne/`, `intranet-tutor/` i `web/` (UC-001/002/007/012/108/111). Inclou els dos runners UC-108 de transport i backend.
- És cobertura addicional sobre el codi integrat, **no** una prova HTTP/MySQL/AEAT ni una autorització de desplegament. Cal resultat del HEAD exacte; la incidència de runners #235 continua pendent.
- Port selectiu de la [PR #308](https://github.com/orgmeriemprismacat-del/verifactu/pull/308), sense substituir l'índex actual ni eliminar els controls de la [PR #551](https://github.com/orgmeriemprismacat-del/verifactu/pull/551).

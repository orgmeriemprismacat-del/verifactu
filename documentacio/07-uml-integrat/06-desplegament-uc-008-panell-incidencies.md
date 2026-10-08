# UC-008 · Desplegament del panell d'incidències

**Estat:** codi implementat; configuració productiva i desplegament encara s'han de verificar.

## 1. Superfícies

### Producció

- Panell oficial SIF: `https://pay.prisma.cat/sif/incidencies/`
- API interna: `https://pay.prisma.cat/api/incidents/manage.php`
- Resum intranet: `https://intranet.prisma.cat/sif-verifactu.php`

### Preproducció UC-008

- Panell SIF: `https://pay-pre.prisma.cat/sif/incidencies/`
- API interna: `https://pay-pre.prisma.cat/api/incidents/manage.php`
- Resum intranet: `https://intranet-pre.prisma.cat/sif-verifactu.php`
- Pont read-only intranet: `ajax/sif/sifIncidents.php`
- Handoff signat intranet → SIF: `ajax/sif/sifPanelLaunch.php`

**Regla:** les proves d'acceptació UC-008 s'han d'executar contra les superfícies de **preproducció**. No reutilitzar URLs de producció en els scripts E2E ni en els clients de la intranet-pre.

La intranet no resol incidències. El botó «Obrir incidències SIF» genera un POST HMAC curt i d'un sol ús. El SIF valida signatura, timestamp i replay, crea una sessió pròpia i aplica CSRF a totes les accions del panell.

## 2. Variables SIF obligatòries

Per a `pay-pre.prisma.cat`:

```text
SIF_ENV=preproduction

SIF_INCIDENT_READ_ROLES=AUDITOR_FISCAL,AEAT_READONLY,SIF_ADMIN,RESPONSABLE_TECNICA
SIF_INCIDENT_MANAGE_ROLES=SIF_ADMIN,RESPONSABLE_TECNICA
SIF_INCIDENT_QUERY_MAX_RESULTS=100

SIF_PANEL_LAUNCH_KEY_ID=<id dedicat>
SIF_PANEL_LAUNCH_SECRET=<secret aleatori llarg>
SIF_PANEL_INCIDENTS_PATH=/sif/incidencies/
SIF_PANEL_LAUNCH_MAX_SKEW=120
SIF_PANEL_SESSION_NAME=SIFPANELSESSID
SIF_PANEL_SESSION_MAX_AGE=1800
SIF_INTRANET_BASE_URL=https://intranet-pre.prisma.cat

SIF_RUNTIME_GIT_REVISION=<sha_40_hex_realment_desplegat>
SIF_UC008_EXPECTED_GIT_REVISION=<mateix_sha_40_hex>

SIF_INTERNAL_API_KEY_ID=<id API interna dedicat a preproduccio>
SIF_INTERNAL_API_SECRET=<secret API interna aleatori >=32>
SIF_INTERNAL_INCIDENT_SIGNED_PATH=/api/incidents/manage.php

SIF_E2E_INCIDENT_PANEL_URL=https://pay-pre.prisma.cat/sif/incidencies/
SIF_E2E_INCIDENT_EXPECTED_HOST=pay-pre.prisma.cat
SIF_PRODUCTION_HOST=pay.prisma.cat
```

Els rols reals s'han d'ajustar als rols existents de PrisMa. Si les llistes de rols queden buides, el servei falla tancat.

## 3. Variables intranet obligatòries

Per a `intranet-pre.prisma.cat`:

```text
SIF_ENV=preproduction

SIF_INTERNAL_INCIDENTS_URL=https://pay-pre.prisma.cat/api/incidents/manage.php
SIF_INTERNAL_INCIDENT_SIGNED_PATH=/api/incidents/manage.php
SIF_INTERNAL_API_KEY_ID=<id API interna>
SIF_INTERNAL_API_SECRET=<secret API interna>

SIF_PANEL_INCIDENTS_URL=https://pay-pre.prisma.cat/sif/incidencies/
SIF_PANEL_INCIDENTS_PATH=/sif/incidencies/
SIF_PANEL_LAUNCH_KEY_ID=<mateix id de launch configurat al SIF>
SIF_PANEL_LAUNCH_SECRET=<mateix secret de launch configurat al SIF>
```

`SifPanelLaunchToken` admet temporalment fallback de **credencials** a `SIF_INTERNAL_API_KEY_ID/SECRET`, però no de destinació: amb `SIF_ENV=preproduction` el host ha de ser `pay-pre.prisma.cat`, amb `production` ha de ser `pay.prisma.cat`, i un entorn no configurat no cau implícitament a producció. `SifInternalIncidentClient` aplica la mateixa frontera al client servidor→servidor i exigeix que la ruta URL coincideixi amb `SIF_INTERNAL_INCIDENT_SIGNED_PATH`.

## 4. Requisits web

- HTTPS obligatori a `pay.prisma.cat` i `pay-pre.prisma.cat`.
- `/sif/incidencies/` ha d'apuntar a `sif/public/sif/incidencies/index.php`.
- `/sif/incidencies/actions.php`, `app.js` i `style.css` han de quedar accessibles sota el mateix origen.
- La cookie del panell és `HttpOnly`, `SameSite=Strict` i `Secure` quan la petició és HTTPS.
- No exposar cap secret HMAC a JavaScript.
- No convertir l'API interna en una API browser directa.

## 4 bis. Preflight del bridge intranet

Abans del menú i de qualsevol E2E de navegador, executar a `intranet-pre`:

```bash
cd codi-drive/intranet-actual
php preflight-sif-verifactu-bridge.php
```

Ha de donar `ok=true`. Aquest control és read-only i valida configuració de l'API interna, launch, paths HMAC, separació prod/preprod i superfícies same-origin sense fer cap petició externa.

## 5. Menú intranet

El menú lateral actual es genera des de BD, no des d'un catàleg PHP versionat. Cal afegir a la configuració de menú de la intranet una entrada visible només per rols autoritzats:

```text
Facturació
  VERI*FACTU -> /sif-verifactu.php
```

Aquesta alta de menú és una operació de configuració de BD i no s'ha inventat dins del repositori. Com a accés versionat, `sif-registres-aeat.php` ja inclou un enllaç a `sif-verifactu.php`. La descoberta i plantilla idempotent d'alta estan documentades a [`07-alta-menu-intranet-uc-008.md`](07-alta-menu-intranet-uc-008.md).

## 6. Preflight executable abans de navegador

Executar al servidor/preproducció, amb les variables reals carregades al procés:

```bash
php sif/scripts/preflight-incidents-panel.php
```

El resultat ha de retornar `"ok": true`. El TTL de sessió UC-008 ha d'estar dins els límits admesos pel preflight i el valor recomanat és 1800 segons. El script és **read-only** respecte del domini: no emet factures, no registra pagaments i no resol incidències. Comprova:

- entorn `test` o `preproduction`;
- extensions PHP necessàries;
- rols de lectura i gestió;
- que tots els rols gestors tinguin també lectura;
- secrets HMAC de com a mínim 32 bytes/caràcters;
- paths signats exactes;
- `SIF_INTRANET_BASE_URL` vàlida i corresponent a l'entorn;
- skew del handoff entre 30 i 300 segons;
- fitxers del panell/API;
- esquema i taules `errors_verifactu`, `sif_incident_action` i `internal_api_request`.

Després executar el control global:

```bash
php sif/scripts/go-no-go-preproduction.php
```

El go/no-go global incorpora també la presència/configuració bàsica del circuit UC-008. Un `NO-GO` bloqueja la validació E2E fins resoldre els checks fallits. Cap dels dos scripts autoritza per si mateix el pas a producció.

## 7. E2E tècnic read-only de preproducció

Després que el preflight i el go/no-go siguin verds, executar:

```bash
export SIF_E2E_INCIDENT_PANEL_URL="https://pay-pre.prisma.cat/sif/incidencies/"
export SIF_E2E_INCIDENT_EXPECTED_HOST="pay-pre.prisma.cat"
export SIF_PRODUCTION_HOST="pay.prisma.cat"
export SIF_E2E_INCIDENT_ACTOR_ID="uc008-e2e-reader"
export SIF_E2E_INCIDENT_READ_ROLE="<ROL_REAL_DE_LECTURA>"

php sif/scripts/e2e-incidents-panel.php
```

El script:

1. es nega a executar-se si `SIF_ENV=production`;
2. exigeix URL HTTPS;
3. en `preproduction`, exigeix `SIF_E2E_INCIDENT_EXPECTED_HOST`, comprova que el host coincideix exactament i rebutja `SIF_PRODUCTION_HOST`;
4. genera handoff HMAC amb request-id únic;
5. comprova `303` i cookie de sessió;
6. obre el panell autenticat;
7. comprova CSRF i que l'actor read-only no tingui controls de gestió;
8. executa només `summary` i `list`;
9. fa `logout`;
10. comprova que la sessió queda invalidada.

El script **no** executa `open`, `assign`, `evidence`, `resolve`, `dismiss` ni `reopen`.

La sortida JSON s'ha de conservar com a evidència. Aquest E2E escriu únicament la traça anti-replay/sessió necessària per autenticar el handoff; no modifica cap incidència.

## 8. Evidència agregada UC-008

Quan preflight i E2E estiguin preparats amb les variables reals de preproducció, executar una sola comanda:

```bash
php sif/scripts/verify-incidents-panel-preproduction.php \
  | tee uc-008-preproduction-evidence.json
```

El verificador:

- es nega a executar-se en `production`;
- executa `preflight-incidents-panel.php`;
- executa `e2e-incidents-panel.php`;
- agrega els dos JSON;
- elimina de l'evidència qualsevol clau que contingui secrets/passwords;
- retorna exit code `0` només si **preflight i E2E són verds**;
- manté `production_authorized=false`: aquesta evidència no substitueix l'aprovació humana del pas a producció.

El fitxer JSON resultant és l'evidència recomanada per adjuntar a l'expedient UC-008. A la intranet-pre, el preflight standalone del bridge continua sent diagnòstic previ; l'evidència **obligatòria** del bridge queda incorporada dins de `uc-008-menu-evidence.json` per `preflight-sif-verifactu-menu.php`.

## 8 bis. Evidència E2E del gestor

El verificador agregat de l'apartat anterior és deliberadament **read-only**. Per acreditar el lifecycle real d'un gestor cal una tercera evidència separada.

Després d'exercitar manualment al panell una incidència sintètica amb:

- `TIPUS_INCIDENCIA=UC008_E2E_MANAGER`;
- `SOURCE_TYPE=UC008_E2E`;
- `ASSIGN`;
- `ADD_EVIDENCE`;
- `RESOLVE`;

executar:

```bash
php sif/scripts/verify-incident-manager-evidence.php <INCIDENT_ID> \
  | tee uc-008-manager-e2e-evidence.json
```

El script és CLI-only i read-only. No modifica incidències; verifica el resultat ja persistit, el rol gestor, actor, correlació, evidència i criteris de tancament.

Vegeu [08-evidencia-gestor-uc-008.md](08-evidencia-gestor-uc-008.md).

## 9. Proves de desplegament

1. Usuari sense rol de lectura → 403 al resum i al panell.
2. Auditor → pot llistar/veure, no pot assignar ni tancar.
3. Responsable tècnica → pot assignar, afegir evidència, resoldre, descartar i reobrir.
4. Reutilitzar el mateix handoff → 409 per replay.
5. Handoff caducat → 401.
6. Signatura modificada → 401.
7. POST d'acció sense CSRF → 403.
8. Obrir directament `/sif/incidencies/` sense sessió → no mostra dades i remet a la intranet.
9. `RESOLVED` sense evidència → 422.
10. La intranet intenta una mutació a `sifIncidents.php` → 403.
11. Validar que `SIF_PANEL_LAUNCH_SECRET` no apareix en HTML, JS, logs o respostes.
12. Verificar que la sessió SIF es destrueix amb «Sortir».
13. Amb `SIF_ENV=preproduction`, configurar `SIF_INTERNAL_INCIDENTS_URL=https://pay.prisma.cat/...` → **STOP/rebuig abans de la crida**.
14. Amb `SIF_ENV=preproduction`, configurar `SIF_PANEL_INCIDENTS_URL=https://pay.prisma.cat/...` → **STOP/rebuig abans del handoff**.
15. Amb `SIF_ENV=preproduction`, configurar `SIF_INTRANET_BASE_URL=https://intranet.prisma.cat` → el panell ha de **fallar tancat**.
16. Verificar que AJAX/assets de `sif-verifactu.php` són same-origin i que els deep-links de `pay-pre` apunten a `intranet-pre`.

## 10. Evidència necessària per tancar

- URL de **preproducció** accessible per un rol autoritzat.
- Captura/resposta del resum a `intranet-pre`.
- Captura del llistat i detall SIF.
- Prova auditor read-only.
- Prova responsable amb assignació + evidència + resolució.
- Log de replay bloquejat.
- Resultat GitHub Actions de la suite SIF.
- Resultat dels checks de la còpia de la intranet.


## 11. Validació final de les tres evidències

```bash
php sif/scripts/validate-uc008-evidence.php \
  uc-008-preproduction-evidence.json \
  uc-008-menu-evidence.json \
  uc-008-manager-e2e-evidence.json \
  | tee uc-008-closure-validation.json
```

El gate final exigeix `preproduction`, scopes correctes, menú `ALREADY_PRESENT`, bloc `menu.bridge` verd amb `internal_host=pay-pre.prisma.cat` i `panel_host=pay-pre.prisma.cat`, flux gestor complet i SHA-256 vàlids dels tres inputs.


## 11 bis. Separació obligatòria d'entorns

Abans de generar qualsevol evidència de tancament:

- `pay-pre.prisma.cat` ha de tenir `SIF_ENV=preproduction`;
- `intranet-pre.prisma.cat` ha de generar el menú amb `SIF_ENV=preproduction` o `PRISMA_ENV=preproduction`;
- el client intern de la intranet-pre ha d'apuntar a `https://pay-pre.prisma.cat`, mai a `https://pay.prisma.cat`; el codi ho valida i també exigeix coincidència entre URL i path HMAC signat;
- `SIF_PANEL_INCIDENTS_URL` de preproducció ha de resoldre a `pay-pre.prisma.cat`; el codi rebutja el host productiu;
- `SIF_INTRANET_BASE_URL=https://intranet-pre.prisma.cat` ha d'estar carregat a `pay-pre`; el panell rebutja `intranet.prisma.cat` quan `SIF_ENV=preproduction`;
- `SIF_E2E_INCIDENT_EXPECTED_HOST=pay-pre.prisma.cat` és obligatori per a l'E2E de preproducció;
- `SIF_PRODUCTION_HOST=pay.prisma.cat` permet al test fallar tancat si s'intenta provar accidentalment contra producció;
- els secrets de preproducció i producció no s'han de reutilitzar.

El gate final rebutja l'evidència del menú si no declara `environment=preproduction`.


## 12. Estat de CI del hardening 08/10/2026

El PR #236 conté els guards i proves de separació d'entorn. GitHub Actions, però, no està arribant a executar els jobs: en el re-run de `SIF PHP MySQL tests`, GitHub informa `runner_id=0`, `runner_name=""` i `steps=[]`. Per tant, abans del merge cal obtenir una execució efectiva del SHA final. L'últim baseline global executable i verd localitzat és `37240661111` (04/10/2026), **1343 passed / 0 failed**.

# UC-008 · Obertura manual, formularis i replay de tancament

Encàrrec del 26/10/2026: «implementa el cas d'us uc-008».
Base local: `c9cea2863` (main integrat al checkout). Canvis locals per revisar;
no s'afirma integració, CI o desplegament d'aquest increment.

## Fonts i límits

Llegits AGENTS, registre/protocol de decisions, dossier UC-008, codi canònic
SIF/Intranet i proves. Contrast GitHub: #236 tancada sense merge; #733 oberta;
#864 oberta, amb errors/reintents ja desenvolupats en branca. Aquesta última
és una dependència de reconciliació per al mateix `app.js`: no fusionar els dos
canvis cegament ni tractar #864 com integrada. Aquest increment implementa
l'obertura manual i adapta errors/reintents al flux complet del panell actual.
No incorpora la branca antiga #236 ni altera els workers AEAT/Redsys.

## Comportament implementat

- Gestor: formulari d'obertura amb tipus, prioritat, motiu, descripció i referències
  opcionals a factura, pagament o parella tipus/identificador de recurs.
- `actions.php` deriva `open` al servei existent després de sessió i CSRF,
  abans d'exigir l'identificador d'una incidència ja creada. El servei valida
  el rol gestor; les referències de factura/pagament es comproven a BD.
- Tots els formularis capturen errors i conserven les dades en fallar. Una resposta
  exigeix HTTP correcte i `ok === true`. Després d'èxit s'actualitzen resum,
  llista i detall; un error de refresc indica que l'acció ja ha estat acceptada.
- Doble enviament del mateix formulari bloquejat fins acabar el refresc. Xarxa/5xx:
  mateix payload i incidència reutilitzen clau/correlació en memòria de la pestanya.
  Payload canviat, resposta 4xx o èxit creen una nova identitat en l'acció següent.
  No hi ha reintent automàtic ni persistència al navegador.
- Incidència tancada: mostrar reobertura; activa: assignació, evidència i tancament.
  El backend continua decidint les transicions.
- Replay de RESOLVE/DISMISS: sota lock, exigir estat de tancament coincident i
  mateix criteri que la capçalera. Després de REOPEN, una clau de tancament
  anterior retorna 409 i no modifica capçalera/journal. Un nou tancament necessita
  nova clau. No es reescriuen hashes ni es necessita migració.

La Intranet conserva lectura i llançament; les mutacions només són al SIF.
Aquest increment aplica els contractes existents d'UC-008 i el pendent #733,
sense política fiscal nova.

## Proves reproduïbles

- `node --check sif/public/sif/incidencies/app.js`.
- `PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH=/usr/bin/chromium node sif/tests/browser/incident-panel.cjs`
  (o ometre variable quan Playwright tingui Chromium instal·lat).
- `php sif/tests/run-uc008-lifecycle.php` — suites PHP/MySQL: IncidentLifecycleTest, IncidentConcurrencyTest,
  IncidentOpenJournalAtomicTest, IncidentPanelUiContractTest,
  IncidentReadProjectionTest, IncidentPanelLaunchAuthenticatorTest,
  PanelLaunchSecurityTest i IncidentInternalApiSecurityTest.

Navegador Chromium amb plantilla/script reals i API/sessió sintètiques: obertura,
resposta incerta/replay amb payload idèntic, preservació/reset de formulari,
evidència, 500, doble submit, requisit d'evidència de resolució i visibilitat
segons estat. No acredita HMAC/CSRF HTTP reals ni hosting.

En executar les suites s'han corregit fixtures preexistents: nom de taula
`incident_action` → `sif_incident_action`, qualificació `\\PDO` i request_id
absents en actors de proves. Es conserven les assertions de seguretat.

Acceptació PRE, menú/sessió/rols reals, configuració i evidències d'entorn de #733
continuen pendents. Sense FTP, flags, DDL operativa ni desplegament.

## Resultat local del 26/10/2026

PHP 8.4 (imatge local `verifactu-php:8.4`), MySQL 8.4.13 en instància
aïllada `sif_test`: **42 PASS / 0 FAIL** a les vuit suites seleccionades.
Node 24.19.0 + Chromium: **4 escenaris agrupats PASS**, amb assertions sobre
payload/clau idempotent, CSRF enviat, formularis, estats i absència d'errors JS.
Resolver d'enllaços d'entorn: **6 PASS / 0 FAIL**. Lint PHP dels tres fitxers
de producció modificats, sintaxi Node i `git diff --check`: PASS.
Aquests resultats corresponen a l'arbre local modificat, no a la CI ni al hosting.

## Continuació: reconciliació #864 sobre el panell local

Petició expressa de continuació: «fes» (26/10/2026).
Font #864 reconsultada: OPEN/DRAFT, HEAD
`8cece654a141f8e97e16058d1a5f2ffa2ae80e6d`; no fusionada.
Runner font `9f7007fb7b5643b88cb7182b65dff4a6b196ff32` recuperat via
GitHub i promocionat selectivament a `sif/tests/run-uc008-panel-mutations.cjs`.
Adaptacions: classList funcional, botons submit i missatges d'èxit de l'actual
plantilla. Les 51 assertions/casos font es conserven semànticament.

Control negatiu amb aquestes adaptacions contra el panell de l'increment
anterior: **41 PASS / 10 FAIL / 51**. Reprodueix l'absència del missatge
de resultat incert en xarxa/500. Correcció: feedback explícit i conservar
identitat també quan HTTP 200 conté JSON invàlid o `ok` ambigu. Només
400–499 constitueixen denegació definitiva; no tot status inferior a 500.
JSON null es tracta com una resposta no acreditada, amb error controlat.

Resultat Node CLI natiu: **51/51 casos font PASS**, més sis regressions
locals (cinc replays de JSON invàlid/ambigu i rol lector sense alta),
**57 PASS / 0 FAIL**. Chromium: els quatre escenaris agrupats anteriors
reexecutats, tots PASS. Workflow no-DB ampliat amb aquest runner i Node 22;
configuració de CI preparada, sense afirmar execució remota.

### Relació amb #1176 i límits d'integració

També reconsultada #1176: OPEN/DRAFT, HEAD
`b800b8a87c509746fe318acf0a0afb2cfc44588c`. Conté una candidata diferent
i més àmplia (UC-008/081), amb custòdia local/pre-submit i claim de dispatch
experimentals OFF/DEV. No està a main. Les decisions de ledger, binding
immutable de payload i recuperació manual continuen pendents a la seva font.
Aquest port no substitueix aquella candidata ni afirma absorbir-la: manté
la semàntica de #864 en memòria, més l'obertura manual local, sense importar
DDL o inventar una aprovació. En una futura composició amb #1176 cal preservar
les seves garanties més fortes; no sobreescriure'n `app.js` amb aquest fitxer.
La reconciliació funcional de #864 queda feta en l'arbre local, no és un merge
de #864/#1176 a main ni tanca #733.

### Validació al hosting bloquejada per infraestructura

`environment_status` observat current=true, xarxa restricted/enforced, sense
secrets, runtime_variables ni outbound_identities. Els hosts PrisMa no estan
a effective_allowed_hosts; cap accés TCP/VPN configurat. No s'ha intentat
saltar la política ni connectar amb credencials d'un altre entorn.
No hi ha prova real HTTP, sessió/RBAC, menú, preflight remot o PRE E2E.
Per reprendre-la cal habilitar l'accés als hosts DEV/PRE corresponents i
configurar credencials/sessió de prova a l'entorn; mai escriure secrets al repo.

[Evidència local amb SHA-256 i límits](../../05-proves-i-evidencies/UC-008/2026-10-26-reconciliacio-864-local.json).

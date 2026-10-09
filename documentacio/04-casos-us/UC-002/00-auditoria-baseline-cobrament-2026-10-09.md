# UC-002 — Auditoria de la frontera de pagaments (baseline parcial)

**Data:** 2026-10-09. **Estat:** AUDITORIA ESTÀTICA PARCIAL VERIFICADA PER FITXER I REF, **NO** tancament funcional ni desplegament.
**Tall base:** `main@58c04cfaf026450ba486f3747284be4698044c15`.
**Àmbit:** pàgina `alumnes-pagaments.php`, JavaScript `js/alumnes-pagaments.js` i tres endpoints de mutació d'intranet. No s'ha verificat tot el cicle fiscal, Redsys, esquema MySQL, preproducció ni producció.

## 1. Quatre perspectives separades

| Estat | Evidència contrastada | Conclusió per aquest subflux |
| --- | --- | --- |
| **ORIGINAL** | `original/intranet/ajax/alumnes/efectuarPagament.php` (blob `ff46d67acc3e3a85ccca76b13b9add6f3d55deb3`), 42 línies | Llegeix paràmetres de `$_GET`, obre sessió i crida el mètode legacy `Intranet::efectuarPagament(...)`; no hi ha guard explícit de POST/CSRF al controlador llegit |
| **ACTUAL PRODUCCIÓ** | **Cap inventari de commit/hash desplegat ni prova de servidor** | **NO VERIFICAT**. No confondre ORIGINAL, `main` ni la PR amb el codi efectivament desplegat |
| **DESENVOLUPAT — main** | `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php` (blob `c8494ae641e924352e5cb92b81bfd1278761c659`), 238 línies | Exigeix POST, comprova origen/autorització i crida SIF; **sense comprovació explícita de token CSRF en aquest endpoint** al tall |
| **DESENVOLUPAT — PR #242** | Branca `fix/uc-002-payment-workspace-cutover-2026-10-08` (head examinat `8c3bb9d0d84fc869004aec8f84c79c6d850de8a1`) | Incorpora comprovació CSRF i inhabilita dues rutes llegades. **No integrat a main**; proves executable/CI no acreditades |
| **FINAL** | Criteri arquitectònic: les mutacions de factura/cobrament han de passar per adaptador autenticat i SIF; rutes GET mutadores retirades | **DISSENY OBJECTIU / PENDENT** de verificació E2E, integració, permisos i desplegament |

**Nota sobre fonts:** `codi-drive/intranet-actual/` és còpia del projecte, no certificat d'entorn. `original/` és el registre immutable de codi aportat, no necessàriament el `PROD` de 2026.

## 2. Diferència per endpoint

| Component (ruta relativa a la intranet) | ORIGINAL | `main` examinat | PR #242 examinada |
| --- | --- | --- | --- |
| `ajax/alumnes/efectuarPagament.php` | `ff46d67a`: `GET`, `Intranet::efectuarPagament` | `c8494ae6`: `POST` + JSON; origen/rol; client SIF | `b9611b0a`: afegeix token de sessió + capçalera `X-CSRF-Token` i `hash_equals` abans de registrar |
| `ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php` | `46d8277e`: mutació legacy via `GET` | Mateix blob `46d8277e`: sense canvi respecte l'original | `2baa1dd1`: resposta `410`, `mutation_performed=false` |
| `ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php` | `627575a7`: mutació + notificació via `GET` | Mateix blob `627575a7` | `2baa1dd1`: resposta `410`, `mutation_performed=false` |

Les dues rutes llegades de consulta són efectivament **idèntiques en SHA entre original i main** en aquest tall. L'absència de guard local no prova absència de qualsevol defensa externa (proxy/config); el risc de mutació per GET al codi llegit queda **documentat**.

## 3. Pàgines, apartats i activitat

### 3.1 Pantalla `alumnes-pagaments.php` i JS

- **ORIGINAL:** el controlador antic de pagaments recupera dades des de `GET` i delega a l'objecte de sessió de la intranet. No s'ha localitzat el punt de navegació precís en aquesta passada.
- **DESENVOLUPAT (main):** la pàgina del workspace existeix, i el JS `codi-drive/intranet-actual/js/alumnes-pagaments.js` (blob `ae4c48f87d5487d4a6085205ac9a11f6e05acf90`) fa una petició `POST` per al registre principal. El JS també té peticions `GET` en altres apartats: **no interpretar tots els GET com mutacions**.
- **PROPOSTA PR #242:** la pàgina genera `csrf_alumnes_pagaments` amb `random_bytes(32)`, exposa metadada HTML i el JS envia `X-CSRF-Token` a les peticions JSON. El servidor contrasta `hash_equals`.
- **ACTUAL PRODUCCIÓ:** sense hash i evidència del servidor, no es pot dibuixar un flux de producció fiable.

### 3.2 Registrar cobrament al workspace

```mermaid
sequenceDiagram
  autonumber
  participant U as Operador intranet
  participant W as Workspace / JS
  participant E as efectuarPagament.php
  participant A as Autorització / sessió
  participant S as API SIF
  U->>W: Sol·licita cobrament
  W->>E: POST JSON
  E->>A: Origen i permisos
  Note over E,A: Main: CSRF de token no identificat al controlador
  A-->>E: Actor i rols
  E->>S: registerPayment / issueInvoiceWithPayment
  S-->>E: Resposta de l'API
  E-->>W: Resposta JSON
```

**Abast del diagrama:** lectura de codi `main`; no equival a prova de crida real, idempotència comprovada o transacció fiscal executada. La proposta #242 insereix comprovació CSRF entre autorització i crida SIF.

### 3.3 Rutes heretades de consulta d'informació

```mermaid
flowchart TD
  A[Consulta informació / acció legacy] --> B{Branca de codi?}
  B -->|original o main| C[GET i crida a mètode mutador legacy]
  B -->|PR #242| D[HTTP 410: ruta retirada]
  C --> E[Persistència / notificació: no examinada internament]
  D --> F[Cap mutació executada en aquest controlador]
```

**Pendent:** verificar consumidors de les dues rutes, especialment botons, modals i callbacks JS. Retirar un endpoint sense actualitzar els seus consumidors podria tallar funcionalitat existent.

## 4. Dependències revisades i mancances de cobertura

A `main`, `efectuarPagament.php` importa cinc peces locals: `LegacyInvoiceReadContext.php`, `LegacyInvoiceMutationAuthorization.php`, `SifAuthenticatedActor.php`, `SifInternalApiClient.php` i `SifPaymentWorkspace.php`. No es poden copiar només aquests endpoints a `intranet/` sense el context de la pàgina, sessió, les classes i les rutes AJAX.

L'original importa `ConnexioIntranet.php`, `ConnexioWeb.php`, `Text.php`, `Date.php`, `Usuari.php`, `Intranet.php` i `inc/missatgesError.php`. La candidata conté la classe arrel `Intranet.php`, però `original/intranet/` pot estar incomplet en aquesta àrea: **no assumir** que totes les dependències estan presents perquè l'endpoint antic sigui visible.

**No verificat en aquest lot:** taules i camps SQL afectats pels mètodes de `Intranet`, emissions fiscals i cadena hash, autoritzacions a BD, concurrència, idempotència, notificacions enviades, HTML/modal alternatius, rutes rewrites, altres factors CSRF, versions PHP/MySQL, evidència TEST/PREPROD/PROD.

## 5. Proves i traçabilitat

| Cas o invariant | Estat de verificació | Evidència / manca |
| --- | --- | --- |
| `POST` requerit pel registre principal a main | **IMPLEMENTAT (lectura)** | Guard de mètode del blob `c8494ae6`, línies 11–15 |
| Autorització i origen a main | **IMPLEMENTAT (lectura)** | Línies 27–34; no s'ha fet una prova amb rols |
| CSRF a main | **PENDENT** | Token explícit absent al controlador examinat |
| CSRF al codi PR #242 | **IMPLEMENTAT A BRANCA, NO VERIFICAT** | Blob `b9611b0a` (línies 35–41), HTML i JS de la mateixa branca |
| Tombstone de les dues rutes GET | **IMPLEMENTAT A BRANCA, NO VERIFICAT** | Blobs `2baa1dd1`, amb `HTTP 410` |
| Prova estàtica dirigida | **DOCUMENTADA A BRANCA, NO EXECUTADA AQUÍ** | `sif/tests/Integration/Uc002LegacyPaymentBoundaryTest.php`, blob `709358e14e13d6b84ac1f2f270d542ece8a122ed` |
| Resposta a GET/CSRF incorrecte en runtime | **PENDENT** | Proves HTTP no executades |
| Connexió SIF, IDPAG, idempotència, insercions i reintents | **PENDENT** | Requereix proves d'integració MySQL/SIF i evidències |
| ACTUAL PRODUCCIÓ | **PENDENT** | Sense SHA ni acta de desplegament |

### Bloqueig d'integració

La PR [#242](https://github.com/orgmeriemprismacat-del/verifactu/pull/242) té com a base `integration/uc-001-delivery-candidate-2026-10-08`, no `main`, i una divergència considerable. **No fer merge directe ni portar tota la branca al directori `intranet/`.** Primer reconciliar les dependències d'UC-001, revisar el diff efectiu contra main, proves i consumidors, i separar el canvi funcional de la reorganització.

## 5 bis. Avenç posterior: endpoints segregats i consumidors del modal

La PR [#277](https://github.com/orgmeriemprismacat-del/verifactu/pull/277) ha integrat dos tombstones independents a `intranet/ajax/alumnes/`, validats amb `php -l` i proves PHP CLI (GET/POST a cada ruta). **No s'han desplegat** ni s'ha resolt el cutover integral d'UC-002.

Una lectura directa ha identificat el consumidor a `alumnes-mostrar-alumne.php` i `js/alumnes-mostrar-alumne.js`. [Vegeu l'auditoria de dependències i bloqueig NO_GO](01-consumidors-get-pagaments-2026-10-09.md). El modal conserva `GET` per desar i desar/notificar; s'ha de migrar abans d'activar la retirada legacy.

## 6. Proper gate per crear un paquet `intranet/`

1. Localitzar tots els consumidors actuals de les tres rutes i confirmar quins són lectures o mutacions.
2. Resoldre l'autenticació, CSRF, permisos i contracte del workspace amb proves HTTP reproduïbles, no només assertions sobre strings.
3. Conciliar la PR #242 i evitar portar-hi commits aliens d'UC-001.
4. Identificar els fitxers de codi i els assets necessaris per executar el workspace (PHP, JS, plantilles, CSS, connexions/config no sensible).
5. Fixar SHA i proves d'integració amb el SIF sense tocar `sif/` artificialment.
6. Només llavors preparar un PR de codi en `intranet/`, amb rutes de tests/CI actualitzades atòmicament i rollback documentat.

**Decisió del lot:** no s'han mogut ni copiat executables. Aquesta fitxa és una auditoria parcial de fonts examinades; no constitueix tancament UC-002.

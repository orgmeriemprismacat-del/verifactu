# UC-002 — Reconciliació del modal de consulta, frontera econòmica i UML per acció

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-002.** La descripció antiga d'API sense autenticació i de gateway pendent queda desfasada: register.php autentica HMAC, comprova rols i restringeix la ruta a cobraments manuals. El validador exigeix suma exacta de les assignacions.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Tall Git comprovat:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` (2026-10-09).  
**Estat:** auditoria ESTÀTICA CONTRASTADA dels fitxers enumerats. NO acredita runtime, acceptació ni producció.  
**Vinculació:** [00-auditoria-baseline-cobrament-2026-10-09.md](00-auditoria-baseline-cobrament-2026-10-09.md) i [01-consumidors-get-pagaments-2026-10-09.md](01-consumidors-get-pagaments-2026-10-09.md). No substitueix aquests registres.

## 1. Troballa crítica que condiciona el cutover

`alumnes-mostrar-alumne.php` carrega explícitament `/js/alumnes-mostrar-alumne.js?ver=2.1` (línia 53). En aquesta còpia de `main`, `guardarPagamentInfo('save')` i `guardarPagamentInfo('save-send')` del JS (línies 1452–1458) invoquen dos endpoints diferents per `GET` (línies 1492–1510), passant en la mateixa petició dades econòmiques, administratives i de reclamacions.

- `save` -> `guardarDadesPagament_ConsultaInformacio.php`, que a l'ORIGINAL (línies 17–31) delega a `Intranet::guardarDadesPagament_modalsresultatCerca(...)`.
- `save-send` -> `guardarEnviarDadesPagament_ConsultaInformacio.php`, que a l'ORIGINAL (línies 17–34) executa l'anterior mutació **i** `Intranet::enviarNotificacioObsPagament_modalsresultatCerca(...)`.
- El JS espera `dataType: "html"` i dedueix èxit de no trobar "Error/error" al text (línies 1512–1522); una resposta HTTP 410 entra al callback d'error, no en un flux de substitució funcional.
- A `main` ja existeixen els dos tombstones independents a `intranet/ajax/alumnes/`: HTTP 410, `mutation_performed=false`; són el canvi fusionat per PR #277. No són un cutover usable del modal, ni impliquen desplegament.
- `codi-drive/intranet-actual` conserva els endpoints legacy, mentre `intranet/` és candidat de codi modificat. No confondre les dues rutes del repositori ni substituir fitxers al servidor fins resoldre els consumidors.

**Decisió NO_GO:** No desplegar els tombstones com a substitució efectiva de les rutes legacy mentre els consumidors del modal segueixin actius sense una alternativa autenticada, amb contracte de negoci, proves i rollback.

## 2. Manifest exacte de fonts i quatre estats

| Component i línies | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT / `main` | FINAL |
|---|---|---|---|---|
| Registre principal `ajax/alumnes/efectuarPagament.php` | `original/...` blob `ff46d67acc3e3a85ccca76b13b9add6f3d55deb3`, 17–28: `$_GET` i `Intranet::efectuarPagament` | NO VERIFICAT | `codi-drive/intranet-actual/...` blob `c8494ae641e924352e5cb92b81bfd1278761c659`, 11–34: POST, origen, sessió/permís i client SIF; token CSRF local explícit no trobat. PR #242 blob `b9611b0a2f7beff9578679133a04fa3409c94f29`, 35–41, hi afegeix el guard | POST + sessió + permís + CSRF + decisió SIF + resultat idempotent; encara no verificat en runtime |
| `guardarDadesPagament_ConsultaInformacio.php` | `original/intranet/ajax/alumnes/...` blob `46d8277e43e58f57bf91a8dd5346089b22c36b5f`, 17–31: GET/mutació legacy | NO VERIFICAT | `intranet/ajax/alumnes/...` blob `2baa1dd17eef3a195bd03bd4cc4998771526647d`, 3–14: 410 sense mutació; `codi-drive/intranet-actual` continua amb versió legacy | Accions del modal migrades segons semàntica real; tombstone activable només després d'acceptació |
| `guardarEnviarDadesPagament_ConsultaInformacio.php` | `original/intranet/ajax/alumnes/...` blob `627575a766158d3d26013ffb82c041131c2ad5d2`, 17–34: GET/mutació + notificació | NO VERIFICAT | Mateix tombstone blob `2baa1dd1...` a `intranet/`; còntra consumidors no migrats | Persistència i notificació amb resultat verificable i prevenció de duplicats, sense GET mutador |
| Fitxa alumne / modal | ORIGINAL complet no contrastat; no extrapolar | NO VERIFICAT | `codi-drive/intranet-actual/alumnes-mostrar-alumne.php` blob `83d6165b3e0fb243e475cbf5663b0dd6cc316e69`, 53; `js/alumnes-mostrar-alumne.js` blob `e2c11a4db8b19b3783ac859a46fabe1ea91dec95`, 1452–1547 | Flux de consulta i edició sense mutation GET, amb identificació semàntica |
| Workspace `alumnes-pagaments.php` | original funcional no verificat com a pantalla | NO VERIFICAT | `codi-drive/intranet-actual/alumnes-pagaments.php` blob `70582a23f0637ed99fb0683f89a1240339d7f0df`, 3–46; PR #242 blob `dabe3438eb799c4dfa17e0a42b863ca3823312d7`, 5–28, incorpora meta CSRF | Adapter a SIF, cap writer econòmic legacy |
| API SIF `payments/register.php` | no aplicable al codi original recuperat | NO VERIFICAT | `sif/public/api/payments/register.php` blob `62311110809ece8b2142a3944ec7177446b6f45d`, 24–95: POST, autenticació HMAC, allowlist rols, `PaymentActionGateway` i `PaymentService` | Acceptació en MySQL/entorn, idempotència econòmica i ledger íntegre |

**ORIGINAL incomplet:** `original/intranet/Intranet.php` NO s'ha pogut localitzar a `main`; existeixen rutes originals que fan `include '../../Intranet.php'`, però no s'ha auditat la implementació interna d'aquests mètodes en aquesta font. No certificar les escriptures SQL exactes del llegat sense recuperar-les i fixar-ne el SHA.

**No confondre repositori amb entorn:** cap SHA efectivament desplegat a TEST/PREPROD/PROD aportat a aquesta auditoria.

## 3. Descomposició per camps del modal — NO equiparar tot a «registrar cobrament»

| Camp enviat pel JS, línies 1464–1507 | Semàntica que indica el nom / ús aparent | Verificació i destí |
|---|---|---|
| `idInsc` | Identificació d'inscripció | Validar contra servidor, factura i autoria; mai confiar només en ID del navegador |
| `apagar`, `pagament`, `datapag` | Imports i data econòmics | Determinar si són un cobrament nou, valor informatiu, rectificació o estat antic; només un cobrament real confirmat pot usar UC-002 |
| `idpag`, `factura` | Referències comercials/fiscals | Reconciliar amb `UUID_FACTURA`/`fact_rels`/inscripció; impedir factures inventades o sobreassignació |
| `pagobs`, `comfraccio` | Observacions/fraccionament | No crear `payment_transaction` per una anotació |
| `fraccio` | Configuració fraccionament | Revisar les regles i la UC responsable abans de canviar cap calendari de cobrament |
| `datarec`, `rec`, `recPag` | Reclamació i recordatori/avís | Separar la mutació de reclamació i l'enviament de missatges; revisar dependència d'UC-012/UC-024 sense assumir que un avís és un cobrament |

**Troballa posterior verificada:** els dos mètodes s'han recuperat i contrastat a les dues còpies de `codi-drive/`: `guardarDadesPagament_modalsresultatCerca` executa un `UPDATE inscripcions` que sobrescriu imports i reclamacions, mentre `enviarNotificacioObsPagament_modalsresultatCerca` crea dos correus SMTP immediats. Vegeu [03-sql-legacy-notificacions-2026-10-09.md](03-sql-legacy-notificacions-2026-10-09.md) amb SHA, SQL i línies. Cal separar funcionalment actualització administrativa, cobrament, reclamació i notificació; NO migrar tots els camps a `registerPayment()`.

## 4. UML — flux del modal a `main` (CODI DESENVOLUPAT, NO PRODUCCIÓ)

### 4.1 Classes/funcions ACTUAL — derivades del contracte invocat

`AlumnePageJS` representa funcions JS, no una classe PHP existent. Els dos mètodes `Intranet` consten invocats pels endpoints originals; implementació interna no contrastada.

```mermaid
classDiagram
  class AlumnePageJS {
    +guardarPagamentInfo(type)
    +guardarResultatPagamentInfo(textFuncio)
  }
  class GuardarDadesPagamentEndpoint {
    +GET(params)
  }
  class GuardarEnviarDadesPagamentEndpoint {
    +GET(params)
  }
  class IntranetLegacy {
    +guardarDadesPagament_modalsresultatCerca(...)
    +enviarNotificacioObsPagament_modalsresultatCerca(...)
  }
  AlumnePageJS --> GuardarDadesPagamentEndpoint : save
  AlumnePageJS --> GuardarEnviarDadesPagamentEndpoint : save-send
  GuardarDadesPagamentEndpoint --> IntranetLegacy : invoca
  GuardarEnviarDadesPagamentEndpoint --> IntranetLegacy : invoca dues accions
```

### 4.2 Seqüència ACTUAL del consumidor existent

```mermaid
sequenceDiagram
  autonumber
  actor O as Operador
  participant J as alumnes-mostrar-alumne.js
  participant E as Endpoints ConsultaInformacio
  participant L as Intranet legacy
  O->>J: Desar o Desar i enviar
  J->>E: GET amb imports, idInsc, dades i reclamació
  alt Endpoint legacy original / codi-drive
    E->>L: guardarDadesPagament_modalsresultatCerca(...)
    opt Desar i enviar
      E->>L: enviarNotificacioObsPagament_modalsresultatCerca(...)
    end
    E-->>J: HTML/text
    J-->>O: Èxit segons contingut textual / error
  else Tombstone candidat intranet/
    E-->>J: HTTP 410 + JSON sense mutació
    J-->>O: Callback fail; acció no completada
  end
```

### 4.3 Activitat ACTUAL

```mermaid
flowchart TD
  A[Operador edita el modal] --> B{save o save-send?}
  B -->|save| C[GET guardarDadesPagament]
  B -->|save-send| D[GET guardarEnviarDadesPagament]
  C --> E{Versió de ruta}
  D --> E
  E -->|Legacy| F[Crida mètodes Intranet]
  E -->|Tombstone| G[410 sense mutació]
  F --> H[Tractament de resposta HTML]
  G --> I[Callback d'error]
```

## 5. UML FINAL objectiu — disseny NO IMPLEMENTAT / NO VERIFICAT

Els noms de serveis d'aquesta subsecció són **responsabilitats conceptuals**; no s'afirma que aquestes classes existeixin ni que els seus mètodes s'hagin implementat. Reutilitzar els serveis SIF reals abans de crear-ne de nous.

### 5.1 Classes/serveis FINAL previstos

```mermaid
classDiagram
  class ModalPaymentCommandAdapter {
    +validateSessionRoleCsrf(command)
    +classifyAction(command)
  }
  class PaymentDetailsUpdater {
    +updateMetadata(command)
  }
  class ExistingSifPaymentAdapter {
    +registerVerifiedCharge(command)
  }
  class ClaimReminderHandler {
    +updateClaimOrReminder(command)
  }
  class NotificationOutbox {
    +enqueueAfterCommit(commandId)
  }
  ModalPaymentCommandAdapter --> PaymentDetailsUpdater : metadades
  ModalPaymentCommandAdapter --> ExistingSifPaymentAdapter : cobrament real
  ModalPaymentCommandAdapter --> ClaimReminderHandler : reclamació
  ClaimReminderHandler --> NotificationOutbox : notificació confirmada
```

### 5.2 Seqüència FINAL prevista per cada acció

```mermaid
sequenceDiagram
  autonumber
  actor O as Operador
  participant M as Modal JS migrat
  participant A as Adaptador autenticat
  participant C as Classificador servidor
  participant S as SIF / servei específic
  participant N as Outbox
  O->>M: Desar / Desar i notificar
  M->>A: POST JSON + CSRF + command_id
  A->>A: Sessió, origen i rol
  A->>C: Rellegir estat i classificar camps
  alt Nou cobrament contra factura SIF existent
    C->>S: registerPayment (idempotent)
    S-->>C: CREATED / REUSED / CONFLICT / RETRY / ERROR
  else Metadades o reclamació
    C->>S: Operació específica autoritzada
    S-->>C: Resultat transaccional tipificat
  else Ambigüitat
    C-->>A: 409/422 sense mutació
  end
  opt Desar i notificar + commit confirmat
    C->>N: Programar notificació deduplicada
  end
  A-->>M: JSON amb resultat inequívoc
  M-->>O: Estat fidel al resultat servidor
```

### 5.3 Activitat FINAL prevista

```mermaid
flowchart TD
  A[POST autenticat] --> B{Origen, rol i CSRF vàlids?}
  B -->|No| Z[4xx sense mutació]
  B -->|Sí| C[Rellegir inscripció, factura i dades]
  C --> D{Acció semànticament identificable?}
  D -->|No| Z
  D -->|Metadades| E[Servei de dades administratives]
  D -->|Reclamació| F[Servei de reclamacions]
  D -->|Cobrament| G{Factura SIF existent i assignació clara?}
  G -->|No| Z
  G -->|Sí| H[PaymentService + idempotència + ledger]
  E --> I{Commit confirmat?}
  F --> I
  H --> I
  I -->|No| J[Rollback / retry / error tipificat]
  I -->|Sí| K{Sol·licitat enviar notificació?}
  K -->|Sí| L[Outbox deduplicat]
  K -->|No| M[JSON resultat i refresc]
  L --> M
```

## 6. Matriu de traçabilitat incremental

| Acció / evidència | Pantalla i codi | Dades / servei | UML | Prova | Estat |
|---|---|---|---|---|---|
| UC002-A01 Registrar cobrament principal | `alumnes-pagaments.php` + JS + `ajax/alumnes/efectuarPagament.php` | `sif/public/api/payments/register.php`, `PaymentService::registerPaymentInTransaction`; `payment_transaction`, `payment_allocation` | Flux workspace a document 00; API en aquesta fitxa | Proves SIF a PR #215; E2E NO EXECUTADA | IMPLEMENTAT parcial a main; CSRF al PR #242; NO VERIFICAT runtime |
| UC002-A02 Desar modal | `alumnes-mostrar-alumne.js` 1452–1510; endpoint original `guardarDades...` | `Intranet::guardarDadesPagament_modalsresultatCerca`; `UPDATE inscripcions` contrastat a `codi-drive/intranet-actual/Intranet.php` 1064–1067/7557–7562; vegeu 03 | 4.1–4.3 / 5.1–5.3 | Prova E2E modal pendent | PENDENT migració semàntica; 410 implementat sense consumidor |
| UC002-A03 Desar i notificar | Mateix JS; endpoint original `guardarEnviar...` | Mètode guardar + `enviarNotificacioObsPagament_modalsresultatCerca`, SMTP directe per constructor `MailSMTPComvive.php` línia 71; outbox FINAL PENDENT; vegeu 03 | 4.1–4.3 / 5.1–5.3 | Duplicats / després de commit / retry pendents | PENDENT; no equivale a nou cobrament |
| UC002-A04 Retirada GET | `intranet/ajax/alumnes/guardarDades...` i `guardarEnviar...` | Cap accés BD: 410 | 4.2, 4.3 | PR #277: `php -l`, 4 simulacions CLI segons evidència del PR | IMPLEMENTAT i FUSIONAT, **NO DESPLEGAT/NO E2E** |
| UC002-A05 Seguretat SIF | `sif/public/api/payments/register.php` 24–95 | `InternalApiAuthenticator`, allowlist, `PaymentActionGateway` | Flux SIF a fitxa PR #215 | Preflight `preflight-uc002-payment.php` a PR #215, no executat aquí | IMPLEMENTAT main parcial, validació entorn pendent |

## 7. Reconciliació de PR i ownership

- [PR #277](https://github.com/orgmeriemprismacat-del/verifactu/pull/277): **MERGED** a `main`, merge `64636cd59e1d6ddbb827097110ff2b69f7fee361`. No recrear els dos tombstones.
- [PR #215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215): **OPEN/DRAFT, no mergeable** en la consulta; head `bbe8538b42bbb53403a32bb23639fc9083011873`, 52 fitxers, inclou SIF/ledger/UML/runbook i necessita reconciliar `main` més acceptació real. No cherry-pick del lot complet.
- [PR #242](https://github.com/orgmeriemprismacat-del/verifactu/pull/242): **OPEN/DRAFT**, base apilada sobre [PR #229](https://github.com/orgmeriemprismacat-del/verifactu/pull/229), head `6442f447d50a6ba1dfba2f8241c01b1c8a7d1b67`; afegeix CSRF però **no migra el modal consumidor** i arrossega dependències UC-001 contra `main`. Cal extreure només els canvis compatibles i no duplicar #277.
- `audit/uc-002-baseline-quatre-estats-2026-10-09` i `audit/uc-002-reconciliada-2026-10-04` contenen treball anterior; conservar. Aquesta auditoria incremental no reescriu `00` ni `01`, ni mou codi.
- `original/` IMMUTABLE; `sif/` sense duplicar; `codi-drive/` fonts de contrast; `intranet/` només fitxers modificats i dependències resoltes; altres canals no afectats en aquest lot.

## 8. Criteris d'acceptació i proves concretes pendents

1. **Fet en còpies de contrast:** mètodes `Intranet.php`, SQL `UPDATE inscripcions` i dos enviaments `MailSMTPComvive` identificats a [03](03-sql-legacy-notificacions-2026-10-09.md) amb blob i línies. **Pendent:** localitzar font original històrica si existeix, validar el desplegament real i establir el contracte funcional de cada camp abans d'aprovar la semàntica FINAL.
2. Inventariar totes les crides dels dos endpoints i variants `.min.js`/`-prova.js`; identificar quin JS es carrega realment per cada pàgina i el seu estat de desplegament.
3. Desglossar amb persona responsable funcional: **cobrament nou / correcció informativa / fraccionament / reclamació / notificació**. Un canvi de metadades no pot generar un cobrament nou.
4. Crear l'adaptador POST amb sessió, rol, same-origin, CSRF, `command_id`/payload idempotent quan hi ha diners i relectura servidor; proves HTTP per 401/403/405/409/422 i absència de side effects.
5. Garantir que `save-send` no notifica si falla la mutació requerida; reintents no creen dobles avisos; model outbox o equivalent verificat.
6. Cobrar únicament contra factura SIF reconciliada, sense sobreassignació, amb cas duplicat/reintent, dues peticions concurrents, saldo i `ID_INSC`; incloure MySQL i proves dirigides de PR #215.
7. Executar cutover i rollback en TEST/PREPROD, inclosos GET antics, nou modal, CSRF, E2E i hash real del codi desplegat. **No executar producció** en aquesta auditoria.
8. Comprovar si GitHub Actions ja executa steps; diferenciar scripts presents, resultats locals, CI i evidència preproducció.

**Resultat d'aquest tall:** documentat i fonts estàtiques traçades; NO_GO funcional per consumidor legacy, NO_GO de desplegament, UC-002 NO COMPLETADA. Cap prova, migració, canvi funcional o deploy s'atribueix a aquest document.

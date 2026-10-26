# UC-076 — consumidor Intranet, execució i recuperació

## Tall i límit del lliurament

Main reconsultat: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
Base d'aquest increment #1316: `a146a0fd41ff3ed045c5c42c1a7737bf9c669401`;
backend UC-076 `de479894352dc6b3d0e8036d987b1a198352bb9b` ja **en branca**,
no integrat. Les fonts del consumidor, els SHA/empreintes i els resultats
s'identifiquen al [manifest i evidència](../../05-proves-i-evidencies/UC-076/2026-10-26-intranet/README.md).

La responsable demana continuar la implementació. Aquest increment completa
un consumidor específic de la subsanació autoritzada; no implementa un altre
classificador general de tractaments, una pantalla comuna alternativa ni una
font per canviar dades d'una factura emesa. La variant suportada continua sent
registre incorrecte / factura immutable correcta (`FROZEN_INVOICE_V1`).

## Recorregut executable

| Entrada/fase | Consumidor | Autoritat i efecte real |
| --- | --- | --- |
| GET sense paràmetres | `/uc076-registre-subsanacio.php` | Gate OFF abans de sessió/HTML/CSRF; sessió, lectura i edició factura, rols refrescats i scope fiscal explícit. No consulta fiscal ni escriptura automàtica en obrir. |
| POST `prepare` | `/ajax/alumnes/uc076-registre-subsanacio.php` → `Uc076SubsanationWorkflow` | UUID, causa configurada, modalitat declarada i justificació humana. Referència i clau funcional generades al servidor. `preview_record` SIF valida modalitat/font real i retorna proposta/fingerprint. Cap decisió o registre nou. |
| POST `approve` amb confirmació i operació | Mateix adaptador → `approve_record` | Només usa input/evidència/fingerprint conservats a la sessió. Guarda `APPROVAL_UNKNOWN` abans d'HTTP. UC-074 crea o recupera la decisió autoritativa i el seu comandament immutable. |
| POST `execute` amb confirmació i operació | Mateix adaptador → `execute_record` | Envia **només** tipus, factura i UUID d'aprovació. Guarda `EXECUTION_UNKNOWN` abans d'HTTP. L'únic writer crea registre/control/cua/cadena/auditoria atòmicament, amb revalidació de font/rol/política. |
| POST `refresh` | Mateix adaptador → `get_record` | Consulta real, sense escriptura fiscal. Retorna factura, motiu, modalitat, justificació i actor aprovats des de l'audit, també per a un executor diferent. Retorna registre i event d'execució recuperables; separa `STATUS` de cua i `ESTAT_AEAT`. Una absència concurrent no esborra una execució incerta. |
| POST `status` | Sessió local | Recupera l'espai existent després de recarregar, sense crear o reintentar cap acció remota. |
| POST `recover` | Paquet de continuació | Aprovació incerta: només l'actor original pot reprendre exactament input/evidència/clau/hash. Execució: factura + UUID de decisió, comprovats amb `get_record` abans de mostrar-la com aprovada. Un paquet no és una aprovació vàlida per si mateix. |

Totes les crides al canal requereixen POST JSON, límit 64 KiB, mateix origen,
marcador XHR, CSRF de sessió amb scope `uc076_subsanation`, sessió i permisos
refrescats. No s'accepten rols/actor, arbres AEAT, font, estat fiscal ni comandaments
del navegador. El transport existent `SifInternalApiClient::manageFiscalRecordCorrection`
signa la petició cap a `/api/factures/fiscal-record-correction.php`; no canvia
el seu endpoint/configuració ni permet adreces lliures.

La identitat i els rols provenen de l'usuari que acaba de validar el bootstrap
`inc/comprovarSessio.php`, amb lectura de credencial/rols de `usuaris` a Intranet
i de la clau temporal de `params` al WEB. No se substitueixen pels rols del perfil
que pugui contenir un objecte `Intranet` serialitzat anterior. La consulta de
permisos de menú continua amb `LegacyInvoiceReadAuthorization` i
`LegacyInvoiceMutationAuthorization` sobre `/alumnes/factura/`.

Dependències transitives carregades: `ConnexioIntranet.php`, `ConnexioWeb.php`,
`InvoiceReadDatabaseConnection.php`, `Text.php`, `Usuari.php`, `Intranet.php`,
`IntranetProva.php` i `LegacyConnexioWeb.php`. Es registren al manifest sense
modificar-les. La càrrega de les classes monolítiques no invoca els seus writers,
SMTP o Moodle. No es promou la resta dels seus mètodes com a recorregut UC-076.
El connector de lectura preparat només admet `SIF_ENV=development|test` i bases
allowlisted: PRE/PROD requereixen una consolidació del canal de sessió al seu
front, no només activar la flag UC-076. És un límit de codi conegut, sense
modificar aquesta frontera ni afirmar que el circuit complet sigui publicable.

La modalitat del formulari és una petició explícita per verificar al backend,
no una classificació feta pel navegador. La compatibilitat amb l'estat AEAT,
intents, tipus anterior, snapshot i política continua al codi canònic SIF.
Una proposta invàlida es remet a revisió UC-074; no s'inventa un tractament alternatiu.

### Seqüència de la pàgina específica implementada

```mermaid
sequenceDiagram
    actor A as Aprovador
    participant I as Pàgina i adaptador Intranet
    participant S as Sessió PHP
    participant F as API SIF i UC074
    participant D as Persistència SIF
    A->>I: Factura, motiu, modalitat i justificació
    I->>F: preview_record amb fets de negoci
    F->>D: Verificar factura, ALTA, cua i snapshot
    F-->>I: Proposta i fingerprint
    I->>S: Conservar proposta i claus estables
    I-->>A: Revisió i paquet de continuació
    A->>I: Confirmar aprovació
    I->>S: Desar APPROVAL_UNKNOWN i tancar sessió
    I->>F: approve_record amb la mateixa proposta
    F->>D: Desar o recuperar decisió immutable
    F-->>I: UUID de decisió
    I->>S: Reobrir i desar aprovació
    actor E as Executor
    E->>I: Recuperar decisió i confirmar registre
    I->>S: Desar EXECUTION_UNKNOWN i tancar sessió
    I->>F: execute_record amb factura i decisió
    F->>D: Transacció registre, control, cadena, cua i audit
    F-->>I: Resultat fiscal recuperable
    I-->>E: Registre, remissió i resposta AEAT separats
```

### Activitat de consulta i recuperació implementada

```mermaid
flowchart TD
    A[Obrir pàgina] --> G{Configuració i permisos vàlids?}
    G -->|No| B[Bloquejar abans de mostrar el circuit]
    G -->|Sí| S[Consultar workspace de sessió]
    S --> P[Preparar proposta o recuperar paquet existent]
    P --> V[Verificar proposta o decisió al SIF]
    V --> C[Mostrar fets i exigir confirmació]
    C --> U[Desar estat incert abans de la petició]
    U --> R{Resposta confirmada?}
    R -->|Sí| D[Conservar decisió o resultat durable]
    R -->|No| K[Conservar exactament claus i paquet]
    K --> Q[Recuperar sessió o consultar get_record]
    Q --> T{Hi ha resultat durable?}
    T -->|Sí| D
    T -->|No| X[Reprendre només la mateixa fase autoritzada]
    X --> C
    D --> Z[Separar cua, AEAT i necessitat de revisió]
```

L'entrada des de la pantalla **comuna** és objectiu pendent, no una aresta
implementada d'aquests diagrames. Fonts Mermaid revisades textualment;
renderització gràfica no executada en aquest lot.

## Errors, persistència i recuperació

`Uc076SubsanationSessionTransport` tanca i desa la sessió abans de la crida i
l'allibera durant HTTP. En tornar la reobre, revalida identitat/operació i torna
a vincular el workflow a la sessió reoberta. No reescriu una identitat canviada.
La sessió no substitueix l'evidència durable SIF: l'aprovació és a
`sif_audit_event`; resultat/control/cua i auditoria són els descrits al
[backend](03-implementacio-reconstruccio-snapshot-2026-10-26.md).

- Timeout, 5xx o èxit incoherent conserven l'estat incert i exactament les mateixes
  referències. Una denegació posterior tampoc esborra una possible aprovació prèvia.
- Sense confirmació no hi ha escriptura. El doble clic només envia una petició
  al navegador; la recuperació/concurrència real continua protegida per SIF.
- Una operació incerta o aprovada pendent no es pot reemplaçar amb `reset` o
  una preparació nova. Una resposta lenta no substitueix una operació concurrent.
- Si es perd la resposta del canal, la UI bloqueja noves accions i ofereix
  recuperar l'estat de sessió. No reintenta escriptures automàticament.
- `QUEUED`, `DELIVERED` i `REQUIRES_REVIEW` són estats d'operació/remissió.
  Per exemple, `DELIVERED` + AEAT `REJECTED` continua mostrant el rebuig.
- Si es perden sessió **i** paquet abans de conèixer la decisió, no es genera una
  altra clau a cegues: cal reconciliar l'audit SIF amb l'actor/clau original.
  No s'ha afegit un cercador administratiu general d'aprovacions.

No hi ha PDF nou, devolució, matrícula, missatge SMTP o activació de worker
associats a l'obertura/confirmació d'aquesta pantalla. Remissió UC-009/077,
custòdia UC-078 i eventual comunicació UC-079 mantenen els seus circuits i límits.

## Consolidació i procedència

Els vuit fitxers de runtime nous són `Uc076Subsanation{Config,Access,Workflow,
SessionTransport}.php`, la pàgina, l'adaptador AJAX, JS i CSS homònims. Cinc
fitxers de prova nous completen el lot. Tots queden a `intranet/`; no s'afegeix
cap font PAY, DDL, secret, configuració efectiva o dependència oculta.

| Fitxers necessaris | Classificació | Contrast i acció |
| --- | --- | --- |
| Vuit runtime UC-076 i cinc proves noves | **adaptat — implementació nova** | Sense homòlegs per nom a `codi-drive/`/`original/`. Adaptats al contracte canònic nou, amb patró de canal/sessió contrastat amb UC-075 a `a146a0f`. No són promoció cega de fonts llegades. Inventari individual/hash al manifest. |
| `SifInternalApiClient.php`, helpers d'identitat, lectura/edició, CSRF i origen | **ja consolidat en #1316** | Reutilitzats sense canvis; dependències físiques presents. No significa integrats a main ni verificats al hosting. |
| `FiscalSubsanationWorkflow.php` SIF | **adaptat — projecció de lectura** | `get_record` retorna `approved_review` amb factura/motiu/modalitat/evidència/actor de l'aprovació autoritativa. Permet revisió per un altre executor; no retorna arbres fiscals ni canvia cap writer. |
| Resta del backend UC-076 i motor UC-074/075 de #1316 | **ja consolidat en branca** | Reutilitzats sense modificació en aquest increment. 24 regressions anteriors reexecutades sobre el checkout nou. |
| Writers llegats a `original/` / `codi-drive/` | **substituït** | Referència immutable; no es restaura cap escriptura fiscal ni es desenvolupa en aquells arbres. |
| Connexió de pantalla comuna | **pendent de determinar/promoció al front propietari** | Codi en una altra branca; cal acordar-ne el handoff, no copiar-ne la pantalla ni inventar una API comuna. |

## Dependències de codi d'altres fronts

| Front i SHA revisat | Fitxer/defecte/prova | Dependència i continuació |
| --- | --- | --- |
| Pantalla comuna #1333 @ `756858770288101617bcbf0338956fb5245917f4` | Reconsultada després de l'avanç concurrent de `7b29731`. `InvoiceTreatmentWorkflow.php` proposa `propose_recipient_correction`; `InvoiceTreatmentWorkflowRuntime.php` fixa el gateway a `/api/factures/rectify.php`; `js/invoice-treatment-workflow.js` presenta «Correcció de dades del destinatari». | **UC-005 ja desenvolupada en aquella PR**, encara no integrada. **Pendent d'implementació/integració UC-076**, no d'entorn: no consumeix `preview_record`/`approve_record`/`execute_record`/`get_record` de subsanació. El seu propietari ha de connectar la proposta/execució corresponents. No es modifica cap fitxer d'aquell front ni es dona una classificació històrica com aprovació nova. |
| #1296 @ `5c9619d01917a5c5add5e2d7e65481f49c760158` | `InvoiceQueryService.php` i productor/classificador general en aquell front. | No s'hi implementa un projector o classificador competidor. El consumidor específic no declara tancada la proposta general UC-074. |
| #1332 @ `fff23b69d13cfc0bbbf27d2b228605492c64052f` | La seva font #1316 és `74c68f2ac2fe41f70fd0d4446c9455f7d9e5469f`, anterior al backend UC-076 `de47989`; el cos encara diu «UC-076 sense font 503». | Ha de recollir el delta UC-076 de #1316 i reexecutar proves/inventari al seu arbre conjunt amb #1297. **No està integrat** allí. No es crea una segona candidata ni es modifica la seva branca en aquest lot. |
| #1297 @ `4271969d83e6fa1f475a0d3ba25d32f34f935bda` | Worker/remissió/revisió AEAT i gates operatius propietaris. | No es dupliquen worker, cua, panell o recuperació AEAT. Aquest lot crea/consulta el resultat fiscal; no prova cap enviament. |

La cerca d'OPEN UC-076 també retorna #1313 (NO_FISCAL_EFFECT), separada; no
es converteix aquella font no disponible en una implementació de subsanació.
**SUPERADA PER la reconsulta #1333** la fotografia `7b29731` que descrivia tota
la pantalla comuna com de només lectura: ara inclou la variant UC-005 indicada.
No es trasllada aquella implementació a main ni a aquest checkout per inferència.
Les decisions de pantalla comuna són **en la seva branca**, no autoritat ja integrada:
[circuit comú](https://github.com/orgmeriemprismacat-del/verifactu/blob/7b29731d544cb33d945731b5d9a22ca4e6efe74a/00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md),
[abast Intranet](https://github.com/orgmeriemprismacat-del/verifactu/blob/7b29731d544cb33d945731b5d9a22ca4e6efe74a/00-control/01-governanca/DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md).

## Configuració i proves posteriors

Configuració de canal nova, sense valors efectius ni activació:
`SIF_UC076_INTRANET_ENABLED` (absent = OFF), `SIF_UC076_APPROVAL_ROLES`,
`SIF_UC076_EXECUTION_ROLES`, `SIF_UC076_SUBSANACIO_REASON_CODES` (absents = buits).
Cal correspondència expressament validada amb els rols/causes i les dues flags
del SIF, política/versionat, entorn, URL/pins HMAC i orígens d'Intranet.
Cap rol/causa sintètic dels tests és política aprovada.

**PASS local:** 29 runners en conjunt (24 regressions + 5 nous), incloent
79 comprovacions noves. PHP 8.4.27 Docker sense xarxa, Node 24.19; SQLite en
memòria, sessions PHP locals i DOM/fetch sintètics. Lints, fonts i inspector
registrats amb les seves ordres a l'evidència. No és una prova de MySQL locks,
sessió real, RBAC de la instal·lació, HTTP HMAC, TLS, navegació real o AEAT.

**NO EXECUTAT / AJORNAT:** verificació del hosting quan la responsable pengi el
codi; MySQL8 i concurrència/ACK real, permisos i dades sintètiques validades,
HMAC entre servidors, AEAT TEST i recorregut documental/notificació quan pertoqui.
Es respecta la verificació global ajornada #1309. **FAIL pendent conegut de codi:**
cap prova executada queda en FAIL al tall final; els pendents de connexió comuna
i integració no es converteixen en PASS per aquest motiu.

DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT per al perímetre indicat.
UC-076 no es declara acabada: main, entrada comuna, candidata conjunta,
configuració/validació fiscal i entorn continuen pendents. Cap merge, deploy,
FTP, migració, activació de flags o missatge a tercers.

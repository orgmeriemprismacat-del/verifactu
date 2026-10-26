# UC-076 — implementació backend des de la factura immutable

**Codi:** `de479894352dc6b3d0e8036d987b1a198352bb9b`.
**Continuació sobre:** #1316 a `404dfe239e5ec9ad9e8279b8d7bf524839007cde`.
**Main de contrast:** `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
**Estat:** recorregut backend implementat en branca i provat localment per a la
reconstrucció del registre de la mateixa factura correcta. No integrat a main,
no verificat al hosting i no desplegat. Consumidor visual comú UC-074 separat.

## Regla, font i límit funcional

L'[encàrrec d'implementació](../../../00-control/01-governanca/DEC-UC076-IMPLEMENTACIO-2026-10-26-01.md)
manté la política fiscal canònica de 10/10. No s'ha afegit una classificació
general causa→tractament ni una allowlist de causes de producció.

`InvoiceRepository` ja persisteix a l'ALTA `fiscal_snapshot` i el seu fingerprint.
`FiscalSubsanationSourceRepository` rellegeix l'ALTA única de la factura sota la
transacció i `FOR UPDATE`. `FiscalSubsanationFrozenInvoiceSource` comprova:

1. UUID, número, ordre i digest intern del registre original.
2. Existència i SHA del snapshot fiscal immutable, versió admesa pel mapper.
3. Identitat, tipus, data, nom/NIF del receptor i total coherents amb la factura emesa.
4. Identitat AEAT i capçalera de l'emissor sense substitució.
5. `corrected_fields` reconstruïts pel `FiscalMapper` canònic, procedència del
   snapshot i estat del registre/cua coincidents en aprovació i execució.

La font **corregeix un registre que difereix de la factura correcta**. No utilitza
el perfil actual d'un alumne ni modifica factura/línies. Una factura o snapshot
erronis no són dades que aquest mecanisme pugui «arreglar»: es retorna conflicte
per revisió/classificació UC-074. Emissor, número, data i imports de la factura
no s'inventen ni es canvien. Les dades fiscals natiu-AEAT no entren des del canal.

## Contracte executable de la mateixa API signada

Es reutilitza **POST `/api/factures/fiscal-record-correction.php`**, amb
`record_type=SUBSANACIO`; no hi ha un endpoint alternatiu o segon writer.
`InternalApiAuthenticator` conserva HMAC, nonce, actor i rols. El DTO estricte
es valida també quan es crida el workflow des de PHP.

| Acció | Entrada permesa del canal | Sortida i efecte |
| --- | --- | --- |
| `preview_record` | UUID de factura; input de negoci: motiu, modalitat, referència estable, detall/resum opcionals | PROPOSED, fingerprint, identificació resumida de factura i procedència; cap registre/auditoria creat |
| `approve_record` | Mateix input, fingerprint esperat del preview, ID funcional d'aprovació i evidència jurídica/fets | Aprovació humana UC-074 durable, amb ordre complet server-owned recuperable; cap registre fiscal nou |
| `execute_record` | Només UUID de factura i UUID d'aprovació | Revalida font/estat/política/aprovació dins la transacció del mateix `FiscalRecordService`; crea o reutilitza el registre |
| `get_record` | Mateixos dos UUID | Consulta idempotent d'aprovació, registre, entrega, estat AEAT i auditoria d'execució; cap mutació |

Modes conservats: SUBSANACION, RECHAZO_PREVIO, SIN_REGISTRO_PREVIO i
SUBSANACION_RECHAZADA. Aquesta última exigeix ara un registre anterior de tipus
SUBSANACIO rebutjat, conforme a la taula canònica; una ALTA rebutjada no basta.

`execute_record` i `get_record` rebutgen un input repetit o camps addicionals:
recuperen l'ordre aprovada del servidor. No es demana al navegador tornar a
enviar el payload natiu o reconstruir l'estat fiscal després d'una resposta perduda.

Exemple de preview, amb identificadors/causa exclusivament sintètics:

```json
{
  "action": "preview_record",
  "record_type": "SUBSANACIO",
  "uuid_factura": "11111111-1111-4111-8111-111111111111",
  "input": {
    "reason": "TEST_REGISTRATION_ERROR",
    "subsanation_kind": "RECHAZO_PREVIO",
    "reference": "TEST-UC076-001"
  }
}
```

La confirmació canvia `action` a `approve_record` i incorpora
`expected_proposal_fingerprint`, `approval_request_id` i
`approval_evidence={legal_basis,business_facts}`. El primer s'obté del preview;
el segon és estable per l'operació. L'evidència textual es normalitza igual en
el primer intent i en el replay. No s'ha aprovat aquest codi de causa per a cap entorn.

Execució/recuperació:

```json
{
  "action": "execute_record",
  "record_type": "SUBSANACIO",
  "uuid_factura": "11111111-1111-4111-8111-111111111111",
  "classification_event_uuid": "22222222-2222-4222-8222-222222222222"
}
```

Per consultar, només canviar `action` a `get_record`.

## Persistència, auditabilitat i recuperació

`FiscalSubsanationWorkflow` és orquestració; l'aprovació continua a
`FiscalRecordUc074ApprovalService` i l'únic executor continua sent
`FiscalRecordService::createApprovedSubsanationByUuid`.

| Peça | Persistència / comportament |
| --- | --- |
| Productor UC-074 | Desa `approved_record_input` al mateix esdeveniment de classificació, amb fingerprint de petició, font i evidència |
| Executor existent | Original, cua, aprovació i font verificats sota la transacció; replay exacte retorna el mateix resultat |
| Repositori fiscal | Nou registre SUBSANACIO, estat de cadena i cua; ara també `factura_registre_control` amb mode, indicadors, SHA XML, versió i correlació |
| Control de cadena | `PREVIOUS_REGISTRE_ID` apunta al capçal global, encara que sigui d'una altra factura; no només a l'original de la mateixa factura |
| Observer d'execució | `FiscalSubsanationExecutionAudit` afegeix `FISCAL_SUBSANATION_EXECUTED` amb executor/rol, correlació, aprovació i resultat dins de la mateixa transacció |
| Recuperació | Consulta ordre immutable aprovada i comprova que registre/cua tinguin la mateixa decisió i fingerprint; separa entrega de resultat AEAT |

La cua conserva el snapshot congelat; el worker UC-077 no es modifica.
QUEUED és pendent d'entrega; DELIVERED pot correspondre a REJECTED i no significa
acceptació fiscal. REVIEW/DEAD_LETTER es projecten com REQUIRES_REVIEW.

- Canvi després del preview o de l'aprovació → 409, exigir nova revisió quan correspongui.
- Referència/aprovació reutilitzada amb altre actor, evidència o comandament → 409.
- Paper aprovador retirat de la configuració → no s'executa una ordre nova.
- Error SQL en control o auditoria → rollback del registre/cua/cadena; l'aprovació queda disponible.
- COMMIT no confirmat abans de durabilitat → 503, sense èxit fictici.
- COMMIT durable amb ACK perdut → consultar i reprendre la mateixa decisió; no un altre registre.
- Apagar els flags d'escriptura no impedeix `get_record` amb rol d'execució configurat.
- El verifier per defecte continua 503 si algú construeix l'antic servei aprovat sense font; el workflow real injecta la font concreta.

No es crea document_job, factura R, CHARGE/REFUND, saldo o SMTP. El PDF i la factura
original continuen amb els seus circuits; la sortida d'UC-076 és el registre AEAT.

## UML de la implementació

```mermaid
sequenceDiagram
  participant C as Canal intern autenticat
  participant W as FiscalSubsanationWorkflow
  participant F as Snapshot immutable ALTA
  participant A as Aprovació UC074
  participant E as FiscalRecordService
  participant D as Registre, control, cua i audit
  C->>W: preview_record (negoci)
  W->>F: verificar hashes i reconstruir amb FiscalMapper
  W-->>C: proposta + fingerprint
  C->>W: approve_record (confirmació + evidència)
  W->>A: mateix input derivat del servidor
  A->>F: revalidar sota lock
  A-->>C: UUID d'aprovació durable
  C->>W: execute_record (només IDs)
  W->>A: recuperar ordre aprovada
  W->>E: createApprovedSubsanationByUuid
  E->>F: revalidar font i estat dins la transacció
  E->>D: registre + control + cua + auditoria, COMMIT únic
  alt ACK perdut
    C->>W: get_record (mateixa aprovació)
    W-->>C: resultat durable i estat d'entrega/AEAT
  else Repetició exacta
    C->>W: execute_record (mateixos IDs)
    W-->>C: mateix registre reutilitzat
  end
```

Diagrama revisat en font; render Mermaid NO EXECUTAT.

## Consolidació, fronts i proves

**Actualització final:** [reconciliació amb UC-075](04-reconciliacio-uc075-2026-10-26.md), amb checkout complet i 24 runners PASS. Les proves de composició descrites després són el tall anterior preservat.

Els tres commits propis de #1325 són conservats per cherry-pick sobre #1316:
`d1125b234` → `8d06c1c50`, `d914b8f09` → `0dabbaab2`, `3377b6e39` → `cd9cd4a46`.
No és un merge a main. Les seves evidències antigues es conserven pel SHA que
van provar. #1325 es reemplaça administrativament, sense descartar les correccions.

El manifest PAY conserva totes les declaracions del main fixat i afegeix
**18 paths UC-074/UC-076 revisats**. La branca antiga de #1316 no conté onze
fitxers nous de main aliens a UC-076; no es promocionen fora d'abast. La prova
composada parteix de **main complet** i hi superposa només els 45 fitxers
revisats/test, amb SHA-256 publicat; no és un merge, segona aplicació o release.
Les dependències de l'UC coincideixen amb main fora dels canvis explícits.

**PASS executat:** 22 casos del workflow amb SQLite en memòria, 32 comprovacions
prèvies UC-076, 7 runners UC-074 i 5 runners compartits; 17 PHP lints del delta;
inspector sobre composició amb main: **931 PHP**, cap absència o error de sintaxi.
[Logs, hashes, ordres i límits](../../05-proves-i-evidencies/UC-076/2026-10-26-implementation/README.md).

Els helpers `AeatWorkflowTest` i `FiscalLifecycleCoverageTest` ja reben la capacitat
TEST explícita. La regressió MySQL completa continua NO EXECUTADA; aquest canvi
no relaxa el default-deny. `InvoiceQueryService` és del front #1296 i no es toca:
la recuperació UC-076 ja té `get_record` tipificat; el consumidor visual del circuit
comú ha d'invocar aquest contracte, sense fabricar un fingerprint rectificatiu.

**Pendent extern de codi:** connexió de la pantalla/cas comú UC-074; classificació
de causes no cobertes per aquesta font, al seu propietari. **Pendent de
configuració/validació fiscal:** motius reals, rols reals i política d'entorn.
**NO EXECUTAT / ajornat:** MySQL8/locks/concurrència/grants, HMAC/HTTP/navegador,
AEAT TEST, transport real, hosting i desplegament. No s'aplica cap migració ni flag.

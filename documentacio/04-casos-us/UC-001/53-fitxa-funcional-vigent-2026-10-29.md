# UC-001 · Fitxa funcional vigent — emetre o reutilitzar factura (29/10/2026)

**Codi analitzat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Estat de la fitxa:** document preparada en branca [PR #1414](https://github.com/orgmeriemprismacat-del/verifactu/pull/1414), no certificació d'entorn ni nova regla aprovada. **Implementació central:** present a main. **Validació E2E/hosting:** no acreditada en aquesta auditoria. Fonts anteriors: [00](00-fitxa-i-estat-2026-10-09.md), [45](45-consolidacio-codi-2026-10-17.md), [51](51-auditoria-documental-main-2026-10-29.md).

## 1. Objectiu i abast

**Objectiu:** registrar exactament una factura fiscal nova per cada emissió autoritzada, o retornar la mateixa factura en un reintent idempotent equivalent, conservant número, data, registre fiscal i encadenament, relacions comercials i, si s'ha sol·licitat legítimament, el moviment econòmic inicial. L'emissió no és sinònim d'acceptació AEAT, PDF READY ni comunicació SMTP.

**Dins l'abast propi de la UC:** validació de la comanda fiscal; identitat de l'actor intern; generació de factura / reutilització; idempotència; bloquejos i controls de cobertura aplicables; any i numeració fiscal; snapshot i registre; cua fiscal; PDF job; traçabilitat; resposta i recuperació per retry.

**Fora de l'abast propi:** verificació original de Redsys i distribució de fons dels canals comercials; elegibilitat d'UC-004; decisió i execució de rectificatives UC-005/074; aprovació fiscal de productes; transport i conciliació AEAT; render/descàrrega final PDF; GUI general d'Intranet. Són dependències documentades, no absències automàtiques de UC-001.

## 2. Actors i sistemes

| Actor / sistema | Responsabilitat o permís |
|---|---|
| Adaptador intern autoritzat (WEB/INTRANET/processos) | Proposa dades comercials/fiscals, idempotency_key i opcionalment cobrament; autentica servidor-servei amb HMAC |
| SIF / `issue.php` | Valida POST signat, actor i rol, aplica política de canal i executa emissor |
| SIF / `InvoiceService` | Valida, serialitza, emet/reutilitza i coordina els efectes dins de la transacció |
| SIF / `InvoiceRepository` i repositoris | Persisteix factura, registre fiscal, cadena, cua, relacions i eventuals enllaços |
| Redsys / UC-003/014 | Només via callback validat i rutes de cobrament específiques; mai invocació genèrica amb `source_channel=REDSYS` |
| Gestió/Intranet / UC-002/023/004 | Adaptadors de cobraments i emissió abans de pagar; respecten autorització i cobertura pròpies |
| Operador UC-007 | Lector fiscal, no autoritzat implícitament a emetre o editar |
| UC-005/074 | Decideix i autoritza correcció fiscal amb endpoint especialitzat |
| Workers AEAT/PDF/WEB | Consumeixen cues postcommit; no reemeten factures per un timeout de transport |

No s'atribueix permís d'emissió al navegador, a l'alumne o al receptor fiscal. `main` no acredita rols/flags efectius del servidor.

## 3. Precondicions

1. Emissor i versió del sistema configurats al SIF, amb origen/canal i credencials HMAC servidor-servei del mateix entorn; data real i zona de negoci Europe/Madrid.
2. La ruta genèrica rep **POST** amb cos JSON, request ID UUID v4 nou, timestamp acceptable, actor i rols signats; l'actor disposa d'un dels rols `invoice_issue.write_roles`.
3. Hi ha dades de factura completes i qualificades per l'adaptador: destinatari, impostos/exempció, línies, imports exactes (no float fiscal), relacions si pertoquen i clau idempotent estable.
4. MySQL SIF, migracions, seqüència, cadena i repositoris obligatoris disponibles. Si el flux aporta `uuid_operation`, l'operació comercial ha d'existir i estar disponible segons els controls del servei.
5. Una factura anterior o cobrament previ **no** poden ser reinterpretats o modificats per intentar forçar una nova emissió. Els canals especialitzats han de fer els seus guards abans de cridar el nucli.

## 4. Flux principal (emissió nova)

1. L'adaptador envia POST intern amb signatura de **mètode + path configurat + timestamp + UUID de petició + actor + rols + SHA-256 del cos cru**; el SIF verifica i registra el nonce HMAC fora de la transacció fiscal.
2. `issue.php` resol els rols. Si hi ha bloc `payment`, obre també el context d'auditoria d'acció UC-086, sense substituir el registre fiscal.
3. `InternalInvoiceIssuePayloadPolicy` descarta vies genèriques de REDSYS, UC-004 i rectificatives R/R1–R5; rebutja estructures AEAT natives aportades pel client i fixa l'actor autenticat.
4. `InvoicePayloadValidator` comprova claus, sèrie/tipus, destinatari fiscal, línies, suma exacta d'import base/descompte/base imposable/IVA/total, classificació fiscal i compatibilitat amb la documentació final; no dedueix l'elegibilitat de l'exempció pel codi.
5. `TransactionRunner` obre la transacció. `InvoiceService` bloqueja relacions d'inscripcions quan correspon, consulta la clau idempotent amb `FOR UPDATE` i aplica els guards de cobertura que pertoquen al tipus de flux.
6. Si és factura nova, `FiscalYearResolver` fixa l'any des de la data d'emissió al servidor, `FiscalSequenceRepository` reserva el següent número per sèrie/any i `InvoiceRepository` serialitza l'estat de la cadena fiscal. Un canvi d'any dins la transacció causa rollback, no un número amb any inconsistent.
7. Es congela `FiscalSnapshotFactory`, es mapeja `RegistrationSnapshot` amb `Aeat/FiscalMapper`, i s'insereixen factura, línies, registre ALTA, control d'encadenament, cua fiscal i relacions. Si aplica, es crea enllaç comercial, pagament inicial/assignacions, treball PDF, outbox WEB i esdeveniments d'auditoria.
8. La funció `beforeCommit`, quan existeix i està autoritzada, acaba els efectes atòmics associats. Si el commit es confirma, es retorna JSON amb UUID, número i estats; no s'espera la resposta AEAT.

**Postcondició d'èxit:** una factura identificable i immutable al SIF, amb registre fiscal i cua local corresponents; ID/number/idempotència estables. El PDF pot estar PENDING i AEAT pot continuar PENDING. El pagament inicial només existeix si el bloc i la ruta són vàlids.

## 5. Alternatives i excepcions

| ID | Condició | Comportament implementat a revisar | Efecte fiscal |
|---|---|---|---|
| A01 | Reintent **nova petició HMAC** amb la mateixa idempotency_key i mateixa càrrega material | Retorna UUID/número anteriors, `idempotency_reused=true`; comprova payment original, estat PDF i projecció | No crea factura nova |
| A02 | Mateixa idempotency_key, càrrega distinta | `409` per discrepància d'idempotència | Sense segona factura |
| A03 | Reutilització del mateix `X-SIF-Request-Id`, encara que body/idempotency_key coincideixin | `409` anti-replay de l'API | Rebuig abans d'emissió |
| A04 | Rol insuficient / signatura o timestamp no vàlids | `403` rol; `401` autenticació | Sense factura |
| A05 | `source_channel=REDSYS`, payment REDSYS, avantpagament UC-004 o R* genèric | `422`, dirigir a endpoint especialitzat | Sense emissió genèrica |
| A06 | Camp fiscal, identitat, classificació, imports o línies invàlids | `422` / fail-closed | Sense número fiscal nou |
| A07 | Operació comercial coberta per altra factura | `409` quan existeix `uuid_operation` i el guard és aplicable; guard addicional al canal productor | Sense factura duplicada |
| A08 | Canvi d'any durant la transacció | `422` i rollback | Seqüència/registre no persisteixen en aquesta transacció |
| A09 | Contenció MySQL amb altra emissió | Espera/lock/conflicte o reús després commit; error SQL no es considera absència | No reemetre a cegues |
| A10 | Error de commit amb ACK ambigu | `503` («commit not confirmed»); consulta/reconciliació amb clau original abans de repetir | Resultat remot/local incert fins conciliació |
| A11 | Error de PDF, cua AEAT, projecció WEB o notificacions després de commit | Reintentar només el worker/transport afectat; no crear altra factura | Factura original es conserva |
| A12 | Petició amb `payment` sense `movement_date` o sense consistència d'assignacions | `422` / `409` segons validador i replay | Rollback de l'emissió, si encara dins transacció |

Les branques postcommit i els seus estats detallats pertanyen als documents especialitzats i no es donen per provats en hosting.

## 6. Regles de negoci invariants

- **No** una factura per `ID_PAG` automàticament: la cobertura s'estableix per obligació comercial/canal i vinculacions autoritatives, inclosos els fraccionaments.
- `issueInvoice` crea factures; `registerPayment` (UC-002) registra moviments, no pot reemetre una factura per un ACK incert.
- Un cobrament inicial i les assignacions que aquest endpoint crea són atòmics respecte del graf fiscal quan el camí és vàlid.
- Clau idempotent fiscal estable ≠ UUID anti-replay HMAC, que **ha de canviar** per petició.
- Precisió monetària exacta en cèntims; no arrodonir import amb subcèntims ni confiar en un float JSON.
- La numeració fiscal usa **Europe/Madrid i any d'emissió**, no l'any acadèmic.
- Les factures emeses no s'editen: UC-005/074 rectificatives, subsanacions i anul·lacions tenen vies pròpies.
- Exempció `EXEMPT` necessita `exemption_reason` E1–E8 i IVA zero; el codi no prova per si mateix l'aplicabilitat jurídica de l'exempció en cada curs.
- La factura F2 està reconeguda al validador compartit, però això no garanteix elegibilitat funcional d'un canal. El validador d'entrada genèric exigeix actualment `billing.name` i `billing.nif` fins i tot en F2, malgrat que altres controls interns distingeixen la simplificada. Documentar-ho com a **límit real del contracte HTTP**, no com a F2 sense destinatari disponible.
- `F3`, `R2` i `R5` estan fora de l'abast declarat del sistema; R1/R3/R4 només mitjançant els fluxos autoritzats de rectificació, mai aquest endpoint.

## 7. Entrades, sortides, estats i interdependències

**Entrada:** JSON fiscal d'emissió, línies exactes, destinatari, totals, referències comercials, `idempotency_key`, possible `payment` i cap estructura AEAT nativa. Especificació de camps, HMAC, errors i exemples: [54-contracte-api-issue](54-contracte-api-issue-2026-10-29.md).

**Sortida:** JSON de resultat amb `ok`, `uuid_factura`, `num_visible`, `idempotency_reused`, `status` per dimensió, `fiscal_order`, `document_status`, `document_job` quan pertoca, `uuid_payment` quan existeix, i `correlation_id`. No inferir que l'absència d'una propietat optativa és error.

**Estats:** `factura.ESTAT_FACTURA`, `ESTAT_AEAT`, `ESTAT_COBRAMENT`, `fiscal_queue`, `document_job` i `factura_documents` són dimensions separades. [Diagrames 52](52-uml-delta-main-2026-10-29.md) i [56](56-uml-estats-i-dades-2026-10-29.md). La postcondició no és «acceptada per AEAT» ni «PDF descarregable».

**Altres UC:** UC-002, 003, 004, 005, 007, 008/009, 014, 015/016, 023, 074, 080, 086 i les de confirmació fiscal/identitat que corresponguin. Llista i matriu de proves: [55](55-matriu-fiscal-traçabilitat-2026-10-29.md), [57](57-matriu-proves-i-acceptacio-2026-10-29.md).

## 8. Estat diferenciat i criteris d'acceptació

| Eix | Estat al tall | Evidència/pendent |
|---|---|---|
| Documentat | PARCIAL amb fitxa nova PREPARADA EN PR | Documents 00–52 + aquesta fitxa |
| Implementat | Nucli central inspeccionat a MAIN | `issue.php`, `InvoiceService`, `InvoiceRepository` |
| Proves escrites | Existeixen unitàries, integració i runners | `InvoicePayloadValidatorTest`, `InvoiceIssueSignedHttpTest`, `InvoiceIssueContentionTest`, `run-uc001-code-complete-no-db.sh` |
| Provat al SHA d'aquest tall | **NO VERIFICAT EN AQUESTA AUDITORIA** | Executar en entorn controlat, adjuntar logs / SHA / resultats |
| Validació fiscal real | **NO CERTIFICADA** | Matriu normativa global, modalitat i dades d'entorn |
| Desplegat | **NO VERIFICABLE** | Manifest i configuració efectiva de WEB/PAY/INTRANET |

**Acceptació mínima:** una factura per origen i clau legítims, retry equivalent que no torna a numerar, conflicte amb payload diferent, hash/cadena/registre/queue coherents, fiscal snapshot AEAT generat pel servidor, payment opcional atòmic, PDF job recuperable, workers independents i rols/denegacions reals. No considerar completa la documentació de l'UC sense l'evidència del SHA ni sense resoldre inconsistències materials.

**Sense validació operativa:** aquest document no ordena desplegar, aplicar SQL, activar flags ni remetre registres AEAT.

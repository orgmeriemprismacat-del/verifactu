# UC-002 — Contracte verificat de Consulta alumne, modal i observacions

**Fotografia del codi:** [main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7); vegeu també l'[auditoria](2026-10-29-auditoria-documental-main.md). **Lectura estàtica**, sense HTTP, MYSQL, SMTP o proves amb navegador executades durant aquesta consolidació.

> **Frontera efectiva:** l'adaptador de Consulta alumne retorna `503` abans de llegir els serveis, el POST de notes també retorna `503`, i les dues rutes GET de mutació històrica retornen `410`. **No existeix un `SAVE_SEND` remot habilitat**; fins i tot després d'un eventual cutover del POST de notes, el seu guard `Uc002LegacyNoteHttpActionPolicy` denega `SAVE_SEND` amb `403` per defecte de codi, no per flag.

## 1. Separació de les quatre responsabilitats

| Responsabilitat | Punt d'entrada i components | Implementació existent | Disponible per l'operador? |
| --- | --- | --- | --- |
| **Consultar estat fiscal de la matrícula** | `intranet/ajax/alumnes/uc002ModalConsulta.php` → `Uc002LegacyPaymentModalReadModel::forEnrollment` → `SifInternalApiClient` → `SifPaymentWorkspace::projectInvoiceView` | Model de només lectura, búsqueda per `INSCRIPCIO`, comprovació de relació `ORIGIN` i dades compartides | **NO — 503 predispatch** |
| **Desar observacions de la matrícula** | `intranet/ajax/alumnes/uc002ObservacionsPagament.php` → `Uc002LegacyPaymentNoteCommand` + `Uc002LegacyPaymentNoteRepository` | Transacció de **notes WEB**, control de versió i idempotència; SQL preparat separat | **NO — 503 predispatch** |
| **Desar i enviar avís d'acord** | mateixa UI, acció `SAVE_SEND`, política `Uc002LegacyNoteHttpActionPolicy` | Parser i intenció `HOLD_POLICY` en servei pur; falta contracte operatiu d'adreces/plantilla/reintents | **NO — 503 i 403 en el codi preparat** |
| **Registrar CHARGE confirmat** | `intranet/ajax/alumnes/efectuarPagament.php` → `sif/public/api/payments/register.php` signat, ruta pròpia | Escriptor SIF amb idempotència, factures/fons i flags OFF | **NO des d'Intranet — 503 predispatch** |

**No barrejar:** `pagobs` i `comfraccio` són notes textuals, **no** `amount`, `movement_type`, `payment_allocation` ni cobrament verificat. Una anotació «pagat» no crea un `CHARGE` ni un registre fiscal.

## 2. Consulta SIF de la matrícula (codi preparat, no exposat)

L'adaptador POST `uc002ModalConsulta.php` exigirà, si s'aprova un cutover futur, `Content-Type: application/json`, sessió, rol de lectura, same-origin i token CSRF d'àmbit `uc002_legacy_modal`. Accepta **únicament** la clau JSON `id_insc` (no `uuid_factura` ni imports arbitràris). Els camps de lectura fiscal provenen de `Uc002LegacyPaymentModalReadModel`.

`forEnrollment()` fa una cerca SIF amb `source_type=INSCRIPCIO`, `source_ids=[id_insc]` i exigeix resposta llista completa: `results` array, `count` coherent, màxim 50, `has_more=false` i UUIDs sense duplicats. Per a **cada** factura obre el detall i exigeix relació fiscal de tipus `INSCRIPCIO` amb `SOURCE_ID=id_insc` i `RELATION_TYPE` `ORIGIN` (o buit). Un detall incomplet, un UUID repetit o una relació aliena és **error**, no «0 factures».

**Contracte de sortida de només lectura, si el servei s'obrís després de validació:** `ok=true`, `resolution=NO_SIF_INVOICE|READ_ONLY_SIF`, `id_insc`, `count`, `invoices`, `has_more=false`, `mutation_allowed=false`, `legacy_save_allowed=false`, `legacy_send_allowed=false`, `invoice_issuance_allowed=false`. Cada factura mostra `uuid_factura`, `num_visible`, `estat_factura`, `flow_variant`, `read_integrity`, `requires_review`, `invoice_before_payment` i només les sumes **d'àmbit factura**, etiquetades `financial.scope=INVOICE_NOT_ENROLLMENT`. Les sumes d'una factura compartida **no** es poden representar com a deute exclusiu d'un alumne; moviments bruts d'altres alumnes **no** s'envien al modal.

`NO_SIF_INVOICE` **no autoritza emetre** una F1; remet a revisar elegibilitat i UC-023/UC-001. `READ_ONLY_SIF` no autoritza una escriptura de cobrament.

**Client:** `intranet/js/uc002-legacy-modal-consumer.js` intercepta clics/submit econòmics antics (també Enter), crida POST amb `X-CSRF-Token` i valida resultat estrictament; si la matrícula del modal canvia mentre hi ha la consulta, no aplica resposta obsoleta. Un HTTP `503` es mostra com a consulta no disponible, no com a consulta satisfactòria.

## 3. Observacions WEB: contracte pur preparat

`Uc002LegacyPaymentNoteCommand::prepare()` accepta només camps de notes del seu `ALLOWED` intern, `action=SAVE|SAVE_SEND`, `id_insc` vàlid, `command_id` UUIDv4 i almenys un de `pagobs`/`comfraccio`. Valors només text UTF-8, màxim 4.000 bytes per camp, sense controls; `SAVE_SEND` no permet ambdós valors buits. La política HTTP **exclou SAVE_SEND**, encara que el parser pur el reconegui com a acció futura.

La petició de desament requereix `expected_notes_sha256` del `preview()`. Aquest hash és una **precondició de concurrència**, no autenticació ni prova de rebut. El repositori `Uc002LegacyPaymentNoteRepository::apply()` posseeix la transacció a WEB, bloqueja primer `inscripcions` per `ID`, comprova versió actual, actualitza només `pag_observacions`/`forma_pagament` i **rellegeix dins la mateixa transacció** abans de registrar hash i comanda a `uc002_payment_note_command`. Un replay amb `COMMAND_UUID` igual exigeix la mateixa matrícula, actor, acció i hash d'intenció, o genera conflicte sense mutació.

**Intenció de notificació ≠ correu:** la DDL de `web/database/migrations/2026_10_18_uc002_payment_note_command_outbox.sql` només permet `HOLD_POLICY`/`CANCELLED` a `uc002_payment_note_outbox`; els intents supersedits es cancel·len sota lock. No hi ha estats `SENT` ni `DELIVERED` per al mail d'acord, ni autorització SMTP per aquesta taula. **La DDL és present al repositori, però la seva aplicació en BD real és NO VERIFICABLE**.

### API preparada darrere del 503 de notes

| `action` | Cos JSON previst | Semàntica si es fa un cutover futur | Estat actual |
| --- | --- | --- | --- |
| `PREVIEW` | `action,id_insc` | Llegeix notes i fingerprint sense escriure | **503** |
| `SAVE` | `action,id_insc,command_id,expected_notes_sha256` i almenys `pagobs` o `comfraccio` | Transacció WEB de només notes, idempotent | **503** |
| `INSPECT_SAVE` | `action,command_id,id_insc` | Inspecciona una comanda desada original | **503** |
| `INSPECT_HOLD` | `action,command_id,id_insc` | Inspecciona intenció de correu retinguda | **503** |
| `SAVE_SEND` | No autoritzat | Requereix política de dos destinataris, outbox de lliurament i aprovació pròpia | **503 ara; 403 si arribés al guard** |

**Fonts exactes:** `Uc002LegacyPaymentNoteCommand.php`, `Uc002LegacyNoteHttpActionPolicy.php`, `Uc002LegacyPaymentNoteRepository.php`, `uc002ObservacionsPagament.php`. Els exemples descriuen el contracte inspeccionat; cap acció s'ha executat contra WEB.

## 4. Acords aprovats vs. decisions pendents per `SAVE_SEND`

Aprovats i versionats a `00-control/01-governanca/`:

- `DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01`: destinatari **alumne de la matrícula i Secretaria**, tots dos.
- `DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02`: **no pot faltar cap correu**; Secretaria es resol a servidor contra BD Intranet mitjançant `getauthSecretaria()`; alumne segons matrícula. **No** agafar correus del navegador, pagador ni destinatari fiscal.

**Pendent de decidir i implementar al front propietari [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237):** tractament de correus invàlids, absents o idèntics; contingut i plantilla de l'avís; aprovació, permisos i confirmació abans d'enviar; notificació si notes desades però enviament no possible; garanties i recuperació de lliurament/rebot; deduplicació; privadesa i logs. La signatura efectiva de `getauthSecretaria()` i el model d'adreces necessiten contrast amb la implementació d'Intranet. **No convertir una decisió funcional acordada en capacitat de correu implementada.**

## 5. Matriu de seguretat i recuperació del modal

| Fallada / cas límit | Comportament de codi o política | Prova pendent |
| --- | --- | --- |
| GET que desi imports o enviï mail | Rutes antigues **410** i interceptació JS; no habilitar-les | HTTP + navegador teclat/Enter |
| Consultes SIF parcials, duplicades o d'altres matrícules | `409/502` en el lector, mai `NO_SIF_INVOICE` fictici | Node/PHP i SIF fake |
| Matricula canviada mentre arriba resposta | JS ignora resposta antiga abans de pintar | Prova de navegació i latència |
| Factura compartida amb tercer | Agregat `INVOICE_NOT_ENROLLMENT`, sense moviments bruts d'altres titulars | Prova de dades sintètiques multireceptor |
| Hash de notes caducat | Conflict i rollback; no sobreescriure altra sessió | MySQL8, dues sessions |
| `command_id` de notes reutilitzat amb altres bytes/actor | Conflict; cap actualització | SQL/fixtures i prova replay |
| Notes desades; SMTP no definit | `HOLD_POLICY`, mai `mail_sent=true` ni `SENT` | Mock outbox i política |
| Notes i cobrament amb UUID diferents | Identitat i domini d'idempotència separats | Prova que `SAVE` no genera `CHARGE` |
| Falta de permisos, sessió, CSRF o same-origin | 403/503/415/400/422 segons contracte preparat; **ara 503 abans** | HTTP predispatch i, en fase autoritzada, contracte complet |

## 6. Estat de documentació

**DOCUMENTAT I EN PR:** mapa exacte de pantalla, lector, controls de notes i decisions SAVE_SEND, sense duplicar el writer. **IMPLEMENTAT a main:** components estàtics de lectura/notes i les barreres `503/410/403`. **FUNCIONALMENT DISPONIBLE:** no; **DDL APLICADA:** no verificable; **ENVIAMENT SMTP:** no implementat com a acció autoritzada. **PROVAT sobre entorn:** pendent [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). **DECISIÓ DE PRODUCTE pendent:** #1237.

Reutilitzar també [fitxa funcional](2026-10-29-fitxa-funcional-vigent.md), [API/arquitectura](2026-10-29-contractes-api-i-arquitectura.md) i [matriu de proves](2026-10-29-matriu-proves-i-evidencies.md); no crear una segona definició de cobrament per descriure el modal.

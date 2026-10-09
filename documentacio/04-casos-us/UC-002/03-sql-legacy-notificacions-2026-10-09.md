# UC-002 — Codi PHP legacy recuperat: SQL de «Desar» i correus de «Desar i enviar»

**Data:** 2026-10-09. **Referència de contrast:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`.  
**Abast:** lectura ESTÀTICA de dues còpies `codi-drive/` de `Intranet.php` i del constructor `MailSMTPComvive.php`. No és evidència de producció, d'execució ni de correcció del codi. Complementa els documents [00](00-auditoria-baseline-cobrament-2026-10-09.md), [01](01-consumidors-get-pagaments-2026-10-09.md) i [02](02-contraste-semantic-modal-i-uml-2026-10-09.md).

## 1. Manifest de fonts: quatre perspectives

| Perspectiva | Evidència i conclusió |
|---|---|
| **ORIGINAL** | Els endpoints `original/intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php` (blob `46d8277e43e58f57bf91a8dd5346089b22c36b5f`) i `guardarEnviarDadesPagament_ConsultaInformacio.php` (blob `627575a766158d3d26013ffb82c041131c2ad5d2`) criden els dos mètodes. **`original/intranet/Intranet.php` no es troba a la ruta consultada a main:** no atribuir les implementacions recuperades a l'ORIGINAL immutable. |
| **ACTUAL PRODUCCIÓ** | **NO VERIFICAT**. No s'ha obtingut SHA/hash de fitxers realment desplegats, versió de BD ni evidència de crides de l'entorn. |
| **DESENVOLUPAT / còpia actual** | `codi-drive/intranet-actual/Intranet.php`, blob `daf685915414f923cec6becf07a20b127d52ee2f`, 39.513 línies. Funcions **`guardarDadesPagament_modalsresultatCerca` 7533–7579** i **`enviarNotificacioObsPagament_modalsresultatCerca` 7580–7683** (abans de la següent secció; la segona acaba a 7683). |
| **DESENVOLUPAT / còpia nova** | `codi-drive/intranet-nova-canvis-verifactu/Intranet.php`, blob `85ba427e683281a9649163cf1dc225be7ae098bb`, 37.604 línies. Mateixos mètodes a **7344–7390** i **7391–7525**, amb **text dels dos mètodes idèntic** en ambdues còpies, malgrat SHA globals diferents. |
| **FINAL** | Separar modificació de dades, registre de cobrament SIF, reclamacions i notificacions; mutacions només amb sessió/rol/CSRF/POST, identificadors econòmics revalidats, traçabilitat, no duplicació i lliurament de correus només després de persistència confirmada. Disseny OBJECTIU, no implementació comprovada. |

### Limitació de recuperació

L'API de fitxer per ruta retorna contingut buit per `Intranet.php` a causa de la seva grandària; els mètodes i línies s'han extret del **Git blob SHA concret**. La funció original històrica segueix sense font per contrastar l'evolució d'aquest fitxer i s'ha de recuperar sense modificar `original/`.

## 2. «Desar»: SQL real i significat funcional

A `codi-drive/intranet-actual/Intranet.php`, línies **1064–1067**, l'entrada `consultesBD_Web["updInscDadesPagInfo"]` és literalment:

```sql
UPDATE inscripcions
SET A_PAGAR=?,
    PAGAMENT=?,
    `DATA PAG`=?,
    IDPAG=?,
    pag_observacions=?,
    FRACCIONAT=?,
    FRACCIO=?,
    FACTURA_RELACIONADA=?,
    data_reclamacio=?,
    reclamat=?
WHERE ID=?;
```

En la còpia nova, la mateixa consulta és a les línies **991–994**.

**Camí comprovat:** `guardarDadesPagament_modalsresultatCerca(...)` normalitza dates (actual 7539–7553); `ConnexioWeb::connectarBD()`, `prepare(updInscDadesPagInfo)` i `bind_param("ddsdsdsdssd",...)` (7557–7560); `execute()` (7561); retorna `"OK"` (7564 i 7571 aproximadament). A la còpia nova, `prepare/bind/execute` són a **7368–7373**.

**Conclusió concreta:** «Desar» NO és només afegir un cobrament. Fa un `UPDATE` destructiu de la fila `inscripcions`, barrejant import esperat, import acumulat pagat, data, IDPAG, factura relacionada, fraccionament, observacions i reclamació. Cap d'aquests camps s'ha d'interpretar automàticament com una nova `payment_transaction`. És necessari establir quin servei és autoritatiu per cadascun abans del cutover.

**Troballes de robustesa (anàlisi local del mètode):** no s'hi observa un `beginTransaction` explícit, relectura autoritativa, comparació optimistic-lock, comprovació efectiva de `execute()===true` ni d'afectació d'una fila, ni un event append-only. Això és una constatació del *mètode inspeccionat*, no una afirmació sobre tota la configuració de `ConnexioWeb` ni sobre la BD de producció.

| Camp/escrit | Política FINAL que necessita decisió |
|---|---|
| `A_PAGAR` | Preu/deute comercial autoritatiu, no confiar en el valor editat al navegador |
| `PAGAMENT` i `DATA PAG` | Projecció del ledger del SIF o flux de correcció justificat; **mai sobreescriure el pagament fiscal** amb una edició administrativa |
| `IDPAG` i `FACTURA_RELACIONADA` | Enllaç amb identificadors comercials i `UUID_FACTURA` SIF verificats al servidor |
| `pag_observacions`, `FRACCIONAT`, `FRACCIO` | Metadades i pactes de fraccionament en servei específic amb auditoria |
| `data_reclamacio`, `reclamat` | UC-012/UC-024 o servei de reclamacions responsable, no alta de cobrament genèric |

## 3. «Desar i enviar»: dependència SMTP i dos enviaments no atòmics

L'endpoint original `guardarEnviarDadesPagament_ConsultaInformacio.php` invoca **desar primer** i després `enviarNotificacioObsPagament_modalsresultatCerca(...)` (original, 30–34).

En `Intranet.php` còpia actual, el segon mètode (7580–7683):

1. calcula l'import «pendent» com `$apagar - $pagament` (7585), provinent dels arguments del navegador; no es veu relectura de saldo SIF autoritatiu;
2. consulta `buscarParam` i `buscarInfoInscCurs` (7590 en endavant), inclosa configuració del correu;
3. munta HTML amb `$pagobs` inserit directament (7641–7647). Només es converteixen els salts CR a `<br />` (7583); no es veu `htmlspecialchars()` sobre aquestes observacions. **Risc d'injecció de contingut HTML en el correu**, que exigeix escapament o sanitització contextual;
4. instancia dues vegades `new MailSMTPComvive(...)`: **7668** per al resguard de secretaria i **7677** per a la persona alumna; retorna `"OK"` (7681–7682).

La còpia `codi-drive/intranet-actual/MailSMTPComvive.php` té blob `d21b85ae7b96a945ef534573ba8cf1b87ebf1c76`. El constructor comença a la línia **20**, crea `PHPMailer` a la **24** i fa `$this->mailer->send()` **dins del constructor a la 71**, sense comprovar-ne explícitament el valor retornat. Les dues instanciacions poden generar **dos efectes externs SMTP immediats**; no s'ha identificat en aquest camí cap `outbox`, clau idempotent o registre de lliurament deduplicat.

**Riscos justificats:** un error SMTP o reintent pot causar notificació parcial o duplicada; una operació anterior de `UPDATE` pot haver finalitzat encara que el segon correu falli. Cal modelar explícitament `saved`, `notification_queued`, `delivered` i `failed/retry` com a resultats diferents. No s'ha executat SMTP real ni s'han validat les condicions d'error del runtime.

## 4. UML específics — derivats del codi

### 4.1 Seqüència ACTUAL de `save-send` a la còpia

```mermaid
sequenceDiagram
  autonumber
  actor O as Operador
  participant J as alumnes-mostrar-alumne.js
  participant E as guardarEnviarDadesPagament_ConsultaInformacio.php
  participant I as Intranet.php còpia
  participant W as ConnexioWeb / inscripcions
  participant M as MailSMTPComvive / PHPMailer
  O->>J: Desar i enviar
  J->>E: GET amb 11 camps
  E->>I: guardarDadesPagament_modalsresultatCerca
  I->>W: UPDATE inscripcions
  W-->>I: result
  I-->>E: OK
  E->>I: enviarNotificacioObsPagament_modalsresultatCerca
  I->>W: buscarParam + buscarInfoInscCurs
  W-->>I: dades i paràmetres
  I->>M: new MailSMTPComvive(resguard secretaria)
  M->>M: send() immediat
  I->>M: new MailSMTPComvive(alumne)
  M->>M: send() immediat
  I-->>E: OK
  E-->>J: HTML/text
  J-->>O: Èxit/error per inspecció de text
```

**Advertiment:** flux inferit del codi de les còpies, **no** resultat runtime ni prova d'entrega SMTP.

### 4.2 Activitats FINAL OBJECTIU — no implementat

```mermaid
flowchart TD
  A[POST validat + sessió + rol + CSRF] --> B[Rellegir inscripció i factura]
  B --> C{Tipus real de canvi?}
  C -->|Només metadades| D[Command de metadades auditat]
  C -->|Nou cobrament| E[PaymentService SIF amb idempotència i ledger]
  C -->|Reclamació| F[Servei UC-012/024 responsable]
  C -->|Ambigu / no autoritzat| G[4xx sense efectes]
  D --> H{Persistència confirmada?}
  E --> H
  F --> H
  H -->|No| I[Rollback / retry tipificat]
  H -->|Sí| J{save-send?}
  J -->|No| K[Resultat estructurat]
  J -->|Sí| L[Outbox amb event idempotent]
  L --> M[Worker SMTP amb proves de reintent]
  M --> K
```

## 5. Matriu de traçabilitat verificable

| Acció | Consumidor/endpoint | Mètode, SQL o correu (ruta i línia) | Prova | Estat |
|---|---|---|---|---|
| Save | `alumnes-mostrar-alumne.js` 1452–1510 / `guardarDadesPagament_ConsultaInformacio.php` | `Intranet.php` actual 7533–7579 -> `updInscDadesPagInfo` 1064–1067 -> `inscripcions` | Inspecció de blob SHA; MySQL NO EXECUTAT | DOCUMENTAT; implementació legacy en còpia; NO VERIFICAT runtime |
| Save-send, persistència | Mateix JS / `guardarEnviarDadesPagament_ConsultaInformacio.php` | Primer invoca el mateix `UPDATE inscripcions` | Integració i rollback pendents | DOCUMENTAT; NO VERIFICAT runtime |
| Save-send, dos avisos | Mateix endpoint | `Intranet.php` actual 7580–7683 -> `MailSMTPComvive.php` constructor 20 / `send()` 71 | SMTP/outbox/deduplicació NO PROVATS | IMPLEMENTAT com a efecte directe a la còpia; FINAL pendent |
| Bloqueig GET proposat | `intranet/ajax/alumnes/guardar*ConsultaInformacio.php` | HTTP 410, sense crides DB | PR #277 indica 4 execucions CLI; **no repetides en aquesta auditoria** | MERGED a main; NO DESPLEGAT/NO E2E |
| Nou cobrament SIF | `alumnes-pagaments.js` / `efectuarPagament.php` | `sif/public/api/payments/register.php` + `PaymentService::registerPaymentInTransaction` | Tests a PR #215; preproducció NO VERIFICADA | Implementació SIF separada de l'UPDATE legacy |

## 6. Decisions tècniques i gate

- **No copiar les 39.513 línies de `Intranet.php` a `intranet/`**. Reutilitzar adaptadors i dependències compartides, i fer només les modificacions funcionals justificades amb un contracte de migració específic.
- **No mapar `PAGAMENT` (valor acumulat editable) a un cobrament nou**; abans, comparar ledger/factura i fer explícita la diferència econòmica i l'origen del fons.
- **No fer arribar emails abans de confirmar un canvi**; el futur notificable ha de tenir clau de deduplicació i identificador d'intent/resultat.
- Evitar que el correu HTML interpol·li observacions no escapades.
- Mantindre la #289 en draft i els tombstones #277 com a candidats NO_GO de desplegament fins que `alumnes-mostrar-alumne.js` hagi migrat.
- Recuperar la font `original/intranet/Intranet.php` si existeix fora de la ruta auditada; no modificar `original/`.
- Provar en TEST/PREPROD: camps de pagament/fraccionament/reclamació, idempotència, concurrència, 410, CSRF, rol, fallada BD/SMTP, dues notificacions, retry, consistència amb `ID_INSC` i `UUID_FACTURA`. Conservar SHA de l'entorn.

**Conclusió del lot:** SQL i efectes SMTP identificats i contrastats en dues còpies DESENVOLUPAT; original intern i PRODUCCIÓ encara NO VERIFICATS. Cap prova de MySQL/HTTP/SMTP executada en aquest lot. **UC-002 parcial, NO_GO de cutover**.

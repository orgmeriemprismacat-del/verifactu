# UC-044 — Contracte API i seguretat verificats (29/10/2026)

> **Tall immutable consultat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Documentació en PR #1412**, no integrada fins al merge. Aquest document és un complement tècnic a [01 — manteniment](01-manteniment-mapping-web-2026-10-16.md) i [12 — auditoria i matriu](12-auditoria-documental-i-matriu-2026-10-29.md); no defineix una API nova ni canvia autoritzacions.

## 1. Fronteres, mètodes i destinació

| Frontera | Mètode i ruta | Responsabilitat / protecció |
|---|---|---|
| Operador → Intranet | `GET intranet/facturacio-relacions.php` | Sessió, ACL de consulta de `/alumnes/factura/`, flag UI i rol; genera token CSRF; no exposa credencials |
| Navegador → proxy | `POST intranet/ajax/sif/sifFactRelations.php` | Sessió i rols refrescats, Same Origin i `X-CSRF-Token`, JSON i límit 16 KiB; comprova edició en `confirm`; no accepta actor del cos |
| Intranet → SIF | `POST /api/fact-relations/manage.php` | Transport privat signat HMAC i anti-replay compartits, HTTPS/destí PAY permès; rols SIF independents READ/WRITE |
| SIF → dues BDs | Connexions PDO SIF + WEB dedicada | Parella SIF/WEB per entorn, InnoDB i GRANT mínim; no hi ha atomicitat distribuïda |

**Codi comprovat:** [pantalla](../../../intranet/facturacio-relacions.php), [JS](../../../intranet/js/facturacio-relacions.js), [access boundary](../../../intranet/SifFactRelationAccess.php), [proxy](../../../intranet/ajax/sif/sifFactRelations.php), [API](../../../sif/public/api/fact-relations/manage.php), [servei](../../../sif/src/Service/FactRelationMaintenanceService.php), [store](../../../sif/src/Repository/PdoFactRelationMaintenanceStore.php), [política](../../../sif/src/Service/FactRelationMaintenancePolicy.php).

Els exemples són **sintètics** i esquemàtics, no ordres operatives amb UUIDs reals ni proves HTTP executades en aquesta PR.

## 2. Peticions JSON per acció

Totes requereixen `uuid_factura` en format UUID canònic minúscul `xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx` (la política normalitza només UUID ja persistits que llegeix internament; l'entrada continua estricta). `view` i `history` requereixen rol de lectura o escriptura. `preview` consulta i aplica la política però **no persisteix** una ordre de manteniment; `confirm` exigeix rol d'escriptura i ACL d'edició Intranet.

| `action` | Camps obligatoris addicionals | Condicions i resultat |
|---|---|---|
| `view` | cap | `{ok:true,snapshot:{invoice,relations,lines,enrollments,links},fiscal_mutation_authorized:false,payment_authorized:false,individual_invoice_access_authorized:false}` |
| `history` | `before_item` opcional | `{ok:true,history:[...],next_cursor:UUID_ITEM\|null}`; cursor vinculat a la mateixa factura; 50 elements per pàgina |
| `preview` | `link_id` positiu, `operation`; `target_group` només per `REPAIR_GROUP` | `{ok:true,preview:{policy_version,operation,before,after,fingerprint,mutation_required,...}}`; revalidació de política sense ordre durable |
| `confirm` | `link_id`, `operation`, `confirmed:true`, `reason`, `expected_fingerprint`, `idempotency_key`, `correlation_id`; `target_group` només per `REPAIR_GROUP` | `{ok:true,status:"APPLIED"\|"NO_CHANGE",uuid_run,uuid_item,operation,before,after,...}` o `{ok:false,status:"REVIEW_REQUIRED",reason_code,uuid_run,uuid_item,...}` |

**Operacions vàlides:** `MARK_REVIEW`, `VERIFY_LINK`, `REPAIR_GROUP`. `target_group` ha de ser un ID positiu ≤ 2147483647. `reason`: expressió `^[A-Z][A-Z0-9_]{2,79}$`; `expected_fingerprint`: 64 dígits hexadecimals minúsculs; `idempotency_key` i `correlation_id`: 8–120 caràcters de `[A-Za-z0-9_.:-]`. `confirmed` és el booleà JSON **true**, no una cadena de text.

Els rols de l'actor provenen de l'autenticador servidor; el servidor crea `request_id` per cada nova sol·licitud HMAC. El hash material de la comanda exclou `request_id` i `actor_role` per permetre un retry HTTP nou de la **mateixa** intenció material.

### 2.1. Exemple de consulta

```json
{
  "action": "view",
  "uuid_factura": "aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee"
}
```

### 2.2. Exemple de previsualització

```json
{
  "action": "preview",
  "uuid_factura": "aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee",
  "link_id": 123,
  "operation": "REPAIR_GROUP",
  "target_group": 700
}
```

La previsualització retorna `before`, `after` i `fingerprint` calculat pel servidor a partir del snapshot, política V2, link i canvi previst. El navegador **no** pot seleccionar arbitràriament un fingerprint.

### 2.3. Confirmació (exemple esquemàtic)

```json
{
  "action": "confirm",
  "uuid_factura": "aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee",
  "link_id": 123,
  "operation": "REPAIR_GROUP",
  "target_group": 700,
  "confirmed": true,
  "reason": "MAPPING_MISMATCH",
  "expected_fingerprint": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "idempotency_key": "cmd-example-00000001",
  "correlation_id": "corr-example-00000001"
}
```

El fingerprint d'aquest exemple és **fictici**; el servidor el rebutjaria si no coincideix amb el preview efectiu. No reutilitzar aquest JSON per executar canvis reals.

## 3. Contracte d'errors i incertesa

| Condició | Comportament observat al codi |
|---|---|
| Mètode diferent de POST | HTTP 405. El llançament intern és `UC044_POST_REQUIRED`, però el `catch` de l'endpoint transforma els `RuntimeException` en el motiu públic genèric `UC044_UNAVAILABLE`; el proxy pot normalitzar-lo encara més |
| Media type diferent de JSON | HTTP 415; el llançament intern és `UC044_JSON_REQUIRED` però l'endpoint publica `UC044_UNAVAILABLE` per ser `RuntimeException` |
| JSON absent/malformat, >16 KiB, acció o camps invàlids | Error de validació; codis `UC044_BODY_INVALID`, `UC044_ACTION_INVALID`, `UC044_*_INVALID` segons capa |
| Actor/rol absent, ACL insuficient, HMAC/CSRF invàlid | Fail-closed; la capa proxy redueix errors a `UC044_REQUEST_UNAVAILABLE` sense exposar detalls |
| UUID de factura o vincle inexistent | `UC044_INVOICE_NOT_FOUND`, `UC044_LINK_NOT_FOUND` |
| Preview antic, font/grup incert, duplicat i política incompatible | `UC044_PREVIEW_STALE`, `UC044_ORIGIN_SCOPE_CONFLICT` i altres conflictes tipificats; `REVIEW_REQUIRED` terminal quan la política ho persisteix |
| SQL, secrets, DSN, entorn o API no disponibles | Resposta no fiable/5xx; conservar exactament la intenció i reintentar amb **mateixa clau**, no emetre comanda nova |
| Repetir comanda terminal | Resultat històric amb `replayed:true`, `result_is_historical:true`; no certifica el mapping actual |
| Rebut WEB recuperat després de fallada de commit SIF | `recovered_from_web_receipt:true` i `result_is_historical:true`; mateix `UUID_RUN/UUID_ITEM` |

**Precisió de transports:** el proxy converteix un HTTP SIF 5xx, 401 o un estat impossible en una resposta local 502 d'incertesa i normalitza els errors; no promet visibilitat de tots els motius interns del SIF al navegador. Els errors de tipus `RuntimeException` generats directament per l'endpoint (p. ex. mètode o Content-Type) conserven el seu codi HTTP si és 400–599, però **no** necessàriament el codi de motiu intern: la resposta pública és `UC044_UNAVAILABLE`. L'API SIF només retorna `reason_code` específic si és un `SifException` amb prefix `UC044_`, i amaga configuració/PDO. **No deduir un codi HTTP únic per a cada motiu** sense provar el transport complet.

## 4. Seguretat, concurrència i límit d'escriptura

- **Autorització de dues capes:** Intranet refresca rols i exigeix ACL de `/alumnes/factura/`; SIF exigeix rol d'escriptura propi per confirmar. Un botó ocult o un grup WEB no concedeixen permís de PDF.
- **Confidencialitat:** en navegador només hi ha CSRF, resum de dades de consulta i hash local d'abast; HMAC i credencials WEB romanen en configuració privada. Els valors de taula es renderitzen via `textContent`; resposta amb `Cache-Control: private, no-store`.
- **CSRF:** token de sessió 64 caràcters hexadecimals amb vigència de 2 hores i comparació constant; Same Origin a proxy. HTTPS i allowlist PAY al client signat existent.
- **Persistència de reintents UI:** `sessionStorage` per actor + entorn + URL PAY (hash). Si la sessió del navegador no pot conservar la intenció, el JS no envia una ordre nova. El resultat ambigu bloqueja noves accions fins a reintent/revisió.
- **Concurrència:** ordre SIF `SELECT … FOR UPDATE`; orígens i matrícules amb `FOR SHARE`; links WEB amb `FOR UPDATE`; revalidació de snapshot sota lock i UPDATE amb precondicions. No donar al compte UC044 `UPDATE` sobre factures o matrícules.
- **Transaccions:** SIF PREPARED i auditoria fan commit abans del write WEB; el canvi de link WEB + rebut immutable comparteixen commit; SIF terminal fa un altre commit. Una interrupció després del commit WEB exigeix recuperació de rebut; no afirmar transacció distribuïda.
- **Auditoria:** `sif_audit_event`, `operational_event`, `fact_relation_maintenance_command` i `WEB.fact_relation_maintenance_event`. Aquestes traces internes no equivalen automàticament al registre fiscal reglamentari.

## 5. Configuració contractada però inactiva per defecte

**SIF:** `SIF_UC044_ENABLED`, `SIF_UC044_READ_ROLES`, `SIF_UC044_WRITE_ROLES`, `SIF_UC044_WEB_DSN`, `SIF_UC044_WEB_USER`, `SIF_UC044_WEB_PASSWORD`. **Intranet:** `SIF_UC044_UI_ENABLED`, `SIF_UC044_API_URL`, rols homòlegs i transport intern signat. No publicar valors reals d'aquestes variables al repositori.

La funció `assertPair()` del store permet: `development=sif_dev/web_dev`, `preproduction=sif_pre/web_pre`, `production=factures/gestio`. El SIF general també descriu `test`, però UC044 **no** admet una parella `test` integrada, perquè no existeix WEB TEST oficial configurada. Després del cutover PROD `gestio→web`, la parella del codi actual haurà de revisar-se abans d'activar UC044.

## 6. Àmbits DEV/PRE d'Intranet amb host HTTPS compartit (revalidat 02/11/2026)

La [decisió transversal aprovada el 30/10](../../../00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md) i [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md) confirmen les instal·lacions `https://intranet-pre.prisma.cat/intranet-dev/` (DEV) i `https://intranet-pre.prisma.cat/intranet-pre/` (PRE), no pas `intranet-dev.prisma.cat`. El destí del primer és `https://pay-dev.prisma.cat`; el del segon, `https://pay-pre.prisma.cat`.

La pàgina UC044 carrega `js/facturacio-relacions.js` relativament a la seva carpeta i el JavaScript invoca `ajax/sif/sifFactRelations.php` relativament a la mateixa instal·lació; **cal verificar-ho als dos paths físics**, incloent reescriptures Apache, cookies de sessió, tokens CSRF i rols separats. Un host compartit no acredita aïllament per `Path`, `SameSite`, nom de cookie ni magatzem de sessions. `storageScopeHash()` segrega reintents per actor, entorn declarat i URL PAY, però no és una prova d'aïllament de sessions entre instal·lacions.

**Contracte de release:** no exposar `SIF_UC044_API_URL` del PAY-PRE des de `/intranet-dev/` ni a la inversa; no confondre Same Origin amb separació de paths. Aquesta comprovació es registra com a T23/T24 a [15 — QA](15-matriu-proves-release-i-recovery-2026-10-29.md), **NO EXECUTADA**. Les regles `IncidentIntranetUrl` aprovades per UC008/010 són una dependència d'arquitectura compartida, però no constitueixen evidència que la pantalla UC044 estigui desplegada o provada.

## 7. Evidència i estat del contracte

Runners rellevants: `intranet/tests/uc044-access.php`, `intranet/tests/uc044-ui-state.test.cjs`, `sif/tests/run-uc044-entry-gates-no-db.php`, `sif/tests/run-uc044-maintenance-no-db.php`, `sif/tests/run-uc044-mysql.php`. La [PR #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329) acredita execucions locals en fixtures; la [comparació global](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/comparison.json) no és PASS global. **Aquest document no reexecuta proves ni comprova disponibilitat HTTP/hosting.** Vegeu [15 — gates d'acceptació](15-matriu-proves-release-i-recovery-2026-10-29.md).

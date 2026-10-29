> **HISTÒRIC — SUPERADA PARCIALMENT PER** [continuació v2](04-desenvolupament-canal-intern-2026-10-28.md) i README vigent. Fotografia del primer lot de la PR #1394, head `03deeb92c473021d39c308dbf15e8e8676f65928`. Les seves proves corresponen als seus propis hashes; no s’atribueixen automàticament al codi v2.

# UC-035 · Consultar registre fiscal, cadena i estat AEAT

**Tall d'auditoria:** 28/10/2026, Europe/Madrid. **Main revisat:** `ebc252d5fbe687741405b14262c1feddb821b272`. Aquest dossier acompanya una **candidata de consolidació**, no acredita la seva integració a main ni l'activació del canal.

**Resultat:** el nucli i el panell de cua UC009/054/077 ja són a main, però la lectura per `queue_id` no resol la història fiscal completa d'una factura. Aquest lot implementa un lector propi d'UC035 i una subvista Intranet inactiva, reutilitzant la identitat, l'autorització, HMAC, els hashes i l'auditoria existents. No es declara acabada tota la UC.

- [Auditoria, procedència i dependències de PR](01-auditoria-consolidacio-2026-10-28.md).
- [Proves, configuració i verificacions ajornades](02-proves-configuracio-2026-10-28.md).
- [PR #1394, commit publicat i estat separat de CI](03-publicacio-i-ci-2026-10-28.md).
- [Encàrrec i traçabilitat de les decisions](../../../00-control/01-governanca/EXEC-UC035-AUDITORIA-2026-10-28-01.md).
- [Manifest de fitxers i estats de consolidació](../../05-proves-i-evidencies/UC-035/2026-10-28-consolidacio.json).
- [Resultats i hashes de les proves](../../05-proves-i-evidencies/UC-035/2026-10-28-resultats.json).

## 1. Regla vigent revalidada

La consulta mostra els registres immutables d'una factura, ordenats per **FISCAL_ORDER global**, i diferencia factura, cobrament, transport i resposta AEAT individual. El predecessor d'una anul·lació pot pertànyer a una altra factura; el lector no confon el predecessor global amb l'anterior entrada de la factura consultada.

`HASH_FACT/HASH_FACT_ANT` són digests locals; la huella oficial es recalcula amb `Aeat/RecordHash` sobre el snapshot `aeat`. Són comprovacions separades. Ni un hash correcte, ni un XML conservat, ni `SENT` acrediten acceptació remota. La resposta individual persistent pot ser absent, registrada o invàlida; un conflicte no es converteix en acceptació.

La lectura no reemet, rectifica, anul·la, subsana, reintenta ni concilia. Els errors de dades es mostren com a diagnòstic; els errors de lectura/auditoria impedeixen lliurar dades. Només s'afegeixen el claim antireplay i l'event d'accés. No s'editen els registres consultats ni es genera cap notificació.

Fonts vigents: registre de decisions de 23–24/09/2026 sobre DTO, correlació AEAT i integritat; DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01; DEC-UC077-WORKER-2026-10-26-01 i DEC-UC077-MERGE-2026-10-26-01. Les decisions de retry, REVIEW, HOLD i DEAD_LETTER continuen en els seus executors. Aquest lot no les redefineix.

## 2. Abast implementat i abast pendent

| Aspecte | Estat d'aquest lot |
| --- | --- |
| Entrada per UUID de factura | Implementada; un únic camp, UUID canònic v1–5, normalitzat a minúscules |
| Història ALTA / ANULACIO / SUBSANACIO | Implementada; no col·lapsa la història a l'últim resum de factura |
| Digest local, predecessor global i cap de cadena | Implementats per l'abast llegit |
| Huella AEAT pròpia i anterior | Recalculades quan existeix el snapshot; `NOT_AVAILABLE` quan falta en registres antics |
| Cua i intents vinculats al registre exacte | UUID + ordre + payload immutable; intents amb vinculació coherent a registre i cua |
| Resposta individual | `estado_registro` real i `status` històric; contradiccions explícites |
| Canal Intranet i API signada | Implementats, OFF per defecte; permisos de lectura existents, sense nou grant |
| Cerca global per número/període/estat, exportació fiscal i visor de payload/XML | **Codi pendent** respecte dels objectius històrics; no inclosos ni simulats |
| Verificació íntegra de tota la cadena global | **No implementada en aquesta consulta**; sempre `full_chain_verified=false` |
| Enllaç de descoberta des del panell compartit i manifest PAY general | **Dependències de consolidació** amb fronts propietaris |
| Autorització granular d'auditors externs o per factura/persona | **Pendent de determinar** si s'exigeix; no s'inventa un abast ni un rol nou |
| MySQL, sessió real, hosting i desplegament | **No verificats/ajornats**; no són equivalències dels PASS locals |

L'abast de lectura actual és el de l'operador intern amb el grant canònic del panell AEAT i un rol expressament configurat. Conèixer un UUID no concedeix accés. No és un endpoint dels portals d'alumnes/tutors, ni s'atorga accés general a un alumne per consultar una factura de grup.

## 3. Rutes i consumidors

| Ruta o component | Funció i frontera |
| --- | --- |
| `GET /sif-registre-fiscal.php` a Intranet | Nova subvista; flag/entorn abans de sessió; hereta l'autorització de `/sif-registres-aeat.php` |
| `intranet/js/sif-registre-fiscal.js` | DTO limitat, presentació dels quatre estats, cancel·lació de lectures obsoletes |
| `POST /ajax/sif/sifFiscalAudit.php` | JSON ≤1024 bytes, Origin del mateix origen, sessió/menú/rol i CSRF `uc035_fiscal_audit` |
| `SifFiscalAuditClient` | Reutilitza `SifInternalAeatClient`; URL només de servidor i ruta signada fixa |
| `POST /api/fiscal-records/query.php` a PAY | Loader privat existent, flag/DEV-TEST, límit de cos, HMAC, antireplay, servei |
| `FiscalAuditQueryHandler` | Signatura sobre mètode/ruta/cos/actor/rols/temps/request; ACK i relectura del claim |
| `FiscalAuditReadService` | Rols explícits, snapshot coherent, auditoria confirmada abans del resultat |
| `FiscalAuditReadRepository` | SELECT de les cinc taules fiscals; límits sense truncament silenciós; els dos journals es tracten al handler/servei |
| `FiscalAuditReadProjector` | Integritat, correlació, camps autoritzats i avisos fixos |

El `GET /api/fiscal-records` i `/sif/registres-aeat` dels documents antics eren rutes objectiu, no controladors ja desplegats. Aquesta candidata concreta la consulta com a POST intern signat; no crea una ruta pública alternativa ni obre el panell compartit, que conserva el seu 503 de cutover.

## 4. Recorregut nominal

1. La pàgina exigeix flag exacte `1` i entorn admès abans de carregar sessió. `SifAeatAccess` reutilitza `LegacyInvoiceReadContext`, el bootstrap de sessió, la política única del menú i els rols refrescats al servidor.
2. El navegador envia només `uuid_factura`. El bridge comprova Origin, content type, sessió i CSRF; rebutja actors, rols, URLs, accions o camps addicionals aportats pel navegador.
3. El context de sessió es persisteix també en errors. Es tanca el lock de sessió abans de la consulta SIF amb timeout acotat.
4. El client existent valida entorn, destí HTTPS, ruta exacta i secret. Genera un requestId nou i signa la consulta.
5. PAY carrega l'INI privat abans d'avaluar el gate. L'autenticador canònic reserva `internal_api_request` en autocommit. El consumidor UC035 verifica l'ACK de l'INSERT i el contingut del claim abans de llegir dades.
6. El servei obre una transacció pròpia, exigeix un rol de `SIF_AEAT_READ_ROLES` i valida l'UUID; així també pot auditar les denegacions i les peticions invàlides. A MySQL exigeix `REPEATABLE READ`; no accepta una transacció del caller.
7. El repositori llegeix factura, registres ordenats, predecessors globals, cues, intents, cap de cadena i últim registre global dins el mateix snapshot. Un SELECT fallit no es converteix en llista buida.
8. El projector comprova identitats/hashes i construeix un DTO sense payload/XML, NIF, noms, participants, contactes, secrets, paths privats ni errors lliures.
9. El servei afegeix `VIEW_FISCAL_HISTORY` a `sif_audit_event`, rellegeix actor/acció/recurs/resultat/context/metadades i confirma el commit. Només llavors retorna el DTO amb `queried_at` i `audit_event_uuid`.
10. La UI verifica versió, UUID retornat, abast i forma del DTO. Mostra identificadors decimals exactes i anomalies diagnosticades; una resposta antiga no pot substituir una consulta posterior ni reobrir-ne una de tancada.

```mermaid
flowchart TD
    A["Intranet: sessió, menú, rol i CSRF"] --> B["Client HMAC existent"]
    B --> C["PAY: gate i claim antireplay"]
    C --> D["Snapshot de factura, registres i veïns globals"]
    D --> E["Integritat i DTO limitat"]
    E --> F["Auditoria confirmada i resposta"]
    C --> G["Error: sense dades"]
    D --> G
    F --> H["UI: rebutja respostes obsoletes"]
```

## 5. Persistència i correlació

| Font | Lectura utilitzada | Efecte UC035 |
| --- | --- | --- |
| `factura` | UUID, número visible, estat factura/cobrament/resum AEAT | SELECT |
| `factura_registres` | Totes les entrades de la factura, hashes, payload immutable, resposta i dates | SELECT |
| `fiscal_queue` | Estat, comptador d'intents, retry, enviament i codi d'error | SELECT; s'atribueix només si el payload complet coincideix |
| `aeat_submission_attempt` | Historial d'intents, entorn, endpoint, resposta/CSV i timestamps | SELECT; intents orfes/incoherents es diagnostiquen i no s'atribueixen |
| `fiscal_chain_state` | Ordre/hash del cap global | SELECT i comparació amb l'últim registre |
| `internal_api_request` | Claim exacte de petició signada | INSERT de seguretat en autocommit + SELECT de confirmació |
| `sif_audit_event` | Traça d'accés `READ/DENIED/NOT_FOUND/INVALID_REQUEST` | INSERT transaccional + SELECT de confirmació |

No hi ha migració nova. Les columnes necessàries existeixen al DDL canònic; això no acredita que el hosting les tingui aplicades. [Dependències runtime i DDL](../../05-proves-i-evidencies/UC-035/2026-10-28-dependencies.json).

Els BIGINT es projecten com a cadenes decimals, mai com a nombres JavaScript. Una rectificativa amb UUID propi es consulta separadament; no es fusionen registres perquè comparteixin número llegat, inscripció o agrupador comercial.

## 6. Integritat i significat dels estats

Cada registre separa `payload_hash`, `previous_link`, `aeat_hash` i `aeat_previous_link` amb `PASS/FAIL/NOT_AVAILABLE`. Es detecten payloads malformats, valors no finits, ordres/IDs ambigus, identitats contradictòries, predecessor absent o incoherent, reinici indegut de cadena i cap desfasat.

`chain.scope=INVOICE_AND_GLOBAL_NEIGHBOURS`: comprova la factura, el predecessor global immediat de cada entrada i la coherència del cap amb l'últim registre. **No recorre totes les entrades globals**, ni autentica una substitució conjunta de dades/hashes. El cap i els hashes consultats no són una certificació externa.

| Combinació | Lectura correcta |
| --- | --- |
| `PENDING/RETRY`, sense resposta | Remissió pendent/no confirmada |
| `SENT + ACCEPTED` | Transport finalitzat i acceptació individual persistent |
| `SENT + ACCEPTED_WITH_ERRORS` | Acceptació amb errors; no acceptació neta |
| `SENT + REJECTED` històric | Rebuig persistent, malgrat l'estat local de transport |
| `DEAD_LETTER + REJECTED` actual | Rebuig terminal segons UC077; no retry des de la consulta |
| `REVIEW/UNCERTAIN` | Revisió/evidència pendent; cap retransmissió implícita |
| Factura històrica `NO_VERIFACTU` sense registre | `NOT_APPLICABLE`, no cadena vàlida inventada |
| Factura ordinària sense registre | Diagnòstic `FAIL`, no història completa buida considerada correcta |

## 7. Errors i recuperació

| Situació | Resultat i recuperació |
| --- | --- |
| Flag OFF, PRE/PROD/local, dependència/configuració absent | 503 controlat; no dades. Revisar paquet/configuració en el front autoritzat |
| Sessió absent o permís/menú/rol insuficient | 401/403 al canal; tornar a autenticar o revisar permisos, sense ampliar-los des de l'UI |
| Origin o CSRF invàlid | 403 abans de cridar PAY; reobrir la pàgina per renovar sessió/token |
| Mètode, content type, mida o DTO invàlid | 405/415/413/422; corregir la petició, cap acció fiscal |
| Signatura, actor, timestamp o clau invàlids | 401 intern; el bridge tracta fallades de transport/signatura com a servei no disponible |
| Mateix requestId signat reutilitzat | 409 intern; la següent consulta legítima genera un requestId nou |
| Factura inexistent | 404 després d'auditar l'accés autoritzat |
| SELECT fallit, límit excedit, auditoria/claim ignorat o alterat, ACK de commit incert | 503, sense DTO parcial ni falsa conclusió d'integritat |
| Hash/resposta/vinculació corruptes amb lectures completes | 200 amb diagnòstics FAIL/INVALID i avisos; es conserven dades, no s'obren/reparen incidents automàticament |
| Timeout o resposta perduda | Es pot tornar a consultar amb nova petició signada. Pot quedar una traça d'accés anterior confirmada; no es duplica cap escriptura fiscal |
| Nova selecció o tancament mentre hi ha una resposta pendent | La UI la invalida i ignora la resposta tardana |

Límits per consulta: 1.000 registres, 2.000 cues i 5.000 intents. Superar-los produeix indisponibilitat explícita; no es presenta una pàgina truncada com a història completa. La paginació d'històries excepcionals és codi pendent si aquestes dades es confirmen.

Una petició amb HMAC correcte però JSON no descodificable queda en el journal antireplay; no arriba al servei d'accés. Els errors 403/404/422 que arriben al servei sí tenen event d'accés confirmat. Les peticions no autenticades no s'atribueixen a un actor de confiança.

## 8. Documents, notificacions i altres UC

UC035 consulta evidència fiscal persistent i retorna un DTO. No genera PDF/QR, no publica XML, no crea exports privats ni outbox/correus. Els documents de factura són UC007/044; la remissió i operació de cua són UC009/054/077; incidents/recuperació són UC008/081; les correccions fiscals són UC005/030/031.

Les notificacions d'incidència produïdes pels executors UC077 es mantenen independents. La seva existència no acredita lliurament SMTP ni una notificació nova causada per llegir. Tampoc es dedueix que UC035 pugui resoldre una incidència perquè la pugui mostrar com a diagnòstic.

## 9. Criteri de tancament

Aquest lot queda DOCUMENTAT, IMPLEMENTAT en candidata i PROVAT localment dins els límits detallats. Resten la consolidació del manifest i descoberta amb els propietaris, els defectes del panell compartit, les funcionalitats històriques no incloses i les verificacions d'entorn expressament ajornades. La publicació de la PR no és merge, desplegament ni tancament de la UC.

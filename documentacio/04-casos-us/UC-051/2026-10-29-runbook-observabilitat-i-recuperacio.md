# UC-051 — Runbook d'observabilitat, quarantena i recuperació **sense mutacions manuals**

**Tall de codi:** \`main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7\`; **data:** 29/10/2026. Documentació per revisió a [PR #1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421); **no s'ha validat en hosting**. Aquest document no aprova noves accions de replay, settlement, devolució ni reemissió.

**Referències canòniques:** [especificació i contracte HTTP](2026-10-29-especificacio-funcional-i-contracte-http.md), [matriu de proves](2026-10-29-criteris-acceptacio-matriu-proves.md), [dossier d'auditoria](2026-10-29-auditoria-documental-traçabilitat-post-uc086.md), [UC-086](../UC-086/02-workers-exportacions-i-productors-2026-10-26.md), [UC-003](../UC-003/README.md), [decisió Redsys](../../03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md), [issue #1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085).

## 1. Propòsit i frontera d'autorització

L'operador ha de poder **diagnosticar** què ha passat després de rebre un rebut Redsys signat, fins i tot si el callback, l'auditoria o la cua han fallat a mitja seqüència. **No** pot inferir d'un \`ok=true\`, d'una MAC vàlida, d'un \`VALIDATED\` o d'un \`PROCESSING\` que existeixi cobrament SIF o factura. **Cap** instrucció aquí autoritza:
- relançar el callback construint una MAC fictícia, reemplaçar un sobre signat, passar \`REVIEW_REQUIRED\` a \`CAPTURED\`, editar \`redsys_notifications\` o posar \`VALIDATED\` manualment;
- crear/fixar un \`UUID_PAYMENT\`, factura, hash fiscal o job nou per una intenció en quarentena;
- fer devolució, compensació, anul·lació bancària, rectificativa, baixa o canvi de curs per la mera existència del rebut;
- consultar dades bancàries sensibles, claus, signatura completa o \`SIGNED_PAYLOAD_JSON\` fora del procés intern expressament autoritzat;
- alterar workers/flags, FTP, migracions o BD operativa durant aquesta auditoria.

Les decisions humanes i les operacions posteriors són dels fronts **UC-003/052, UC-023/025, canvis/baixes i facturació** segons tipologia, amb autorització explícita. Aquest runbook és diagnòstic de només lectura.

## 2. Identificadors i persistència a correlacionar

| Identificador | Origen/taula | Semàntica exacta |
| --- | --- | --- |
| \`DS_ORDER\` | Redsys → \`redsys_payment_intent\`, \`redsys_notifications\`, \`redsys_signed_callback_evidence\` | Identitat del rebut bancari, comparació de cadena **exacta** (inclosa caixa) |
| \`PAYLOAD_HASH\` | \`redsys_signed_callback_evidence\` / \`redsys_notifications\` | SHA-256 dels merchant parameters signats, **no hash fiscal** ni prova d'ingrés |
| \`UUID_INTENT\` | \`redsys_payment_intent\` | Identificador d'intenció econòmica comercial |
| \`IDPAG\` / \`SOURCE_TYPE\` / \`SOURCE_ID\` | Intenció | Identitat d'origen; no assumir una única ordre per inscripció en fraccions |
| \`NOTIFICATION_ID\`, \`UUID_JOB\` | \`redsys_callback_queue\` | Relació entre notificació validada i feina pendent/reintentada |
| \`IDEMPOTENCY_KEY\` | \`errors_verifactu\` | Incident. Late autorització: \`INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:<DS_ORDER>\`; revisió signada: \`REDSYS_SIGNED_REVIEW|<DS_ORDER>|<prefix-hash>\` |
| \`REQUEST_ID\` / \`CORRELATION_ID\` (UC-086) | Auditoria d'accions de pagament | Traça REQUESTED/terminal; no confondre amb ID de job ni factura |
| \`UUID_PAYMENT\`, \`UUID_FACTURA\` | Flux consumidor fiscal | Només després de confirmar el worker/ledger real; **no** deduir-los del callback |

El servei de quarantena evita una segona incidència quan existeix la late authorization canònica amb notificació REVIEW i hash exacte. Si falten identitats coherents, ha de fallar tancat. **Incident absent no equival a absència de rebut signat.**

## 3. Fases durables i punts d'interrupció

| Fase | Escriu / confirma | Si falla just després | Acció segura de diagnòstic |
| --- | --- | --- | --- |
| A: validació abans de custòdia | Cap rebut signat | Error/422/500 segons origen | Revisar tipus de POST, MAC i configuració **sense publicar secrets** |
| B: \`archiveVerified\` | **COMMIT independent** de \`redsys_signed_callback_evidence\` | Custòdia pot existir sense notificació canònica | Buscar journal per DS_ORDER/hash, no forçar nou processament |
| C: \`PaymentActionGateway\`/classificador | Notificació, job o incident i auditoria segons camí | Journal B sobreviu a rollback C | Contrastar estat noti/job/audit; **no** assumir cobraments ni reembolso |
| D: \`markReview\` | Eleva custòdia a REVIEW_REQUIRED | Pot persistir la barrera abans de reparar incident | Revalidar la barrera; diagnòstic d'incident/retry controlat |
| E: \`ensureIncident\` | Reutilitza incident canònic o n'obre un; UC-086 audita terminal | Si falla, B/D poden seguir confirmats | Registrar incidència de reparació; cap nova mutació fiscal |
| F: \`RedsysOrderCriticalSection::release\` | Allibera lock de sessió | Resposta pot ser 500 encara amb commits anteriors | Correlacionar BD abans de repetir una petició externa |
| G: Worker UC-003/052 | Claim/lease/reintents, eventualment liquidació autoritzada | \`PROCESSING\` pot ser recuperable; diners confirmats no desapareixen | Usar procediments del worker, no reconstruir feina manualment a UC-051 |

**Frontera crítica:** \`REVIEW_REQUIRED\` només es pot mantenir o elevar; no hi ha downgrade autoritzat. \`assertWorkerMaySettle\` d'UC-013 prohibeix liquidar si intenció CANCELLED/REVIEW/revocada o evidència inconsistent; les entrades antigues sense journal se sotmeten a compatibilitat específica del guard. Això **no** substitueix una revisió econòmica multiorigen.

## 4. Inventari read-only per DS_ORDER — només entorn autoritzat

Les consultes següents són **plantilles SQL amb paràmetres** per a una connexió privilegiada amb accés de només lectura. \`:ds_order\` és un **placeholder** i requereix binding real en un client preparat; no copiar-les sense adaptar-les a l'eina. No consultar \`RAW_PAYLOAD_JSON\`, \`SIGNED_PAYLOAD_JSON\`, claus o adreces de clients. Verificar permisos i nom de BD, sense dependència de JOIN entre servidors.

~~~sql
-- Q1. Intenció, identitat d'origen i estat. BINARY per DS_ORDER exacte.
SELECT UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
       STATUS, EXPECTED_AMOUNT, CURRENCY, TERMINAL, EXPIRES_AT
FROM redsys_payment_intent
WHERE DS_ORDER = :ds_order
  AND BINARY DS_ORDER = BINARY :ds_order;

-- Q2. Journal signat de confiança: metadades mínimes, sense sobre/signe.
SELECT DS_ORDER, PAYLOAD_HASH, IMPORT, RESPONSE_CODE,
       SIGNATURE_VERSION, STATUS, CREATED_AT
FROM redsys_signed_callback_evidence
WHERE DS_ORDER = :ds_order
  AND BINARY DS_ORDER = BINARY :ds_order
ORDER BY CREATED_AT, ID;

-- Q3. Notificació canònica: sense RAW_PAYLOAD_JSON.
SELECT ID, DS_ORDER, IDPAG, IMPORT, CURRENCY_CODE, TERMINAL,
       RESPONSE_CODE, STATUS, SIGNATURE_VALID, SIGNATURE_VERSION, PAYLOAD_HASH
FROM redsys_notifications
WHERE DS_ORDER = :ds_order
  AND BINARY DS_ORDER = BINARY :ds_order;

-- Q4. Feina vinculada a la notificació: no implica liquidació final.
SELECT q.ID, q.UUID_JOB, q.UUID_INTENT, q.NOTIFICATION_ID, q.STATUS, q.ATTEMPTS
FROM redsys_callback_queue q
JOIN redsys_notifications n ON n.ID = q.NOTIFICATION_ID
WHERE n.DS_ORDER = :ds_order
  AND BINARY n.DS_ORDER = BINARY :ds_order
ORDER BY q.ID;

-- Q5. Incidències amb claus canòniques, sense DETAILS que pot contenir dades.
SELECT IDEMPOTENCY_KEY, SOURCE_TYPE, SOURCE_ID, TIPUS_INCIDENCIA
FROM errors_verifactu
WHERE IDEMPOTENCY_KEY = CONCAT('INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:', :ds_order)
   OR IDEMPOTENCY_KEY LIKE CONCAT('REDSYS_SIGNED_REVIEW|', :ds_order, '|%');
~~~

**Q5** pot retornar coincidències de prefix i no substitueix la verificació de hash/identitat que fa el servei. No utilitzar \`LIKE\` com a prova d'unicitat; en operació, correlacionar exactament l'incident recuperat pel servei. Un incident existent resolt no s'ha de reobrir perquè un callback es repeteixi. La consulta d'auditoria UC-086 s'ha d'obtenir del seu lector autoritzat; no es proposa un SQL que pressuposi esquema o camps no contrastats.

## 5. Arbre de decisió del diagnòstic (sense acció fiscal)

1. **MAC/merchant no verificable:** no acceptar-lo com a evidència signada. Distingir error de forma/longitud, versió, clau o configuració. No registrar cobrament.
2. **Journal absent:** confirmar si el callback va superar MAC i disposava de PDO/config; pot ser un rebuig legítim o una fallada abans del commit. No reconstruir proves bancàries amb valors aportats manualment.
3. **Journal CAPTURED, notificació absent:** possible interrupció entre commit de custòdia i procés canònic, o intenció incompatible. Comprovar traces i incident; no convertir-lo a VALIDATED a mà.
4. **Journal REVIEW_REQUIRED, incidència absent:** la barrera està confirmada; investigar fallada de fase E i registrar recuperació controlada a través del servei propietari quan estigui autoritzada. No eliminar la barrera.
5. **Notificació REVIEW i incident canònic existent:** confirmar \`DS_ORDER\` i hash exactes. Repeticions s'han de reutilitzar i no obrir incidència doble.
6. **Notificació ERROR:** la resposta bancària és denegada per al receptor; no inferir què ha passat amb altres \`DS_ORDER\` ni amb una factura anterior.
7. **Notificació VALIDATED sense job:** el replay no recria el job desaparegut; obrir incidència de diagnòstic i tramitar al propietari de cua. No fer enqueue manual.
8. **Job PROCESSING/RETRY/INCIDENT:** usar el runbook UC-003/052 amb propietat de claim, lease i resultats terminals. No reprocessar per duplicat d'entrada.
9. **Banc mostra cobrament, SIF no mostra CHARGE/factura:** possible ingrés no conciliat. Contrastar font bancària independent, cobertura, imports, titular i història de diverses ordres abans de qualsevol decisió econòmica/tributària. Escalar a conciliació; no abonar ni facturar aquí.

## 6. Incidències específiques de concurrència i integritat

- \`GET_LOCK\` és **de sessió** i es conserva entre commits del journal i del gateway. Dues callbacks de la mateixa \`DS_ORDER\` han de serialitzar-se. Un alliberament fallit s'ha de tractar com error, encara que hi hagi registres confirmats.
- \`redsys_signed_callback_evidence\` té \`UNIQUE (DS_ORDER, PAYLOAD_HASH)\`; el repositori recupera col·lisió 1062 amb \`FOR UPDATE\` i compara tot el snapshot signat, no només el prefix del hash.
- \`redsys_notifications\` compara import, codi bancari, divisa, terminal, versió MAC i hash. Un duplicat amb diferència no es transforma en notificació acceptada.
- La comparació \`DS_ORDER\` en repositoris crítics usa \`BINARY\` perquè una col·lació insensible a majúscules no demostra identitat.
- Distintes \`DS_ORDER\` per una mateixa matrícula poden ser fraccions legítimes o pagaments excedits; el bloqueig del receptor no equival a guard de cobertura econòmica per inscripció.
- \`payload_hash\` és el digest del sobre Redsys, no l'empremta/encadenament del registre fiscal.

## 7. Observabilitat, privadesa i prova operativa pendent

Per a qualsevol diagnòstic, registrar únicament en entorn privat autoritzat: data UTC i entorn, SHA de desplegament real, DS_ORDER amb accés restringit, hash/redacció del rebut, UUID intent/job/incidència, fase fallada, classe d'error sanejada, resultat observat i responsable. No enviar \`SIGNED_PAYLOAD_JSON\`, \`RAW_PAYLOAD_JSON\`, secrets, signatures, PAN/CVV ni exportacions senceres a issues públiques o dashboards d'alumnes.

**No verificat:** permisos efectius MySQL, host/DNS/TLS/secret, versions PHP, timeout real de MySQL, worker/cron, còpies de seguretat, retenció i supressió legal, control de lectura del journal, inspecció de dos workers, banc sandbox ni conciliació bancària final. L'auditoria actual comprova **codi i documents a GitHub**, no la configuració del hosting.

## 8. Checklist d'un futur cas de suport

| Camp | Valor requerit |
| --- | --- |
| Id i tipus de problema | Incidència, motiu tipificat, entorn |
| Identitat | DS_ORDER exacta, UUID_INTENT, hash de custòdia, UUID_JOB si existeix |
| Estat per capa | Intent, journal, notificació, job, incident, audit, cobrament/factura consumidor |
| Comparació de fonts | Rebut signat vs confirmació bancària autoritzada vs SIF, sense alterar dades |
| Classificació | RECEBUT SENSE NOTIFICACIÓ / REVIEW / DUPLICAT / ERROR / VALIDATED SENSE JOB / WORKER / ALTRE |
| Acció | Només lectura / escalat al front propietari; prohibida mutació no aprovada |
| Evidència | SHA desplegat, SQL read-only sanejat, timestamps, logs privats, responsable |
| Tancament | Reconciliació autoritzada i prova del resultat, no un \`ok\` HTTP |

**Estat:** procediment documental preparat; encara no integrat a main ni verificat en entorn. **NO-GO** de replays, manipulació d'incidències, settlement bancari i desplegament.

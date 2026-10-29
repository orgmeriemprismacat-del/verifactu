# UC-051 — Especificació funcional i contracte HTTP vigents al tall de 29/10/2026

> **Document de consolidació, no nova decisió funcional.** Codi contrastat contra \`main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7\`. En branca documental [#1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421); fins al merge no és documentació de main.
>
> **Fonts:** [auditoria i matriu general](2026-10-29-auditoria-documental-traçabilitat-post-uc086.md), [UML contrastat](2026-10-29-uml-contrastat-post-uc086.md), [proves/acceptació](2026-10-29-criteris-acceptacio-matriu-proves.md), [DEC-REDSYS](../../03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md), [UC-086](../UC-086/02-workers-exportacions-i-productors-2026-10-26.md), [incidència de validació #1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085).
>
> **Estats independents:** descrit a partir del codi integrat / proves històriques documentades / proves reexecutades sobre aquest SHA **NO** / MySQL, sandbox, PRE, PROD i desplegament **NO ACREDITATS**.

## F-01. Identificador, nom, objectiu i abast

**UC-051: Tractar callback Redsys denegat, tardà, duplicat o contradictori.** Admetre només rebuts Redsys amb autenticació criptogràfica i identitat coherent; conservar l'evidència signada; qualificar la notificació; decidir si pot originar un únic job posterior o s'ha de retenir per a revisió humana. **No** emet, rectifica ni anul·la factures; no registra CHARGE, devolució, assignació ni registre AEAT. L'absència d'aquestes accions al receptor no certifica el comportament dels handlers.

**Límit de responsabilitat:**
- **Abans:** UC-063 i vies especialitzades CURS/PACK/GRUP/REGAL/USOC generen/reutilitzen la intenció i snapshots. El guard d'entrada genèrica és al seu front, encara que els seus fitxers siguin utilitzats pel perímetre UC-051.
- **Dins UC-051:** endpoint HTTP, verificació de MAC, custòdia, classificació, marca REVIEW, incidents i encolament de la notificació validada.
- **Després:** UC-003/052 fan claim, reintents, terminal, recuperació de worker; UC-013 impedeix liquidació d'intencions retirades; UC-086 registra auditoria d'accions; les UC de cobrament/emissió/AEAT/documents són consumidores independents.

## F-02. Actors i sistemes

| Actor/sistema | Paper | Autorització real a la frontera |
| --- | --- | --- |
| Redsys (TPV) | Emissor de notificació HTTP servidor-servidor | MAC i merchant configurat; mai confiar només en la IP o en el valor de POST |
| PAY / SIF | Validador, repositoris i orquestració | Connexió i secrets privats configurats; bloqueig per DS_ORDER |
| MySQL SIF | Intenció, notificació, journal signat, cua i incidència | Transaccions per separat quan correspon, índexs i locks |
| UC-086 (gateway de pagaments) | REQUESTED / terminal, correlació | Context intern de sistema, no actor públic |
| Equip de conciliació | Revisa possibles cobraments reals en REVIEW | **Fora d'UC-051**; cap ordre manual de desbloqueig nova aprovada |
| WEB / INTRANET | Origen comercial/consulta posterior | No poden autoritzar una notificació bancària ni generar una MAC Redsys |
| AEAT | Consumidora fiscal molt posterior | No participa en la recepció |

## F-03. Precondicions explícites

**Per arribar a custòdia confiable:**
- HTTP \`POST\`; \`Ds_SignatureVersion\`, \`Ds_MerchantParameters\` i \`Ds_Signature\` han de tenir forma textual correcta; longitud del merchant parameters fins a 16.384 bytes, signatura fins a 256.
- Autoload, configuració i PDO disponibles; \`merchant_code\` efectiu no buit.
- MAC verificable amb \`HMAC_SHA256_V1\` o \`HMAC_SHA512_V2\`; identitat de comerç i operació, codi resposta, ordre, divisa EUR (\`978\`) i terminal coherents segons \`RedsysSignatureValidator\`.
- Ordre admisible pel lock \`RedsysOrderCriticalSection\`; no ha d'existir una transacció externa abans del commit propi de \`archiveVerified\`.
- La clau V1 retirada (si configurada) **mai** habilita liquidació moderna: només custòdia marcada per REVIEW.

**Per acceptar primera autorització i encolar job:**
- Intenció \`redsys_payment_intent\` trobada per \`DS_ORDER\` exacte, quantitat/divisa/terminal coincidents.
- Estat de la intenció \`PENDING\`, termini \`EXPIRES_AT\` no transcorregut i cap notificació contradictòria.
- Si \`EXPIRES_AT\` és \`NULL\`/buit històric, el receptor no inventa un venciment; un valor no buit malformat no és elegible.
- El worker posterior **ha** de revalidar els seus propis guards abans de crear efectes econòmics/fiscals. Aquesta precondició de worker **no** es resol en el callback.

## F-04. Flux principal detallat implementat

1. \`sif/public/api/redsys/callback.php\` comprova mètode, forma i mida, carrega configuració/BD i valida el sobre Redsys.
2. Adquireix lock d'ordres de MySQL per \`DS_ORDER\`, compartit amb el worker.
3. \`RedsysSignedCallbackEvidenceRepository::archiveVerified\` persisteix una evidència signada, durable i independent: BEGIN/COMMIT propi, unicitat \`(DS_ORDER, PAYLOAD_HASH)\`, col·lisió 1062 amb rerelectura actual; un duplicat idèntic no duplica el sobre signat.
4. Si la verificació ha necessitat clau retirada o el journal ja és \`REVIEW_REQUIRED\`, entra a \`quarantine\` sense cridar el servei canònic.
5. En el camí ordinari, \`PaymentActionGateway::run\` d'UC-086 envolta \`RedsysCallbackService::receiveAuthorizedCallbackInTransaction\`. Aquest exigeix transacció activa, bloqueja/rellegeix intenció i notificació, compara import, moneda, terminal i \`DS_ORDER\`.
6. Amb **primera autorització correcta**, crea notificació \`VALIDATED\` i encola una sola feina a \`redsys_callback_queue\`. El callback no executa el job ni confirma la factura.
7. El resultat i la traça del gateway es confirmen segons el contracte d'UC-086. Si el resultat canònic és REVIEW, el callback marca la custòdia \`REVIEW_REQUIRED\`.
8. Allibera el lock i publica una sola resposta JSON. Si el desbloqueig falla, no es pot declarar èxit de l'operació completa només per un resultat calculat abans del \`finally\`.

## F-05. Alternatives i casos límit

| Entrada / condició | Comportament de codi observat | Efecte admès |
| --- | --- | --- |
| Resposta bancària denegada (codi fora de 0–99) | Notificació \`ERROR\` | Cap job nou, factura, CHARGE ni devolució automàtica |
| Primera autorització amb intenció no \`PENDING\` o expirada | Notificació \`REVIEW\`, intenció REVIEW i incident canònic | No job; preservar rebut signat i tramitar conciliació separada |
| Repetició signada \`REVIEW_REQUIRED\` | Quarantena, conserva/repara incident amb la mateixa identitat | No crea segon job ni segon incident vàlid |
| Repetició coherent d'una notificació \`VALIDATED\` | Retorna \`DUPLICATE\`, cerca job existent | No torna a encolar si el job s'ha perdut |
| Repetició coherent \`ERROR\` | Retorna \`DUPLICATE\` sense job | No es considera cobrament |
| Contradicció mateix \`DS_ORDER\` | Excepció tipificada i quarantena segons missatge de l'adaptador | No substitueix el rebut anterior, cap feina fiscal automàtica |
| Intenció absent / import, divisa o terminal incompatibles | Excepció tipificada; l'adaptador captura motius coneguts i posa el rebut **signat** a REVIEW | No reescriu la intenció ni inventa saldo |
| Clau V1 retirada però signatura històrica vàlida | Arxiva en REVIEW des del primer commit | Mai entra al processador modern |
| Múltiples \`DS_ORDER\` de la mateixa inscripció | No són un duplicat de la mateixa ordre | Elegibilitat i cobertura econòmica del worker/UC de canal; prova conjunta pendent |
| Fraccions legítimes / factura prèvia / pagador empresa | No es resolen amb \`DS_ORDER\` únicament | Validació sota locks econòmics en UCs propietàries; no bloquejar qualsevol segon intent indistintament |
| Fallada després del commit de journal | Conservar evidència signada | Recuperació/reintent supervisat sense duplicar |
| Fallada després de \`markReview\` però abans de l'incident | Barrera de quarantena ja confirmada | Reparar incident en replay, sense settlement |

## F-06. Errors, excepcions i persistència després d'error

- **No POST:** HTTP 405 i \`Allow: POST\`; aquesta branca no passa per \`JsonResponse\` i no promet cos JSON.
- **SifException de validació (422) o conflicte (409) no capturada pel mapa de quarantena:** error HTTP de client amb missatge de validació (no signatura/secrets complets); el callback no publica cap \`ok=true\`.
- **Tres missatges tipificats capturats dins del receptor** (\`Unknown Redsys payment intent\`, \`Redsys callback does not match payment intent\`, \`Contradictory Redsys callback for existing DS_ORDER\`): un cop la MAC ha estat verificada i el journal confirmat, s'intenta **quarantena REVIEW** i es pot respondre \`ok=true,status=REVIEW\` si les fases crítiques acaben; **no és correcte exigir sempre 422/409 HTTP** per aquests tres casos.
- **Excepció d'infraestructura no tipificada:** HTTP 500 amb \`REDSYS_CALLBACK_FAILED\`; no afirmar que el callback ha retornat HTTP de client ni que ha creat incident sempre.
- El pas de \`REVIEW_REQUIRED\` s'ha de conservar encara que falli l'auditoria d'incidència. No inferir que l'operació bancària s'hagi desfet per un rollback de la fase canònica.
- Lock per \`DS_ORDER\` amb timeout de l'adquisició del codi; \`RELEASE_LOCK\` s'ha de confirmar abans de publicar un resultat reeixit.
- **Límit de seguretat:** el \`SIGNED_PAYLOAD_JSON\` és custòdia privada; no incloure'l ni incloure secrets o MAC íntegra a errors, eines diagnòstiques públiques o matrius de QA.

## F-07. Dades d'entrada i contracte HTTP

**Endpoint:** \`POST /api/redsys/callback.php\` (resolt sota PAY/SIF). **Format:** dades \`POST\` de formulari Redsys, **no JSON propi del checkout**. Campos externs reconeguts pel validador:

| Camp extern | Validació / ús |
| --- | --- |
| \`Ds_SignatureVersion\` | Cadena amb versió suportada V1/V2; la clau V1 retirada només per quarantena |
| \`Ds_MerchantParameters\` | Base64/Base64URL, mida màxima, contingut JSON de camps Redsys |
| \`Ds_Signature\` | MAC textual fins a 256 bytes, normalitzada i comparada en bytes mitjançant \`hash_equals\` |
| \`Ds_Order\` (interior) | Ordre alfanumèrica fins a 12 caràcters; custòdia valida patró més estricte de quatre dígits inicials |
| \`Ds_Amount\` (interior) | Cèntims EUR del TPV, convertits a quantitat decimal; comparar amb intenció |
| \`Ds_Response\` (interior) | Codi numèric 1–4 dígits, 0–99 autoritzat, la resta denegat |
| \`Ds_Currency\` (interior) | \`978\` → EUR |
| \`Ds_Terminal\`, \`Ds_MerchantCode\`, \`Ds_TransactionType\` | Terminal present, comerç coherent i transacció \`0\` |

**Resposta normal que construeix el servei (exemple esquemàtic, NO resposta capturada a Redsys):**
~~~json
{"ok":true,"duplicate":false,"ds_order":"0000ABCD","status":"VALIDATED","queue_status":"PENDING","uuid_job":"<uuid del job si existeix>"}
~~~
L'exemple és **il·lustratiu**: la presència i el valor exacte de \`queue_status\` venen del job real i no es garanteix literal \`PENDING\` sense dades. El servei exposa les claus \`ok\`, \`duplicate\`, \`ds_order\`, \`status\`, \`queue_status\` i \`uuid_job\` (aquestes últimes poden ser \`null\`).

**Quarantena construïda per l'adaptador:**
~~~json
{"ok":true,"duplicate":false,"ds_order":"0000ABCD","status":"REVIEW","queue_status":null}
~~~
La via de quarantena no incorpora \`uuid_job\`. \`ok=true\` identifica **recepció/classificació** i no confirma l'ingrés bancari ni cap mutació fiscal. Els exemples no són un contracte per fabricar notificacions de prova signades.

**Errors sanejats d'infraestructura:** \`{"ok":false,"error":"REDSYS_CALLBACK_FAILED"}\` amb HTTP 500. Errors de validació \`SifException\` poden mostrar el missatge de validació propi; en cas de no POST, cos no definit pel callback.

## F-08. Postcondicions i invariants

- Custòdia signada \`CAPTURED\` o \`REVIEW_REQUIRED\` durable després de rebre MAC vàlida; un incident pot estar pendent de reparació.
- Cada \`DS_ORDER\` manté notificació canònica coherent; un callback repetit no canvia import/identitat ni recrea un job absent.
- Primera autorització no elegible → REVIEW i cap nou job; duplicat acceptat anteriorment conserva el treball original.
- El receptor només usa \`redsys_payment_intent\`, \`redsys_notifications\`, \`redsys_signed_callback_evidence\`, \`redsys_callback_queue\`, incidents i audit events; **no emet factura/CHARGE ni registra fiscal_queue**.
- Les factures històriques, saldo real i pagaments d'empresa requereixen comprovació econòmica de la UC consumidora, no inferències del callback.
- Els events de pagaments UC-086 s'han de correlacionar segons els seus propis límits; no són registres d'alta AEAT.

## F-09. Estats/transicions

| Entitat | Estats observats rellevants | Transicions d'aquesta UC |
| --- | --- | --- |
| \`redsys_signed_callback_evidence\` | CAPTURED, REVIEW_REQUIRED | Nou → CAPTURED o REVIEW_REQUIRED; CAPTURED → REVIEW_REQUIRED; mai downgrade automàtic |
| \`redsys_payment_intent\` | PENDING, REVIEW, altres no PENDING | Primera autorització no elegible → REVIEW; no revocar/facturar des d'UC-051 |
| \`redsys_notifications\` | VALIDATED, ERROR, REVIEW | Alta única per ordre; repetir coherent retorna qualificació DUPLICATE **sense convertir-la en estat persistent** |
| \`redsys_callback_queue\` | Estats de cua (PENDING/PROCESSING/RETRY/PROCESSED/INCIDENT segons servei) | UC-051 només encola o llegeix; gestió del cicle de vida UC-003/052 |
| \`errors_verifactu\` | Incidència canònica i les seves actuacions | Revisar i reparar idempotentment; cap auto-settlement |

Vegeu [diagrama d'estats](2026-10-29-uml-contrastat-post-uc086.md).

## F-10. Regles, dependències, criteris d'acceptació i casos límit

**Regles:** DEC-REDSYS-2026-10-12-01, DEC-REDSYS-REVIEW-FIRST-2026-10-12-01, DEC-FRAC-2026-10-11-01/05; no s'inventa cap regla fiscal nova. Criteris d'acceptació identificats **CA-051-01…** al document [matriu de proves](2026-10-29-criteris-acceptacio-matriu-proves.md), amb casos nominals, alternatius, fallades de fase, col·lisions, cobertura múltiple, compatibilitat, observabilitat i seguretat.

## F-11. Observabilitat, recuperació i permisos

El receptor depèn de l'auditoria d'accions de pagament d'UC-086. S'ha d'identificar el \`DS_ORDER\`, el hash de custòdia, l'incident canònic i, en l'acceptació ordinària, el job; no confondre estats d'aquests dominis. El procés d'investigació de només lectura i els límits de permisos són al [runbook de recuperació](2026-10-29-runbook-observabilitat-i-recuperacio.md). No hi ha cap acció nova per a operadors per forçar el replay de REVIEW.

## F-12. Estat real documentat

| Dimensió | Estat al tall 29/10/2026 |
| --- | --- |
| Codi receptor / quarantena / worker guards integrats | **PRESENTS a main** segons fitxers i SHA inspeccionats |
| Docs del 18/10 | **INTEGRADES**, però daten d'abans d'UC-086 i de la revisió UC-013 |
| UML històric en pendent-validació | **DESACTUALITZAT**, no canònic |
| Evidència de 120 PASS de 8 runners PHP | **HISTÒRICA** (17/10, 17 blobs exactes) |
| Proves addicionals 25 PASS de #1158 | **NOMÉS EN PR**, no fusionades |
| Execució nova sobre aquest SHA, MySQL8, dos workers, sandbox | **NO EXECUTADA EN AQUESTA AUDITORIA** |
| Configuració efectiva, desplegament PAY-DEV/PRE/PROD, GO fiscal | **NO VERIFICATS** |

**Atenció d'acceptació:** no concloure **DOCUMENTACIÓ COMPLETA A MAIN** fins a revisió/merge de la PR documental, índex amb #1158 reconciliat i tancament de contradiccions materials. No concloure **QA completa** per una matriu exhaustiva o per tests merament presents.

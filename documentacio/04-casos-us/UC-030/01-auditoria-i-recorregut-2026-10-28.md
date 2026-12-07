> **Fotografia inicial conservada. SUPERADA PARCIALMENT PER [la continuació implementada](05-continuacio-revisada-2026-10-28.md)** quant a la manca de codi de recuperació en la candidata i PDO SQLite. Els SHA i resultats següents corresponen al primer tall; no s’atribueixen a la continuació.

# UC-030 — Auditoria i recorregut revalidat, 28/10/2026

## 1. Abast i fonts d'autoritat

Auditoria nova i acotada a decidir i executar l'anul·lació d'un registre
improcedent, amb els consumidors, aprovació, persistència, remissió i recuperació
necessaris. No hereta PASS d'auditories anteriors. No inclou la implementació
interna de baixes, canvis de curs, devolucions o totes les sortides d'UC-074.

**Base fixa:** `main@ebc252d5fbe687741405b14262c1feddb821b272`.
Arbre Git: `60d4e64bfb154c302c0308201e93bf0f9b494949`.
Lectures de GitHub per aquest SHA i comprovació de blobs de les fonts locals;
no s'utilitza una còpia desplegada ni s'afirma que `main` sigui producció.

S'han llegit `AGENTS.md`, els README de repositori/documentació/SIF/Intranet,
el registre canònic, el protocol de decisions i les fonts següents:

| Font vigent | Aplicació en aquesta auditoria |
| --- | --- |
| [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) | Decisions versionades; estats DOCUMENTAT/IMPLEMENTAT/PROVAT/VERIFICAT/DESPLEGAT separats. |
| [DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md) | UC-030 és l'acció funcional; UC-075 és l'únic executor d'anul·lació; proposta autoritativa, confirmació i recuperació. |
| [DEC-UC074-APROVACIO-ROLS-2026-10-24-01](../../../00-control/01-governanca/DEC-UC074-APROVACIO-ROLS-2026-10-24-01.md) | Aprovació humana ordinària amb ACL específica; la configuració efectiva de rols no es dedueix del nom d'un botó. |
| [DEC-UC075-IMPLEMENTACIO-2026-10-26-01](../../../00-control/01-governanca/DEC-UC075-IMPLEMENTACIO-2026-10-26-01.md) i [integració](../../../00-control/01-governanca/DEC-UC075-INTEGRACIO-MAIN-2026-10-26-02.md) | Reutilització del writer, auditoria d'execució i circuit de recuperació. |
| [Política R/subsanació/anul·lació/recuperació del 10/10](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md) | Diferenciar el fet registral dels efectes econòmics; modes i estat remot incert. El mapping antic REJECTED→SENT té la supersessió tècnica descrita a §6. |
| [DEC-UC077-WORKER-2026-10-26-01](../../../00-control/01-governanca/DEC-UC077-WORKER-2026-10-26-01.md) i [DEC-UC077-MERGE-2026-10-26-01](../../../00-control/01-governanca/DEC-UC077-MERGE-2026-10-26-01.md) | Rebuig a DEAD_LETTER, resultat incert a REVIEW, ordre serial, HOLD i validació d'entorn ajornada. |

Aquest lot aplica aquestes regles i corregeix la seva traçabilitat UC-030.
No aprova una nova causa jurídica, un mecanisme de desbloqueig ni un nou efecte
fiscal. La qualificació de causes i variants continua PENDENT VALIDACIÓ FISCAL
quan així ho exigeixen les decisions.

## 2. Integrat, en branca i absent

| Element | Estat comprovat al tall |
| --- | --- |
| Aprovació, executor, pantalla dedicada i recuperació UC-075 | Integrats per [#1332](https://github.com/orgmeriemprismacat-del/verifactu/pull/1332), merge `c9c055b642502ceab7777dc7256348061e807a30`. |
| Cua i diagnòstic UC-009/054 | Integració [#1297](https://github.com/orgmeriemprismacat-del/verifactu/pull/1297), merge `33f16191f1d8006c94a742e011ddd04162a02a90`. |
| Worker, resultat REJECTED→DEAD_LETTER i reconciliació UC-077 | Integrats per [#1340](https://github.com/orgmeriemprismacat-del/verifactu/pull/1340), merge `688bbd7051c5f448f3a94c363bf317fbb64f0caa`. |
| Composició recent de l'executor i consumidor comú | [#1358](https://github.com/orgmeriemprismacat-del/verifactu/pull/1358) fusionada, merge `a1479e8ff1f309ab423f37f13edd19d4c4a82b05`; #1296/#1333 continuen obertes com a fonts, amb integració selectiva indicada en llurs cossos. |
| PR font #1316 | OPEN/DRAFT, `8e888c791caeab0a881b5202a217b3f07411905b`; absorbida selectivament per #1332. No refusionar-la ni tractar tot el seu diff antic com a codi absent. |
| CLI i regressions compartides #1338 | OPEN/DRAFT, `a420989fe463aaf21115ee7e48ef64138edf2889`. Preservats; aquest lot no importa els seus canvis. |
| Dossier canònic UC-030 i runner propi que travessa la dependència | Absents a la base; afegits en aquest lot. |
| Alliberament auditat d'un capçal REJECTED/DEAD_LETTER per permetre la correcció posterior | No trobat al recorregut canònic revisat. DEP-UC030-01, propietari UC-077/054; reproducció executable. |

La [fotografia de PR](04-fronts-2026-10-28.json) conserva els HEAD complets.
Una PR font oberta pot contenir feina ja integrada selectivament; l'estat de
la PR i el dels blobs són fets diferents. No s'han importat commits d'aquests
fronts ni assumit funcionalitat publicada fora del tall fixat.

## 3. Recorregut nominal real

### 3.1. Entrada comuna de tractament de factura

`intranet/factura-tractament.php` i `js/invoice-fiscal-case.js` consumeixen
`POST /ajax/alumnes/sifCasFiscal.php`. `InvoiceFiscalCaseAccess/Request/Client`
apliquen sessió, permisos, CSRF, contracte tipat i client signat. El servidor
crida `POST /api/factures/classify-correction.php`, amb el runtime UC-074.

`FiscalCorrectionCaseSource::build()` llegeix factura, registre i cua reals.
Per `REGISTRATION_CANCELLATION` proposa `decision=ANULACIO`, `target_uc=UC-075`,
causa interna `IMPROPER_REGISTRATION` i referència estable `UC074:<case_uuid>`.
Deriva el mode de l'estat autoritatiu i fa el preview del writer. Compara
l'empremta retornada amb la font llegida; el navegador no aporta XML natiu,
hash fiscal ni un total per decidir l'efecte registral.

`FiscalCorrectionCaseService` conserva proposta i fingerprint; la confirmació
rellegeix la font. `FiscalCorrectionCaseExecutor` autoritza rols/tipus/causes,
reutilitza l'aprovació UC-074 i invoca el mateix writer UC-075. El resultat
`COMPLETED` d'aquest cas vol dir que s'ha resolt l'execució local; no certifica
acceptació AEAT.

El circuit comú s'ha revisat estàticament. La seva suite SQLite específica
ha retornat `NO EXECUTAT` perquè aquest runtime no té el driver PDO SQLite;
no s'han substituït aquestes proves per una afirmació de PASS.

### 3.2. Pantalla dedicada i comanda signada

`intranet/uc075-registre-anullacio.php`, el JS i
`POST /ajax/alumnes/uc075-registre-anullacio.php` consumeixen
`Uc075CancellationConfig`, `Uc075CancellationAccess` i
`Uc075CancellationWorkflow`. La selecció per número exigeix una coincidència
exacta i única i comprova l'UUID de la lectura posterior. El workflow conserva
identitat de l'operació, motiu, justificació i confirmació humana.

`SifInternalApiClient::manageFiscalRecordCorrection()` envia la comanda signada
a `POST /api/factures/fiscal-record-correction.php`. `InternalApiAuthenticator`
valida actor/HMAC/nonce al servidor; els scopes d'aprovació i execució són
independents. El parser d'ANULACIO admet `approve_record`, `execute_record` i
`get_record`; **no admet `preview_record` per ANULACIO**. El preview del circuit
comú és intern al servei; no s'inventa una quarta acció pública d'anul·lació.

`FiscalRecordUc074ApprovalService` registra una decisió humana immutable amb
política, font, tipus, mode, causa, evidència i empremta de la petició. Aprovació
i emissió són fases separades. `FiscalCancellationWorkflow` recupera el
comandament aprovat del servidor abans d'executar-lo, també per a un executor
diferent de qui va aprovar-lo.

### 3.3. Writer i persistència

`FiscalRecordService::createApprovedCancellationByUuid()` exigeix context
d'execució autenticat. La transacció bloqueja la factura, el predecessor i la
cua; verifica aprovació i fingerprints i consulta primer el resultat idempotent.
Una repetició exacta retorna el mateix registre encara que l'execució anterior
hagi canviat l'estat de la font. Una repetició materialment diferent es rebutja.

`FiscalRecordUc075CancellationOrigin` comprova la procedència immutable i, si
el predecessor és una anul·lació rebutjada, recupera l'ALTA/SUBSANACIÓ anterior
congelada. No substitueix el predecessor rebutjat en la traça. `RecordFactory`
i `XmlCodec` congelen i validen `RegistroAnulacion`, identitat `...Anulada`,
encadenament global, data/hora i hash segons els esquemes locals versionats.

| Fase | Lectura/escriptura observada |
| --- | --- |
| Proposta comuna | Font factura/registre/cua i expedient UC-074 a `sif_audit_event`. No nou registre fiscal per previsualitzar. |
| Aprovació UC-074 | Event `FISCAL_CORRECTION_CLASSIFIED`, font/política/evidència/input recuperables. |
| Execució UC-075, mateixa transacció | Nou `factura_registres` ANULACIO; nou `FISCAL_ORDER` i hash; avanç `fiscal_chain_state`; nova `fiscal_queue`; estat local de factura `CANCELLED`; event `FISCAL_RECORD_EXECUTED`. |
| Replay exacte | Comprova request/aprovació, registre immutable, hash i còpia de cua; no duplica registre, cua ni event d'execució. |
| Worker asíncron | `aeat_submission_attempt`, XML request/response i resultat del registre/cua; incidència i alerta quan corresponen. És una altra fase/transacció. |

El snapshot fiscal original, el seu número i les seves línies no s'editen.
La mutació `ESTAT_FACTURA=CANCELLED` és un estat local del lifecycle.
**`factura_registre_control` només s'insereix per SUBSANACIO al repositori
revisat**; la llista genèrica de la fitxa històrica no s'ha convertit en una
nova obligació de persistència per ANULACIO.

### 3.4. Documents, notificacions i efectes econòmics

El nou artefacte fiscal és el registre/snapshot i la seva evidència XML de
remissió. L'anul·lació no crea una factura nova ni línies noves, una factura R,
un job PDF, un QR independent, un pagament, un refund o un saldo. Tampoc hi ha
SMTP directe al writer. Es preserva la consulta i custòdia dels documents
existents; les comunicacions fiscals que pertoquin depenen del seu contracte
UC-079, i les alertes operatives del worker de UC-077/008/081.

Aquestes exclusions deriven de la decisió comuna §5 i del codi inspeccionat.
No s'omplen els camps genèrics «documents/notificacions» de la fitxa antiga amb
emissions o correus inventats. Baixa acadèmica, devolució i rectificació es
resolen als seus casos i amb aprovació pròpia.

## 4. Flux, errors i recuperació

```mermaid
flowchart TD
  Entry["Revisió de factura"] --> Proposal["Proposta UC-074"]
  Proposal --> Confirm["Confirmació autoritzada"]
  Confirm --> Writer["Executor UC-075"]
  Writer --> Queue["Registre immutable i cua"]
  Writer --> Recovery["Consulta de la mateixa aprovació"]
  Recovery --> Writer
  Queue --> Worker["Worker serial UC-077"]
  Worker --> Accepted["SENT i acceptació"]
  Worker --> Uncertain["REVIEW i reconciliació"]
  Worker --> Rejected["REJECTED i DEAD_LETTER"]
  Rejected --> Blocked["Correcció posterior bloquejada"]
```

| Situació | Comportament comprovat o límit |
| --- | --- |
| Flag OFF, allowlist buida, rol insuficient | Rebuig abans d'executar la mutació; els permisos d'aprovació no atorguen execució. |
| Factura històrica, desconeguda o sense registre original verificable | Rebuig; no es converteix una factura històrica en registre SIF. |
| Font modificada després del preview | Conflicte i nova revisió; no s'aprova ni s'executa sobre una font caducada. |
| Mateixa clau amb evidència, input o aprovació diferents | Conflicte; no s'emet un segon registre per esquivar-lo. |
| Fallada de l'auditoria d'execució | Rollback del graf fiscal en el model PDO provat. Locks/rollback reals MySQL queden pendents. |
| Resposta perduda o canvi de sessió | Estat UNKNOWN conservat abans de la crida; reconsulta/replay amb els mateixos identificadors; cap nova referència fiscal automàtica. |
| Aprovació antiga sense input recuperable | No s'endevina el comandament. Compatibilitat de replay complet només si l'empremta immutable coincideix. |
| Cua PROCESSING/REVIEW | No es crea una nova correcció mentre el resultat anterior és incert. |
| Registre REJECTED | Exigeix `RECHAZO_PREVIO`; `NORMAL` explícit o per defecte es rebutja. |
| SIN_REGISTRO_PREVIO | Requereix localment registre PENDING, cua PENDING i zero intents. La seqüència remota concreta queda per a qualificació AEAT. |
| Cua SENT sense resultat AEAT terminal | Error de reconciliació; mai es presenta com a acceptació. |
| Rebuig terminal i correcció posterior | Reproduït: la nova correcció pot passar el validador, però el worker retorna `HEAD_REQUIRES_REVIEW`; DEP-UC030-01 oberta. |

La lectura dedicada separa `APPROVED_PENDING_EXECUTION`, `QUEUED`, `DELIVERED`
i `REQUIRES_REVIEW`. Conserva per separat `delivery.STATUS` i
`aeat.ESTAT_AEAT`. `DELIVERED` pot portar `ACCEPTED_WITH_ERRORS`; cal mostrar
el resultat AEAT específic i la incidència que correspongui.

## 5. Procedència i consolidació selectiva

L'[inventari per fitxer](02-procedencia-2026-10-28.json) fixa SHA i acció per
62 peces. «Ja consolidat» expressa procedència i presència canònica, no E2E.
Els àmbits de revisió parcial d'`Intranet.php` i dependències estan explícits.

| Grup | Classificació/acció |
| --- | --- |
| UI/bridge UC-075, entrada comuna i nucli SIF | Codi canònic nou ja integrat; sense contrapart equivalent a codi-drive/original. Preservar. |
| Client HMAC, context/auth i wrappers de dades | Adaptats o substituïts amb millores de main. No sobreescriure amb còpies antigues. |
| `anularFactura_Factures.php` original/codi-drive | Substituït per retirada HTTP 410; abans cridava un writer de factura R negativa i actualitzacions llegades. No és RegistroAnulacion pendent de promoció. |
| `Intranet::anularFactura()` | A main llança 410 abans de construir connexió. Cos històric preservat però inabastable. |
| Configuració privada, secrets i `parametres-connexio-web.php` | No promocionats. La via retirada no els necessita per executar UC-030. |
| Fitxa/UML històrics UC-030 | Revalidats parcialment i enllaçats a aquest dossier; història conservada. |

No s'ha modificat `original/` ni desenvolupat a `codi-drive/`. El lot afegeix
codi de verificació executable i documentació revalidada; no necessita un nou
servei fiscal ni canviar manifests de desplegament. La correcció de capçal toca
un front compartit i es deriva amb prova al seu propietari.

## 6. Dependències i vigència documental

**SUPERADA PARCIALMENT PER aquesta revalidació** la fotografia històrica UC-030
«RegistroAnulacion, hash i cua pendents / DISSENY». El codi aprovat compartit és
a main i les proves locals indicades s'han executat de nou. No queden superats
els pendents de recuperació, qualificació fiscal o entorn.

**SUPERADA PARCIALMENT PER DEC-UC077-MERGE-2026-10-26-01 i #1340** la taula
REJECTED→SENT del §6 de la política de 10/10. El mapping real actual és
REJECTED→DEAD_LETTER. Es documenta aquí el drift `DEP-UC030-02`; el fitxer
transversal està inclòs en #1316 i aquest lot respecta la seva propietat en
lloc de publicar una edició competidora. No es canvia cap estat de dades.

Les dependències completes, propietaris, blobs i criteris de tancament són a
[03-dependencies](03-dependencies-2026-10-28.md). #922/#924/#1316 són fonts
obertes que s'han de reconciliar amb les integracions; no són una autorització
per fusionar ni una afirmació que tot el seu treball continuï absent.

## 7. Proves i entorn posterior

Evidència d'aquest lot: [logs i manifest](../../05-proves-i-evidencies/UC-030/2026-10-28/README.md).
250 comprovacions PHP en 13 runners PASS, 11 comprovacions JS amb DOM/HTTP
simulats PASS; el mode diagnòstic `--require-recovery` retorna exit 1 per la
dependència reproduïda. Aquesta contraprova fixa el bloqueig existent; no
exercita un procediment d'alliberament ni acredita una recuperació futura.
No són una prova de remissió AEAT ni de concurrència MySQL.

Per a la verificació posterior autoritzada calen, com a mínim:

- Identitats/rols reals, lectura i edició de factures, sessió/CSRF i HMAC/nonce
  amb target del mateix entorn; casos d'actor d'aprovació diferent d'executor.
- Política `SIF_UC074_POLICY_VERSION`, tipus ANULACIO i causes revisades. El
  circuit comú proposa `IMPROPER_REGISTRATION`; no s'afegeix a cap allowlist aquí.
- Gates i rols de `sif/config/uc074-fiscal-record.php` i
  `intranet/Uc075CancellationConfig.php`, i gates comuns UC-074 quan s'utilitzi
  aquella entrada. Continuen sense activar-se.
- Esquema, permisos, dades sintètiques i prova MySQL dels locks, clau repetida,
  dues sessions, rollback i pèrdua d'ACK. No s'apliquen migracions en aquest lot.
- Certificat AEAT TEST, evidència privada, esquemes i release gate vigents;
  variants NORMAL/RECHAZO_PREVIO/SIN_REGISTRO_PREVIO i ordre real de remissió.
- Acceptació de la recuperació UC-077 quan el propietari defineixi i implementi
  el tractament del capçal terminal, sense perdre resposta ni traça immutable.
- Navegador real, hosting, configuració i paquet de dependències del canal;
  la presència de fitxers i un test de DOM simulat no acrediten aquest entorn.

La validació d'entorn està ajornada expressament. No s'han demanat credencials,
tocat flags, desplegat ni confós aquesta validació pendent amb falta de codi.
**El bloqueig de recuperació sí és una dependència funcional de codi/procediment
identificada, i impedeix declarar completa la UC-030 global en aquest tall.**

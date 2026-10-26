# UC-075 — Implementació del recorregut preparat, 26/10/2026

## Autorització, font i estat

La responsable ha ordenat «realitza la implementació del cas doncs» després
d'explicitar les mancances de la primera passada. Contracte i límits a
[DEC-UC075-IMPLEMENTACIO-2026-10-26-01](../../../00-control/01-governanca/DEC-UC075-IMPLEMENTACIO-2026-10-26-01.md).
L'ordre autoritza codi i proves locals, no merge, migracions, flags, FTP,
hosting, correus o enviaments AEAT.

**Implementació preparada a la candidata existent #1316. No integrada a main.**
La integració efectiva de les dependències AEAT #1297 i la qualificació fiscal
de causes/rols continuen separades. No es declara UC-075 acabada a main.

| Font | SHA revisat |
| --- | --- |
| main | `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` |
| #1316 abans d'aquesta continuació | `404dfe239e5ec9ad9e8279b8d7bf524839007cde` |
| #1323 absorbida com a font | `efc72da11c0975c3375a7479d1a4f755526e2e58` |
| #1297 dependent, reconsultada | `216b265883907f6fd27c8cf48d7d732ebb0304ee` |

**SUPERADA PER aquesta continuació**, en els pendents de codi que es resolen
aquí, la primera [auditoria UC-075](2026-10-26-auditoria-consolidacio.md).
Es conserven la seva evidència 23/1 → 24/0, inventari i defectes reproduïts com
a fotografia de les fonts inicials. #1323 no s'ha de fusionar en paral·lel.

## Recorregut implementat

1. **Consulta i preparació Intranet:** URL directa
   `/uc075-registre-anullacio.php`, sense restaurar el modal fiscal antic ni
   modificar menús/rewrite. La pàgina i el bridge
   `/ajax/alumnes/uc075-registre-anullacio.php` exigeixen el flag exacte
   `SIF_UC075_INTRANET_ENABLED=1`; absent/0 retornen 503 abans de sessió.
   Quan es configura explícitament, reutilitzen `LegacyInvoiceReadContext`,
   lectura/edició de `/alumnes/factura/`, actor servidor, rols fiscals separats
   i `IntranetMutationCsrf`. La consulta `viewInvoice` recupera la identitat
   autoritativa de la factura. L'operador pot indicar el número visible: una
   cerca completa i exacta ha de retornar una sola factura abans de consultar-ne
   l'UUID; una cerca ambigua/truncada o una identitat diferent falla tancada.
   Tipus, dates i estats per revisar provenen de SIF.
2. **Comanda congelada:** `Uc075CancellationWorkflow` genera una operació,
   referència i request funcional al servidor. Motiu/mode, detall, base jurídica
   i fets queden lligats a aquesta operació. La confirmació humana és explícita
   a aprovació i execució; l'actor s'obté de la sessió, mai del JSON.
3. **Aprovació durable:** el client compartit
   `SifInternalApiClient::manageFiscalRecordCorrection` reutilitza signatura,
   nonce, transport i control de resposta de `requestTo`, amb signed path
   `/api/factures/fiscal-record-correction.php`. `approve_record` usa els guards
   i política UC-074 de #1316, original i cua bloquejats, comprovació de fonts i
   esdeveniment `FISCAL_CORRECTION_CLASSIFIED` immutable.
4. **Execució:** `execute_record` exigeix rol d'executor separat i crea
   `FiscalRecordUc075ExecutionContext` des de l'actor autenticat. El nou
   argument d'execució d'anul·lació és obligatori: absent → 403 abans de PDO.
   El motor conserva `request_hash` funcional sense incloure el nonce de
   transport; afegeix `uc075_execution` al payload immutable i, després de
   crear registre/cua/cadena, escriu `FISCAL_RECORD_EXECUTED` dins la mateixa
   transacció, lligat a aprovació, factura, ordre, hash i clau de cua. Si falla
   aquesta auditoria es desfà tot el graf fiscal.
5. **Replays i integritat:** lookup idempotent abans d'una nova transició;
   el mateix input/aprovació pot tornar amb un nonce nou sense un altre registre
   o event d'execució. La via aprovada ara reutilitza també
   `FiscalQueueRepository::assertImmutablePayload`: una fila de cua adulterada
   no pot fer passar un resultat diferent del registre immutable, encara que
   conservi request_hash i UUID d'aprovació.
6. **Recuperació d'anul·lació rebutjada:**
   `FiscalRecordUc075CancellationOrigin` comprova hash intern, identitat i
   snapshot/XML de la font bloquejada. Només quan el predecessor és
   `ANULACIO/REJECTED` i el mode és `RECHAZO_PREVIO`, recupera sota `FOR UPDATE`
   l'últim ALTA/SUBSANACIO anterior de la mateixa factura. Verifica'n hash,
   XML/huella i coincidència amb `aeat_original` congelat a l'anul·lació
   rebutjada. Canvia només la font ALTA del payload; el predecessor, la cadena,
   el fingerprint UC-074, la cua i request_hash continuen referint-se al
   registre rebutjat correcte. No es relaxa `FiscalRecordUc074AeatOriginGuard`.
7. **Registre i remissió:** motor únic existent → `factura_registres` ANULACIO,
   cadena global i `fiscal_queue` AEAT; estat local CANCELLED. No crea R,
   pagament, REFUND, PDF ni SMTP. SerialWorker/ledger/transport/evidència i
   recuperació remota continuen al recorregut existent; els reforços de #1297
   s'han de consolidar al seu front. SENT continua diferent d'ACCEPTED.

## Errors, canvi de persona i represa

Les fallades abans de qualsevol petició no creen una aprovació fiscal.
Abans de xarxa, la UI persisteix `APPROVAL_UNKNOWN` o `EXECUTION_UNKNOWN` i
allibera el lock de sessió. En reprendre comprova sessió/actor/operació de nou.
Una resposta ambigua o una interrupció conserva la mateixa comanda; no deixa
reiniciar-la com si no s'hagués executat. El reintent usa la mateixa referència,
input i aprovació, amb un nonce de transport nou.

El paquet de represa/intercanvi conserva la comanda i la referència d'aprovació
per poder continuar amb una altra sessió o un executor diferent autoritzat.
No és una credencial ni substitueix permisos: el receptor torna a consultar la
factura, i SIF revalida l'aprovació i el fingerprint abans de qualsevol mutació.
No s'accepten `aeat`, `corrected_fields`, actor/rol ni imports afegits al paquet.
Sense sessió ni paquet conservat, no es pot inventar la referència perduda;
cal consulta supervisada del registre d'auditoria abans de repetir cap ordre.

401/403/405/422 i 503 són errors tipificats; detalls interns i secrets no es
retornen al navegador. Un 409 de font/mode/política obsoleta exigeix reavaluació
humana. Un timeout remot no es converteix en `SIN_REGISTRO_PREVIO` ni en un nou
SOAP automàtic: segueix REVIEW/reconciliació existent.

## Compatibilitat i no duplicació

- S'ha treballat a #1316, amb la correcció #1323 absorbida i la seva procedència
  conservada. Cap segona API fiscal, signatura, executor o worker.
- Els quatre mutadors legacy continuen denegats per defecte; les factories
  `AeatWorkflowTest` i `FiscalLifecycleCoverageTest` reben només la capacitat
  test local que ja usava `FiscalRecordServiceTest`. La connexió efectiva es
  comprova com `sif_test*`; no s'obre cap via DEV/PRE/PROD.
- #1297 ha avançat durant la implementació (del SHA `1e4fb98122bf6eb7a30c267d7eb4e96aa3d02a6b`
  a `216b265883907f6fd27c8cf48d7d732ebb0304ee`). S'ha preservat al test compartit
  `FiscalLifecycleCoverageTest` el seu ajust `SET time_zone='+02:00'` juntament
  amb la capacitat test-only d'UC-075. El canvi del worker/retry-clock roman a
  #1297; s'ha revalidat només en la composició local de fonts, sense copiar-lo
  a aquesta candidata ni donar-lo per integrat a main.
- La font correctora UC-076 continua 503 per defecte i el seu contracte intern
  no requereix el nou argument d'execució UC-075. Els runners UC-074 i les
  regressions compartides de política/XML es tornen a executar separadament.
- La via HTTP i el mètode Intranet antic d'anul·lació continuen 410; original/
  i codi-drive/ no s'han modificat ni utilitzat com a dependència operativa.
- Manifest PAY: unió additiva amb les entrades de main, més les fonts UC-075.
  Perquè aquesta candidata antiga no perdi prerequisits de main, s'hi porten
  onze fonts ja integrades, byte-idèntiques a main i sense desenvolupar-les.
  La composició amb #1297 conserva també les seves quatre declaracions noves;
  no es copia el seu worker ni es modifica aquella branca.

## Configuració i decisions pendents

`sif/config/uc074-fiscal-record.php` conserva aprovació/execució OFF i tipus,
motius i rols buits. La configuració Intranet té també OFF i allowlists buides;
no es dedueixen permisos fiscals dels d'emissió. La versió de política i l'entorn
són del servidor. Signed path i URL es resolen al servidor amb el client compartit.

| Configuració preparada | Nom |
| --- | --- |
| Entrada Intranet, OFF per defecte | `SIF_UC075_INTRANET_ENABLED` |
| Rols Intranet d'aprovació/execució | `SIF_UC075_APPROVAL_ROLES`, `SIF_UC075_EXECUTION_ROLES` |
| Motius Intranet | `SIF_UC075_ANULACIO_REASON_CODES` |
| Gates SIF, OFF per defecte | `SIF_UC074_RECORD_APPROVAL_ENABLED`, `SIF_UC074_RECORD_EXECUTION_ENABLED` |
| Rols i tipus SIF | `SIF_UC074_RECORD_APPROVAL_ROLES`, `SIF_UC074_RECORD_EXECUTION_ROLES`, `SIF_UC074_RECORD_TYPES` |
| Motius SIF | `SIF_UC074_ANULACIO_REASON_CODES` |

Les llistes dels dos servidors s'han d'alinear després de l'aprovació real de
rols/causes; una diferència es rebutja al SIF. No s'han fixat valors operatius,
secrets ni grants en aquesta implementació.

**PENDENT VALIDACIÓ FISCAL / CONFIGURACIÓ APROVADA:** causes concretes admissibles,
identificadors de rol, persones autoritzades i versió de política a activar.
La UI no aprova aquestes decisions per defecte. La navegació directa està
implementada; una ubicació nova al menú requereix integració autoritzada separada.

## Proves, evidència i acceptació

L'[evidència del lot](../../05-proves-i-evidencies/UC-075/2026-10-26-implementacio.json)
conserva ordres, exits, versions i hashes dels fitxers executats, separant:

- policy/XML local de #1323; origen ALTA i modes de recuperació;
- motor/repositoris/guards reals amb PDO simulat: aprovació → execució → replay,
  executor immutable, alteració de cua/hash, aprovació obsoleta i rollback
  modelitzat quan falla auditoria;
- factories legacy reals amb PDO tripwire, sense executar TestDatabase::fresh;
- contractes Intranet, sessió/ACL amb dobles i client signat sobre loopback
  sintètic; cap consulta al SIF real;
- set runners purs UC-074, sintaxi PHP/JS i integritat dels manifests/font.

**Execució local real, PHP 8.4.24 / Node 24.19.0:**

| Comprovació | Resultat i límit |
| --- | --- |
| Política/protocol/XML compartits | 24 mètodes PASS / 0 FAIL |
| Origen i recuperació d'ALTA | 20 comprovacions PASS, PDO simulat |
| Executor, replay i integritat de cua | 20 comprovacions PASS, motor real/PDO simulat |
| Aprovació → execució → replay i rollback d'auditoria | 20 comprovacions PASS, productor/motor reals/PDO simulat |
| Factories legacy test-only | 11 comprovacions PASS, PDO tripwire |
| Set runners UC-074 | exits 0; 14/11/15/18/8/7/1 comprovacions, sense atribuir-les a MySQL |
| Workspace, ACL i selecció de factura | 33 / 6 / 14 comprovacions PASS, transport/usuari doblats |
| Persistència de sessió de fitxers | 3 comprovacions PASS, sessió local real |
| Client HMAC compartit | 6 comprovacions PASS contra loopback sintètic |
| JS amb Node VM i DOM/HTTP doblats | 8 escenaris PASS |
| Entrada OFF i mètodes | 4 comprovacions PASS, CLI, sense sessió/DB |
| Sintaxi | 60 PHP PASS; JS PASS |

Les xifres de mètodes, assertions i suites no se sumen com a cobertura funcional
independent. Són **18 suites locals** i comprovacions de sintaxi/gates separades.

**Composició temporal de fonts**, sense git merge ni publicació de dependències:
main + #1297 al SHA anterior + aquest lot UC-075. Passen de nou el flux aprovat,
executor i política UC-075, i les tres suites de guard UC-009 (25/12/24 casos).
També passen els tres runners UC-054/077 de recuperació i retry-clock del seu
nou SHA, amb el test lifecycle reconciliat; no s'atribueix cap execució MySQL.
El builder existent genera un paquet local de **2.704 fitxers**, amb **1.090
entrades SIF** al manifest unit, sense dependències declarades absents i
`readyToActivate=false`. La candidata #1316 té **1.086 entrades SIF**, conserva
les **1.071** de main i deixa les quatre pròpies de #1297 al seu front. No s'ha
creat un segon builder, worker o manifest operatiu competidor.

La [procedència incremental](2026-10-26-fonts-implementacio.json) fixa els hashes,
les onze fonts ja integrades a main i les entrades de manifest a preservar en
la integració posterior. La composició de prova no és un desplegament ni
converteix cap de les dues PR en main.

**NO EXECUTAT:** MySQL8, locks/concurrència, transaccions/COMMIT real incert,
migracions, sessió/menu/CSRF/RBAC de hosting, HTTP real WEB/INTRA→SIF, certificat,
AEAT TEST, SMTP, PDF/QR d'entorn, PRE/PROD i E2E. Els ajornaments #1309 i els
altres gates operatius es mantenen. Un PDO model no certifica MySQL/InnoDB.

Abans de qualificar l'entorn, amb autorització separada: reconciliar main i
heads, fonts/manifest #1297, esquema/grants real i fixtures sintètiques;
comprovar dues sessions, replay després de COMMIT incert, correccions rebutjades,
auditoria durable i inexistència de nous cobraments/REFUND/PDF/correus; després
provar sessió/HMAC/UI i remissió/reconciliació AEAT TEST. Cap import de dades
reals ni escriptura en sif_dev/sif_pre/factures per executar suites destructives.

**DOCUMENTAT / IMPLEMENTAT:** candidata #1316, amb fonts i decisions traçades.
**PROVAT:** només evidència local detallada. **INTEGRAT A MAIN / VERIFICAT EN
ENTORN / DESPLEGAT:** no. No s'atorga GO per haver acabat aquest dossier.

# UC-075 — Auditoria i consolidació independent, 26/10/2026

## Tall i criteri

**DESENVOLUPAMENT PENDENT.** Hi ha mancances d'integració i recuperació, no
solament proves d'entorn pendents. La correcció d'aquest lot és en branca;
publicar-la no la converteix en codi integrat a main ni tanca la UC.

| Font revisada | SHA fixat | Estat al tall |
| --- | --- | --- |
| main | `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` | base integrada |
| #1316 UC-074 → UC-075/076 | `404dfe239e5ec9ad9e8279b8d7bf524839007cde` | OPEN/DRAFT, no integrada |
| #1297 UC-009/054/077 | `df7e75fd7999b27dd4f0858853d5a93aa7a155d7` | OPEN/DRAFT, no integrada |
| #1296 política UC-074 | `77adaea33b8486e056159073189d4f3dee6d2c5c` | OPEN/DRAFT, fora del writer d'aquest lot |
| #1313 NO_FISCAL_EFFECT | `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2` | OPEN/DRAFT, via diferent |
| #999 retirada d'Intranet | `6b7e6aa09b69b206a28c6cbe3364ab34971296f1` | OPEN/DRAFT, propietària d'Intranet.php |
| #180 font històrica | `7701368e9783d13f0a6cc144d7f0ea9674c0bf03` | CLOSED, sense merge |

Consultats AGENTS.md, README arrel/documentació/SIF/Intranet, ENVIRONMENTS,
registre-decisions, DEC-GOV-2026-10-11-01, DEC-GOV-UC-DEV-2026-10-16-01,
DEC-FRAC-2026-10-11-05, política fiscal del 10/10, fitxa i UML històrics UC-075,
dossiers UC-074 de #1316, #1296 i #1297, discussions de #1316/#1297 i issues
#723/#732/#1309. Cerca de 186 PR obertes; contrast dels paths dels fronts
relacionats detallat a l'inventari. Cap dels quatre paths preexistents modificats
en aquest lot figurava als changesets dels 16 fronts relacionats contrastats.
La cerca textual no certifica callers dinàmics ni el codi instal·lat al hosting.

## Regla vigent i abast

UC-074 ha de classificar explícitament la correcció. UC-075 afegeix
`RegistroAnulacion` de la mateixa factura quan correspon jurídicament; no
pressuposa baixa acadèmica, R, REFUND, cobrament, saldo zero ni correu a l'alumne.
El cas jurídic i les causes/rols concrets continuen **PENDENT VALIDACIÓ FISCAL**.
El lot fa complir la regla tècnica ja documentada: amb un resultat anterior
`REJECTED`, la nova anul·lació ha de declarar `RECHAZO_PREVIO`.

**SUPERADA PER aquesta revisió**, només quant a fotografia de desenvolupament,
la lectura genèrica dels documents històrics que tracta UC-075 com a disseny
sense executor. Es conserva el seu contingut i les seves fonts; no se'n
promocionen les afirmacions de permisos, outbox, PDF/QR ni proves com a fets.
La previsió històrica de generar PDF/QR no significa que aquesta comanda
generi documents: el registre d'anul·lació és XML AEAT, no una nova factura PDF.

## Recorregut comprovat

1. **Entrada de main:** `preview-fiscal-record.php` i
   `process-fiscal-record.php`, CLI, amb `FiscalRecordArguments`. Accepten selector
   UUID o número, motiu, referència i mode; preview és consultiu/read-only,
   regenera ordre/hora al confirmar. El processador de main només prohibeix
   production; no té encara l'aprovació UC-074 ni la capacitat test de #1316.
   No s'ha executat aquest writer.
2. **Entrada candidata #1316:** `POST /api/factures/fiscal-record-correction.php`,
   `approve_record` i `execute_record`. Parser allowlist, flags d'aprovació i
   execució OFF, tipus/motius/rols buits, identitat HMAC servidor amb signed path
   dedicat i nonce; rols separats per aprovar/executar. No és una UI Intranet.
   `FiscalRecordUc074ApprovalService` fixa motiu/evidència/política/entorn/font
   en `sif_audit_event`, amb lock del request i original `FOR UPDATE`.
   `FiscalRecordUc074EvidenceGuard` rellegeix l'aprovació en la transacció fiscal.
   El HTTP de subsanació resta bloquejat per falta de font autoritativa; UC-076
   només es revisa com a frontera compartida, no s'implementa aquí.
3. **Motor integrat:** `FiscalRecordService` → `TransactionRunner` →
   `ManualPaymentInvoiceRepository` (factura bloquejada),
   `FiscalRecordRepository::latestForInvoice/queueStateForRecord` (darrer registre
   i cua), `FiscalRecordPayloadBuilder`, clau idempotent + request_hash,
   cerca de resultat existent i `FiscalRecordTransitionValidator`.
   Un replay exacte retorna el registre abans de tornar a validar la transició;
   una referència amb input diferent falla 409. Després d'un duplicat SQLSTATE
   23000 es rellegeix el resultat dins d'una nova transacció; no s'emet a cegues.
4. **Persistència:** lock global `fiscal_chain_state`; nou `factura_registres`
   `TIPUS_REGISTRE=ANULACIO` amb la mateixa UUID, FISCAL_ORDER i hashes; nova
   `fiscal_queue` `AEAT|...`; canvi funcional `factura.ESTAT_FACTURA=CANCELLED`.
   No s'editen línies/identitat/imports de l'original. La mateixa transacció
   confirma les escriptures o fa rollback. Una fallada de COMMIT incerta requereix
   consulta/replay de la mateixa referència; no s'ha provat amb MySQL real.
5. **Snapshot/XML:** `RegistrationSnapshot::previous` recupera l'anterior global;
   `RecordFactory::cancel` conserva identitat/emissor/software, flags de mode,
   encadenament i zona horària; `RecordHash` calcula huella AEAT;
   `XmlCodec` comprova hash, ordre XSD i esquemes locals via `SchemaManifest`.
   `HashCalculator` és també el hash intern del payload; no confondre'l amb
   la huella AEAT. Snapshot antic sense `aeat` no és enviable amb SoapTransport;
   #1316 el bloqueja abans de crear una nova correcció aprovada.
6. **Consumidor:** `run-aeat-worker.php` → `SerialWorker` (lock únic/capçal/flow)
   → `FiscalQueueProcessor` → `FiscalQueueRepository` (claim token, integritat)
   → `AeatSubmissionAttemptRepository` (attempt lligada al registre, request hash,
   entorn, release i evidence ID) → `FlowControlledTransport` → `SoapTransport`.
   Certificat, endpoint canònic i release gate són dependències de configuració,
   no credencials aportades per la UC. `EvidenceStore` custodia bytes XML/JSON
   privats. `ResponseParser` comprova emissor, factura, operació i flags de resposta.
7. **Resultat i recuperació:** terminal ACCEPTED/ACCEPTED_WITH_ERRORS/REJECTED
   completa ledger i cua SENT, però **SENT no equival a ACCEPTED**. Es persisteix
   l'estat del registre concret i l'estat AEAT de factura; CANCELLED és local,
   no acceptació remota. Timeout/resposta incerta o commit local fallit → REVIEW
   amb incidència; error local reintentable → RETRY/backoff; pressupost esgotat
   → DEAD_LETTER/revisió. REVIEW/PROCESSING bloquegen nova correcció oficial;
   SIN_REGISTRO_PREVIO exigeix PENDING/PENDING/ATTEMPTS=0.
   `AeatReviewReconciliationService` i `AeatEvidenceReconciliationService` ja són
   a main; les comprovacions reforçades de terminal/FK/última attempt i panell
   segueixen #1297, sense segon SOAP. No s'han duplicat.
8. **Canal/consulta/notificacions:** `intranet/ajax/alumnes/anularFactura_Factures.php`
   és 410 autònom; el JS canònic ha retirat el modal/POST d'anul·lació antic.
   L'adaptador UI d'anul·lació aprovada segueix absent. El panell AEAT preparat
   i bridge de #1297 continuen 503. `IncidentRepository`/events operatius són
   la traça d'errors del worker; no hi ha SMTP/outbox d'anul·lació ni job PDF nou
   creat pel writer UC-075. Qualsevol comunicació externa requereix definir
   necessitat, plantilla i destinatari; no se'n restaura cap per inferència.

## Consolidació pròpia i comparació de fonts

`FiscalRecordTransitionValidator.php` s'adapta, preservant la resta de modes i
els replays previs al validador. Test nou `FiscalRecordCancellationTest` i runner
offline amb allowlist de cinc classes (cap `TestDatabase::fresh`, PDO o HTTP).
No es crea un segon executor, servei d'aprovació ni worker.

L'inventari JSON enumera paths, blobs de main/candidat/#180 i comparacions
original/codi-drive, dependències i acció. Reutilitza la matriu de candidats del
09/10 i la llista PAY vigent com a punts de contrast, sense prendre els seus
hashes antics com a validació actual. Classificacions: **ja consolidat,
adaptat, pendent de promoció, substituït, pendent de determinar**.

- SIF no té equivalent sota codi-drive: és nucli propi; no és un pendent de còpia.
- `anularFactura_Factures.php`: original GET sense controls; codi-drive POST amb
  sessió/guard però crida `Intranet::anularFactura`; canònic 410. **Substituït**.
- `Intranet::anularFactura` original/codi-drive crea R negativa amb floats i
  actualitza imports pagats. **Substituït**, no promocionar: el mètode canònic
  ja té retirada permanent a main (commit `94201baf39c842d30ea21989ea488c4b8fa28f46`).
  #999 continua tocant Intranet.php com a front separat; no s'infereix que la
  retirada integrada depengui d'aquesta PR oberta.
- JS original/codi-drive conserva modal/anul·lació. **Adaptat** en el canònic per
  retirada; la nova UI UC-075 continua **pendent de determinar** amb el seu owner.
- `AeatFiscalCorrectionService`/`AeatInvoiceRecordMapper` de #180 són font
  històrica, no s'han de reintroduir: el primer crida mutadors sense aprovació i
  el segon remapeja dades. **Substituïts** per motor/mapper actuals i frontera
  #1316 pendent d'integració. Diferent de l'origen no significa incorrecte.

## Defectes i dependències no duplicades

| ID | Fitxer/propietari | Evidència i conseqüència | Acció |
| --- | --- | --- | --- |
| UC075-REJECTED-NORMAL | FiscalRecordTransitionValidator, lot propi | Alta REJECTED + NORMAL o mode omès travessava el validador; prova nova FAIL a base, PASS corregit | Corregit en aquesta branca segons política 10/10 §6 |
| UC075-REJECTED-CANCEL-RECOVERY | #1316 FiscalRecordUc074AeatOriginGuard + ApprovalService/Service | Després d'anul·lació rebutjada, builder copia l'últim snapshot RegistroAnulacion; transició RECHAZO_PREVIO passa però guard exigeix RegistroAlta i retorna 409 | Pendent owner: recuperar ALTA original de la mateixa factura i mantenir separats predecessor/cadena; no relaxar identitat ni guard |
| UC075-LEGACY-TEST-CALLERS | #1316 FiscalRecordService; AeatWorkflowTest i FiscalLifecycleCoverageTest | Amb factories exactes de #1316 i PDO tripwire, ambdues retornen 403 abans de DB; encara construeixen servei sense capacitat test | Inventari complet dels callers literals afegit; adaptar fixtures al front #1316, no obrir mutadors |
| UC075-PAY-RELEASE | #1316 + manifest PAY de #1297 | 13 paths runtime nous de #1316 absents de sifFiles a main | Reconciliar selectivament en integració coordinada; el manifest no s'edita en paral·lel |
| UC075-APPROVAL-INTEGRATION | #1316 | Endpoint/guards/config només en branca; no caller UI autenticat integrat | Integració i reconstrucció UI pendents; no copiar codi competidor |
| UC075-AEAT-RECOVERY | #1297, #723/#732/#1309 | Guards de reconciliació i visibilitat encara candidats; política operativa UC054 pendent | Respectar front propietari i proves diferides |

Les dues reproduccions de #1316 són execucions pures de classes reals amb
fixtures sintètiques, **no** prova de transaccions MySQL ni execució de les seves
suites d'integració. Font/reproductor/stdout són a l'evidència; no s'ha modificat
cap fitxer de #1316/#1297. La cerca de callers literals a main i #1316 inclou
process-fiscal-record, FiscalRecordServiceTest, AeatWorkflowTest i
FiscalLifecycleCoverageTest; el nou endpoint només crida createApproved... .

## Proves i límits de l'entorn

PHP CLI **8.4.24** extret localment de paquets Debian signats, amb DOM/mbstring/PDO
base, sense pdo_mysql; autoload real del checkout, sense shims de classes.
No s'ha instal·lat cap servei ni contactat BD. Evidència separada per SHA:

- **Base:** runner nou contra blob exacte del validador de main: 23 PASS / 1 FAIL,
  exit 1. Defecte UC075-REJECTED-NORMAL reproduït.
- **Candidat propi:** 24 mètodes PASS / 0 FAIL, exit 0; 3/3 PHP lint PASS.
  Inclou tres modes d'anul·lació, huella independent, XML/XSD local, resposta
  nominal/amb errors/rebutjada, correlació i regressions existents compartides.
- **Tombstone canònic:** GET/POST/PUT simulats en CLI, 3/3 PASS, HTTP 410 esperat.
- **Dependència #1316 exacta:** 27/27 PHP lint; set runners purs existents amb
  exits 0 (14 + 11 + 15 + 18 + 8 + 7 + 1 comprovacions). No se sumen als 24
  mètodes propis ni s'atribueixen a main. Dues mancances de recuperació/callers
  reproduïdes separadament malgrat aquests runners verds.
- **NO EXECUTAT:** MySQL8, DDL/migracions, locks/concurrència/rollback/commit
  incert, test FiscalRecordService/Cli/Boundary amb BD, HTTP/HMAC/sessió/CSRF
  reals, menú/rols/navegador, worker amb BD i xarxa, certificat/AEAT TEST,
  SMTP/PDF/QR d'entorn, hosting, E2E i CI global. Es respecten #1309 i els
  ajornaments d'entorn; no s'han executat per satisfer un recompte.

## Configuració, dades i passos posteriors

Abans d'integrar, revalidar main/heads i resoldre els bloquejos anteriors amb
els owners. Confirmar causes jurídiques, versió de política i identificadors de
rols humans, separació aprovació/execució i adaptador Intranet. Reconciliar els
13 paths del release PAY, sense activar flags ni copiar secrets.

En etapa d'entorn autoritzada: MySQL8 aïllat `sif_test*` amb fixtures sintètiques
d'ALTA acceptada, amb errors, rebutjada, mai intentada, REVIEW i anul·lació
rebutjada; dues sessions per locks/idempotència/chain, replay posterior a commit
incert, integritat de hashes i absència de pagaments/documents/correus nous.
Verificar físicament taules, índexs, grants i migracions ja aplicades abans de
plantejar DDL separat. Després HTTP/HMAC/nonce/RBAC/CSRF/UI, storage privat,
certificat i AEAT TEST, amb request/response/CSV i reconstrucció de traça.
DEV `pay-dev.prisma.cat/sif_dev`, PRE `pay-pre.prisma.cat/sif_pre` i PROD
`pay.prisma.cat/factures` no són fixtures destructibles.

**DOCUMENTAT:** dossier, procedència i política actualitzats. **IMPLEMENTAT:**
correcció pròpia en branca; nucli preexistent a main; aprovació/recuperació/UI
encara pendents. **PROVAT:** només abast local anterior. **VERIFICAT EN ENTORN:**
no. **DESPLEGAT:** no. Cap merge, FTP, migració, flag o enviament fiscal.

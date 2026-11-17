# DEC-SIF-CRON-LOTS-IDEMPOTENTS-2026-11-17-01 — Lots de notificacions per cron, sense reexpedició

**Aprovació:** 17/11/2026, responsable del projecte, confirmació expressa: «SI ... s'envien per exemple mes d'un correu per un DTE i que s'envii un cada minut ... millor canviem-ho pero garantint la indempotència».  
**Estat de decisió:** ACORDADA. **Lliurament:** implementació candidata en branca; no confondre codi ni proves sense BD amb desplegament FTP/SMTP real.  
**Abast:** workers privats Comvive de PAY/SIF en desenvolupament: avisos documentals UC116/UC020b, USOC UC019, docent novell UC111, generació de PDF fiscal. No canvia productors, destinataris, imports, facturació, AEAT ni Redsys.

## Problema i regla aprovada

Un únic expedient de descompte pot encolar avisos diferents per a l'alumne i Secretaria. Els consumidors de descompte, USOC i docent novell només tractaven **una** notificació cada minut; si totes estaven preparades, acabaven espaiades artificialment.

- Les invocacions **sense UUID concret** tramiten fins a **20 avisos SMTP pendents** per worker i minut, un a un, amb pressupost previ de 45 segons; la comprovació de temps és **abans de començar** cada nou avís, no interromp l'enviament o el commit en curs.
- Un UUID explícit de USOC o UC111 continua limitat a una notificació. Els dry-runs continuen sent de només lectura i no recorren ni reclamen el lot.
- Les notificacions preserven **una identitat, clau d'idempotència i intent de lliurament per destinatari/plantilla**; la mateixa causa pot generar correus diferents legítims. Cada avís passa pel servei transaccional canònic de `claim` i `complete`, amb revalidació de font després de `claim`.
- Només `PENDING` i vençudes són elegibles. `SENT`, `SENDING`, `FAILED` i `CANCELLED` no es tornen a enviar. En excepcions SMTP o commit ambigu, **no hi ha reenviament automàtic**: es conserva `SENDING` i requereix conciliació humana. Error pre-SMTP després del claim es reconcilia com a `FAILED` quan la política existent ho permet.
- Quan un item falla o un `claim` no és admissible, **s'atura el lot** (no s'itera sobre el mateix pendent, ni es salta un error ambigu). Les incompatibilitats documentals comprovades poden passar a quarantena per la via canònica ja existent abans del següent avís.
- La sortida privada manté només indicadors agregats (`selected`, `processed`, etc.), codis d'estat segurs; mai emails, tokens, UUID de notificació, credencials o resposta SMTP.

## Cues relacionades (no modificar garanties legals)

- PDF: fins a **10 treballs** de document immutable per invocació, amb el `claim`, fencing, hash, custòdia i reintents ja existents. Si un treball falla, no continuar el lot sobre l'error.
- Redsys: conserva el límit **10** i la idempotència de `DS_ORDER`, sense reenquadrar `INCIDENT`.
- AEAT: **es conserva el worker serial d'un registre per crida**. `FlowControlledTransport` imposa un `NEXT_SEND_AT` de com a mínim **60 segons** en obtenir resposta; intentar enviar 10 immediatament saltaria una regulació operativa de flux del projecte. Aquesta decisió no autoritza modificar `NEXT_SEND_AT` ni enviar fora del worker canònic.

## Alternatives descartades

- Llançar un subprocess per correu: depèn del PHP CLI/exec del hosting i fa difícil observar l'estat de cada intent.
- Enviar totes les notificacions amb un únic `send()`: barrejaria destinataris i trencaria les claus d'idempotència.
- Reiniciar `SENDING` per forçar el següent cron: podria duplicar un correu que el proveïdor ja ha acceptat.
- Ampliar automàticament el lot fiscal AEAT: incompliria el retard mínim incorporat.

## Traçabilitat i validació pendent

**Fitxers:** `sif/scripts/process-discount-evidence-notices.php`, `process-usoc-secretary-notifications.php`, `process-uc111-secretary-outbox.php`, `run-document-worker.php`; wrappers Comvive existents sense rutes noves.  
**Proves candidates:** `sif/tests/run-discount-notice-cron-offline.php` (tres correus, ACKs individuals, segon cron IDLE, SMTP ambigu), regressions UC019/UC111 i cua documental.  
**Pendent:** execució PHP lint/unit tests al SHA final, MySQL8 real, cron Comvive, SMTP TEST i observació JSON de DEV; no desplegat ni activat per aquesta PR. No DDL ni flags nous. Criteri fiscal no modificat.

**Traça:** DEC-SIF-CRON-LOTS-IDEMPOTENTS-2026-11-17-01 → UC116/UC020b, UC019, UC111, UC004 → PR de lots idempotents → proves/FTP pendents.

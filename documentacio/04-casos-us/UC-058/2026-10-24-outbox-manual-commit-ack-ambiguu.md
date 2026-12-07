# UC-058 · COMMIT ambigu de la cua de rebut manual

**Data:** 24/10/2026. **Dependències:** UC-002 cobrament confirmat, UC-023 primera F1+CHARGE, UC-047 projecció postcommit i UC-058 cua de notificació.

## Defecte de codi corregit
`ManualCourseReceiptNoticeService::queue()` encolava el missatge SIF i cridava `PDO::commit()` sense comprovar-ne el resultat. Un `false` podia donar a l'orquestrador un ACK de notificació `QUEUED_OR_REUSED` encara que la transacció no hagués estat confirmada. Tampoc distingia en el `catch` un error anterior al COMMIT d'un COMMIT potencialment ambigu.

Ara:
- `beginTransaction()` ha d'acreditar inici correcte abans de preparar l'outbox.
- Només es retorna l'ACK positiu després de `commit()===true`.
- Si s'ha intentat COMMIT i retorna fals o llença excepció, el resultat és **INDETERMINAT**. Es fa una neteja best-effort de la transacció encara oberta, però **no** es declara el missatge enviat o confirmat; cal inspeccionar/reconciliar la clau original de l'outbox.
- Un rollback sense ACK també requereix conciliació del `UUID_PAYMENT` original.
- Cap error de notificació transforma el CHARGE/F1 SIF ja confirmat en «pagament fallit», ni autoritza un segon pagament o SMTP. L'orquestrador postcommit existent ho registra com a PENDING, sense repetir diners.

## Evidència i límits
`sif/tests/run-uc058-manual-outbox-commit-fence-no-db.php` afegeix comprovacions estàtiques de l'ordre `BEGIN` → `enqueue` → `COMMIT` → `ACK` i de l'estat ambigu. **Versionades però no executades** en aquest tall; les proves natives, MySQL8 (COMMIT false/throw amb PDO fake) i notificacions HTTP/SMTP continuen ajornades per la responsable a #1239.

No s'activen flags, `503/410`, DDL, SMTP, FTP, AEAT ni pagaments. No canvia el propietari monetari ni la composició de la primera F1 UC-023.

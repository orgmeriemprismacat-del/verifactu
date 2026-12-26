# DEV · Configuració de proves en mode transitori (25/12/2026)

Aquesta és una guia de valors **objectiu de prova**. No copiar-la en bloc, no duplicar claus d'INI i no substituir secrets, pins o rutes. No s'ha activat cap flag a l'entorn. El switch mestre nou només és a PAY, absent/OFF per defecte; no canvia l'allowlist INTRA ni els pins. [Decisió](../../00-control/01-governanca/DEC-INTRA-DEV-RELEASE-2026-12-25-01.md).

## 1. Els tres runtimes (INTRA, PAY i WEB)
```ini
SIF_ENV="development"
SIF_AEAT_ENABLED="0"
SIF_FISCAL_QR_ENABLED="0"
```
Reutilitzar només hosts HTTPS DEV, connexions intra_dev/web_dev/sif_dev, credencials dedicades, orígens i HMAC dels endpoints corresponents.

## 2. INTRA DEV — accés i preparació

```ini
SIF_UC001_INVOICE_PAGE_ENABLED="1"
SIF_UC007_QUERY_ENABLED="1"
SIF_UC042_ECONOMIC_UI_ENABLED="1"
SIF_STUDENT_ECONOMIC_READ_ENABLED="1"
SIF_UC002_LEGACY_MODAL_READ_ENABLED="1"
SIF_UC080_DOCUMENT_ENABLED="1"
SIF_UC044_UI_ENABLED="1"
INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED="1"
INTRA_PENDING_REFUNDS_DEV="1"
INTRA_CANCELLATION_2008_DEV="1"
SIF_ENROLLMENT_CANCELLATION_UI_ENABLED="1"
SIF_UC004_TRANSITIONAL_DEV_ENABLED="1"
SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED="1"
SIF_INTRANET_INCIDENT_PANEL_ENABLED="1"
SIF_UC035_READ_ENABLED="1"
INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED="1"
SIF_USOC_UI_ENABLED="1"
SIF_NOVICE_PROMOTION_UI_ENABLED="1"
```
Passar pagaments: la ruta /alumnes/pagaments/ només accepta GET HTTPS DEV amb ACL d'edició; redirigeix a /facturacio/factures/crear-factura-manual/ que exigeix el seu propi ACL d'edició. No es reobre efectuarPagament.php, ni els AJAX de revisió/fiscal antics. La consulta de factures i previsualització no són una aprovació d'escriptura.

## 3. PAY DEV — serveis de consulta i factura UC004 independent

```ini
SIF_PENDING_REFUNDS_DEV="1"
SIF_UC044_ENABLED="1"
SIF_UC004_TRANSITIONAL_DEV_ENABLED="1"
```
Configurar també les rutes HMAC específiques (UC007, UC004, UC080, economia d'alumne, FAC044, UC044) amb els rols actuals. Els flags no substitueixen URL, compte, migració, pin de lectura o permís.

## 4. Condició prèvia per operacions econòmiques vinculades, no per navegar

**INTRA + PAY + WEB:** quan s'hagi verificat físicament l'exclusió dels escriptors, comptes dedicats, journals PREPARE/ACK, el tall del callback CURS i el drenatge real de tots els intents antics, configurar de manera coordinada:
```ini
SIF_REDSYS_COURSE_CUTOVER_ENABLED="1"
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED="1"
SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV="1"
```
Mantindre'ls 0 mentre faltin aquests fets. El flag DRAIN no és una simulació ni prova per si sol. PAY i INTRA els revaliden abans del nou terminal; WEB ha de respectar el mateix fence. Si no hi ha trànsit antic, documentar l'inventari i el drenatge buit real, no inventar-lo. El guard legacy `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` només 1 un cop UC007 fiable i permís de flux llegat autoritzat; 0/absent denega les seves mutacions (503), no constitueix bypass.

## 5. INTRA DEV — proves de factura manual vinculada després del punt 4
```ini
INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED="1"
INTRA_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED="1"
INTRA_MANUAL_LINKED_UC023_DEV_ENABLED="1"
INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED="1"
INTRA_MANUAL_HISTORICAL_FISCAL_DEV_ENABLED="1"
INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED="1"
```
Alta/edició entitat: `INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED=1` amb DSN/usuari/password dedicats, taules InnoDB i auditoria. Recuperacions supervised: `INTRA_MANUAL_UC023_POSTCOMMIT_RECOVERY_DEV_ENABLED=1`, `INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED=1` exclusivament per a la prova original, mai repetir CHARGE. Correu: `INTRA_MANUAL_LINKED_INVOICE_MAIL_ENABLED=1` només amb mecanisme QA i destinataris de prova.

## 6. PAY DEV — proves de factura manual vinculada després del punt 4
```ini
SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED="1"
SIF_MANUAL_LINKED_COLLECTION_DEV_ENABLED="1"
SIF_UC002_ORDINARY_CORE_ENABLED="1"
SIF_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED="1"
SIF_MANUAL_SHARED_RECEIPT_ENABLED="1"
SIF_MANUAL_LINKED_UC023_DEV_ENABLED="1"
SIF_UC023_FISCAL_APPROVAL_PREVIEW_ENABLED="1"
SIF_UC023_FISCAL_APPROVAL_WRITE_ENABLED="1"
SIF_UC023_HUMAN_BANK_REVIEW_ENABLED="1"
SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED="1"
SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED="1"
SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_READ_ENABLED="1"
SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED="1"
SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED="1"
SIF_MANUAL_UC004_WORKSPACE_WRITE_ENABLED="1"
SIF_MANUAL_HISTORICAL_FISCAL_DEV_ENABLED="1"
SIF_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED="1"
SIF_UC005_RECTIFICATION_ENABLED="1"
SIF_UC074_CLASSIFICATION_ENABLED="1"
```
UC004 requereix també `SIF_UC004_TRANSITIONAL_DEV_ENABLED=1` al mateix PAY. L'emissor independent (no vinculat) segueix separat: `SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED=1` i `SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED=1` quan es provin aquests supòsits amb dades aïllades. Projecció posterior, només amb comptes WEB writer provisionats i completitud verificable: `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1`, `SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED=1`, `SIF_MANUAL_SHARED_WORKSPACE_PROJECTION_ENABLED=1`, `SIF_UC047_WEB_WRITE_ENABLED=1`. Reconciliació comercial històrica: `SIF_UC023_HISTORICAL_SNAPSHOT_RECONCILIATION_ENABLED=1` només amb fonts independents i prova específica. Recuperació: `SIF_UC023_WORKSPACE_POSTCOMMIT_RECOVERY_ENABLED=1`, `SIF_MANUAL_TPV_QUEUE_RECOVERY_ENABLED=1` per al cas supervisat. Per a correu vinculat/independent: `SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED=1`, `SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED=1`, `SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED=1` només en les proves de correu corresponents amb SIF_DEV_SMTP_TEST_RECIPIENT vàlid. No activar notificacions automàtiques o workers només per obrir el menú.

## 7. Devolucions, baixes i altres circuits (controls existents, no canviats)
FAC044 lectura: INTRA `INTRA_PENDING_REFUNDS_DEV=1`; PAY `SIF_PENDING_REFUNDS_DEV=1`. Abans de provar operacions de disposició de fons: punt 4 i fonts/propietari real, migracions, ACL.
- INTRA: `INTRA_PENDING_REFUNDS_WRITE_DEV=1`, `INTRA_PENDING_REFUNDS_REGISTER_DEV=1`, `INTRA_PENDING_REFUNDS_RECONCILE_DEV=1`, `INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV=1`, `INTRA_PENDING_REFUNDS_RECOVERY_DEV=1`, `INTRA_PENDING_REFUNDS_RETENTION_DEV=1`, `SIF_REFUND_REGISTRATION_UI_ENABLED=1`.
- PAY: `SIF_PENDING_REFUNDS_WRITE_DEV=1`, `SIF_PENDING_REFUNDS_REGISTER_DEV=1`, `SIF_PENDING_REFUNDS_RECONCILE_DEV=1`, `SIF_PENDING_REFUNDS_DIRECT_INTAKE_DEV=1`, `SIF_PENDING_REFUNDS_RETENTION_DEV=1`, `SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV=1`, `SIF_REFUND_REGISTRATION_ENABLED=1`; consultar font de titularitat i [runbook FAC044](INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md). No inventar import disponible ni generar evidència.
- Baixes pagades: INTRA `INTRA_CANCELLATION_2008_PAID=1` i PAY `SIF_CANCELLATION_2008_PAID=1` després de la qualificació pròpia. Comunicacions QA són independents.
- INTRA consulta informació/escriptura: `INTRA_CONSULTA_INFO_EDIT_DEV=1`, `INTRA_PAYMENT_AUDIT_DEV=1`, `SIF_UC002_NOTE_MODAL_EDITOR_ENABLED=1` amb secrets i connexió d'auditoria; canvi de curs `INTRA_COURSE_TERMS_DEV=1` / PAY `SIF_COURSE_TERMS_DEV=1` amb proveïdors vigents; TPV `INTRA_TPV_RECONCILE_DEV_ENABLED=1`, morosos `SIF_CLAIM_PAYMENT_UI_ENABLED=1` quan siguin operatius els serveis.
- Identitat: o bé candidat `INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED=1`, `INTRA_ACADEMIC_IDENTITY_WRITE_CANDIDATE_ENABLED=1`, `SIF_PAYMENT_ACADEMIC_REVISION_ENABLED=1` amb projecció READ/WRITE=0, o bé la projecció qualificada `INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED=1` i `INTRA_ACADEMIC_IDENTITY_PROJECTION_WRITE_ENABLED=1`. No desactivar una projecció ja registrada. OTP i tall/drenatge reals per a referències econòmiques.
- Pagador V2, si es prova: INTRA `INTRA_PAYER_V2_DEV=1`, `INTRA_PAYER_V2_WRITE_DEV=1`, `INTRA_PAYER_DIRECTORY_WRITE_DEV=1`, `SIF_PAYMENT_ACCESS_OTP_ENABLED=1`; PAY `SIF_PAYER_V2_DEV=1`, `SIF_PAYER_V2_WRITE_DEV=1`, `SIF_PAYMENT_ACCESS_OTP_ENABLED=1`, amb migració/autorització i bústia QA.
- `SIF_UC005_RECTIFICATION_UI_ENABLED=1` a INTRA per a la prova de rectificatives fora del workspace, amb el seu servei PAY i autorització separats.
- Saldos comercials, liquidacions UC090 amb saldo, AEAT, QR, crons automàtics i altres releases fiscals no formen part d'aquest release transitori.

## 8. Preflight i evidència

Verificar exactament host/BD, ACL ambdós apartats, SIF/WEB/intra aïllats, secrets HMAC, migracions i escriptors dedicats, inventari Redsys i retencions, no existència de journals pendents, locks/fence amb comptes i connexions físiques. Provar cada operació amb dades controlades, PDF sense QR, absència de remissió, recuperació amb mateix UUID i notificacions QA. Les mostres OFF no s'han modificat a ON. 5 scripts Node estàtics PASS; PHP i MySQL8/HTTP físics NV. No donar per GO un 200 de lectura ni la presència de codi. Els flags no desbloquegen un cas que falla validació de negoci.


Actualització de codi: [tall CURS i fence transversal DEV](DEV-TRES-FLAGS-TRANSVERSALS-2026-12-25.md). La frontera ja no depèn del master manual; qualificació física i drenatge encara obligatoris, cap activació.

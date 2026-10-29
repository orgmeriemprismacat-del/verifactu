# UC-023 — Runbook de recuperació segura, observabilitat i criteris de GO

**Tall revisat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Document operatiu preparatori; execució no autoritzada ni realitzada.** Aplicable a entorns aïllats després de comprovacions de rol, permisos, migracions i habilitació expressa. Aquesta guia no serveix per activar cobrament real, treure hard-503, canviar flags ni executar SQL en PROD.

## 1. Regla de seguretat

**Una vegada una comanda fiscal o monetària pot haver arribat al SIF, un error HTTP o una resposta perduda NO és prova d'absència de CHARGE o F1.** No repetir `ISSUE_FIRST_MANUAL_F1`, `registerPayment` ni crear una F1 nova per recuperar WEB, el resum o la notificació. La recuperació parteix del mateix `UUID_OPERATION`, `UUID_REVIEW`, `UUID_FACTURA`, `UUID_PAYMENT`, matrícula i `IDPAG` originals.

La transacció SIF de primera F1 es controla a `ManualFirstFractionAtomicHandoff` i al `ManualFirstFractionCanonicalIssuer`, no a Intranet. La pantalla i APIs de primera F1 **actualment retornen 503** i no executen cap despatx.

## 2. Mapa d'estats i responsabilitat

| Situació observada | Evidència mínima fiable | Responsable de diagnòstic | Acció admissible |
| --- | --- | --- | --- |
| `UNAVAILABLE` / HTTP 503 abans de sessió/autoload | Barrera hard-503 al fitxer d'entrada; no hi ha dispatch per aquest camí | Intranet / SIF API | Mantenir gate fins al GO conjunt; no desactivar-lo |
| `REVIEW_UNCONFIRMED` d'operador | Revisar `manual_bank_human_review`, `REVIEW_KEY`, `UUID_REVIEW` i event SIF associat | Secretaria + SIF | Reconciliar identitat original; no afirmar cobrament |
| `SIF_FISCAL_PREVIEW_ONLY` | Fingerprint original, `UUID_OPERATION`, receptor i `TAX_SNAPSHOT_JSON` | Secretaria / fiscal | Confirmar només després de revisió i rol; cap CHARGE |
| `FISCAL_APPROVAL_RECORDED/REUSED` | `uc023_fiscal_approval` i `sif_audit_event` coincidents | SIF fiscal | Verificar vigència i actor; no crear F1 per aquest sol estat |
| `COMMIT_OUTCOME_UNCERTAIN` | Intent de despatx inicial + no ACK; possibilitat de commit SIF | Operació SIF | Bloquejar reintents, inspeccionar F1 i CHARGE originals |
| `SIF_F1_CHARGE_COMMITTED` | UUID_FACTURA+UUID_PAYMENT, postcondició fiscal verificada al SIF | SIF | Donar CHARGE per confirmat; separar WEB i outbox pendents |
| `PROJECTED` WEB i `VERIFIED` UC047 | Projecció d'operació/família WEB i resum lligat al UUID_PAYMENT original | UC-047 | Només llavors estudiar avís UC058 |
| `PENDING_OR_REVIEW` WEB | CHARGE SIF confirmat; WEB absent/contradictori | UC-047/SIF operació | Projecció/reconciliació selectiva sense cap moviment nou |
| `QUEUED_OR_REUSED` UC058 | UUID notificació i estat outbox tipat, clau idempotent original | UC-058 | Inspeccionar outbox; no assumir SMTP enviat |
| `SENDING/SENT` outbox | Resultat de reutilització amb `idempotency_reused=true` | UC-058 | No encolar de nou com a notificació nova |

## 3. Procediment d'incidència: ordre segura

1. **Congelar el front** afectat (sense activar-ne cap altre). Conservar timestamp, canal, entorn, `request_id`, correlation ID, operació, matrícula i import, amb dades mínimes i sense publicar informació bancària completa.
2. **Determinar si hi ha evidència de COMMIT SIF:** comprovació read-only de `factura`, registre fiscal, `payment_transaction`, `payment_allocation`, `commercial_operation`, `fact_rels` i les taules de revisió/aprovació. Verificar que F1+CHARGE pertanyen a la mateixa operació/rebut, no només que els UUID existeixen.
3. **Si no es pot demostrar absència o presència d'un COMMIT**, marcar `COMMIT_OUTCOME_UNCERTAIN` i escalar al responsable fiscal/monetari. **Prohibit** fer replay econòmic per una intuïció o un timeout.
4. **Si el COMMIT és vàlid**, tractar per separat: (a) projecció WEB UC-047, (b) resum fiscal UC-047, (c) outbox UC-058, (d) SMTP del seu worker. Cap fallada postcommit retorna els diners ni modifica factura.
5. **Si hi ha contradicció fiscal/monetària**, registrar incidència; no reparar amb `UPDATE/DELETE` de factures, hashes, CHARGE o registres immutables. La correcció fiscal correspon a UC pròpia, amb decisió jurídica quan calgui.
6. **Tancar amb prova**: dades abans/després, integritat de la traça, un únic CHARGE original, cap nova factura per reproducció, responsable i criteri de conciliació; conservar evidència per versió de codi/DB.

## 4. CLI private de recuperació UC-023 (documentat, NO executat)

El fitxer `sif/scripts/recover-uc023-web-family.php` és **CLI-only** i no és una ruta HTTP. Els paràmetres reals del codi són:

```bash
# Exemple de sintaxi, només en entorn CLI aïllat i autoritzat.
php sif/scripts/recover-uc023-web-family.php --list
php sif/scripts/recover-uc023-web-family.php --list --after=100
php sif/scripts/recover-uc023-web-family.php 123
# NO EXECUTAR sense autorització, comprovació de BD i gate:
php sif/scripts/recover-uc023-web-family.php 123 --apply
```

- `--list`: llista com a màxim 100 matrícules candidates per pàgina després d'un cursor numèric; `status=INSPECT_ONLY`, `projection_verified=false`, `retry_payment=false`.
- `ID_INSC` sense `--apply`: comprovació read-only d'almenys un CHARGE CONFIRMED amb assignació `INSTALLMENT_PAYMENT` a la família; **no** equival a declarar la projecció correcta.
- `ID_INSC --apply`: està bloquejat si `SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED` no és `1`, si l'entorn no és `development|test|preproduction` o si la connexió/identitat de dades no és coherent. En cas d'autorització, `CourseInstallmentFamilyWebProjection::sync` reconcilia i projecta WEB, i `Uc023FamilyPostcommitRecovery::resume` pot continuar UC047/058 **amb els UUID_PAYMENT originals**. No genera CHARGE, F1 ni SMTP directe.
- Fallada de recuperació: `PENDING_OR_REVIEW`, `retry_payment=false` i codi genèric; no copiar PDO errors/PII a la resposta.

**Limitació d'infraestructura:** el repositori conté aquesta CLI, però la seva execució al hosting no s'ha acreditat. Si l'entorn només és accessible per FTP i sense CLI, el runbook és de diagnòstic/preparació; no substituir-lo per una URL pública improvisada, endpoint temporal o crida HTTP a un script privat.

## 5. CLI separada UC-058 / notificació

`sif/scripts/queue-uc002-manual-receipt-notice.php` és CLI-only i **inspecciona per defecte**:

```bash
php sif/scripts/queue-uc002-manual-receipt-notice.php UUID_PAYMENT
# NO EXECUTAR sense autorització del front UC-058:
php sif/scripts/queue-uc002-manual-receipt-notice.php UUID_PAYMENT --enqueue
```

Rebutja entorns que no són DEV/TEST/PRE. L'opció `--enqueue` exigeix `SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED=1` i verificació de parelles **físiques** de BD; en aquest codi concret, TEST espera parella tècnica aïllada `sif_test_uc002_notice`/`sif_test_uc002_notice_web`, no es pot apuntar per defecte a una BD WEB de producció. La seva acció afirmativa és `ENQUEUED_NOT_SENT`: no és SMTP. La cua valida destinatari, factura i CHARGE originals, no pot emetre diners.

El worker genèric UC-058 i el runbook de lliurament d'email són responsabilitat del seu front; **no** activar-los com a part del simple diagnòstic UC023.

## 6. Diagnòstics de només lectura abans d'un eventual GO

- Registrar el **SHA del codi** i l'esquema real (`SHOW CREATE TABLE` i `information_schema`) per `manual_first_fraction_attested_receipt`, `manual_bank_human_review`, `uc023_fiscal_approval` i ledger financer. No assumir que migració versionada implica DDL aplicada.
- Revisar permisos de rols SQL sobre taules append-only, connexió efectiva i cadenes de hashes/registre fiscal; documentar excepcions i condicions de bloqueig.
- Verificar nombre d'aprovacions per `UUID_OPERATION`, actor/rol/`SNAPSHOT_HASH`, event SIF i `UUID_REVIEW` inequívoc, sense mostrar NIF o banc.
- Per `UUID_PAYMENT`, quadrar import, titular, factura i `payment_allocation` de totes les matrícules afectades. No comptar dues imputacions com dos pagaments.
- Per `UUID_FACTURA`, traçar F1 original, rectificatives, registre de facturació, hash, PDF/QR i cua AEAT; cap disponibilitat de PDF/QR ni acceptació AEAT queda certificada sense prova.
- Si les dades històriques no tenen snapshot fiscal de classificació o descomptes aprovat, **no sintetitzar** l'operació amb valors per defecte: REVIEW.

## 7. Gates de desplegament

| Gate | Responsable | Evidència per acceptar-lo | Estat 29/10 |
| --- | --- | --- | --- |
| D0 Documentació | Responsable tècnica | Contractes, UML actual, ER i matriu coherents a main | PARCIAL |
| D1 Codi | Responsables UC002/023/047/058 | Fonts i manifests selectius íntegres a main | Codi localitzat; manca acceptació conjunta |
| D2 BD | Responsable dades | Migracions contrastades i aplicades en DEV/TEST; grants i locks comprovats | NO VERIFICAT |
| D3 HTTP/seguretat | Responsable seguretat | Proves 503, HMAC, ACL, CSRF, rol, timeout | NO VERIFICAT E2E |
| D4 Fiscal | Responsable fiscal/SIF | F1 E1, QR/PDF, hash, alta, AEAT TEST, versió declaració global | PENDENT |
| D5 Postcommit | UC047/UC058 | Projecció + resum + outbox originals i recobrament segur | NO VERIFICAT E2E |
| D6 Autorització | Direcció/responsable | Acta explícita de cutover i control d'activació | NO AUTORITZAT |

Abans d'alterar una barrera, consultar [l'issue de proves conjuntes #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239), [l'atribució compartida #702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702), [entorns SIF](../../../sif/config/ENVIRONMENTS.md) i [desplegament general](../../07-operacio-i-desplegaments/). Aquest runbook no és un mecanisme de recuperació automàtica ni un consentiment per activar flags.

## 8. Acta mínima després de qualsevol recuperació autoritzada

```text
INCIDENT_ID:
TIMESTAMP_UTC:
SIF_ENV:
MAIN_SHA/DEPLOY_SHA:
MIGRACIONS_FISIQUES_VERIFICADES:
ACTOR_AUTORITZAT:
REBUT_ORIGINAL_HASH_REFERENCIA:
UUID_OPERATION/UUID_REVIEW:
UUID_FACTURA/UUID_PAYMENT:
IMPORTS_I_ASSIGNACIONS_CONCILIATS:
ALTA_HASH_PDF_QR_AEAT:
WEB_PROJECTION_BEFORE/AFTER:
UC047_SUMMARY_BEFORE/AFTER:
UC058_OUTBOX_BEFORE/AFTER:
SMTP_ATTEMPTED:
NEW_CHARGE_COUNT: 0
NEW_F1_COUNT: 0
LOGS_SENSE_PII:
RESULTAT/RESPONSABLE:
```

Els comptadors `NEW_CHARGE_COUNT=0` i `NEW_F1_COUNT=0` són **invariants esperats d'una recuperació postcommit**, no resultats de cap execució en aquesta auditoria.

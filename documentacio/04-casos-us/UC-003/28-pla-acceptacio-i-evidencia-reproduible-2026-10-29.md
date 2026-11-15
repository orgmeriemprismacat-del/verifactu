# UC-003 — Pla de comprovació reproduïble i plantilla d'evidència

**Origen:** auditoria documental de `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **NO EXECUTAT**: aquest document és un procediment/versionat, no un resultat de test. Responsable de l'execució/autorització: equip de QA i operació SIF; seguiment [#1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135) i referencialitat [#368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368). [Matriz d'escenaris](26-fiscal-proves-i-evidencies-2026-10-29.md) i [contracte runtime](27-contracte-runtime-estats-i-recuperacio-2026-10-29.md).

## 1. Polítiques de seguretat

1. **No executar scripts ni SQL de prova sobre `sif_dev`, `sif_pre`, `factures`, `gestio`, `web_dev` o dades reals.** Tests que utilitzen `TestDatabase::fresh()` poden recrear/esborrar taules i exigeixen un esquema **efímer i segregat** amb permisos limitats.
2. No alterar `SIF_REDSYS_WORKER_ALLOW_PRODUCTION`, `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED`, `SIF_UC047_WEB_WRITE_ENABLED`, secrets, DNS, callback comercials, cron o processos FTP durant l'auditoria documental.
3. Un preflight `read_only=true` indica que **la seva lògica de consultes és de només lectura**; la configuració/connectivitat/autenticació s'ha de revisar abans d'executar-lo i no converteix automàticament l'entorn en segur.
4. Les ordres següents només s'han de reproduir després d'una aprovació de QA i amb checkout immutable de SHA conegut. No modificar històrics ni fitxers `original/`.
5. En evidències no guardar cap valor de targeta, MAC, secret, token de sessió, certificat privat ni payload bancari complet. Usar IDs i imports sintètics i hashes no reversibles quan correspongui.

## 2. Preparació i prova inicial estàtica (cap pagament)

| Control | Font concreta | Criteri de PASS | Estat actual |
|---|---|---|---|
| Identitat de la versió | `git rev-parse HEAD`, SHA d'artefacte, configuració i BD objectiu | Exactament el commit autoritzat i el paquet que el conté | NO EXECUTAT |
| Manifest PAY | [runner](../../../sif/tests/run-uc003-release-manifest-contract.php) + [manifest](../../../sif/config/pay-domain-deployment.json) | 30 paths core + 2 projecció declarats, sense duplicats; build físic separat | NO EXECUTAT |
| PHP | `php -v`, `php -l` sobre fitxers canviats i runners, `pdo_mysql` i `openssl` | Cap error de sintaxi; dependències compatibles | NO EXECUTAT |
| Esquema migrat real | `information_schema`, ledger de migracions `sif_schema_migration` i [preflight](../../../sif/scripts/preflight-redsys-callback-queue.php) | Taules/columnes/índexs/FKs/col·lacions compatibles, identificadors exactes | NO EXECUTAT |
| Entorn/callback/certificats/credentials | [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md) | Host i BD TEST aïllats; secrets/identitat de comerciant segregats, sense producció | NO EXECUTAT |
| Frontera WEB i retorn navegador | UC-063, UC-014/015/016 | Form URL i origen correcte; retorn navegador no crea factura | NO EXECUTAT |

Exemples de comandes **no executades** i estrictament sobre checkout/entorn de test aprovat:

```bash
git rev-parse HEAD
php -l sif/public/api/redsys/callback.php
php -l sif/src/Service/RedsysCallbackWorker.php
php -l sif/src/Repository/RedsysCallbackQueueRepository.php
php sif/tests/run-uc003-release-manifest-contract.php
php sif/tests/run-uc003-notification-order-exact-no-db.php
php sif/tests/run-uc003-postterminal-release-no-db.php
php sif/tests/run-uc003-queue-terminal-contract.php
php sif/tests/run-uc003-worker-recovery-no-db.php
```

**No confondre** un PASS de runner `no-db` amb concurrència real, i no inferir que un job CI en vermell sense passos constitueix FAIL funcional. Els tests d'integració que usen `TestDatabase::fresh()` tenen un **gate d'aïllament MySQL** independent: no incloure'ls en una llista d'ordres d'execució general.

## 3. Matriu de fallades injectades en TEST (només fixtures fictícies)

| ID | Preparació sintètica | Expectativa i prova d'auditoria |
|---|---|---|
| E01 | MAC no vàlida, merchant/versió/moneda/terminal no coherent, camps array i paràmetres oversized | Rebuig segur: **0 noves files de cobrament i factura**, 0 jobs aptes per liquidar |
| E02 | Callback V2 vàlid, intenció PENDING concordant | Un journal signat i una notificació VALIDATED, un job, cap factura dins HTTP |
| E03 | Duplicat idèntic amb mateix DS_ORDER | Mateixa evidència, mateixa notificació/job; sense doble moviment bancari |
| E04 | Duplicat amb outcome signat contradictori o canvi només de caixa | No aprofitar col·lació insensible; custòdia/anomalia i REVIEW si la classificació del receptor ho exigeix |
| E05 | Callback denegat | Notificació ERROR, **cap job fiscal** |
| E06 | Autorització fora de termini, intenció REVOCADA/REVIEW, o clau retirada | Barrera de quarantena; mai auto-settlement |
| E07 | Crash després del commit de custòdia i abans del commit de notificació | Prova signada durable; retry segur sense pèrdua de la prova |
| E08 | Worker A reclama, B intenta reclamar alhora, A caduca amb lock viu | Exclusió real: B no roba la feina mentre A manté GET_LOCK; generació stale no pot emetre |
| E09 | Worker amb intent caducat i lock alliberat, reaper i B reclamen | Nou claim propietari; A no pot marcar PROCESSED/RETRY/INCIDENT |
| E10 | Processor torna `ok=false`, UUID absent o status fiscal contradictori | Cap fals PROCESSED; incident/retry segons error i propietat |
| E11 | `RELEASE_LOCK` falla abans/després de terminal | Abans: PROCESSING recuperable; després: PROCESSED conservat |
| E12 | SIF ha compromès CHARGE/F1 i falla projecció WEB o resposta | Replay sense doble CHARGE ni F1, mateixa correlació origen; validador del ledger |
| E13 | Fraccions, pagador diferent, PACK/GRUP i USOC | Sumes exactes, assignacions i receptor fiscal segons UC corresponent; no validar variants amb un únic resultat genèric |
| E14 | `PROCESSED` amb UUID de factura/pagament inexistents o no vinculats | Test negatiu previst a #368: **no** interpretar com a integritat econòmica acreditada fins definir guard/validació del propietari |
| E15 | Caducitat/reintents 1/5/15/60, màxim 5, observabilitat | Estats/AVAILABLE_AT i incidents corresponden a contracte, cap dada sensible a logs |
| E16 | AEAT, PDF/QR i QR de factura emesa | Evidència de les UC fiscal/emissor, diferenciada de la prova de callback i del worker |

**No executar un callback real de banc ni cap càrrec real** per complir aquest pla; utilitzar simulador signat i sandbox de proves autoritzat. [Matriu H01–H32 de l'antiga #211](30-matriu-32-oracles-historics-vs-main-2026-10-29.md) per decidir quins oracles s'han de portar a les suites actuals, sense reutilitzar codi de producció històric.

## 4. Consultes SELECT de conciliació fiscal a avaluar (només lectura)

Les consultes són plantilles de verificació de la [issue #368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368), **no una implementació del guard ni una prova executada**. Abans d'usar-les, confirmar schema i permisos del checkout/BD fictici. En PDO/MySQL amb preparació nativa utilitzar dos noms de paràmetre **diferents** (`:ds_order_eq` i `:ds_order_bin`) amb **el mateix valor**. El placeholder no és sintaxi de substitució pròpia de phpMyAdmin; si s'executa allà, cal substituir-lo per un literal sintètic escapant-lo de forma segura.

```sql
-- Seleccionar la traça de cua per una DS_ORDER sintètica exacta
SELECT n.DS_ORDER, q.UUID_JOB, q.STATUS, q.ATTEMPTS,
       q.UUID_INTENT, q.UUID_FACTURA, q.UUID_PAYMENT,
       i.SOURCE_TYPE, i.SOURCE_ID
FROM redsys_callback_queue q
JOIN redsys_notifications n ON n.ID=q.NOTIFICATION_ID
JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
WHERE n.DS_ORDER = :ds_order_eq
  AND BINARY n.DS_ORDER = BINARY :ds_order_bin;

-- Detectar terminal amb factura o moviment inexistent (sense mutació)
SELECT q.UUID_JOB, q.UUID_FACTURA, q.UUID_PAYMENT
FROM redsys_callback_queue q
LEFT JOIN factura f ON f.UUID_FACTURA=q.UUID_FACTURA
LEFT JOIN payment_transaction pt ON pt.UUID_PAYMENT=q.UUID_PAYMENT
WHERE q.STATUS='PROCESSED'
  AND (f.UUID_FACTURA IS NULL OR pt.UUID_PAYMENT IS NULL);

-- Identificar terminals amb zero assignacions a la factura del terminal.
-- Pot haver-hi N assignacions a altres factures: revisar cas multiorigen
-- i no imposar suma total única sense comparar el contracte de la variant.
SELECT q.UUID_JOB, q.UUID_PAYMENT, q.UUID_FACTURA
FROM redsys_callback_queue q
WHERE q.STATUS='PROCESSED'
  AND NOT EXISTS (
    SELECT 1 FROM payment_allocation pa
    WHERE pa.UUID_PAYMENT=q.UUID_PAYMENT
      AND pa.UUID_FACTURA=q.UUID_FACTURA
  );
```

**Limitació intencionada:** aquests SELECT revelen algunes anomalies, però la seva absència **no prova** quanties, N:M, estats confirmats, origen de la factura, tipus CHARGE/REFUND ni fiscalitat. Per això cal reconciliar `payment_transaction.IMPORT`, `payment_allocation.IMPORT_ASSIGNAT`, `fact_rels`, `course_payment_fiscal_link`, `ESTAT`, tipus de moviment i registres fiscals en la UC propietària. Les dades històriques/legacy i esquemes de prova no es poden declarar equivalents sense mapa de migració.

## 5. Evidència mínima per cada execució

```yaml
uc: UC-003
case_id: E08                     # un escenari cada registre
audit_main_sha: 6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7
tested_commit_sha: PENDENT
artifact_sha256: PENDENT
environment: TEST_AILLAT_PENDENT
php_version: PENDENT
mysql_version: PENDENT
database_fixture: PENDENT
runner_or_procedure: PENDENT
started_at_utc: PENDENT
ended_at_utc: PENDENT
oracle_expected: PENDENT
outcome: NOT_RUN                # PASS | FAIL | SKIP | NOT_RUN
observations: []
safe_log_reference: PENDENT
secrets_redacted: PENDENT
reviewer: PENDENT
go_no_go: NO_GO
```

No publicar una captura d'una execució amb dades bancàries personals. No etiquetar `SKIP` com `PASS`, ni reusar proves d'una branca antiga sense byte-identitat i equivalència de l'entorn.

## 6. Condicions per declarar ACCEPTACIÓ de UC-003 (separades de documentació)

- Proves dirigides UC003, tests d'ingrés/worker/MySQL8 i dues sessions, resultats amb `0 FAIL` real i evidència per SHA exacta; incidències justificades.
- Matriu de correlació de prova `DS_ORDER → UUID_INTENT → notification → UUID_JOB → UUID_FACTURA → UUID_PAYMENT → assignacions`, amb import i origen coherents; #368 no resolta no es pot ocultar.
- Comprovació de migracions i claus reals, custòdia pre/postjournal i revocacions; TEST amb fixtures independents i permisos limitats.
- Validació de variants per les seves UC, del productor d'intencions a la projecció WEB i a les factures. AEAT/QR/PDF corresponen a proves globals i no s'han de comptar com passades per UC003.
- Composició real del bundle PAY, rotació/seguretat de claus, cron i gates, preflight no destructiu, revisió operativa i aprovació separada de TEST/PRE.
- **No hi ha aprovació de PROD, migracions ni dades reals** implícita en cap resultat de test o PR documental.

**Estat de la feina d'aquest document: PREPARAT PER EXECUTAR EN ENTORN SEGUR, NO EXECUTAT.**

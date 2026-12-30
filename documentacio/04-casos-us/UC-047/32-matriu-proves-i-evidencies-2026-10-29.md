# UC-047 — Matriu d'acceptació funcional, prova i evidència reproduïble (29/10/2026)

> **Tall comparat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; els noms de tests/paths s'han contrastat amb l'arbre Git, però **en aquest front documental no s'han executat proves PHP, Node, MySQL8, HTTP, Redsys, cron, FTP ni deploy**. Mai convertir un script existent, un `PASS` antic o un CI sense passos en una verificació del nou SHA.

## 1. Porta d'entrada de proves

- Fixar en el registre el SHA d'aplicació SIF, SHA WEB, manifest PAY, SQL de les migracions aplicades i nom d'entorn/BD, sense credencials ni dades reals.
- Executar proves en un checkout complet; no en una reconstrucció sintètica de serveis. Registrar comandes, versions PHP/MySQL, hora, exit code, recompte per test i sortida completa sanejada.
- Usar fixtures independents, especialment per TEST (`sif_test` + `sif_legacy_test`); no carregar dades productives, no connectar DEV a `gestio`/BD fiscal PROD.
- No executar cap prova que escrigui, processi callback real, apliqui DDL, habiliti flags o enviï missatges sense autorització explícita i aïllament verificat.
- Per a la UC, demostrar que els cobraments i factures existents **no** es repeteixen per recuperar només la projecció WEB.

## 2. Matriu de proves: requisit → runner → assert → evidència

| ID | Requisit/escenari | Fitxer de prova versionat | Expectativa verificable | Evidència actual d'aquest front |
| --- | --- | --- | --- | --- |
| T01 | Conservar ruta legacy amb gate OFF i no exigir writer tercer | `sif/tests/Contract/uc047-pack-cutover-legacy-summary-no-db.php` | PACK/CURS/GRUP i valor truthy diferent de '1' no activen journal nou | Codi a main; no reexecutat |
| T02 | Writer WEB ON abans de projecció monetària i sessions diferents | `sif/tests/Contract/uc047-worker-writer-preflight-no-db.php` | Denegar writer absent/compartit i transacció SIF activa | Codi a main; no reexecutat |
| T03 | Credencial d'escriptura separada, entorn/BD permès | `sif/tests/Contract/uc047-web-writer-credentials-no-db.php` | Denegar DSN/usuari compartit, prod i BD inadequada | Codi a main; hosting pendent |
| T04 | CLI, adaptadors i origen de la clau | `sif/tests/Contract/uc047-cli-projection-contract.php`, `run-uc047-cli-journal-wiring-no-db.php` | Només després del commit; sense emissió, cobrament ni bypass no autoritzat | Codi versionat; no reexecutat |
| T05 | Invariança de projection key, UUID i payload | `sif/tests/Contract/uc047-projection-key-provenance-no-db.php`, `uc047-journal-header-identity-no-db.php` | Conflicte per adulteració/duplicat; no checkpoint VERIFIED fals | Codi a main; no reexecutat |
| T06 | `beginAttempt`, `finish`, `reopen`, `supersede` | `sif/tests/Contract/uc047-journal-begin-item-no-db.php`, `uc047-journal-illegal-transition-no-db.php`, `uc047-journal-checkpoint-postconditions-no-db.php` | Totes les fonts comprovades; cap reversió de REVIEW/SUPERSEDED | Codi a main; no reexecutat |
| T07 | Error sanititzat i límit `VARCHAR(40)` | `sif/tests/Contract/uc047-journal-error-code-no-db.php` | Codi validat; VERIFIED amb error prohibit | Codi a main; no reexecutat |
| T08 | Captura de revisió monotònica i POST-UPDATE | `sif/tests/Contract/uc047-revision-postconditions-no-db.php`, `run-uc047-versioned-no-db.php` | Reintents antics no redueixen estat; estat que retorna legítimament incrementa cursor | Codi a main; MySQL8 pendent |
| T09 | Història WEB òrfena i corrupció de lector | `sif/tests/Contract/uc047-web-orphan-history-no-db.php`, `run-uc047-web-reader-no-db.php` | Història sense state: 409; SQL fallit: 503; cap fals PAID | Codi a main; HTTP pendent |
| T09b | State existent però history/cursor/journal SIF esborrats o divergents en fixture | `sif/tests/run-uc053-canonical-uc047-composition-no-db.php` i comparador `LegacyReconciliationSummaryReader`; el lector WEB no inspecciona tota la prova SIF | Conciliador UC-053/082 informa divergència, sense atribuir al `SifLegacySummaryReader` una comprovació que no executa | Contracte a revisar / MySQL real pendent |
| T10 | Marcadors legacy per estat i postcondició WEB | `sif/tests/Contract/uc047-legacy-marker-per-state-no-db.php`, `run-uc047-postcommit-no-db.php` | Notes repetides idempotents, no reescriure ledger ni imports | Codi a main; MySQL pendent |
| T11 | Recuperació read-only, reobertura i idempotència | `sif/tests/run-uc047-recovery-no-db.php` | Inspecció sense mutació; REVIEW exigeix actor/motiu; no nova F1/CHARGE | Codi a main; CLI real pendent |
| T12 | Paquet PAY/WEB i composició de worker | `sif/tests/Contract/uc047-release-manifest-contract.php`, `uc047-worker-release-composition-no-db.php`, `uc047-worker-release-mutations-no-db.php` | Rutes i wiring del release coherents, checks realment executats | Codi a main; builder real pendent |
| T13 | Rebut amb diverses factures, estat fraccionat i devolucions | `sif/tests/run-uc047-versioned-no-db.php` i proves UC-015/016/002 | Una projecció per factura afectada, sense nou rebut | Prova offline; E2E pendent |
| T14 | Captura SIF, bloquejos MySQL, `GET_LOCK`, rollback/ack | **Prova d'integració física encara per acreditar** | Dos processos reals, bloqueig i desbloqueig, FK/InnoDB i caigudes sense fals VERIFIED | **NO VERIFICABLE** |
| T15 | Consumidor HTTP WEB en DEV/PRE | **E2E amb configuració real pendent** | Cap fallback quan hi ha història orfe o esquema indisponible; no concedir dret acadèmic | **NO VERIFICABLE** |
| T16 | Repetició DS_ORDER/callback de Redsys i projecció postcommit | Proves conjunts UC-003/015/016/023 i UC-047 | Un únic cobrament/factura, journal recuperable; no doble nota/avís | **NO VERIFICABLE E2E** |
| T17 | Reparació d'una incidència UC-053 | `sif/tests/run-uc053-canonical-uc047-composition-no-db.php` | Consultar prova estructurada UC-047 abans de declarar reparació | Codi versionat; resultat d'entorn pendent |

**Runners agregats existents:** `sif/tests/run-uc047-contracts-no-db.php` i `sif/tests/run-uc047-offline.php` (aquest darrer executa processos aïllats i informa PASS/FAIL agregat). Workflow declarat: [`.github/workflows/uc047-offline.yml`](../../../.github/workflows/uc047-offline.yml). Els runners agregats **no cobreixen automàticament** totes les proves físiques ni tots els scripts de la taula; comprovar la llista exacta invocada pel runner i els filtres CI al SHA de l'execució.

## 3. Matriu d'acceptació en entorn (no executada)

| Codi | Preparació / estímul aïllat | Resultat esperat | Impacte si falla |
| --- | --- | --- | --- |
| E01 | F1 emesa i encara sense cobrar; resum UC-047 | WEB indica PENDING, cap PAGAMENT inventat | Bloquejant |
| E02 | Parcial → PAID mateixa factura | Cursor > anterior, estat/història coherents | Bloquejant |
| E03 | REFUNDED → PARTIALLY_REFUNDED o retorn legítim | Nova revisió, sense retrocés d'ACK antic | Bloquejant |
| E04 | Repetir callback validat/DS_ORDER | No nova F1, CHARGE, payment_allocation ni resum duplicat | Bloquejant |
| E05 | Diverses fonts d'una factura | N ítems amb checkpoint; estat comú i història | Bloquejant |
| E06 | Un pagament assignat a més d'una factura | Refresc de totes les UUID_FACTURA confirmades, sense suplantar receptors | Bloquejant |
| E07 | Eliminar en fixture només state, mantenir history | Lector falla explícitament 409; no es declara PAID | Bloquejant |
| E08 | Tall de connexió WEB abans de COMMIT | Rollback i reintent segur; journal no VERIFIED | Bloquejant |
| E09 | Tall d'ACK SIF després de COMMIT WEB | Revalidació idempotent i terminal verificat | Bloquejant |
| E10 | Dues sessions per la mateixa factura i revisions diferents | Ordre monotònic, GET_LOCK i límit de reintents | Bloquejant |
| E11 | Schema absent/parcial o motor no InnoDB | Preflight/lector falla tancat; cap resum fals | Bloquejant |
| E12 | Writer WEB sense permisos o flag OFF | No hi ha activació silenciosa, error sanititzat | Bloquejant |
| E13 | Petició REVIEW, recuperar sense actor; després amb actor autoritzat | Denegar primer, auditoria de reobertura després | Bloquejant |
| E14 | Pèrdua pre-journal; recuperar per UUID factura | No dependre de trobar una clau que encara no existeix | Bloquejant |
| E15 | Reconciliació UC-053 i lectura UC-047 amb un estat antic | No declarar sincronia si divergeixen cursor, historial, hash o font | Bloquejant |
| E16 | Validar PACK/GRUP/CURS + canal manual amb gates combinats | Cap bypass a UC-130, ni omissió de propietat del rebut | Bloquejant |

**Fonts per als resultats futurs:** logs de prova amb dades sintètiques, capture dels esquemes sense secrets, hashes dels scripts executats, respostes HTTP sanitàries, journal i comprovació per UUID realment correlacionat; no capturar tokens d'autenticació ni dades bancàries.

## 4. Evidències històriques versionades i límit temporal

- [2026-10-26-main-reconciled-offline.json](../../05-proves-i-evidencies/UC-047/2026-10-26-main-reconciled-offline.json): declara **247 PASS** en contractes principals i `run-uc047-offline.php PASS` sobre codi reconciliat, PHP 8.4.27, amb **MySQL8/Redsys/SMTP/HTTP/AEAT/FTP/desplegament no executats**.
- [2026-10-26-main-reconciled-offline.log](../../05-proves-i-evidencies/UC-047/2026-10-26-main-reconciled-offline.log): sortida històrica per aquell SHA; no és resultat de l'últim HEAD documental.
- [2026-10-26-pack-cutover-off-on-focal-php84.json](../../05-proves-i-evidencies/UC-047/2026-10-26-pack-cutover-off-on-focal-php84.json): registra 12 controls estructurals i una reproducció focal de 9 casos PHP; **no confondre reproducció sintètica amb el runner productiu complet**.
- [DEC-UC015-UC047-INTEGRACIO](../../../00-control/01-governanca/DEC-UC015-UC047-INTEGRACIO-2026-10-26-01.md) recull el gate postfusió #946/#1311. Només el resum/artefactes executats amb SHAs corresponents s'han de tractar com a proves d'aquell tall.
- CI en el tall de referència: existeix el workflow versionat. Incidències de GitHub Actions amb `steps=[]` són **NO EXECUTAT PER INFRAESTRUCTURA**, no PASS ni FAIL funcional.

## 5. Plantilla mínima de registre d'execució (NO emplenada)

```yaml
uc: UC-047
data_execucio: PENDENT
entorn: DEV_O_TEST_AILLAT
sif_commit_sha: PENDENT
web_commit_sha: PENDENT
release_manifest_sha: PENDENT
migracions_sif_aplicades: PENDENT_VERIFICAR
migracio_web_aplicada: PENDENT_VERIFICAR
php_version: PENDENT
mysql_version: PENDENT
suite: PENDENT
resultat: NO_EXECUTAT
assertions_pass: null
assertions_fail: null
exit_code: null
evidencia_sanejada: PENDENT
incidencies: []
aprovacio_operativa: PENDENT
```

No crear fitxers JSON de proves amb `PASS` ficticis; afegir-los a `documentacio/05-proves-i-evidencies/UC-047/` **només després** de l'execució real identificada i revisada. L'absència de validació d'entorn **no** implica absència del codi.

## 6. Criteris de tancament diferenciats

- **Documentació:** fitxa 27, UML 28, auditoria 29, contractes 30, runbook 31 i aquesta matriu accessibles, coherents, renderitzats i integrats a main. Fonts històriques conservades amb vigència indicada.
- **Desenvolupament:** codi UC-047 integrat a main verificat per commits #946/#1331. L'estat dels consumidors específics UC-016/002/023/058 es comprova per separat.
- **Validació:** E01–E16 executats segons abast d'acceptació, regressions contracte/CI al SHA de release, servidor i BD verificats. **PENDENT**.
- **Desplegament:** flags, migracions i worker aprovats i instal·lats amb evidència. **NO ACREDITAT**.
- **Veri*Factu:** la UC-047 és projecció operativa indirecta; evidència de compliment del registre fiscal i declaració responsable del sistema correspon al SIF global, no a aquest test gate.

**Seguiment:** [#1142 — validar release/MySQL/recuperació](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142).

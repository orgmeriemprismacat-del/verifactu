# UC-023 — Tancament de codi propi de la branca: contracte atòmic de primera F1 manual

**Data:** 20/10/2026. **Branca propietària:** `audit/uc023-id-insc-exact-20261015` / PR #929. **Estat:** codi propi d'integració i control transaccional preparat i provat offline. **NO és una primera emissió F1 manual operativa**, perquè falta l'implementador del writer fiscal canònic i la font independent aprovada del rebut. **NO-GO** de merge operatiu, desplegament i activació.

## Base i governança

Main inicial revisat: `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` (abans de la continuació). Consultats AGENTS.md, el protocol de decisions i registre, DEC-FRAC-2026-10-11-01..06, #929, #903, #1145, #1022 i fronts fiscals #1083/#1067. DEC-INT-FRAC-2026-10-11-01 continua PROPOSADA / PENDENT VALIDACIÓ FISCAL. No inventar homologació bancària, E1 automàtic o DS_ORDER fictici.

La mateixa branca ja incorporava `ManualFirstFractionTrustedReceiptGate`, `ManualFirstFractionFiscalDraftBuilder`, `ManualFirstFractionFiscalPayloadAssembler` i lectura HMAC privada de la font atestada. Requereix una taula/registrador extern real encara no provisionat. El connector existent `InvoiceService::issueCourseInstallmentInvoice` + `CommercialCourseInvoiceCoverageRepository` segueix exigint Redsys validat i és **propietat fiscal compartida**; no s'ha copiat ni modificat aquí.

## Contracte executable implementat en #929

1. **Postcondició de registre — `ManualFirstFractionAtomicPostcondition`:** s'executa amb el PDO de l'emissor sota una transacció InnoDB activa, **abans de COMMIT**. Verifica F1 `ISSUED`, clau fiscal, import, receptor, registre fiscal `ALTA` i hash de cadena, CHARGE `CONFIRMED` sense DS_ORDER i amb idempotència pròpia, una `payment_allocation` `INSTALLMENT_PAYMENT`, un lot `EXTERNAL_ALLOCATION` EUR a la mateixa línia i inscripció, relació `fact_rels.ORIGIN`, una fila de `commercial_course_invoice_coverage` exacta i claim global `BANK_REFERENCE` a aquell únic pagament. Tot és **SELECT ... FOR UPDATE**, no escriptures substitutives. Una peça absent, duplicada o divergent genera 409 i obliga a rollback.
2. **Auditoria durable — `ManualFirstFractionEvidenceAuditRecorder`:** crida **`SifAuditEventRepository` de main**, no un repositori paral·lel. Dins la transacció del writer fiscal, exigeix un actor intern autenticat, petició UUIDv4, canal INTRANET, mètode MANUAL/TRANSFERENCIA, identitat fiscal i pagament concordants i prova `evidence_id`/`evidence_sha256`. Escriu l'esdeveniment `CREATE/SUCCEEDED`, `UC023_FIRST_MANUAL_F1`, vinculat a `UUID_PAYMENT` amb UUID de F1/operació, ID_INSC, import i **SHA de la referència sense valor bancari en clar** a `sif_audit_event.CHANGESET_JSON`.
3. **Vinculació de l'auditoria:** la postcondició només retorna `durable_evidence_audit_verified=true` si troba **exactament un** esdeveniment terminal real a `sif_audit_event` amb tipus, actor/canal, identificadors, hash d'evidència, referència i import concordants. Un objecte de resposta que afirmi haver auditat no és suficient. El registre positiu exigeix dades precommit persistides.
4. **Orquestració privada — `ManualFirstFractionAtomicHandoff`:** controla una única transacció del PDO, gate d'evidència/fiscalitat, callback tipat a l'emissor canònic **dins del mateix PDO sense TransactionRunner ni COMMIT nested**, auditoria i postcondició abans del COMMIT únic. Una excepció abans del COMMIT fa rollback; un commit o rollback ambigu **no autoritza repetir l'operació** amb nova clau. Rebutja transacció prèvia, entorn production, flag OFF i retorn no validat. El callback és un **punt d'integració requerit**, no un segon emissor de factures.

Aquesta orquestració no té rutes HTTP/CLI ni s'invoca des del workspace. El flag privat `SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED` segueix OFF en entorns reals (només es modifica efímerament durant el test CLI). Sense l'emissor i la font aprovada, la branca **no pot** emetre una primera F1 de forma legítima.

## Fitxers nous i blobs exactes verificats

| Codi/prova | Git blob |
| --- | --- |
| `sif/src/Service/ManualFirstFractionAtomicPostcondition.php` | `c8b801b8a8afcf29ddb0d92e488d3de683f1cbd8` |
| `sif/tests/run-uc023-first-manual-atomic-postcondition-no-db.php` | `9a330cc98f0cc983b8247943905a6369d83b13ee` |
| `sif/src/Service/ManualFirstFractionEvidenceAuditRecorder.php` | `f439b1e2c23a67b066fda723a19541f8d2432d50` |
| `sif/tests/run-uc023-first-manual-evidence-audit-no-db.php` | `7ae04fd376fbf73d97a89d126599b660ef44dd6d` |
| `sif/src/Service/ManualFirstFractionAtomicHandoff.php` | `045730e76f0bd80e395e51662bf2338ba60711c3` |
| `sif/tests/run-uc023-first-manual-atomic-handoff-no-db.php` | `3ddfc805c27b33b2d7bc642e2042ab24461ea12b` |

Dependències canòniques de main utilitzades amb blobs exactes: `SifAuditEventRepository@413ec87f`, `UuidGenerator@7576a021`, `SifException@666b776e`, autoload `90a70691`. No s'han editat.

## Evidència real i limits

**Executat amb PHP CLI 8.4.24 i bytes iguals als blobs de GitHub:**
- `php sif/tests/run-uc023-first-manual-atomic-postcondition-no-db.php`: **47 PASS / 0 FAIL**; un fitxer de test amb dos patrons SQL multilinea mal reconeguts fou corregit i es repetiren tots.
- `php sif/tests/run-uc023-first-manual-evidence-audit-no-db.php`: **18 PASS / 0 FAIL**, fent servir el repositori d'auditoria **real, final** sobre PDO INSERT simulat.
- `php sif/tests/run-uc023-first-manual-atomic-handoff-no-db.php`: **13 PASS / 0 FAIL**; gate, writer, audit i postcondició substituïts explícitament per dobles, per provar transacció i recuperació, no el camí fiscal real.
- **Total: 78 PASS / 0 FAIL; 6 `php -l` PASS.** Proves/outputs/SHA fixats a [log del contracte atòmic](../../05-proves-i-evidencies/UC-023/2026-10-20-first-manual-atomic-contract-php84.log).

**Runner reproduïble:** `bash sif/tests/run-uc023-first-manual-atomic-offline.sh` (`c78e8d2df3328ec20d28194ded54a3dd70607965`). S'ha executat íntegrament amb exit 0 i retorna els **78 PASS** esperats i els sis lints correctes; cap connexió a MySQL o sistema extern. Aquest runner no substitueix els altres paquets PHP/MYSQL del projecte.

**NO EXECUTAT:** suite completa del checkout, MySQL 8/InnoDB de dues connexions, compatibilitat real amb `InvoiceService`, lector bancari independent, comandes HMAC/CSRF, PRE/PROD, numeració/cadena/XML/PDF/QR/AEAT, WEB/SMTP i cap migració real. Resultats CI remots sense passos no demostren tests de codi.

## Pendents que no es poden simular o duplicar

- **Font d'evidència privada:** registrar i aprovar qui certifica banc/comptabilitat, estructura i claus immutable, fonts de conciliació, seguretat, rotació, verificació de dades i grants. El `ManualFirstFractionLockedEvidenceReader` de #929 és només SELECT per una font **encara absent**. Un MAC signat no és prova bancària per si sol.
- **Emissor canònic MANUAL in-transaction (#1083/#1067 i propietaris de InvoiceService):** exposar mètode especialitzat sobre el **mateix PDO** que el handoff de #929, sense viar per `issueInvoice` genèric ni falsificar Redsys. Ha de fer F1+ALTA+CHARGE+payment_allocation+lot+coverage+auditoria en un únic COMMIT. El handoff ja en pot comprovar postcondicions però **NO és ell l'emissor**. Els errors de concurrència requereixen 2 sessions MySQL i claus/cadenes verificades.
- **#903:** entrada, 503, projecció WEB i notificació; el POST genèric continua bloquejant primera F1 i replay especial; no s'ha tocat.
- **#702:** nous cobraments després de canvi/baixa/rectificativa/crèdit/devolució; no el resoldrà una F1 de primera fracció. El camí ordinari amb factura total emesa continua separat.
- **Integració de branques:** #929 i #903 no són main, encara hi ha #1022/#1145 auxiliars i fronts fiscals propis. Reconciliar les PR abans de considerar IMPLEMENTAT INTEGRAT.

**SUPERADA PARCIALMENT PER aquest lot només en #929:** la manca d'una frontera tipada de COMMIT fiscal i la manca de verificació transaccional de la vinculació durable de l'atestació al CHARGE. **NO SUPERADA:** manca de font externa aprovada, escriptor fiscal MANUAL in-transaction, prova MySQL/E2E/AEAT i GO. Cap merge, FTP, DDL, flags, migració executada ni desplegament.

## Gate CI incorporat (sense activar funcionalitat)

S'ha incorporat un workflow **nou i exclusiu** per al contracte propi #929: `.github/workflows/uc023-first-manual-atomic-offline.yml`, blob `a2836bacfef24385c82b98ad5ac956afaa1ee328`. Només instal·la PHP 8.4 i executa `bash sif/tests/run-uc023-first-manual-atomic-offline.sh`, amb cap servei MySQL/SMTP/AEAT i cap secret. El fitxer YAML s'ha verificat amb un parser local i el runner shell s'ha executat amb **78 PASS / 0 FAIL** i exit 0. **CI de GitHub després de la publicació: NO ACREDITADA** fins a un run amb passos/logs visibles; no inferir green de l'existència del workflow.


## Revalidació i enduriment de l'últim lot (20/10, sense emissor fiscal nou)

**SUPERADA PARCIALMENT PER AQUEST INCREMENT EN BRANCA** la versió anterior de la postcondició i del handoff que només comprovava `inTransaction()`, la suma final de la F1 i l'auditoria després de cridar el writer. Es manté la traça dels 78 PASS històrics al seu SHA anterior; no es presenten com a proves del HEAD nou.

**Defectes corregits dins els mateixos serveis UC-023, sense alterar InvoiceService ni cap PR rival:**

1. **Propietat real de transacció:** `ManualFirstFractionAtomicHandoff` crea un `SAVEPOINT sif_uc023_atomic_owner` després de `beginTransaction`. Abans de l'auditoria el `RELEASE SAVEPOINT` confirma que el callback continua en la mateixa transacció. Si el writer ha fet COMMIT i ha començat una altra transacció, el savepoint desapareix; retorna **503/reconciliació**, mai una confirmació d'emissió ni un segon CHARGE.
2. **Errors amb resultat ambigu:** exceptions/false de BEGIN, SAVEPOINT i COMMIT, i rollback fallit, no exposen detalls PDO ni proporcionen una ruta de reintent amb nova clau. Quan hi ha una transacció oberta es prova el rollback amb seguretat; això no és prova que un COMMIT remot ambigu no hagi tingut efecte.
3. **Autorització abans d'efectes:** `ManualFirstFractionEvidenceAuditRecorder::requireAuthorizedActor` centralitza el control d'identitat interna i entorn, i el handoff l'executa **abans** d'obrir la transacció o invocar el callback fiscal. El mateix control s'aplica posteriorment en escriure l'esdeveniment terminal, preservant `SifAuditEventRepository` de main.
4. **Fiscalitat E1 exacta:** la postcondició compara `factura.IMPORT_BASE`, `DESC_IMPORT`, `BASE_IMPOSABLE`, `IVA_REGIM`, `IVA_PCT`, `IVA_IMPORT` i `CAUSA_EXEMPCIO_NO_SUBJECTA` amb l'únic snapshot `EXEMPT/E1` aprovat per l'assemblador de #929. Un total final idèntic amb règim o descompte canviat falla.
5. **Preu i descomptes visibles sense alteracions:** totes les línies de `factura_linia` es rellegeixen sota `FOR UPDATE`, ordenades i acotades a màxim 21. Han de correspondre exactament al producte positiu `INSCRIPCIO` i a les línies negatives de descomptes sense nova matrícula, incloent `ORDRE`, concepte/detall, import brut, text/origen, cèntims signats, exempció i totals. Cap línia fiscal addicional o suprimida és acceptable.

**Proves REALMENT EXECUTADES en un arbre PHP 8.4.24 local amb els blobs exactes del HEAD:**

| Peça | Blob actual | PASS |
| --- | --- | ---: |
| Postcondició `ManualFirstFractionAtomicPostcondition.php` | `60960cbb0c0b6c39b9261c661949fc7737e6a3b3` | 68 |
| Runner postcondició | `ca8a068466f5743a868ac252c71850f3ec79275e` | — |
| Auditoria `ManualFirstFractionEvidenceAuditRecorder.php` | `62145de9aa7fc78d83124c56a9f445f7fe1f4457` | 21 |
| Runner auditoria | `ca0b0091212a135b029acd45f5323fe251e73072` | — |
| Handoff `ManualFirstFractionAtomicHandoff.php` | `46e236be40089e8e3826763cefeea3fff275b5c2` | 22 |
| Runner handoff | `e05360562acd2321f8693a5bf6a2168ca5c73809` | — |

El runner combinat `sif/tests/run-uc023-first-manual-atomic-offline.sh@4d4ee08d28691b52cadfd3f6ee963aa5549047af` ha passat en la seva totalitat amb **111 PASS / 0 FAIL**, 6 lints i exit 0. No accedeix a MySQL, banc, WEB, SMTP o AEAT. [Evidència nova de 111 casos](../../05-proves-i-evidencies/UC-023/2026-10-20-atomic-hardening-111-native.log).

**Bloquejos que segueixen vigents:** el callback **no** és un emissor fiscal implementat, no existeix la font bancària/comptable privada aprovada ni la seva taula/grants, i la fiscalitat legal està pendent de comprovació. No s'ha fet E2E MySQL8 amb dues sessions, ni integració real amb #903, #1083/#1067, #702 i el main actual. Encara **NO-GO** per activació o integració operativa; els flags continuen OFF, cap merge, DDL, migració executada, FTP, secrets o deploy.

## Conciliació final de l'arbre de la PR contra main (20/10)

**Main comprovat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. La branca partia de `2e896a69ed75921cf65d157b1264f8590341eec5` i, en aquest tall, GitHub Compare mostra **60 commits ahead / 7 behind**. Els set commits nous de main canvien 21 paths (UC-087 i UC-116, entre altres), **cap path exacte modificat també per la PR #929**. Això exclou una col·lisió directa de fitxers, però **NO** acredita la compatibilitat semàntica amb l'`InvoicePayloadValidator` i la cadena fiscal que main també ha modificat. No s'ha forçat cap rebase ni merge en presència d'altres fronts.

**HEAD de verificació abans d'aquesta nota:** `3e556b7f15cd45699addbdb12d728f166c96dd79`. La PR continua DRAFT i no integrada. Els sis PHP del contracte i el runner shell són byte-idèntics als seus hashes de l'evidència de **111 PASS**, no hi ha un segon writer de factures, cap canvi a `original/`/`codi-drive/` i cap escriptura d'entorn.

**CI remota:** el workflow UC-023 first manual F1 atomic offline del HEAD revisat retorna `conclusion=failure`, però el job `atomic-no-db` exposa `steps=null` i la descàrrega de log retorna `404 BlobNotFound`. No hi ha un cas PHP identificable que hagi fallat remotament; el resultat és **CI FAIL/no acreditada**, independent dels 111 PASS locals. Falta una execució de CI amb passos i logs visibles abans de considerar la PR integrable.

**Conclusió estricta:** el codi propi de frontera (lector, signatura proposada, preflight, payload E1, control de transacció, auditoria i comprovació precommit) queda **implementat en aquesta branca**. No és una F1 manual operativa: l'atestador bancari real, la seva aprovació/provisió i el mètode fiscal compartit in-transaction encara són **funcionalitat absent**. No declarar IMPLEMENTAT GLOBAL ni GO a partir del dossier.

## Tancament tècnic addicional de branca: font autoritzada i DB aïllada (20/10)

**Base contrastada:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, PR #929 sobre `audit/uc023-id-insc-exact-20261015`; PR #903 és la propietària del consumidor i notificacions, #1083/#1067 del fiscal compartit, #1145 de la inspecció històrica read-only i #1022 dels diagnòstics. No es promou cap peça d'aquestes PR com si estigués integrada a main.

**Defectes nous reproduïts i reparats exclusivament en el codi propi #929:**

1. **Una font injectada no és atestació bancària.** `ManualFirstFractionTrustedReceiptGate::assertConfiguredIndependentEvidenceSource` diferencia un lector injectat per proves de la instància construïda per la fàbrica privada amb `ManualFirstFractionSignedEvidenceSource::fromEnvironment`. Revalida l'entorn i `SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED` abans d'arribar al writer. Una instància de TEST reutilitzada a PRE, o un flag retirat, falla tancada; no significa que existeixi una font bancària real.
2. **El mateix PDO ha de mantenir la transacció des del lector fins al writer.** El `SAVEPOINT` es comprova i reancora **després del gate i abans del callback fiscal**, i es comprova novament després del callback. Detecta un lector que hagi fet COMMIT/restart encara que `inTransaction()` retorni true. Qualsevol pèrdua de lineage = 503 i conciliació immutable.
3. **`SIF_ENV` no és suficient per confiar en la BD.** `ManualFirstFractionRuntimeDatabaseGuard` només accepta driver `mysql` i `SELECT DATABASE()` exacte: development→`sif_dev`, test→`sif_test`, preproduction→`sif_pre`; production i altres entorns no estan autoritzats. La comprovació s'executa abans del primer BEGIN i es repeteix dins de la transacció **abans del writer i abans de l'auditoria/COMMIT**. Un `USE factures` accidental en un callback o lector es rebutja i obliga a rollback. No crea ni accedeix al compte bancari, no autoritza cap migració i no canvia la configuració de l'entorn.
4. **CI additiva:** l'únic workflow de #929 inclou la comprovació de la fàbrica signada i el runner atòmic. No toca els workflows d'altres fronts. El test `run-uc023-first-manual-source-factory-no-db.php` conté set escenaris de revocació/configuració i està preparat per executar-se al checkout complet, però NO s'ha executat localment sobre el gate real en aquest lot.

**Proves efectivament executades localment, amb PHP 8.4.24 i blobs executats iguals als publicats:** **68 PASS postcondició + 21 PASS audit + 29 PASS handoff + 15 PASS DB target = 133 PASS / 0 FAIL**. El runner `bash sif/tests/run-uc023-first-manual-atomic-offline.sh` fa 8 lints PHP, retorna exit 0 i no obre MySQL. Els 111 PASS històrics de la postcondició/handoff anteriors són **SUPERATS PER aquests 133 PASS** exclusivament en l'abast offline, sense sumar-los. [Log amb els SHA exactes i límits](../../05-proves-i-evidencies/UC-023/2026-10-20-branch-safety-133-native.log).

| Peça actual | Git blob |
| --- | --- |
| Gate de font signada `ManualFirstFractionTrustedReceiptGate.php` | `b12fdd0018c602d0f46d3a923a82d05d9a0c6874` |
| Guard de BD `ManualFirstFractionRuntimeDatabaseGuard.php` | `de37ecef1e67f08cdbaf7d981624213d3aa96741` |
| Handoff transaccional `ManualFirstFractionAtomicHandoff.php` | `0c7cbcb57c5b6c7be2d1a25a5cc124941295e2c9` |
| Test BD `run-uc023-first-manual-db-target-no-db.php` | `4a8f32eecfeb4b6b21edac472d4c6d285fe8ccfa` |
| Test handoff `run-uc023-first-manual-atomic-handoff-no-db.php` | `76f7acb2127b9e7786a00b0b7ec5d058ed8c9587` |
| Test de fàbrica signada preparat `run-uc023-first-manual-source-factory-no-db.php` | `5cfecf1889d7a1a13d981cd56ddd418494e8a3e0` |
| Runner agregat `run-uc023-first-manual-atomic-offline.sh` | `4ef3133b48c8f2b318627af79db1c29ae871bc89` |

**El desenvolupament del contracte propi de #929 queda implementat en aquesta branca**, però la seva dependència crítica continua NO IMPLEMENTADA: font externa real i aprovada d'evidència del cobrament, custòdia/signador/grants i el mètode de l'emissor fiscal canònic dins de la transacció (propietat d'altres fronts). Tampoc no hi ha verificació InnoDB amb dues sessions, HTTP HMAC, PRE/PROD ni E2E. La configuració/flags continua OFF i les PR continuen sense merge. **UC-023 global: PARCIAL / NO-GO.**

## Revalidació del graf fiscal de l'ALTA i cua AEAT (21/10/2026)

**SUPERADA PER aquest increment només EN BRANCA** la versió de la postcondició que comprovava l'ALTA però no les peces de control/cadena/cua. Ara `ManualFirstFractionAtomicPostcondition` verifica, en una mateixa transacció, el `factura_registre_control` corresponent (incloses correlació i traça de registre anterior), `fiscal_chain_state` i una única `fiscal_queue` inicial amb el payload JSON idèntic al registre. No es delega cap nova escriptura a aquest servei.

S'ha corregit la comparació JSON permissiva: **`2` numèric no és `"2"` cadena**, un objecte `{"0":"x"}` no és la llista `["x"]` i no es poden reordenar les llistes; únicament és admissible l'ordre diferent de claus d'un objecte. El fallback de `CORRELATION_ID` amb valor buit ara replica `InvoiceRepository`.

**Provat en aquest tall:** PASS estàtic de 4 taules, totes les columnes implicades del bootstrap i les tres operacions canòniques `insertFiscalRecordControl`, `updateChainState`, `insertFiscalQueue`. PASS local PHP 8.4, **8 casos** del fragment de normalització JSON, 0 FAIL. Els tests de la PR estan preparats per **93 postcondicions i 169 casos agregats esperats**, però **NO EXECUTATS sobre aquest HEAD**; els 133 PASS històrics continuen associats als seus SHA, no s'extrapolen. [Dossier d'evidència i límits](../../05-proves-i-evidencies/UC-023/2026-10-21-integritat-alta-cadena-cua-static.md).

**Pendents inalterats:** atestador bancari real aprovat, mètode fiscal MANUAL in-transaction del front propietari, MySQL 8 i CI útil. Cap nou writer, taula, flag, merge ni desplegament.

## Verificació canònica del hash fiscal i estat del codi propi (21/10)

**Increment de codi implementat a #929:** el precommit ja no accepta només una F1 amb `ALTA`, cadena i cua mútuament coherents: exigeix també que l'`HASH_FACT` sigui el resultat de **`HashCalculator` canònic de main**, sobre el `PAYLOAD_JSON` guardat i `HASH_FACT_ANT`. `ManualFirstFractionFiscalRecordIntegrity` valida que els camps interns (UUID, número visible, ordre, tipus F1, receptor i total) es corresponguin amb la factura immutable. És un validador read-only, no un nou emissor ni un altre algorisme fiscal.

**PASS executat localment en PHP 8.4.24:** política fiscal de hash **16 PASS/0 FAIL**, amb els blobs exactes de font/test i dependències de main (`HashCalculator@da961c77`, `SifException@666b776e`) comprovats amb Git hash. Comparador del payload JSON del control/cua: **8 PASS/0 FAIL** d'un fragment local reproduït, no del fitxer complet. Revisió estàtica de taules/camps del bootstrap i invocacions canòniques PASS. [Evidència separada per abast](../../05-proves-i-evidencies/UC-023/2026-10-21-integritat-alta-cadena-cua-static.md).

El runner versionat `run-uc023-first-manual-atomic-offline.sh` ara espera **100 postcondicions + 16 proves natives de hash + 31 auditoria + 30 handoff + 15 DB = 192 casos**. **El runner de 192 NO EXECUTAT en el checkout nou**; cap PASS antic de 133 o 144 es pot reclassificar com a PASS del nou SHA. El workflow de GitHub tampoc acredita una execució PHP útil en aquest tall.

**Codi propi de #929:** implementat en branca fins a l'acceptació segura de l'escriptor canònic. **Funcionalitat realment absent/fora d'abast:** atestació bancària independent aprovada/provisionada, callback fiscal MANUAL que emeti F1+CHARGE+lots sota el mateix PDO, conjunt #903 i lifecycle #702, MySQL 8 de dues sessions i E2E. Mantenir #929 DRAFT i sense merge, DDL, flags ni deploy fins a integrar i comprovar els dependents.

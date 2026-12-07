# UC-047 — Codi propi consolidat i contracte d'integració PAY/worker (21/10/2026)

**Estat al tall:** la candidata **#946** queda preparada amb el motor de resum, journal, revisions, recuperació, lector WEB, proves offline i gates de release versionats. **NO-GO global**: el worker i manifest propietaris de **#976** encara no estan compostos, i falten les proves d'entorn explícitament ajornades. Cap merge o desplegament.

## SHA i fonts revalidades

- Main fixat per aquest tall: `63f92dfe6c2729b8c673183febbf61f670a03aad`, després d'avançar respecte del `main@c9b69d6da6f746131402725da030fc81cc83a681` d'inici de sessió.
- Candidata base reconstruïda: `7e7856818139899a8cc72e17577ad8f652e28c39`, un commit sobre aquest main amb els **67 paths UC047** (SHA individuals preservats, excepte el registre de decisions recompost des de main per afegir només DEC-UC047). Comparació: **1 ahead / 0 behind, 67 fitxers (51 nous, 16 modificats)** en la fotografia prèvia a aquest contracte/document.
- Font anterior preservada a `archive/uc047-pre-main-20261021-0be6787e` (`0be6787e0a75216f0829e986bae700bd1671c297`). No és un merge de PRs a main.
- Governança: `AGENTS.md`, protocol `DEC-GOV-2026-10-11-01`, registre canònic de main i `DEC-UC047-STATE-2026-10-16-01`, acordada **només dins #946**. La proposta antiga `UC047-STATE-01` es manté com **SUPERADA PER** la decisió aprovada. També es preserva expressament a la composició la nova decisió `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT` de main; cap política de receptor fiscal canviada en UC047.

## Codi UC-047 de la candidata

El recorregut implementat a #946 és: confirmació SIF prèvia → comprovació de sessions/autoritzacions → projeccions monetàries de serveis propietaris → projecció de resum WEB versionat → postverificació de font/pagament SIF → checkpoint durable i, quan pertoqui, notificació del front comercial. El resum no torna a emetre factures, cobrar, modificar els registres fiscals ni enviar AEAT.

Els components propis són `LegacySummaryRecoveryService`, `LegacySummaryProjectionJournal`, `LegacySummaryRevisionRepository`, `VersionedLegacySummaryRepository`, `LegacySyncPostCommitVerifier`, `Uc047LegacyWebWriterConnection`, `SifLegacySummaryReader`, les adaptacions `LegacySyncService`/`RedsysLegacySyncingProcessor`, les CLI de recuperació/refresc i les migracions **només escrites**. Les correccions prèvies d'història òrfena, `PROJECTION_KEY`, tres PDO separats, ordenació de projecció i postcondicions dels checkpoints `finish()` es conserven.

**Ampliació del 21/10**: `LegacySummaryProjectionJournal.php@05da80138930fd19739d740c93e3950e66296ede` comprova també `beginAttempt` (estat i increment d'intents), `reopen` (RETRY/error nul) i `supersede` (estat/vincle de substitució), i es nega a afegir l'esdeveniment si un `UPDATE` aparentment reeixit no ha produït la postcondició. Dobles actualitzats `Uc047JournalPdo.php@7309ecfc5f8f4c140d4da3a50a997deac51e5b74`; regressions a `uc047-journal-checkpoint-postconditions-no-db.php@ff4febf5cf0ca644664d5b3f1e3cf3a31d4aae94`. Vegeu [dossier 13](13-transicions-journal-postcondicions-2026-10-21.md).

## Nou gate de composició de release no competidor

Afegit només a #946:

- `sif/tests/Contract/uc047-worker-release-composition-no-db.php@99fa2bf6345a59fea495cc497dee01720cccec6f`, commit `2a47613d6a46fb959295442be498f1c260ea491e`.
- Workflow `.github/workflows/uc047-offline.yml@dc3d31f0e028847ecaf84e8f7490e692299324a0`, commit `8fb6694aeb7c324a1d1668b1e09bcffeff9ad861`, amb lint del contracte nou i execució **només al job de release**, no al runner offline funcional.

El gate **llegeix el codi font del worker com a text** i valida la composició d'un sisè argument writer independent, el lector comercial separat, l'opt-in explícit `SIF_UC047_WEB_WRITE_ENABLED` i l'obertura pel constructor específic `Uc047LegacyWebWriterConnection::open`. No inclou ni executa el worker Redsys: mai no dispara cap cobrament o emissió. La seva forma actual espera la injecció explícita al constructor `RedsysLegacySyncingProcessor`; si #976 tria una composició funcionalment equivalent diferent cal actualitzar el contracte conjuntament i revalidar-lo.

**Prova executable en contenidor local amb PHP 8.4.24 i el blob exacte del test verificat amb `git hash-object`:** lint **PASS**. Contra una **fixture sintètica** amb el constructor de cinc arguments que reflecteix la forma llegida a #976, resultat esperat **1 PASS / 4 FAIL, exit 1**. Contra una fixture sintètica de composició amb el sisè writer i guarda d'entorn, **5 PASS / 0 FAIL, exit 0**. Aquestes dues execucions **no són E2E ni l'execució de la classe worker original**.

[Evidència executada i límits](../../05-proves-i-evidencies/UC-047/2026-10-21-worker-release-composition-synthetic.json).

## Dependències de #976 / requisits pendents verificats

El manifest `sif/config/pay-domain-deployment.json` de main i de la PR #976 omet **vuit rutes SIF pròpies de UC047 i `web/inc/SifLegacySummaryReader.php`**. El gate existent `uc047-release-manifest-contract.php` ha de continuar denunciant la composició incompleta. El worker `sif/scripts/process-redsys-callback-queue.php@8d05b39845751d936058ed3b21fbce33f5613c08` de #976 encara construeix `RedsysLegacySyncingProcessor` amb cinc arguments i passa `$legacyDb` lector, sense injectar cap `summaryWriterDb`.

**Canvi demanat exclusivament al propietari #976**: després de compondre el codi de #946, obrir l'escriptor amb credencials privades de resum i habilitació expressa només per DEV/TEST/PRE; passar-lo com a sisè argument al processador, conservant lector WEB separat. Els permisos monetaris de CURS/PACK/GRUP requereixen el seu writer comercial propi: **el writer mínim de resum no està autoritzat per modificar PAGAMENT, DATA PAG, INSC CURS o fons**. No ampliar `SIF_LEGACY_DB_*`, no incorporar secrets ni reactivar vies fiscals antigues. El manifest s'actualitza **després de compondre els fitxers de les fonts corresponents** i preservant les altres entrades/release paths.

No s'ha editat cap fitxer propietari de #976, `original/` o `codi-drive/` i no hi ha implementacions rivals.

## Lliurament i criteri de tancament

**Revisió estàtica:** guards del journal, contractes i wiring de workflow comprovats sobre SHA publicats; persistència fiscal existent preservada. **Proves executades en aquesta iteració:** només gate sintètic PHP 8.4.24 (negatiu i positiu) i lint del contracte. **NO EXECUTAT sobre el HEAD complet de #946:** suite `php sif/tests/run-uc047-offline.php`, proves noves de journal, integració MySQL8/FK/collation/locks/dues sessions, release builder PAY, HTTP REGAL, Redsys banc/worker real, SMTP/AEAT, DEV/PRE/PROD. Les proves MySQL i entorn s'han ajornat expressament; no s'han fabricat resultats. GitHub Actions té antecedents de jobs amb zero passos i no acredita cap PASS funcional.

**Codi propi de la branca:** preparat i consolidat al tall, subjecte a execució de la suite completa i revisió del PR. **UC global:** NO-GO mentre no es compongui el front #976 i no hi hagi evidència d'entorn. Cap merge, DDL, FTP, deploy, canvi de grants, flags o cron.

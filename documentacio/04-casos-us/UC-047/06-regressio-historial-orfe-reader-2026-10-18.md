> **REVALIDACIÓ POSTERIOR · 18/10/2026 · SUPERADA PARCIALMENT la fotografia vermella d'aquest dossier.**
>
> La **correcció de producció candidat** s'ha publicat directament a la PR propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946): lector `web/inc/SifLegacySummaryReader.php@c975d17abf2205d75d5fcdb107ee0e1c6042af19`, commit `1e67e7cb6531d14fda92c3067dc236b3392d9161`. Si manca state, consulta history parametritzada; history present → 409, absent → fallback històric, consulta fallida → 503. La prova de quatre casos (`@5ff059adf2aba2fd86db6b695000fe21392ac781`) s'ha incorporat a #946, al runner offline i al lint CI; PHP 8.4.24 local **4 PASS/0 FAIL**, `php -l` PASS. Continua sense verificació integrada d'entorn.
>
> Aquesta PR dependent **#1169** aporta ara la **regressió ampliada de 18 casos** (`sif/tests/Contract/uc047-web-orphan-history-no-db.php@224330bbb1903ec4ad58f1ee523a016ad0f612ff`, commit `1ef91697c3f58e06383f5ca98c544d8404a792a8`), **PHP 8.4.24 executat: 18 PASS/0 FAIL, exit 0 i lint PASS** sobre el lector #946 `@c975d17a` i el test exacte (amb SHA Git contrastat). Aquest PASS pertany al conjunt focalitzat dependent, no a la suite completa #946/CI ni a MySQL real. El test nou comprova fonts REGAL/INSCRIPCIO, consulta indexable amb bind si, vuit modes de fallada mysqli history, filtratge de diagnòstics, fila actual vàlida i rebuig d'entrada invàlida.
>
> El SQL no aplicat `web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql@d6829e0d40061e2099f32c4a3916f30fa8f7fbea` prepara l'índex `idx_sif_summary_history_source`; verificar compatibilitat de hash/DDL i esquemes abans d'aplicar. **Cap merge, deploy, FTP, DDL ni flags. UC-047 encara NO-GO per #976, main divergent, permisos i E2E.** Les afirmacions històriques inferiors de «lector no corregit» i «1 PASS/3 FAIL» descriuen **només el blob anterior `782bc2a5`**, i queden **SUPERADES PER** aquesta revalidació, no eliminades.

---

# UC-047 — Regressió WEB: historial orfe i fallback REGAL (18/10/2026)

**Estat:** defecte reproduït; prova funcional independent i documentació en branca apilada sobre #946. Correcció del lector a la PR propietària **#946**; no implementar-la aquí. **NO-GO** d'integració/desplegament.

## Fonts fixades i governança

- Main consultat: SHA f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc, tree ccb199dd1165840ea8a38c31f3a4f5104f2f7e72.
- [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946): HEAD 4589e021641576d710a5b25eec31c3f5fb977b74, DRAFT; respecte del main consultat, 1 commit endavant, 0 enrere, 33 paths afegits i 16 modificats. Aquesta revalidació temporal **SUPERa només la fotografia antiga** de [UC047/03](03-estat-vigent-versionat-2026-10-16.md) que deia que la candidata estava centenars de commits enrere.
- Lector de #946: web/inc/SifLegacySummaryReader.php, blob Git 782bc2a5c16d9f93f771f110b473761b8c696b81 (absent a main).
- Consumidor de #946: web/PagamentRegalAutomatic.php@0e67a07e62a14f30c20ce821659d7745b1750aa7; main@b26cc6c77ef84b84237143b37962cd4a69404e9b.
- Contrastos, no promocions: original/web/PagamentRegalAutomatic.php@5b2ffd781ba946ac94cf0c0fa5fc7976474a4c61; codi-drive/web-actual/PagamentRegalAutomatic.php@d216f1cf1c4dfb912d9d4205e42305836c6ce193; codi-drive/pay-prisma-cat-canvis-verifactu/PagamentRegalAutomatic.php@edd9cdda901956ed334284f8d9ed0035cde06506 (notes SIF PAID i URL legacy no són la regla actual).
- Governança contrastada: AGENTS.md, registre-decisions, PROTOCOL-DECISIONS-2026-10-11, README general/SIF/WEB, dossiers UC047/00..05. Regla **DEC-UC047-STATE-2026-10-16-01**, acordada i versionada a #946, **encara no main**: estat SIF més recent, revisió operativa creixent, història i reintents sense regressió. Continua vigent la indicació **SUPERADA PER** que substitueix la proposta UC047-STATE-01. No s'aprova cap decisió nova.

## UC047-WEB-HISTORY-ORPHAN-01 · defecte

Entrada: amb el cutover REGAL autoritzat, existeix un FACT_REL històric positiu a WEB.regal, l'historial estructurat WEB conté una observació REFUNDED/PARTIALLY_REFUNDED, però falta la fila actual sif_legacy_summary_state per a la mateixa font.

Recorregut inspeccionat: web/PagamentRegalAutomatic.php → SifLegacySummaryReader::read() → SELECT actual per SOURCE_TYPE i SOURCE_ID → zero files → retorna null **sense mirar sif_legacy_summary_history** → PagamentRegal::estaPagat() torna al FACT_REL llegat i pot presentar un regal retornat com a pagat. L'escriptor canònic de #946, VersionedLegacySummaryRepository::apply()@1a4b0b8353eac76585876b01c1b5aaac6f7c7ba1, ja rebutja una fila actual perduda quan té història. El lector no preserva aquest invariant.

**Contracte a implementar només a #946:**
1. Davant zero files d'estat, consulta vinculada de només lectura a history per SOURCE_TYPE/SOURCE_ID.
2. Història existent sense estat actual ⇒ 409/conflicte (no FACT_REL).
3. Sense cap història i consulta correcta ⇒ null i fallback històric legítim.
4. Error en lectura d'història ⇒ 503 sanititzat, no fallback.
5. Cap emissió/cobrament addicional, escriptura fiscal, canvi d'estat acadèmic ni grant al lector.

La consulta d'història és per font i no inventa identitat econòmica; verificar a MySQL que respon el mateix esquema WEB. No canviar ni el cutover ni les rutes WEB/PAY.

## Prova afegida; resultat efectivament executat

- Nou fitxer exclusiu: **sif/tests/Contract/uc047-web-orphan-history-no-db.php**; simulació estrictament read-only de mysqli_stmt amb propietat num_rows, sense BD, credencials ni flags.
- PHP 8.4.24 local: lint del test **PASS**, lint dels bytes exactes del lector #946 **PASS**, SHA del blob contrastat **PASS**.
- Amb el lector literal de #946: **exit 1 · 1 PASS / 3 FAIL** (estat mai projectat, PASS; història REFUNDED òrfena, FAIL; inspecció d'història obligatòria, FAIL; història inaccessible sense retorn a FACT_REL, FAIL).
- Control de sensibilitat amb *patch local descartat* sobre còpia temporal del lector (consulta d'història després de zero estat): **4 PASS / 0 FAIL, exit 0**; aquest resultat NO acredita la PR de GitHub. Còpia del lector restaurada byte a byte.
- **NO EXECUTAT:** tota la suite agregada del HEAD #946, proves reals MySQL/HTTP, Redsys/SMTP, concurrència, DEV/PRE/PROD i dades reals. Els jobs UC047 d'[Actions 39087245459](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39087245459) són failure amb zero passos; no confondre amb un FAIL PHP executat.

Regressió deliberadament vermella i PR DRAFT apilada: passarà només després que #946 corregeixi el lector i reexecuti les seves suites.

## Matriu de consolidació i dependències

| Fitxer/lot necessari | Classificació actual | Acció/propietat |
| --- | --- | --- |
| LegacySummaryProjectionJournal, LegacySummaryRevisionRepository, VersionedLegacySummaryRepository (sif/src/Repository/) | Pendent de promoció: nous a #946, absents main | Preservar #946 |
| LegacySummaryRecoveryService, LegacySyncPostCommitVerifier (sif/src/Service/) | Pendent de promoció: nous a #946 | Preservar #946 |
| Uc047LegacyWebWriterConnection (sif/src/Database/) | Pendent de promoció: nou a #946 | #946, mínims privilegis opt-in |
| recover-legacy-summary, refresh-legacy-summaries (sif/scripts/) | Pendent de promoció: nous a #946 | #946; inspecció per defecte |
| web/inc/SifLegacySummaryReader.php | Pendent de promoció **amb defecte reproduït** | Corregir a #946, sense duplicar aquí |
| web/PagamentRegalAutomatic.php | Adaptat en #946 preservant URLs PAY i cutover main | No restaurar codi-drive |
| LegacySyncRepository, LegacySyncService, RedsysLegacySyncingProcessor | Adaptats en #946 sobre versions existents main | Conservar guards/transaccions |
| 8 CLI process-manual/process-redsys CURS/PACK/GRUP/REGAL | Adaptats en #946 sobre versions main | No duplicar productors fiscals |
| 3 migracions UC047 (SIF journal/revision, WEB state/history) | Preparades en #946, absents main, cap DDL aplicat | Autorització futura separada |
| .github/workflows/uc047-offline.yml, runners i dobles no-DB de #946 | Preparats en branca, absents a main | Reexecutar amb font exacta |
| Dossiers UC047/00..05, DEC-UC047-STATE i registre-decisions | Documentats/adaptats només a #946 | Conservar història i SUPERADA PER |
| sif/config/pay-domain-deployment.json | Ja a main; compartit amb #976; manca declarar dependències UC047 | **No editar**, propietari #976 |
| sif/scripts/process-redsys-callback-queue.php | Worker a main i modificació concurrent en #976 | **No editar**, propietari #976 |
| Aquest test + aquesta addenda | Nous d'aquest lot, apilats sobre #946 | Sense fitxers comercials competidors |
| original/ i codi-drive/ | Referències històriques o substituïdes en runtime | Intactes, no copiar com a release |

**Dependències de release confirmades:** manifest main@2baaa37e0c4ff285035df63fb8f01d74091ce966 i #976@cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7 manquen **8 paths SIF + web/inc/SifLegacySummaryReader.php**; el test de manifest preparat en #946 no s'ha executat complet aquí. Bootstrap Redsys #976@sif/scripts/process-redsys-callback-queue.php@8d05b39845751d936058ed3b21fbce33f5613c08 manté lector WEB però encara no injecta el sisè writer de resum que accepta RedsysLegacySyncingProcessor #946. Les projeccions monetàries CURS/PACK/GRUP tenen propietaris diferenciats i no poden usar un compte amb permisos de lectura.

**GO pendent:** correcció de #946, suite completa sobre HEAD real, manifest/cablejat coordinats amb #976, permisos mínims, migracions només amb autorització, MySQL InnoDB de dues sessions, revisions/locks, error 409/503, E2E REGAL/worker, prova HTTP amb ConnexioBBDDSTMT i validació DEV/PRE. [Seguiment #1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142). Cap merge, deploy, FTP, flag, cron, DDL ni dades reals.

**Estat global UC047: NO ACABAT / NO-GO.** Una regressió publicada no equival a correcció productiva ni a deploy.


## Addenda de revalidació de main posterior a la publicació d'aquest lot (18/10/2026)

El repositori ha avançat **mentre aquesta auditoria s'executava**. Segona fotografia llegida: **main@1c505ade36545099fe0d16251016ed2ef7b9fa7f**, 19 commits per davant del tall inicial f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc. La comparació **main nou ↔ #946@4589e021641576d710a5b25eec31c3f5fb977b74** és ara **diverged (19 commits main no presents a #946, 1 commit propi #946)**. Aquesta constatació **SUPERa NOMÉS** la frase temporal anterior de «1 endavant / 0 enrere» per a qualsevol decisió futura d'integració. La PR #946 segueix oberta DRAFT, no fusionada; no hem fet cap rebase/merge.

Els nous canvis main toquen entre altres **00-control/01-governanca/registre-decisions.md**, que #946 també modifica; cal reconciliar el contingut del registre abans d'una integració autoritzada, sense eliminar decisions concurrentment integrades. Main també ha actualitzat **sif/config/pay-domain-deployment.json**: blob actual **cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7** (coincideix amb el blob inspeccionat a #976). El manifest actual main continua sense els **vuit** paths SIF UC047 ni **inc/SifLegacySummaryReader.php** WEB. Per tant el bloqueig de release **continua**, però el SHA de manifest main 2baaa37e... de la primera fotografia ja no és el vigent de main.

La nova prova de regressió i el seu diagnòstic sobre el lector #946 segueixen vàlids: main nou encara **no conté** web/inc/SifLegacySummaryReader.php; el blob i HEAD propietari examinats no han canviat. L'encaix amb #976 i la reconciliació de registre de decisions són **pendents independents**, no una autorització de merge. El front d'aquest lot només ha actualitzat la seva addenda; cap ruta propietària ni històrica ha estat editada.


## Annex: inventari individual dels 49 paths propietaris de #946

La classificació és **relativa a main@f35fe72b**. «Nou/pendent de promoció» indica que el path no existia a main; «adaptat/present a main en versió prèvia» indica que el path ja existia i #946 en modifica el contingut. **Cap fila implica merge ni desplegament.** Les diferències respecte de l'origen no són defectes per si soles. Els 49 paths continuen sota propietat #946 i aquesta PR no els modifica.

| Path canònic | Estat del fitxer | Acció d'aquest lot |
| --- | --- | --- |
| .github/workflows/uc047-offline.yml | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| 00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| 00-control/01-governanca/registre-decisions.md | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| documentacio/04-casos-us/UC-047/00-auditoria-postcommit-2026-10-16.md | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| documentacio/04-casos-us/UC-047/01-reauditoria-main-cli-2026-10-16.md | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| documentacio/04-casos-us/UC-047/02-journal-i-recuperacio-2026-10-16.md | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| documentacio/04-casos-us/UC-047/03-estat-vigent-versionat-2026-10-16.md | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| documentacio/04-casos-us/UC-047/04-sequencia-postcommit-i-errors-2026-10-18.md | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| documentacio/04-casos-us/UC-047/05-frontera-credencials-escriptura-web-2026-10-18.md | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| documentacio/04-casos-us/UC-047/README.md | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/scripts/process-manual-course.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/scripts/process-manual-gift.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/scripts/process-manual-group.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/scripts/process-manual-pack.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/scripts/process-redsys-course.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/scripts/process-redsys-gift.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/scripts/process-redsys-group.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/scripts/process-redsys-pack.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/scripts/recover-legacy-summary.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/scripts/refresh-legacy-summaries.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/src/Database/Uc047LegacyWebWriterConnection.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/src/Repository/LegacySummaryProjectionJournal.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/src/Repository/LegacySummaryRevisionRepository.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/src/Repository/LegacySyncRepository.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/src/Repository/VersionedLegacySummaryRepository.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/src/Service/LegacySummaryRecoveryService.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/src/Service/LegacySyncPostCommitVerifier.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/src/Service/LegacySyncService.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/src/Service/RedsysLegacySyncingProcessor.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/tests/Contract/uc047-cli-projection-contract.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/Contract/uc047-release-manifest-contract.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/Contract/uc047-web-writer-credentials-no-db.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/Integration/GiftLegacySyncProjectionTest.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/tests/Integration/RedsysLegacySyncingProcessorTest.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/tests/Support/Uc047JournalPdo.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/Support/Uc047WebPdo.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/Unit/RedsysLegacySyncingProcessorCourseTest.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| sif/tests/run-uc047-focused-no-db.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/run-uc047-offline.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/run-uc047-postcommit-no-db.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/run-uc047-recovery-no-db.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/run-uc047-strict-reader-no-db.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/run-uc047-versioned-no-db.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| sif/tests/run-uc047-web-reader-no-db.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| web/PagamentRegalAutomatic.php | Adaptat en #946 · versió anterior a main | No editar; mantenir #946 |
| web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql | Nou en #946 · pendent de promoció | No editar; mantenir #946 |
| web/inc/SifLegacySummaryReader.php | Nou en #946 · pendent de promoció | No editar; mantenir #946 |

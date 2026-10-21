# UC-047 — Tall final de codi propietari de la branca (21/10/2026)

**Límit del lliurament:** implementació pròpia de UC-047 preparada dins la [PR #946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), sense competència amb els fitxers de [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976). **No és UC completada globalment:** els gates de composició del worker/manifest i les proves reals d'entorn continuen NO-GO. Ni merge ni desplegament estan autoritzats.

## 1. SHA, abast i procedència fixats

- `main` consultat en la darrera reconciliació: **`bf492db536817dd200d075a8308df656cd75fb84`**. El tall anterior `c9b69d6da6f746131402725da030fc81cc83a681` va ser SUPERAT temporalment per `63f92dfe...` i després per aquesta base; l'històric es conserva als dossiers 12–14.
- Commit de reconstrucció de la candidata: **`b393cb3b5ed760b399e05a7973c7678843b9597d`**, *pare únic* el main fixat. Comparació Git en aquest tall: **1 ahead / 0 behind, 70 fitxers (54 nous i 16 modificats)**. La resta dels fitxers i avenços de PACK/UC088 a main queden conservats.
- HEAD anterior preservat a `archive/uc047-final-pre-main-20261021-98cffc02` amb origen `98cffc02d9e563d163e8d9c591e545cd7c95c01f`. Cap commit de merge a main; la PR continua DRAFT.
- Governança llegida: `AGENTS.md`, protocol `DEC-GOV-2026-10-11-01`, registre i `DEC-UC047-STATE-2026-10-16-01`. La decisió està **ACORDADA però només versionada a #946**. Registre de la candidata preserva les decisions de main (inclosa `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT`) i incorpora DEC-UC047 una vegada. La proposta `UC047-STATE-01` continua **SUPERADA PER** aquesta decisió; no es canvia política fiscal.

## 2. Recorregut cobert pel codi propi

Els productors CURS/PACK/GRUP/REGAL obtenen resultat fiscal i pagament confirmats al SIF. Després del commit, la projecció WEB passa pels guards del processador, pels serveis monetaris dels fronts respectius i pel resum UC-047 amb connexió específica. El servei rellegeix la factura i les fonts SIF, captura revisió operativa monotònica, crea intent durable al journal, projecta estat i història a WEB dins la seva transacció i torna a verificar fonts/pagament SIF abans de confirmar el checkpoint. La recuperació i el refresc privat no tornen a emetre factura ni a cobrar.

La branca ja inclou les correccions dels dossiers previs: lector WEB amb protecció d'història òrfena; `PROJECTION_KEY` concordant entre estat i història; connexions SIF/WEB i writer comercial separats; `VERIFIED` condicionat a postcondicions del journal; i guards de `beginAttempt`, `reopen`, `supersede` amb rollback si l'UPDATE silenciós no produeix el canvi declarat.

**Darrera versió pròpia del journal:** `sif/src/Repository/LegacySummaryProjectionJournal.php@05da80138930fd19739d740c93e3950e66296ede`. Test del journal `sif/tests/Contract/uc047-journal-checkpoint-postconditions-no-db.php@ff4febf5cf0ca644664d5b3f1e3cf3a31d4aae94`. Continuen en el runner offline, sense resultat d'execució complet nou.

## 3. Contrats de release i proves

Hi ha dos gates independents que **han de continuar fallant** fins a integrar #976, encara que el codi propi #946 estigui preparat:

1. `php sif/tests/Contract/uc047-release-manifest-contract.php`: actualment falten **8 rutes SIF i el lector WEB** al manifest propietari.
2. `php sif/tests/Contract/uc047-worker-release-composition-no-db.php`: exigeix sisè PDO writer al constructor real, lector separat, opt-in explícit i obertura de `Uc047LegacyWebWriterConnection`. El test **no inclou ni executa el worker**.

La prova executable del segon gate es va efectuar **amb PHP 8.4.24 sobre el blob Git exacte `99fa2bf6345a59fea495cc497dee01720cccec6f`**: `php -l` **PASS**; fixture negativa de constructor actual de cinc arguments **1 PASS / 4 FAIL, exit 1 esperat**; fixture de composició sintètica de sis arguments **5 PASS / 0 FAIL, exit 0**. El test no acredita el worker real ni la configuració efectiva.

[Resultats estructurats i SHAs](../../05-proves-i-evidencies/UC-047/2026-10-21-final-owner-code-snapshot.json), [prova concreta de gate](../../05-proves-i-evidencies/UC-047/2026-10-21-worker-release-composition-synthetic.json) i [revisió estàtica del journal](../../05-proves-i-evidencies/UC-047/2026-10-21-journal-transition-static.json).

**CI** del commit de reconciliació `b393cb3`: run [39569163421](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39569163421), jobs `uc047-offline` i `uc047-release` consten en failure **amb zero passos executats**. Això és **NO EXECUTAT** a efectes de PHP; no és cap FAIL funcional atribuïble al nou codi.

**NO EXECUTAT** en el checkout actual: `php sif/tests/run-uc047-offline.php`, contracte extens de journal, tests d'integració físics MySQL8/GET_LOCK/dues sessions, builder release PAY, HTTP REGAL amb `mysqli` real, worker Redsys, proves de permisos, SMTP/AEAT i DEV/PRE/PROD. La validació d'entorn s'ha ajornat expressament: no s'ha activat ni executat cap operació física.

## 4. Traspàs necessari a #976 (sense implementació competidora)

**Fitxers propietaris externs:** `sif/config/pay-domain-deployment.json` i `sif/scripts/process-redsys-callback-queue.php`. A la branca #976 revisada, el manifest encara omet les vuit rutes SIF i `web/inc/SifLegacySummaryReader.php`; el worker instancia `RedsysLegacySyncingProcessor` amb cinc arguments i utilitza `$legacyDb` lector sense el writer UC047 independent.

L'encàrrec per #976 és compondre les fonts de #946 abans d'afegir-les al manifest, conservar les entrades dels altres fronts, construir el writer resum amb `Uc047LegacyWebWriterConnection::open($config, $legacyDb)` **només sota l'opt-in autoritzat** i injectar-lo en el sisè argument. Cal coordinar, separadament, els writers de camps econòmics dels projectors monetaris CURS/PACK/GRUP; **cap** lector `SIF_LEGACY_DB_*` pot rebre privilegis d'escriptura genèrics, i el writer UC047 no modifica fons.

Quan el propietari hagi compost això, es poden executar els dos gates i la suite offline completa; després, amb autorització, verificar MySQL i E2E a TEST/PRE abans de decidir sobre release. No es pot declararar GO pel simple fet que un manifest llisti els fitxers.

## 5. Estat de lliurament

| Aspecte | Estat |
| --- | --- |
| Decisions i dossier vigents | DOCUMENTAT a #946, no a main |
| Codi propi UC047 | IMPLEMENTAT EN BRANCA reconciliada |
| Lint i gate de worker amb fixtures sintètiques | EXECUTAT, PASS delimitat |
| Regressió nova journal i suite offline completa | NO EXECUTAT al nou HEAD |
| Manifest i worker de #976 | DEPENDÈNCIA EXTERNA NO RESOLTA |
| Integració a main / migracions / desplegament | NO REALITZAT |

`original/` i `codi-drive/` romanen immutables. No hi ha hagut merge, FTP, DDL, migració, activació de flags, secrets, grants, cron ni cobraments reals. **Codi propi llest per revisió i execució de proves, UC-047 global NO-GO.**

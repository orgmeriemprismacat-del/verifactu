# UC-047 — Handoff del manifest i bootstrap des del front propietari #976 (22/10/2026)

**Objectiu acotat:** consolidar les dues dependències de UC-047 que són propietat de #976 / UC-016, preservant la resta del front GRUP. No s'ha fusionat ni desplegat cap PR. La implementació de journal, recuperació, writer i tests propis continua en #946.

## Referències reals

- main contrastat: `0f26c771c20e01863a66637d59e715ebeece1566`.
- PR #976 abans de la correcció: `867c5d09e0d1ef12c3e39253031fc77a03b7d461`.
- PR #946: `79f55d8ac799b1080cd99cf07c5e5b578a0a7984`.
- `sif/scripts/process-redsys-callback-queue.php`: blob inicial de main/#976 `8d05b39845751d936058ed3b21fbce33f5613c08`, ara `a1ab56536d77213cd7bc3166fe654bde308a43a5` (commit `7e1fdd5239983535052f4eced67a8ba782bff256`).
- `sif/config/pay-domain-deployment.json`: blob main `5472b4dcab7afdc9d0f47d026742b43758fb6b7d`, blob #976 inicial `cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`, ara `f7f67912220288f99adb3f79c7625156c2d8d073` (commit `13475930e9f1ecd85c1b0b28635c1c770834763e`).

## Correcció implementada dins #976, sense rival

1. **Connexió PAY→WEB amb fronteres separades.** Es manté `$legacyDb = ConnectionFactory::makeLegacy($config)` com a lector. S'afegeix `$summaryWriterDb = null`; només si `getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'`, es crida una única vegada `Uc047LegacyWebWriterConnection::open($config, $legacyDb)`. Es transmet aquest PDO com a **sisè argument** de `RedsysLegacySyncingProcessor`. L'únic class writer és propietat de #946 i ha de ser integrat abans d'activar el flag. No es dona permís d'escriptura al lector ni s'obren connexions/credencials noves a la versió amb flag OFF.
2. **Manifest reconstruït additivament sobre main actual:** els 963 sifFiles + 124 webFiles del manifest antic de #976 eren subconjunts dels **965 SIF + 127 WEB** de main, sense entrades exclusives de la branca. Es conserven les 965 SIF, les 127 WEB i les 676 webRuntimeFiles de main amb ordre i metadades invariants; s'hi declaren **8 rutes SIF UC047 + 1 WEB UC047**. El resultat són **973 SIF / 128 WEB / 676 WEB-runtime**, sense duplicats i sense eliminar els 2 SIF + 3 WEB incorporats posteriorment a main.

### Entrades obligatòries UC047

SIF:
- `src/Database/Uc047LegacyWebWriterConnection.php`
- `src/Repository/LegacySummaryProjectionJournal.php`
- `src/Repository/LegacySummaryRevisionRepository.php`
- `src/Repository/VersionedLegacySummaryRepository.php`
- `src/Service/LegacySummaryRecoveryService.php`
- `src/Service/LegacySyncPostCommitVerifier.php`
- `scripts/recover-legacy-summary.php`
- `scripts/refresh-legacy-summaries.php`

WEB: `inc/SifLegacySummaryReader.php`. `PagamentRegalAutomatic.php` ja existeix al manifest main. **Els fitxers nous pertanyen a #946**: la presència al manifest no els copia al front #976, no els incorpora a main i no prova un paquet desplegable si es fusiona #976 tot sol.

## Verificació i gates

**PASS — inspecció estàtica sobre GitHub**: guàrdia estricta de flag envolta `Uc047LegacyWebWriterConnection::open`, abans del constructor; s'inicialitza el writer a null; ús de lector separat i sisè argument; 1 sola crida d'open. JSON parsejat, cardinalitats, absència de duplicats i les 9 rutes requerides presents. Els tests canònics propietaris ja preparats a #946 són:
- `sif/tests/Contract/uc047-worker-release-composition-no-db.php` (5 comprovacions de construcció/opt-in).
- `sif/tests/Contract/uc047-release-manifest-contract.php` (8 SIF + lector WEB i pàgina històrica).
**NO EXECUTAT:** aquests dos tests PHP natius sobre checkout compost, php -l del worker exacte, MySQL, HMAC/HTTP, REGAL real, grants/config i builder PAY. Cap PASS històric d'altres SHA es trasllada al conjunt.

**Bloqueig real encara obert**: integrar el codi propi #946 i aquests dos fitxers propietaris #976 en una mateixa candidata; revalidar divergències sobre main abans de qualsevol merge; incloure addicions futures del manifest (p.ex. inspector #1020/#1221), no trepitjar-les. Mantenir `SIF_UC047_WEB_WRITE_ENABLED` **OFF** i credencials d'escriptura separades fins a autorització i proves d'entorn. Si una factura/cobrament és confirmat però la projecció falla, cal replay idempotent, no una segona alta SIF.

**Estat**: dependència de CODI del bootstrap i inventari **IMPLEMENTADA EN BRANCA PROPIETÀRIA #976**, codi general UC047 de #946 separat, combinació/validació d'entorn **PENDENTS**. No equival a UC047 integrada a main ni GO de release; sense merge, FTP, DDL, activació, secrets ni desplegament. Històric preservat.

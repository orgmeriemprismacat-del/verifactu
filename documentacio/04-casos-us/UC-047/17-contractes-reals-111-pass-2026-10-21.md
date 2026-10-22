# UC-047 — 111 assercions PHP reals de la candidata (21/10/2026)

**Estat:** set contractes UC047 executats amb PHP 8.4.24 en un checkout local acotat de **blobs Git exactes** de la PR [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946). **111 PASS / 0 FAIL, exit 0.** Aquesta prova no substitueix la suite extensiva ni valida MySQL/Redsys/WEB HTTP. No s'han executat transaccions de producció, DDL, merge, deploy, flags ni cron.

## Procedència exacta

La PR #946 és la propietària del resum postcommit SIF→WEB, lector WEB, històric, revisió, journal, recuperació i guards. El codi examinat no s'ha copiat de `original/` ni `codi-drive/`. S'han reconstruït **només** els fitxers necessaris per executar aquests set tests; s'han contrastat els bytes de cada font amb el SHA Git retornat pel connector abans d'executar-los. No s'ha clonat el repositori sencer (sense xarxa Git a l'executor local).

Runner nou: `sif/tests/run-uc047-contracts-no-db.php@127a7bc5dac26099363c7c10d0b3c69d69cafabe`, commit [4ea4c42a](https://github.com/orgmeriemprismacat-del/verifactu/commit/4ea4c42acbfa6c93a74bf729cf675243ca65b74f). Execució **`php sif/tests/run-uc047-contracts-no-db.php`**. El workflow `.github/workflows/uc047-offline.yml` fa lint d'aquest runner i el programa **abans** de la suite `run-uc047-offline.php`. Aquesta última no s'ha executat en el checkout acotat.

## Resultat executable (PHP 8.4.24)

| Fitxer executable | Blobs Git exactes | Assercions |
| --- | --- | ---: |
| `uc047-worker-release-mutations-no-db.php` | `0a2448ba6ef3a66f1739bc05b8cc27093f7db59d` | 11 |
| `uc047-worker-writer-preflight-no-db.php` | `0b3700cc9c25cede935bc08ce1350ded6389b9e8` | 17 |
| `uc047-journal-checkpoint-postconditions-no-db.php` | `ff4febf5cf0ca644664d5b3f1e3cf3a31d4aae94` | 18 |
| `uc047-projection-key-provenance-no-db.php` | `121a6789106b7254ea0e2d32e609b993d4b5f4a9` | 7 |
| `uc047-web-orphan-history-no-db.php` | `224330bbb1903ec4ad58f1ee523a016ad0f612ff` | 18 |
| `run-uc047-strict-reader-no-db.php` | `9f3bfd6d9d119fd0c919a0c460389b1c9753aea4` | 26 |
| `uc047-web-writer-credentials-no-db.php` | `6d8b0c54764b843c80db6d1df249e3973bbe1af2` | 14 |
| **Total** | **7 processos PHP** | **111 PASS / 0 FAIL** |

El runner ha finalitzat amb **exit 0**. S'han executat i comprovat amb `php -l` les fonts PHP incloses en aquest lot, entre altres `LegacySummaryProjectionJournal.php@05da80138930fd19739d740c93e3950e66296ede`, `RedsysLegacySyncingProcessor.php@dbf9ebbc0f7c61c29f5e8ef59df9cdd5fb7eb8ff`, `VersionedLegacySummaryRepository.php@bd890c23baffd27674f68167570d2d2edf26f890`, `SifLegacySummaryReader.php@c975d17abf2205d75d5fcdb107ee0e1c6042af19`, `Uc047LegacyWebWriterConnection.php@8a1e2a5554bcac191a899ec3f79ee94e29c8ed41` i els dobles de PDO, amb els seus hashes Git. Les sortides agregades s'han resumit sense ocultar les limitacions.

**SHA-256 de la sortida textual del runner (incloent el salt final):** `1b9fb9470869064e059ba8ccdb6b434da48b521737331708b9fd73cb99c745e5`. [Evidència JSON amb cada test, sha, runtime i limitacions](../../05-proves-i-evidencies/UC-047/2026-10-21-real-core-contracts-111-pass.json).

## Cobertura / resultats acreditats

- Composició de worker mitjançant onze mutants amb fonts **sintètiques**, sense iniciar Redsys; detecta flags incorrectes, writer no separat, manca d'inicialització, obertura sense opt-in i constructors duplicats.
- **Codi real de `RedsysLegacySyncingProcessor`**, cridat amb serveis/PDO simulats; fallada segura abans de canvis comercials i ordre monetari→resum→notificació per CURS, PACK, GRUP, shared i withdrawn.
- **Codi real del journal** amb PDO simulat: `finish()`, `beginAttempt()`, `reopen()` i `supersede()`, inclosos updates aparentment exitosos sense persistència, rollback i història d'esdeveniments.
- Procedència `PROJECTION_KEY` i revisions WEB a repositoris reals amb PDO simulat.
- Lector `mysqli_stmt` simulat: estat vigent, historial orfe, errors 409/503 sanititzats, sis estats de cobrament, criteri `PAID/OVERPAID`.
- Preflight de credencials del writer resum: mínims permisos separats, fail-closed d'entorn i habilitació, sense connexions físiques.

## Pendents reals i bloquejos d'integració

**NO EXECUTAT:** la suite offline **completa** `sif/tests/run-uc047-offline.php`, `run-uc047-versioned-no-db.php`, `run-uc047-postcommit-no-db.php`, `run-uc047-web-reader-no-db.php`, proves d'integració multi-servei, MySQL8/InnoDB/transaccions/GET_LOCK/dues sessions, permisos reals, HTTP REGAL, pagament Redsys E2E, SMTP/AEAT i DEV/PRE/PROD. Els 111 PASS són només els set executables enumerats; no s'extrapolen a aquests recorreguts.

**Dependència aliena #976:** el manifest `sif/config/pay-domain-deployment.json` encara necessita 8 dependències SIF UC047 i el lector `web/inc/SifLegacySummaryReader.php`; `sif/scripts/process-redsys-callback-queue.php` encara ha de passar el sisè PDO writer separadament de les credencials lectores. Fins a incorporar les fonts i executar els gates en el checkout conjunt, el paquet PAY és **NO-GO**. Els escriptors comercials de CURS/PACK/GRUP no poden reutilitzar el compte lector WEB ni el writer mínim de resum.

**Estats:** DOCUMENTAT i IMPLEMENTAT en #946 / **PROVAT FOCALMENT amb 111 PASS** / INTEGRACIÓ EN MAIN, VERIFICACIÓ D'ENTORN i DESPLEGAMENT **PENDENTS**. No s'ha fet merge, FTP, migracions, flags, cron, grants ni cap moviment fiscal.

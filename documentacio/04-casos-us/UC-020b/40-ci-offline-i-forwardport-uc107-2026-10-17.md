# UC-020b — CI offline i dependències de checkout UC-107 forward-portades (17/10/2026)

**Estat:** publicat exclusivament a la PR #973, en esborrany. Sense merge ni desplegament. **Baseline main del contrast:** 74d5f2ea64072ec1107b63f2e8102d63ad8cd1dc; decisions obligatòries AGENTS.md i DEC-GOV-2026-10-11-01.

## Dues divergències reals de dependències ja integrades a main

El writer d'inscripcions WEB i el camí provisional UC-020b utilitzen Uc107EnrollmentMutex. La branca #973 tenia un blob antic que enviava la clau d'identitat **normalitzada amb majúscules** al lookup SQL. La implementació ja integrada a main distingeix la clau de GET_LOCK (canònica i més àmplia) dels valors originals DNI/CURS/MES usats per comparar el registre existent sota collations sensibles a majúscules. Fer servir la clau canonicalitzada en la SELECT pot produir classificacions errònies de duplicat.

El canal compartit de confirmació també depèn d'Uc107ConfirmationTokenV2. La versió antiga de #973 acceptava un master key amb contingut només de blancs, de baixa entropia; main ja té la barrera que ho denega tant en emissió com en lectura, preservant exactament els bytes de claus llegades no buides.

**Promoció selectiva des de main, sense reimplementació competidora:**

| Fitxer | Blob anterior #973 | Blob exacte actual de main incorporat |
| --- | --- | --- |
| web/inc/Uc107EnrollmentMutex.php | 146fc9740fda721c278623a183ce2c4e87d4ff33 | **91ef62c3eff6df2da0b299e7148eef20066b2c7a** |
| web/inc/Uc107ConfirmationTokenV2.php | 0d5a10e46a992c3f704a15b125be42806b70ce77 | **f9afc141ca21cc07753d1721a58da12675d132f3** |
| web/tests/uc107_mutex_raw_lookup_offline_test.php | Absent a #973 | **aa377f401be2650031d920327dfc372b07e6a761**, copiat de main |
| web/tests/uc107_v2_master_key_blank_no_db_test.php | Absent a #973 | **5f6503b22c4ab783f8d2b1377d408e850affd8f8**, copiat de main |

S'han reproduït exactament els blobs de main i els bancs de regressió de la UC propietària. No s'ha obert una altra implementació del mutex, no s'han copiat altres fitxers UC-107 aliens a aquest recorregut ni es modifica original/codi-drive. **Revisió estàtica de SHA PASS**; els dos tests UC-107 nou importats **NO EXECUTATS en aquest banc local**, pendents de CI/checkout complet.

## Porta CI exacta del UC-020b

Fitxer nou a la PR: [workflow offline de UC-020b](../../../.github/workflows/uc020b-offline-no-db.yml), SHA blob **d6260c0cc484269a317a9169dfe1f5ec87958794**.

- GitHub Actions `pull_request` amb filtres de codi/doc UC-020b i de les dues dependències UC-107, més `workflow_dispatch` explícit.
- PHP 8.4, Node 22, permís GitHub mínim `contents: read`, checkout sense persistir credencials.
- Els flags WEB i SIF de descomptes documentals estan explícitament a **0**, `SIF_ENV=test`, sense credencials ni connexió MySQL/SMTP/AEAT.
- Valida 16 fonts PHP, la suite **exactament de 34 runners únics** via `run-uc020b-offline-suite.php`, les dues regressions UC-107 recuperades i el nou runner de JS inline real de Secretaria. Node usa `vm` amb DOM/HTTP/PDF sintètics i SHA-256 via WebCrypto; no connecta amb proveïdors.
- Manca d'un runner, no-zero PHP/Node o duplicats de registre fan fallar la CI, mai un salt silenciós.

**Execució comprovada localment, distingida de CI:** 22/22 Node PASS, quatre repeticions, Node 22.16.0, runner blob **8bf2de8324207f33136bfd91ce298074ad77dd78**, JavaScript literal de la pàgina blob **28c47bb0f0fd2f0ef05250b262e0b5d04866375e** (9.749 caràcters; FNV-1a32 200581ec), `node --check` PASS. Reexecució addicional disponible de l'antic paquet de quatre fitxers de schema del 17/10: 33 FakePDO + 10 CLI PASS i quatre lints, **no sobre els blobs més recents de schema**, per això no es confon amb una validació de tota la PR.

**NO EXECUTAT / NO ACREDITAT:** resultat d'una execució GitHub Actions d'aquest workflow al HEAD actual, suite global 34 sobre checkout complet, els dos runners UC-107 en aquest banc, MySQL real, cursa/collation real, sessió d'Intranet, HTTP/HMAC, Redsys, SMTP, AEAT, PDF, PRE/PROD i E2E. Incidència de runners GitHub #235 coneguda; no atribuir un eventual job que no comença a un error PHP sense logs.

## Pendents legítims

- Adaptadors SIF/UC-116 #958/#972 i barrera de cobrament #996 no fusionats; cap duplicació dins d'aquesta PR.
- Motor físic real de web_dev/InnoDB, índexs, configuració i grants per confirmar, **sense executar DDL aquí**.
- Decisions explícites de proves documentals 5–8, política de retenció, rol/grant per expedient, combinacions comercials i textos fiscals/rectificacions pendents de validació.
- Conciliar la PR històrica #973 amb main abans de cap proposta de merge, amb les proves ajornades i autorització separades.

**Conclusió:** dependències canòniques de main físicament disponibles a la branca i porta offline CI versionada, però UC-020b continua **PARCIAL / NO-GO**. Cap merge, FTP, deploy, migració o activació.

**Revalidació del checkout de la CI:** amb #973 en conflicte amb main, el workflow usa explicitament la referència de **head SHA de la PR** i no `refs/pull/973/merge`. Això no fa cap merge, no executa entorns ni garanteix un PASS fins que Actions executi els jobs.

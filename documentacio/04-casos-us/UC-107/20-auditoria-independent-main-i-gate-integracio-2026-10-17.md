# UC-107/20 · Auditoria independent de main i control de consolidació entre fronts

## Estat vigent després de les integracions autoritzades · 17/10/2026

**SUPERADA PER AQUEST TALL POSTMERGE** la fotografia inicial de les PR #1054, #1055 i #1056 com a obertes, en draft o pendents de promoció en les taules i la conclusió històriques que segueixen a continuació. Es conserven per traçabilitat de l'auditoria original, **no són l'estat vigent**.

| PR | Estat verificat a GitHub | Merge commit integrat a main |
| --- | --- | --- |
| [#1055](https://github.com/orgmeriemprismacat-del/verifactu/pull/1055) · comprovació InnoDB del binding Moodle | **MERGED** | `ddb0ec986ef6454883b0a17df6dc211b146ba8b5` |
| [#1054](https://github.com/orgmeriemprismacat-del/verifactu/pull/1054) · shell Moodle, sessió i botó V2 | **MERGED** | `144ca013190ee80222461b051d64a0a5ffa791b0` |
| [#1056](https://github.com/orgmeriemprismacat-del/verifactu/pull/1056) · rebut exacte, ACK de lot, allocator i diagnòstics | **MERGED** | `703b89f3e9ff881301d9ca200a4fca9b5d018b78` |

**Comprovació estàtica postmerge:** contra el commit immòbil `main@09a8c61fcd9bff68048b4985b9b0c44ec259a664`, lectura directa dels 15 fitxers canònics implicats i dels 17 conjunts de marcadors del control: **17/17 STATIC_MATCH; 0 absències observades**. És inspecció de fonts GitHub, **no** prova funcional, ni execució nativa del guard contra un checkout ni aprovació del desplegament. Les tres PR canòniques ja són a `main`. El guard proposat per #1080 encara és EN BRANCA fins a fusió i revisió final del HEAD.

**Evolució del significat del control:** els cinc marcadors abans etiquetats `OWNER_NOT_INTEGRATED` passen a `DEPENDENCY_REGRESSION` si algun desapareix o divergeix després de la integració; `SOURCE_UNAVAILABLE` assenyala lectura impossible sense atribuir una regressió falsa al propietari; `STATIC_FAIL` detecta divergència en els 12 invariants de base. El camp `owner_pr` és traça històrica, no declaració d'una PR oberta. La prova sintètica associada cobreix aquests casos.

**Pendent d'entorn i decisió operativa:** no s'han aplicat les migracions UC106/UC107 ni verificat InnoDB/índexs i grants físics, vinculacions Moodle `VERIFIED` reals, cap secret/configuració, flags, HTTP, correu, cobrament ni E2E. `UC107-FIN-01..17` continua expressament ajornat. **UC107: codi dels tres fronts integrat; validació d'entorn pendent; NO-GO per desplegament.** Cap merge de codi equival a activació de funcionalitat ni al tancament complet del cas d'ús.

---

**Tall:** 17/10/2026. **Main consultat:** `489c2bcff4a1dae1b95c369c171e817f199a1142`. **AGENTS.md:** blob `8ece6077a291e927a528219a3fc70a4564fadaef`. **Tipus de canvi d'aquest lot:** únicament dos nous controls de `scripts/audit/` i aquest dossier; cap escriptor acadèmic, document personal o configuració operativa modificats. No és una revalidació automàtica de tots els precedents.

## Decisions vigents i estat de les PR

Consultar `00-control/01-governanca/registre-decisions.md`, el protocol `PROTOCOL-DECISIONS-2026-10-11.md`, `DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01`, `DEC-UC107-CONFIRMATION-V2-2026-10-16-02` i `DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03`. Dependència acadèmica contrastada: `documentacio/04-casos-us/UC-106/README.md` i la migració de vinculació Moodle del mateix recorregut. **Cap decisió funcional/fiscal nova** en aquest canvi.

Regla ratificada: només és duplicat acadèmic la coincidència de **DNI + CURS + ANY + MES** amb `INSC CURS IN ('0','1')`, encara que el pagament sigui pendent. Els estats D/M no compleixen *aquest* predicat. El correu, la sessió Moodle i un IDPAG compartit no són identificadors suficients d'una persona o matrícula. Un PAY bearer V2 és AEAD autenticat per àmbit COURSE/TALLER, i **V1 CBC no pot entrar al lector V2**. La recuperació legítima no crea nova matrícula, IDPAG, SMTP, cobrament ni factura.

| PR | Estat comprovat | SHA |
| --- | --- | --- |
| #937 mutex i comprovació privada | MERGED | `3f0a7c7daca4612bd8aa94e808e7a4540bd28287` |
| #1008 escriptors i rebuts atòmics | MERGED | `1253b53091fbee6b62f107f80cffe83199d0d39b` |
| #1011 lector/confirmació V2 | MERGED | `d86dbe48e24dc3156296b071f99cc0354ad4f418` |
| #1024 journal/STARTED i fail-closed | MERGED | `d457be972dbef5c3a3f210e652a7c494d8e2f3ca` |
| #1034 recuperació V2 PORTAL/SECRETARIA | MERGED | `fe615c8e48d8fb01352ee9b7fc538d5fca6fec58` |
| #1047 connexió mysqli compartida PACK/GRUP | MERGED | `f7a85d919c9f53d51771c89d99b6684b4ed0d483` |
| #1053 vinculació Moodle estable | MERGED | `04f2d65dadc08b91f0449bb32157fe5e251b5dd2` |
| #1054 portal/visibilitat comprovant | **OPEN/DRAFT**, NO MERGED | head `3d4524a0cba67e6150da98678009b33afee7b142` |
| #1055 preflight InnoDB binding Moodle | **OPEN/DRAFT**, NO MERGED | head `965528fdba8d173aeb7534f6a59177fabbc9387f` |
| #1056 rebut exacte, ACK batch, diagnòstic | **OPEN/DRAFT**, NO MERGED | head `03de92bfe595c43ddd23b5953c2ac8e0937f6e8d` |

#990 i #1007 són CLOSED/NOT MERGED: no tornar-les a copiar per sobre de main. Les notes històriques «candidat/no integrat» relatives a #937/#1008/#1011/#1024/#1034/#1047/#1053 queden **SUPERADES PER aquestes fusions verificades**. També queda **SUPERADA PARCIALMENT PER #1053** l'equació `WEB.USUARI === Moodle.username` com a regla de titularitat: ara és obligatori binding `VERIFIED` d'origen/ID Moodle estable amb snapshots WEB. Això NO supera els tres pendents propietaris esmentats ni verifica cap compte real.

## Recorregut real, errors i recuperació

**CURS/USOC/TALLER.** Formularis i JS canònics preparen `requestToken` aleatori de navegador lligat a canal+payload. `web/ajax/enviarInscripcio.php`, `enviarInscripcioAfiliat.php` i `enviarInscripcioTaller.php` prenen GET_LOCK acadèmic WEB i rellegeixen la matrícula `0/1` sota lock; `Uc107EnrollmentReceipt::begin` només torna el token d'un replay original acreditat. Alta nova: controls comercials/autorització → claim durable STARTED → journal operacional UC106 → reserva persistent IDPAG → checkpoints i SMTP segons el producte → INSERT acadèmic i instantànies → rebuts V2 dins transacció → COMMIT → reconeixement persistència i unlock. Si el lock, la BD, el journal o la comprovació fallen, **cap segona alta**; després de reservar IDPAG, intentar SMTP, caure la connexió o dubtar del COMMIT, **revisió/reconciliació**, mai reintent automàtic ni segona factura per UC107.

**PACK/GRUP.** El producte reconcilia primer el seu journal de request, pren els locks acadèmics ordenats de tots els participants en el *mateix mysqli*, reclama tots els rebuts STARTED de manera atòmica, reserva una sola IDPAG compartida, processa notificacions pròpies i grava totes les matrícules/rebuts en una sola transacció de producte. Després del COMMIT confirma l'ACK sota lock. `Uc107EnrollmentConnectionBoundStore::assertSameConnection` de #1047 està integrat. **Buit verificat a main:** les funcions `complete/completeComponent` no exigeixen el match exacte d'ID_INSC + IDPAG per al mateix DNI/CURS/ANY/MES; `confirmPersisted` del lot no exigeix ID únics ni últim ID real. **Propietari #1056**; no duplicar la correcció en aquest lot. L'IDPAG compartida per membres legítims no és duplicat.

**Recuperació V2.** Alumne autenticat al campus → `intranet-alumne/pagaments-cursos.php` i `js/course-confirmation.js` → POST `ajax/cursos/obtenirUrlConfirmacio.php` amb sessió/sesskey, preflight del binding acreditat → client privat WEB signa canal, origen i ID Moodle estable via HMAC → `web/ajax/uc107ConfirmationRecoveryInternal.php` revalida host HTTPS, flag, temps, nonce, MAC → `Uc107ConfirmationRecovery::forStudent` rellegeix el binding VERIFIED no revocat, snapshots de matrícula/IDPAG i l'alta 0/1 sota bloqueig → emet URL PAY amb fragment V2 i audita dins COMMIT. Alternativament Secretaria utilitza `intranet/confirmacio-matricula.php` amb sessió, rols, CSRF, verificació humana i referència de cas; el broker i l'emissor conserven el seu canal propi. **No hi ha fallback** per DNI, email o username. Errors HMAC, rol, verificació, snapshot, binding absent/revocat, IDPAG compartida, taules/motor o COMMIT incert: cap URL de comprovant i revisió/Secretaria. La recuperació NO reserva IDPAG, NO envia correus, NO contacta Redsys/AEAT.

**Entrades retirades o separades.** `web/ajax/inscripcioDuplicada.php` és 410 deliberat: cap oracle públic de pertinença per DNI. `web/ajax/enviarInscripcioBescanvia.php` encara conté escriptura llegat potencial, però UC-017/018 REGAL/BESCANVIA està APARCADA/NO-GO a #837; no la «reparar» obrint un front competidor. UC-006 canvi de curs, UC-088 AMICS i UC-108 tastets no són automàticament integrats per la presència del mutex; `enviarInscripcioTastet.php` retorna 503 `UC108_BACKEND_NOT_RELEASED`. No restaurar paths retirats ni cap escriptura fiscal antiga.

## Comparació selectiva amb codi-drive i original

Blobs a `main@489c2bc` (SHA1 Git abreujat per llegibilitat). `—` = sense homòleg en aquests orígens. Que el codi canònic sigui diferent del llegat **no el fa incorrecte**.

| Ruta relativa a WEB | `web/` | `codi-drive/web-actual/` | `original/web/` | Estat/acció |
| --- | --- | --- | --- | --- |
| `ajax/enviarInscripcio.php` | `981782d94715` | `8bbb14c764ca` | `2c730d9193ff` | **Adaptat i ja consolidat**; conserva mutex, journal i V2 |
| `ajax/enviarInscripcioAfiliat.php` | `29e34c923eee` | `73ea0d64f81a` | `8e01366e0273` | **Adaptat i ja consolidat** amb via USOC |
| `ajax/enviarInscripcioTaller.php` | `95620e85a2af` | `3aed806a1080` | `efea58eb1bf6` | **Adaptat i ja consolidat** amb scope TALLER |
| `ajax/enviarInscripcioPack.php` | `2a9199efa57b` | `2984d114e02b` | `817cf52d1cbc` | **Adaptat**; reforç de rebut/ACK pendent #1056 |
| `ajax/inscripcioDuplicada.php` | `80b150b268ce` | `b023109f45ee` | `1fc459fbbf84` | **Substituït** per 410, no restaurar |
| `ajax/enviarInscripcioBescanvia.php` | `cc2ea689b5f5` | `cb2957b59f58` | `34c4a2bbd479` | **Pendent de determinar / APARCAT** UC-017/018 |
| `js1619773569/mostrarInscripcions.min.js` | `feb655868026` | `b425a4bf8b80` | `73368bf3e290` | **Adaptat i ja consolidat** amb capability V2 |
| `js1619773569/mostrarInscripcionsAfiliats.min.js` | `c19b4eda79c1` | `e8f6c2ebc8b` | `e8f6c2ebc8b` | **Adaptat** per USOC/V2 |
| `js1619773569/mostrarInscripcioTaller.min.js` | `1313eb914126` | `4a5686c1225f` | `4a5686c1225f` | **Adaptat** per TALLER/V2 |
| `js1619773569/mostrarInscripcioPack.min.js` | `24a4c2744250` | `59a89f7c82c` | `2d91b33ac742` | **Adaptat**; manté journal de PACK |
| `js1619773569/uc107-request.js` | `dc5745df84a2` | — | — | **Nou canònic ja consolidat** |

Els helpers `Uc107EnrollmentMutex.php`, `Uc107MysqliEnrollmentMutexStore.php`, `Uc107EnrollmentWriteScope.php`, `Uc107ConfirmationTokenV2.php` i clients/protocols HMAC són **nous canònics ja consolidats**, no còpies de l'origen. `web/DescompteGrup.php` actual blob `f92159e04b20d891bf1fbb5f8b6c97a2a698304d` és **adaptat** respecte dels blobs drive `75967f7ee77ad68654619cc74071dfa7bb2a4d8b` i original `dcda092f484ddf962d0ad4869514b32aa093846e`. `Uc107EnrollmentReceipt.php` és **parcialment consolidat / pendent de promoció #1056**; `Uc107EnrollmentBatchScope.php` també; `Uc107ConfirmationRecovery.php` **pendent d'enduriment #1055**; `intranet-alumne/pagaments-cursos.php` **pendent d'adaptació #1054**. L'única promoció nova segura d'aquest lot és el guard transversal independent i la seva prova, sense tocar fitxers propietaris.

## Control executable nou, evidència i proves

`scripts/audit/verify-uc107-integration.cjs` és un **guard de només lectura**: `node scripts/audit/verify-uc107-integration.cjs <arrel-repositori>`. Inspecciona 17 criteris (12 del codi canònic + 5 dependències concretes de #1054/#1055/#1056), calcula SHA1 de blob Git de cada entrada i emet JSON. Estat `BLOCKED`/exit 2 si hi ha divergència; `NO_STATIC_BLOCKERS_OBSERVED`/exit 0 quan només aquests marcadors coincideixen. Ni el segon estat ni un SHA impliquen E2E o GO d'entorn: fixa permanentment `environment_verified=false`, `final_tests_executed=false`, `migration_applied=false`, `flags_activated=false` i `deployment_authorized=false`. La impossibilitat de llegir un fitxer es classifica `SOURCE_UNAVAILABLE`, **mai** com a correcció d'una PR absent. És **anàlisi estructural**, no substitut de revisar semàntica ni curs real.

`scripts/audit/verify-uc107-integration-smoke.cjs` és una prova de **fitxers SINTÈTICS**, sense xarxa, BD ni dades reals. Prova exit 0/2, l'antic username erroni i la diferència entre `STATIC_FAIL`, `SOURCE_UNAVAILABLE` i `OWNER_NOT_INTEGRATED`. Els dos scripts no canvien cap escriptor, no entren a `original/` ni `codi-drive/`, i no toquen els fitxers que ja tenen PR.

**Resultats del tall:**
- Revisió estructural real dels blobs GitHub: **12/12 STATIC_MATCH** en camins de main; **5/5 OWNER_NOT_INTEGRATED** en els tres fronts oberts. Cap certificació funcional.
- Sintaxi de les dues noves peces CJS validada amb el compilador JS i `node --check` sobre la implementació local del guard: **PASS**. Smoke local sintètic: **16/16 assercions PASS**. Els fitxers publicats es revalidaran amb els SHAs reconsultats i no s'anomenaran E2E.
- **NO EXECUTAT:** el guard natiu contra el checkout complet de main, PHP/Node funcionals existents, MySQL 8/dos processos, HTTP/cookies/Moodle, SMTP, Redsys/AEAT, flags, DDL, operacions de conciliació d'operador, ni `UC107-FIN-01..17`. El dossier `documentacio/05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md` ordena **NO executar aquestes proves finals ara**.

## Configuració, persistència i posteriors

**DDL preparada, no aplicada:** `2026_10_14_idpag_sequence.sql`, `2026_10_16_course_enrollment_attempt_journal.sql`, `2026_10_16_uc107_enrollment_receipt.sql`, `2026_10_16_uc107_confirmation_reissue_audit.sql` i `2026_10_17_uc106_verified_campus_binding.sql` (sota `web/database/migrations/`). S'han de revisar InnoDB, claus i índexs, allocator singleton inicialitzat, grants i dades preexistents. El bootstrap WEB llegat en MyISAM no demostra el motor de l'hosting; la PR #1056 prepara un preflight de només lectura que **no s'ha executat**.

**Flags i secrets no activats:** `UC107_CONFIRMATION_RECOVERY_ENABLED`, `UC107_RECOVERY_PORTAL_HMAC_SECRET` i `UC107_RECOVERY_SECRETARY_HMAC_SECRET` separats, `UC107_CONFIRMATION_RECOVERY_STAFF_ROLES`, `PRISMA_COURSE_ACCESS_CODE_ROOT`, `SIF_ENV` i dominis WEB/PAY per entorn, permisos de WEB i `params.keyEncriptar` restringit a WEB. Falten verificacions humanes de titularitat, bindings `VERIFIED` no inferits per DNI/email i proves de revocació.

**Conclusió del lot:** guard + prova sintètica + dossier publicables, sense correcció competidora dels serveis. Per completar codi UC107 cal reconciliar i integrar **amb autorització expressa** #1054/#1055/#1056 sobre main actual; després calen les validacions de dades i d'entorn i la bateria final ajornada. **UC107 PARCIAL / NO-GO**. Cap merge, FTP, desplegament, canvi de BD, flags ni operacions fiscals.

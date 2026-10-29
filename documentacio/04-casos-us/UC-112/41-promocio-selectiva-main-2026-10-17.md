# UC-112/41 · Promoció selectiva del recuperador Redsys des de main

**Tall:** 17/10/2026. **Base immutable:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`. **Candidata:** `integration/uc112-selective-bank-recovery-20261017`. No és un merge de les PR #976, #856 ni #852: és una integració independent de només les seves diferències UC-112, sobre el main actual i conservant els altres propietaris.

## Política funcional aprovada (sense canvis de decisió)

DEC-UC112-RENEWAL-2026-10-16-01: la caducitat, el retorn KO o l'absència de callback **no** demostren impagament. Per retirar un intent vell cal prova bancària privada que l'ordre està definitivament tancada sense càrrec; es conserva el snapshot, la matrícula i la història. No es genera cap nou `DS_ORDER` fins que el checkout revalida condicions comercials/fiscals. Les variants fiscals F-01 (multireceptor), F-03 (assumpció escolar), ACAT/IDOtro pendents, UC-115 PAUSADA i UC-106 no reben cap aprovació implícita.

## Procedència i selecció de codi real

| Fitxer | Blobs de procedència | Promoció |
| --- | --- | --- |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | main `23f019d41060a96517bb6ef98cc5192047c6617b`; #976 `74e7e2d9709b99be9e47fca4be9a15d8fdc29de1` | **6 hunks UC112**, blob d'owner complet, sense altres deltes |
| `sif/src/Service/RedsysPackPaymentIntentService.php` | main `fd3acea2b09ab81a5836b5e419685b688381cb32`; #856 `8afb27a92eac2c0fd3878515d949d00d91ea7e39`; candidat `6dd4ecb02d8889fd2ee755cce871e967713dbbe3` | **7 hunks UC112**; retirats els dos blocs F-01 de consentiment/pluralitat que no formen part d'aquesta UC |
| `sif/src/Service/RedsysPaymentIntentService.php` | main `4c6af7971804e6a61b8742a035d6cc7db5e5b02a`; #852 `59b4b040c4223ea6b3fa5470c35f7b19957380a7`; candidat `9fe759bab50da2eb146896023b79256a31628f10` | **9 hunks UC112**; exclòs `GroupSchoolPayerTakeoverGuard` F-03, preservat el comentari/validació bancària literal de main |
| `sif/src/Service/VerifiedIntentRetirementService.php` | main `6e2ca59e8f9e8cc1ae9a2f76de3ae591a954f988`; #976 `698585c38ab158ac98e9f1f7cb609c59b2ae238a` | **3 hunks UC112**, relectura immutable completa i denegació de replay quan arriba custòdia tardana |
| `sif/config/pay-domain-deployment.json` | main `2b5ebe6a6fb9496efa2a26e19d610f451a74eb59`; #976 `14ce6ceb4bb393640cf6b8e913cd9f0ea45db0f1` | **Només quatre entrades PHP UC-087 ja integrades** a main per restaurar la closure real del builder; no s'importa codi fiscal nou |

**Contractes UC-112 recuperats:** consulta GRUP/PACK amb `IDPAG` bloquejat i exclusió només de retirades amb ledger verificat, `DS_ORDER` bancari literal, `EXPIRES_AT` històric **SQL NULL únicament**, custòdia bancària signada pendent de `redsys_notifications`, imports i snapshot immutables, idempotència genèrica tant normal com després del duplicat 1062, i control estricte dels cinc termes en retirar una ordre. Els nous guards no creen factures, cancel·len operacions, fan consultes bancàries en xarxa ni emeten callbacks.

## Proves versionades (no confondre amb execució)

S'han recuperat **10 fitxers de regressió originals** dels tres owners i de l'auditoria #1010: PACK (bank evidence, frozen expiry, retirement owner), GRUP (journal, locked scope i release), genèric (journal/1062, NULL i identitat bancària) i contracte independent de consolidació. Les suites de base i de retirada de `main` no s'han duplicat. S'ha creat `sif/tests/run-uc112-selective-integration-scope-no-db.php` per assegurar que **F-01 i F-03 no s'importen** i per vigilar el wiring/manifest.

Workflow `.github/workflows/uc112-selective-bank-recovery.yml`: PHP 8.2/8.4, lint, contracte no-DB, regressions amb PDO sintètic, reús GRUP/PACK en tres zones horàries i motor de retirada. **La presència d'un runner o workflow no és evidència d'un PASS.**

**Comprovacions estàtiques efectivament executades via arbres i fonts GitHub:** 17 contractes estructurals sobre els serveis/endpoint, **17 PASS / 0 FAIL**; paritat física del Git tree en candidata: **904 `sifFiles`, 124 `webFiles`, 650 `webRuntimeFiles`, 0 absències**; inventari de **705** PHP/SQL runtime SIF sense font no declarada (0 absències). Aquestes són proves de codi/artefacte font, **no** construcció d'una release ni un checkout E2E.

## Criteris de integració / situació pendent

- Verificar executant realment els tests PHP originals (incloent un resultat de CI amb passos recuperables), no reinterpretar un job `failure, steps=[]` com a fallada funcional.
- Revisar ordre de locks amb `redsys_signed_callback_evidence`, callback, cua i worker, i provar intercalacions MySQL8 de dues sessions **quan es disposi d'entorn**. La lectura `FOR UPDATE` no és automàticament prova que un nou callback concurrent no podrà aparèixer després.
- Reconciliar les futures PR propietàries #976/#856/#852 quan avanci main, **sense reintroduir** F-01/F-03 ni codi més antic ni fonts `codi-drive/`.
- Mantenir el registre d'aprovacions fiscals i `AGENTS.md` com a font de veritat; només una aprovació comercial/bancària real activa la retirada per CLI.
- La fusió d'aquesta candidata a main **no és un desplegament**. Cap verificació de banc real, HMAC/HTTP, MySQL, AEAT/PDF/SMTP, migració, secrets, flags, DEV/PRE/PROD o FTP en aquest tall.

**Estats separats:** codi IMPLEMENTAT en candidata; integració a main segons estat real de la PR; proves offline pendents dels runners originals; E2E/entorn NO EXECUTAT; operació real i desplegament NO-GO.

## Actualització de la PR #1077 i estat CI (17/10/2026)

[**PR #1077 — consolidació selectiva cap a main**](https://github.com/orgmeriemprismacat-del/verifactu/pull/1077): GitHub ha confirmat `mergeable=true` sobre la base indicada. **No s'ha executat el merge:** `main` continua inalterat en el perímetre UC-112.

**Revisió estructural independent executada sobre el codi de la PR:** **29 controls PASS / 0 FAIL** (F-01 i F-03 no introduïts, dues vies de reús genèric, cinc fonts bancàries, compatibilitat SQL NULL estricta, retorns GRUP/PACK, cinc termes immutables, custòdia signada, manifest/fitxers). Verificació Git del paquet de fonts: 904 SIF + 124 WEB + 650 WEB-runtime **sense fitxers declarats absents**; 705 PHP/SQL runtime SIF declarats. **No s'ha construït cap ZIP ni provat el servidor.**

**Proves PHP CI: CI_BLOCKED, NO PASS NI FAIL DE CODI DEMOSTRAT.** [Workflow UC-112 selectiu, run 39009860768](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39009860768): primer intent PHP8.2/8.4 amb `failure`, consulta de jobs retornant `steps=[]` per ambdós; el reintent expressament iniciat en aquesta sessió (`run_attempt=2`) també ha acabat `failure`, amb **0 passos** als jobs 117330889833 (PHP8.2) i 117330889673 (PHP8.4). Els logs GitHub retornen `404 BlobNotFound`. Per tant, **no s'ha acreditat ni una execució PHP de les suites originals**; la fallada aparença d'Actions no es pot atribuir al codi sense una traça d'execució.

**Conseqüència:** la PR resta oberta i fusionable per Git, però **NO es considera validada per merge** fins a executar els tests no-DB i revisar les intercalacions bancàries d'entorn quan correspongui. **La tasca de promoció selectiva està materialitzada en una PR real**, no està integrada a main ni desplegada. No s'han creat decisions fiscals noves, aplicat migracions, habilitat flags, enviat correus ni tocat banc/FTP/hosting.

## Correcció del criteri de proves (17/10/2026) — GitHub Actions no funciona

La responsable ha recordat que **GitHub Actions ja és una limitació coneguda del repositori**. **SUPERADA PER aquesta correcció** qualsevol frase prèvia del dossier que condicionés la consolidació o el merge a un job Actions «green» o a tornar a executar aquest CI avariat. Els dos intents amb `steps=[]` no es tornaran a repetir ni es tractaran com un error del codi o una validació que l'usuària hagi d'arreglar.

**Via alternativa independent d'Actions:** el commit `8a9b46d93383c24765b50f2c1161757c9a986a1f` incorpora `sif/tests/run-uc112-selective-offline.php`, executor PHP 8.2+ que encadena en un **checkout local** 26 subprocessos: 8 lint de fonts/units, 12 proves sintètiques/contractes i 6 execucions de reús GRUP/PACK en UTC, Europe/Madrid i Asia/Tokyo. Funciona sense MySQL, Redsys, xarxa, migració, secrets ni desplegament, i retorna error si falta cap fitxer o falla un procés. **Aquest fitxer concret s'ha verificat byte a byte amb SHA Git `404084b5449aec59e13de516127729fcd30ffa2c`, i `php -l` ha passat amb PHP 8.4.24.** Els 26 tests sobre el checkout complet **no s'han executat** en l'entorn actual: l'accés a GitHub és via connector i `git clone` des d'aquest runtime no resol `github.com`. No afirmar 26 PASS. El còdi de la PR continua disponible per executar aquesta suite en un checkout real sense Actions.

**Estat de la PR #1077:** el CI Actions s'exclou del criteri de resultat. La revisió dels deltes del codi, els 29 contractes estàtics i les proves locals que es puguin acreditar són independents d'Actions. MySQL/banc/entorns seguiran com a proves explícitament ajornades, no impediments per fer avançar la implementació del codi.

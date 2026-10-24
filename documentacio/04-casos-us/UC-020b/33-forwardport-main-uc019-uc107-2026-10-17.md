# UC-020b — Forward-port selectiu de main i reconciliació del writer compartit (17/10/2026)

**Estat:** #973 DRAFT, **NO MERGED**, no desplegat. L'objectiu d'aquest tall és incorporar només dependències **ja integrades** a main que faltaven a la branca antiga, sense recuperar el writer d'original/codi-drive ni duplicar les PR propietàries.  
**Baselines:** main@8b7efc6d33391703e711e8cefd4119d20bb31c16; #973@0ef9339f3cbdb35e9da57f473e522ade0f32954d abans del dossier.  
**Governança:** AGENTS.md i DEC-GOV-2026-10-11-01. DEC-UC020-FALLBACK-2026-10-16-01 continua exigint AP després de denegació definitiva, no davant d'error o document pendent.

## Recorregut real que cal preservar

1. JS WEB calcula una oferta i prepara la capacitat aleatòria UC-107; el codi de main per a preus/Carnet Jove/promocions és font de veritat mentre les PR obertes no s'integrin.
2. El writer WEB admet un tractament **separat** per tipus documentals 5–8, exclusiu de DEV, que registra una matrícula **provisional** sense cobrar, reservar plaça, crear factura ni enviar correus.
3. En qualsevol alta ordinària, el mateix writer ha de conservar el mutex/receipt UC-107 i les barreres de preu ja integrades. **TIPUS_DESC=4** és USOC, no UC-020b, i manté el preu autoritatiu i la congelació UC-019 abans de COMMIT.
4. El client signat pot fer stage WEB→SIF sense dret ni cobrament; la recuperació manual del dossier 32 només reutilitza aquesta operació. La custòdia/revisió UC-116 continua en #958/#972 i el fence de pagament continua en #996.

## Defecte concret de divergència al writer i correcció

Els blobs comparats línia a línia són:
- main web/ajax/enviarInscripcio.php: **31d3dcfc6195232a8b50dab12d74b49c3f5fec5e**.
- Branca #973 abans: **b4fd44846ae8f75c7c58a6a30d82258483221deb**.
- Branca #973 reconciliada: **7ece324a21c1686b9b8b9e1d43b505d0d3142352**.

L'alineació de 1.103 línies main contra 1.121 de branca trobava exactament **quatre hunks**: dues addicions pròpies UC-020b (23+12 línies), **una condició USOC de main eliminada** i **un hook USOC de congelació de preu de main absent**. La nova versió es reconstrueix **sobre el blob exacte de main**, afegint únicament les dues insercions UC-020b. Així:
- Es manté la verificació autoritativa de TIPUS_DESC=4 encara que la política de preu general estigui OFF.
- Es manté Uc019AffiliateEnrollmentPriceFreeze abans del commit de matrícula.
- La comprovació UC-020b d'entrada es fa abans de la connexió/IDPAG/SMTP; la revalidació després del preu autoritatiu allibera el mutex UC-107 abans de denegar.
- No es reobre l'endpoint P05 original ni es reactiven escriptures fiscals antigues.

**Comparació JS:** web/js1619773569/mostrarInscripcions.min.js main blob **feb655868026c16d1d29bd3666fc05ff3e924fd9**, #973 **ffd2c49eb62608b0c530be3a4227c9dbb2c60d31**. Exactament **un hunk additiu de 34 línies**: resposta documental pendent abans del camí legacy de confirmació/upload. No s'ha reescrit ni duplicat JS.

## Dependències exactes forward-portades des de main

Totes les rutes següents es recreen o actualitzen a la **branca #973** amb el **mateix Git blob** que main; la funcionalitat ja existeix a main, no és una nova implementació competidora.

| Ruta | Main blob incorporat | Estat |
| --- | --- | --- |
| web/inc/Uc107EnrollmentMutex.php | 146fc9740fda721c278623a183ce2c4e87d4ff33 | Absent a la branca; recuperada idèntica |
| web/inc/Uc107MysqliEnrollmentMutexStore.php | c69f916e4f1f1643da1b1f447ecaac2ea40d7d01 | Absent; recuperada |
| web/inc/Uc107EnrollmentWriteScope.php | a9acbb90964046f2c0ce3380ddb7f3797bc34b8c | Absent; recuperada |
| web/inc/Uc107EnrollmentReceipt.php | 4e5eb2137f6cf90a40525c9f86b5d3ec0fd1b917 | Absent; recuperada |
| web/inc/Uc107ConfirmationTokenV2.php | 0d5a10e46a992c3f704a15b125be42806b70ce77 | Absent; recuperada |
| web/inc/Uc106EnrollmentAttemptJournal.php | 152acea30c1039ec1899fdbba11da158d59d48a1 | Absent; recuperada |
| web/js1619773569/uc107-request.js | dc5745df84a2f000280a2bcab0188ae09fa54811 | Absent; recuperada |
| web/inc/Uc019AffiliateEnrollmentPriceFreeze.php | dc12d24ecb06abf3702cbbe21307bd6a260ae8ac | Absent; recuperada després del writer |
| web/inc/CourseRegistrationPriceGuard.php | 3dc27599f0ef36c5830e4c7a364e0f57ad710d3f | Versió desfasada; reemplaçada per main |
| web/inc/CourseRegistrationDevActivation.php | b6bbf16a1ce5d921c58cdf433c81a049235629ed | Versió desfasada; reemplaçada per main |
| web/ajax/calcularPreu.php | 52702a7beecc9ce38b3e78281520047e7d711304 | Versió desfasada; reemplaçada per main |
| web/ajax/obtenirDadesPromo.php | 38688a5f45cf5749a903896f2632a24bad4c7697 | Versió desfasada; reemplaçada per main |
| sif/src/Database/ConnectionFactory.php | 50008bd6516dcfa51f24b1d3c7b44ab0a1a1ad19 | Preserva nou writer limitat UC-019 a main |
| intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php | dc336e976dd7391b85f88baaf2eb6c17d139d064 | Substitueix el 503 antic pel P05 **USOC-only** actual |
| intranet/UC019SecretaryAccess.php | eb8b7245b6364da2552adaa2f0cf3212cd9aa763 | Dependència P05 absent; recuperada |
| intranet/SifInternalUsocClient.php | c023541878c7c4ec03d635aa09406d228fd71f5f | Dependència HMAC P05 absent; recuperada |

**SUPERADA PER aquest tall** l'afirmació que la branca #973 ja contenia físicament totes les dependències d'alta WEB/UC-107 o que podia recuperar el P05 503 antic sense perdre el flux USOC incorporat a main. No és necessari copiar en bloc original ni codi-drive.

## Proves i verificació

- **REVISIÓ ESTÀTICA EXECUTADA:** diff línia a línia de writer i JS amb SHA exactes; vuit invariants contrastats (dos guards documentals ordenats, UC019 preu/freeze, resposta pendent abans d'upload, P05 només USOC). La primera comprovació de JS tenia un ancoratge massa ampli; corregida acotant-la a la funció enviarInscripcio, resultat correcte. Això NO equival a PHP/JS E2E.
- **Proves CLI executades:** 33 casos FakePDO de recuperació WEB→SIF i 17 comprovacions de refusos per flags/entorns/arguments; 4 lints PHP, sobre els blobs versionats a #973.
- **NO EXECUTAT:** lint PHP de tot el writer reconstituït, suite de 31 runners completa, PDO MySQL i locks reals, navegador/HTTP, SMTP, Redsys, SIF/UC-116, PDF, AEAT, migracions, flags i E2E. Cap veredicte de GitHub Actions del HEAD acredita aquestes proves.

## Bloquejos que romanen

1. **Esquema:** la fotografia bootstrap té inscripcions MyISAM, però el nou flux exigeix InnoDB i grants correctes. No s'ha inspeccionat ni modificat web_dev.
2. **Dependències no fusionades:** #958/#972 custòdia i revisió UC-116, #996 bloqueig de tots els cobraments, #963 fallback AP, #978/#1052 promocions i altres fronts propietaris. La seva feina NO és part d'aquest forward-port.
3. **Regles pendents:** rols/cas, política de justificants i retenció, text fiscal neutre i PII en camps lliures, compatibilitats i correccions postfactura; PENDENT DECISIÓ FUNCIONAL / VALIDACIÓ FISCAL.
4. **Integració:** #973 continua amb divergència històrica respecte de main i requereix conciliació independent de PR/DDL/manifests quan tots els fronts estiguin llestos; no fer merge/rebase destructiu sense revisió.

**Resultat:** fitxers de main físicament disponibles en #973, dos guards UC-020b adaptats al writer actual, regressió UC-019 corregida **en branca**. Encara **PARCIAL / NO-GO**.

## Tancament de dependències de càlcul WEB (revisió addicional)

L'adaptació de `web/ajax/obtenirDadesPromo.php` necessita també `web/inc/PersonalPromotionPreview.php`, que no existia en aquesta branca. Recuperat **exactament de main**, blob `4920c1e78f6022916cca0e6afdea6553ae3a1a31`, sense dades ni credencials.

`web/ajax/calcularPreu.php` també inclou tres adaptadors desfasats en la branca, restituïts **idèntics als de main** (cap nova decisió de negoci): `web/inc/buscarAlumneJornada.php` blob `56b0519073b469a1e5aab221fd8178f13d861a8e` (correcció d'ús de `num_rows`), `web/inc/buscarAlumneCarnetJove.php` blob `f74ba2472511d310da9dde061210f9b687c7d2b1` (verificació externa de forma explícita, mai secrets en Git) i `web/inc/buscarAlumnePrisMa.php` blob `e4daa463f1afaba259fe459237a0429c7205d1c6` (criteri d'historial pagat vigent). `CourseRegistrationPromotionGuard.php` blob `1fde33b90f89461e355f54431c254404bd96ab40` ja era idèntic a main i no s'ha modificat.

Aquest forward-port tan sols cobreix **dependències efectives dels calculadors canònics**. Les propostes obertes #963 (fallback AP) i #978/#1052 (promocions) no s'integren ni es donen per resoltes; cal el seu procés propi. Revisió de SHA i presència **estàtica**, no nous PASS d'integració, PHP complet o navegador. Mantindre NO-GO.

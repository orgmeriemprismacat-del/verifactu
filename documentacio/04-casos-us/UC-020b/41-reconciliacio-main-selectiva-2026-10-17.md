# UC-020b — Reconciliació selectiva amb main 2026-10-17 (integració a la branca #973)

**Tipus:** integració de `main` en la **branca propietària** `audit/uc020b-sensitive-invoice-projection-20261016`, **no** fusió de la PR a `main`, ni desplegament. Les decisions vigents estan a `00-control/01-governanca/registre-decisions.md` i `AGENTS.md`; no s'han creat regles fiscals noves.

**Punts de tall exactes:**
- `main@5e201bf307a53944bf8139250bd1d4f06792aa26` (arbre `cc8c6b5c730a90a31a03eedfb3ba5dd5b3d6eba6`).
- `#973@d49b45896a261e3a9d4b7b7d5ac0bb49e12b9b71` abans de la reconciliació (arbre `086e506ab799c8bfb92ce1e9e4bfda8fc3ed9800`).
- `merge-base@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`.

**Inventari previ:** 20.539 entrades de l'arbre de main, 19.886 de #973. Comparant blobs, 137 fitxers únics UC-020b a la branca i 754 només a main; 134 fitxers compartits tenen diferent blob, majoritàriament per l'obsolescència de la base original. Els **165 fitxers canviats de la PR** es separen en 137 fitxers nous i 28 ja existents a main; 19 d'aquests 28 ja tenen blobs idèntics. No transportar en bloc l'arbre obsolet de #973 a sobre de main.

## Resolució escollida

S'ha preparat un arbre basat en el Git tree **exacte de main** i s'hi promouen només els 137 fitxers propis del UC-020b, sense tocar `original/` ni `codi-drive/`. Les classes i els dossiers d'UC-116/#958/#972 i el payment fence #996 continuen als seus fronts propietaris, **no se'n fa una implementació paral·lela** i no es pressuposa que estiguin integrats a main.

Entre els fitxers ja existents:
- `web/ajax/enviarInscripcio.php`: nou blob **d005e4c82834b2ecc26f1ae9f730cfa2b6bcface**, fet sobre main **1268f890a1018eb9e694fc6420eb4a186c57c9d9**, afegint **només** els dos guards UC-020b (23 i 12 línies). Preserva totes les correccions canòniques UC-020c/d, ACUM/TIPUS15, preu autoritatiu, matrícula, afiliació UC-019 i mutex UC-107. El guard abans de la BD dirigeix els tipus documentals 5–8 al circuit DEV provisional només si està habilitat; l'altre revalida el tipus resolt abans de l'IDPAG.
- `web/js1619773569/mostrarInscripcions.min.js`: nou blob **1760d1860bedc4d0d694cbf06c0338ee304b6b36**, base main **a872576c10a64c03f669c114e7a357172021583b**; afegeix exclusivament el tractament de la resposta JSON pendent **abans** de qualsevol token de pagament/pujada legacy i preserva el nou camí autenticat UC-116, ACUM/TIPUS15 i confirmació V2 de main. El preflight d'UC-116 del client continua al seu lloc; no es confon la petició provisional amb un dret a cobrar.
- `sif/src/Service/ResolvedInvoiceVisibilityPolicy.php` i test existent: s'incorpora l'ampliació de la PR #973 que elimina noms de camps interns/evidència del FULL; **PENDENT DE POLÍTICA D'ORIGEN** perquè els textos lliures CONCEPTE/DETALL no queden sanejats només amb aquesta llista.
- `web/inc/CourseRegistrationPriceGuard.php` i `CourseRegistrationDevActivation.php`: **main és font de veritat**; les versions de #973 havien quedat obsoletes respecte a promocions temporals i codis.
- `.github/workflows/README.md`: conserva documentació principal i entrada del workflow offline UC-020b.
- `documentacio/04-casos-us/UC-020/README.md`: conserva el registre UC-020c/d integrat a main, afegint un enllaç a UC-020b. La frase antiga que només citava UC-020b a la branca i obviava les integracions posteriors queda **SUPERADA PER** la vista actual.
- La resta de fitxers compartits ja idèntics es conserven exactament com a main; tots els 754 main-only queden sense canvis.

**Estratègia Git:** un commit de fusió **no destructiu** amb pare 1 = HEAD #973 abans i pare 2 = HEAD main revisat. L'arbre queda format per main + promoció selectiva dels fitxers UC-020b; **sense force-push, sense rebase destructiu i sense merge a main**. Els SHAs d'arbre i pares permeten reproduir-lo.

## Dependències i verificacions

- **UC-116 en implementació consolidada:** la custòdia #958 i revisió/reten­ció #972 són codi preparat a les seves PR, encara pendent de publicar-se a main. Es preserva el client i el guard fail-closed; no importar les PR com si fossin main.
- **Payment fence:** #996 continua en esborrany. Els controls del SIF han d'injectar un bloqueig validat per tots els canals abans d'activar qualsevol flux documental.
- **Promocions/fallback:** el codi integrat de main té prioritat sobre #963/#978/#1052 si aquestes PR contenen implementacions antigues. No promocionar-los cegament.
- **Proves executades en altres lots:** 94 asserts locals WEB, 47 post-DONE purs, 22 Node de Secretaria; cadascun només acredita els seus blobs. **NO EXECUTAT aquí:** suite completa de 34 runners sobre aquest arbre de fusió, full lint de cada fitxer, MySQL/InnoDB real, HTTP/HMAC, Redsys/SMTP, PDF/QR/AEAT, permisos i E2E DEV/PRE.
- **GO/NO-GO:** la reconciliació Git no és una prova funcional. Mantenir la PR **DRAFT / PENDENT VERIFICACIÓ** i les migracions/flags sense executar.

**Desplegament i integració a producció:** **NO AUTORITZATS** per aquest document. No s'han fet FTP, DDL ni escriptures reals.


## Revalidació posterior de dependències ja integrades en codi (SUPERADA PER aquesta inspecció)

**Merge no destructiu de main cap a #973 realment publicat:** `b943e06468c48fedcdb3b715c6a91a52665576d0`, pares ordenats `#973@d49b45896a261e3a9d4b7b7d5ac0bb49e12b9b71` i `main@5e201bf307a53944bf8139250bd1d4f06792aa26`, arbre `7cd275044ca6aa9617a19917b016fae0ea0373a4`. Actualització amb `force=false` i `expected_sha` exacte. En consulta posterior la #973 ha quedat **mergeable=true**, **144 fitxers de diferència**, **0 behind** respecte al main revisat. Encara no s'ha fusionat la PR a main.

**Fet nou del repositori, confirmat per comparació de blobs exactes de tots els fitxers canviats a les PR propietàries:**

| PR històrica | Fitxers de codi propietaris | Codi idèntic al de main@5e201… | Estat de PR |
| --- | ---: | ---: | --- |
| #958 UC-116 custòdia | 5 | **5/5** | DRAFT / no merged |
| #972 UC-116 revisió, API, retenció | 17 | **17/17** | DRAFT / no merged |
| #996 payment fence universal | 7 | **7/7** | DRAFT / no merged |

Això **SUPERA** la frase anterior «la custòdia #958, la revisió #972 i el payment fence #996 encara no són disponibles a main» pel que fa al **codi**. Aquest codi hi ha arribat per altres vies d'integració; les PR originals continuen obertes. No cal duplicar-lo, importar-lo una altra vegada o esperar una PR per disposar-ne. La #973 ja hereta aquests mateixos blobs de main, incloent-hi `DiscountEvidencePrivateStorage`, `SifInternalDiscountEvidenceClient`, `DiscountEvidenceReviewGate`, `DiscountEvidenceCheckoutProvenanceGuard`, `RedsysCoursePaymentIntentService` i `JasomNovicePaymentGate`.

**Atenció a les comprovacions d'entorn i de composició:** la presència de fitxers no acredita que els flags, rols per cas, grants, root privat, sessions, aplicació de DDL, cobrament Redsys o HTTP estiguin verificats. El SIF del UC-020b ha d'enllaçar els seus serveis finals a autoritzacions efectives i al payment fence real abans d'activar cap circuit. El tancament **IMPLEMENTAT / INTEGRAT EN BRANCA** és diferent de **VERIFICAT / DESPLEGAT**.

**CI després de publicar el commit de reconciliació:** workflow `UC-020b documentary discount offline (no DB)`, run **39062033062**, job **117481791568**, estat GitHub `failure`, però l'API de jobs retorna `steps: []` i la descàrrega de logs `404 BlobNotFound`. **No és possible atribuir el FAIL als tests PHP/Node**, ni afirmar que s'hagin executat. Mantenir `CI NO VERIFICABLE`, sense repetir el runner ni canviar les proves només per aquell estat.

**NO EXECUTAT en aquest tall:** prova PHP sintàctica dels dos fitxers recompostos `web/ajax/enviarInscripcio.php` i `web/js1619773569/mostrarInscripcions.min.js` sobre el checkout físic íntegre; suite de 34 runners al nou arbre; MySQL real i proves E2E DEV/PRE. Els guards, imports i dependències s'han comprovat estàticament sobre els blobs Git resultant; aquests checks no són una prova d'execució.

**Conclusió revisada:** conflictes Git del UC-020b resolts, codi propietari UC-116 i #996 efectivament a main, però **NO-GO d'activació i desplegament** fins a verificar els gates i el recorregut. No cal tornar a auditar UC-116.

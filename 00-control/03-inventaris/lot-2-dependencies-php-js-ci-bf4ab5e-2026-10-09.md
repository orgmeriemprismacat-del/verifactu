# Lot 2 — Dependències verificades de GitHub Actions i punts d'entrada PHP/JS

**Tall:** main @ `bf4ab5e61edb8a5059ecc902a20c504c29572e3f`. **Data:** 2026-10-09.
**Categoria:** auditoria estàtica dirigida, NO prova d'execució ni de producció.
**Annex estructurat:** [matriu-referencies-workflows-bf4ab5e-2026-10-09.json](matriu-referencies-workflows-bf4ab5e-2026-10-09.json).

## 1. Resultat dels 11 workflows

S'han llegit els onze YAML de `.github/workflows/` i s'han extret les rutes explícites amb línia d'origen. Per als fitxers literals s'ha comparat l'existència a l'arbre de Git (resposta `truncated=false`). Els globs s'han classificat com a patrons, no com a fitxers inexistents. **La matriu JSON és un inventari de literals, no un parser YAML ni una traça completa de scripts cridats indirectament.**

| Workflow | Rutes úniques detectades | Rutes literals absents al tall | Superfície clau |
|---|---:|---:|---|
| intranet-ao-checks.yml | 2 | 0 | codi-drive/intranet-actual + runner shell |
| sif-checks.yml | 82 | 0 | sif + codi-drive/intranet-actual, web-actual, pay i doc |
| sif-tests.yml | 103 | 0 | sif + adaptadors a codi-drive |
| uc-009-audit.yml | 33 | 1 | AEAT i intranet |
| uc004-sif-checks.yml | 12 | 0 | factura prèvia/intranet |
| uc005-rectification.yml | 44 | 0 | rectificació/intranet |
| uc006-sif-checks.yml | 37 | 2 | operacions econòmiques + documentació |
| uc010-sif-checks.yml | 35 | 1 | governança de versions |
| uc014-sif-checks.yml | 12 | 1 | checkout curs/Redsys |
| uc015-sif-checks.yml | 25 | 1 | checkout pack/grup |
| uc111-integration.yml | 1 | 0 | integració UC-111 |

**Sis referències literals absents:** `documentacio/06-fitxes-funcionals/uc-009.md`, `uc-006.md`, `uc-029.md`, `uc-010.md`, `uc-014.md` i `uc-015.md` (mateix prefix per totes). Les fitxes corresponents resideixen a `documentacio-pendent-validacio/06-fitxes-funcionals/` en el tall. **Les sis són filtres de canvis**, no ordres `php`/scripts d'execució. La ruta nova pot ser deliberadament futura. Cal preservar la vigilància de l'històric durant el període transitori i afegir patrons de la documentació futura només amb els workflows comprovats.

Rutes d'execució confirmades:
- `intranet-ao-checks.yml`: `sh codi-drive/intranet-actual/tests/run_ao_checks.sh`. Aquest runner calcula `root` a partir de la seva ubicació i executa `php -l` de pàgines/classes/endpoints i `node --check` del JS de cursos: un moviment aïllat canviaria el seu context de rutes.
- `uc-009-audit.yml`: `php -l` i `node --check` sobre intranet actual i proves SIF; no retirar les còpies fins a preparar i validar successors.
- `uc010-sif-checks.yml`: PHP/JS directes de `codi-drive/intranet-actual/`.
- `uc015-sif-checks.yml`: PHP/JS sobre `codi-drive/web-actual/` i `codi-drive/pay-prisma-cat-canvis-verifactu/`.
- `sif-checks.yml` i `sif-tests.yml`: conjunts amplis de PHP/JS sobre codi-drive i SIF; validar els scripts llançats i la configuració MySQL abans de qualsevol retarget.

**Limitació CI:** diverses execucions de main d'aquest commit conclouen en `failure`. Els intents de recuperar logs de dos jobs han retornat `404 BlobNotFound` i la consulta de passos no ha aportat detall. **No s'ha identificat la causa**, no s'ha provat cap workflow ni es poden donar per aprovats els checks.

## 2. Dependències PHP de les aplicacions (inspecció dirigida)

### 2.1 Web actual / packs

`codi-drive/web-actual/ajax/enviarInscripcioPack.php`, línies 3–14: dotze `include` literals, tots presents al mateix arbre web; inclou `ConnexioBBDD_PreparedStatment.php`, `EdicioPack.php`, `Curs.php`, `Template.php`, classes de correu i utilitats.

**Risc de trasllat:** no moure només el controlador AJAX; comprovar connexió BD, plantilles, rutes relatives, generació IDPAG, usuaris i idempotència. També cal inspeccionar `.htaccess`, que conté regles de reescriptura amb dependències de pàgines i endpoints. El nombre de regles no és prova d'execució ni de cobertura de totes les URLs.

### 2.2 Candidata pay.prisma.cat

`codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php`, línies 18–24: set includes literals de primera càrrega; **cinc no són dins de la carpeta candidata** (`Text.php`, `Curs.php`, `MailSMTPComvive.php`, `MailSMTP.php`, `Mail.php`). Aquests cinc sí que són a `codi-drive/web-actual/`. L'include addicional `inc/analitics.html` (línia 33) tampoc apareix a la candidata ni a la còpia web contrastada. Això no demostra que els fitxers faltin al servidor real: **la candidata no és autònoma com a instantània Git**.

Les línies 4–15 implementen un guard que retorna HTTP 410 si `SIF_REDSYS_COURSE_CUTOVER_ENABLED` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` són tots dos certs. Si no ho són, la ruta llegada continua disponible. Les línies 306 i 326–367 contenen `INSERT INTO factures` i `UPDATE inscripcions`. **No promocionar aquesta còpia a integració SIF tancada sense verificar flags, Redsys, ordre/certificats, callback, idempotència i desplegament.**

### 2.3 Intranet actual / cobrament

`codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php`:
- línia 11: restricció de mètode POST amb 405;
- línies 17–21: dependències del context/autenticació, actor, client i workspace;
- línies 27–34: càrrega del context, `assertSameOrigin` i `assertCanEdit` per rols;
- línies 82 i 189: crides a `issueInvoiceWithPayment` i `registerPayment`;
- **no s'ha trobat verificació CSRF explícita** en l'endpoint examinat; `LegacyInvoiceMutationAuthorization.php` té `assertCanEdit` i `assertSameOrigin`, però no implementa `assertCsrf` al tall revisat.

Dues rutes llegades encara criden mètodes mutadors amb dades de `$_GET`, sense guard de POST/CSRF identificat al mateix fitxer:
- `codi-drive/intranet-actual/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php`, línies 17–31;
- `codi-drive/intranet-actual/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php`, línies 17–34, també enviament de notificació.

**Prioritat P0 per al cutover UC-002**: contrastar el PR #242 (proposta de tombstones 410, POST, CSRF i preflight), executar proves dirigides i acreditar l'estat real del desplegament. No editar-los en aquesta migració documental ni deduir que PROD conté aquesta versió.

`codi-drive/intranet-actual/ajax/alumnes/sifRectificarFactura.php` exigeix POST i una verificació CSRF explícita; `ajax/sif/sifAeat.php` també exigeix POST i comprova un token CSRF de sessió. **No extrapolar les proteccions d'aquests endpoints a la resta d'accions.**

### 2.4 Intranet alumne

`codi-drive/intranet-alumne-actual/index.php` requereix `../config.php` (fora de la còpia), usa `isloggedin()` i inclou `inc/iniciaSessio.php`; aquest últim tampoc es troba al seu arbre de 96 fitxers. `ajax/cursos/obtenirUrlPagament.php` inclou set classes/utilitats locals (presentes al tall) i `../../../config.php` (extern al repositori d'aquesta còpia). Requereix inventari del context del campus/autenticació i una prova a entorn controlat; no és un paquet autònom només perquè es pugui moure a `intranet-alumne/`.

### 2.5 Tutors/col·laboradors i old-intranet

A nivell d'arbre, els 505 fitxers de `original/intranet-tutor/` coincideixen en ruta i SHA amb els seus homòlegs a `codi-drive/intranet-collaboradors/`. Aquesta última conté 3.012 fitxers sense homòleg al directori original de tutors. `old-intranet/` conté 760 fitxers. **Pendent:** mapa semàntic de tutors vs proveïdors, biblioteques, versions i punts econòmics/BD. No classificar en bloc, ni assumir que els 3.012 extres són codis desenvolupats.

## 3. Riscos i gates per a cada PR de moviment

| Prioritat | Risc concret | Criteri de desbloqueig |
|---|---|---|
| P0 | Credencials OAuth amb `client_secret` versionades a `original/intranet/fitxers/auth/` | Avaluar vigència, revocar/rotar quan correspongui i auditar altres secrets; no revelar valors ni editar original/ en aquest PR |
| P0 | Mutacions antigues per GET d'UC-002 a la còpia | PR de correcció, proves de tombstone i desplegament real acreditats |
| P1 | Callback de curs amb escriptura llegada condicionada per flags | Matriu Redsys/cutover/versió, confirmació de no doble escriptura i proves dirigides |
| P1 | Rutes actives en scripts i CI sota codi-drive | Inventari de consumidors, actualització atòmica i evidència del runner |
| P1 | Històric `documentacio-pendent-validacio/` i filtres documentals desfasats | Rename per PR separat, SHA i enllaços verificats, ciència de globs i watchers conservats |
| P1 | Config i scripts dependents del campus en portal alumne | Context de runtime, contractes i autenticació documentats |
| P2 | Fitxes UML i fonts DESENVOLUPAT vs ACTUAL PRODUCCIÓ | Triangulació ORIGINAL/PROD/DESENVOLUPAT/FINAL per UC amb SHA/proves |

## 4. Límits explícits i següent lot

Aquesta passada **no** és un escaneig exhaustiu de tots els PHP/JS del repositori: s'han llegit 11 workflows i una selecció de punts d'entrada, classes i scripts; s'ha fet existència per SHA per a les rutes literals de workflows, no la resolució de paths PHP construïts dinàmicament. No s'han executat PHP, JS, SQL, tests, correus, pagaments ni migracions. No s'ha desplegat res ni s'ha alterat `main`.

El següent lot ha d'obtenir, per aplicació, inventari complet d'entrades `include/require`, crides AJAX, regles .htaccess, connexions a DB, mutacions SQL, flags/config, cron/workers i compatibilitat PHP; després contrastar amb la ruta real de servidor i amb els PR de cada UC. **No moure cap executable abans d'aquesta cobertura.**

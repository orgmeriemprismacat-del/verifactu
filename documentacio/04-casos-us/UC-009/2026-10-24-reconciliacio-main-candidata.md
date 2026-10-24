# UC-009 — Reconciliació neta amb main (24/10/2026)

**Abast:** exclusivament UC-009 remissió AEAT, operació inactiva, guards de conciliació i dependències UC-054/077 ja preparades a la font. Sense merge, flags, FTP, DDL, SOAP ni activació.

## SHA i fonts immobilitzades

- `main` llegit: `62755589d449ea8ba2ce49a43f37bf2987e4bd74`.
- Font #1147: `bd4e4aa7b4813abb16577efe1ce318e6eca958a7`; ancestre comú `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`.
- Branca de sortida: `integration/uc009-main-sync-20261024`, **creada des de main**, sense reescriure història de #1147.
- Procedència original #1026/#995/#979/#975/#877 i dependències #924 UC-054 i #922 UC-077: la matriu i els SHA font continuen en `2026-10-18-manifest-integracio-selectiva.json`. No importar `original/` ni `codi-drive/` al runtime.

## Conciliació de tres arbres

La diferència candidata/ancestre contenia **139 paths**; comparada amb el main fixat: **20** ja coincidien, **118** només necessitaven promoció del mateix blob i **1** era concurrent i diferent (`sif/config/pay-domain-deployment.json`). Això **no** significa que els 570 commits pendents de l'antiga branca siguin errors: s'ha iniciat una successora neta sobre main i es conserven totes les novetats de les altres UC.

**Resolució del conflicte PAY:** mantenir l'inventari de main com a base, annexar només els set camins de la font #1147 que encara no hi eren; no treure'n cap. Inventari previst: **1064** SIF (1042 ja declarats a main + 7 de la candidata + 15 PHP/SQL de main inicialment no declarats), **128** WEB, **676** WEB-runtime, cap duplicat ni intersecció dels dos inventaris WEB. Es comprova la presència física declarada amb el Git tree complet sense truncament; el gate PHP read-only passa de recomptes històrics fixos a una instantània explícita de main. `web/inc/SifLegacySummaryReader.php` i totes les dependències posteriors de pagaments es preserven.

Els 118 blobs tenen la procedència SHA que consta al manifest anterior, excepte els complements que canvien expressament al lot actual (manifest PAY, verificador i registre de procedència). Els canvis específics de la UC són els serveis de resposta terminal, unicitat de darrera attempt, vinculació a registre fiscal, accés compartit i preflight, menú, JS i proves. No es crea un worker paral·lel.

## Recorrregut i errors

`run-aeat-worker.php` → preflight de destí/release/tipus → `SerialWorker` (GET_LOCK, head, fencing i HOLD) → registre/ledger immutable i evidència privada → SOAP únic al destí permès → estat terminal o `REVIEW/UNCERTAIN` → conciliació terminal o d'evidències sota lock i sense segon SOAP → API HMAC READ/RECONCILE.

- `SENT` **no** significa `ACCEPTED`; el read model i el panell preparat mantenen aquesta distinció.
- Última attempt amb número màxim empatat, hash/registre creuat, resultat contradit o evidència no vinculada: **409/REVIEW**, cap escriptura fiscal ni reenviament.
- Incertesa posterior a HTTP o fallada de persistència de `TiempoEsperaEnvio`: conservar resultat/evidència i HOLD fins a conciliació; no netejar HOLD automàticament.
- Dues entrades d'INTRANET conserven `503` **abans de sessió**, `SIF_AEAT_PRODUCTION_ENABLED="0"` a la plantilla. Menú no activat, cap SMTP o notificació real acreditada.

## Proves i qualificació

**PASS estàtic prepublicació:** SHA de 73 fonts i 65 complements de la font, 503 de les dues rutes i PROD OFF; comparació de tres arbres: 139 paths classificats sense conflictes de codi no resolts; inventari nou 1064/128/676, zero entrades duplicades, zero rutes inexistents als arbres main/candidata i cap solapament WEB.

**NO EXECUTAT en aquesta nova candidata:** comprovació PHP `check-integrated-manifest.php` dins checkout complet, suites `run-uc009-*.php`, Node/JS i lint natius del nou HEAD; MySQL 8, dos workers, HTTP/RBAC/CSRF/HMAC, certificat mTLS, AEAT TEST, custòdia PDF/QR, reconciliació física, SMTP i PRE/PROD. Els PASS antics són vàlids **només per al seu SHA**. GitHub Actions falla pre-runner: no es tracta com a test executat.

**Pendents separats:** #723 (subsanació/anul·lació i cobertura fiscal de les seves UC), #732 (traçabilitat de fonts antigues), política operativa UC-054 `PROP-UC054-QUEUE-HEAD-2026-10-18-01` pendent de ratificació, i verificació en entorn autoritzat. No qualificar funcionalitat fiscal no revalidada com completa.

**Estat:** desenvolupament del subrecorregut UC-009 **codificat a la candidata**; no fusionat ni desplegat; entrada operativa inactiva per decisió; global UC-009 encara **NO-GO** d'operació.

## Proves natives locals, posteriors al primer commit (24/10/2026)

**Evidència versionada:** [PHP pur 57 PASS sobre blobs exactes](../../05-proves-i-evidencies/UC-009/2026-10-24-php-pure-exact-blobs.json). S'ha executat PHP CLI 8.4.24 Linux en un arbre aïllat, amb **Git blob SHA verificat idèntic** per a tres guards i els seus tres runners oficials:

- `run-uc009-terminal-response-pure.php`: **25 PASS / 0 FAIL** (inclou resultats contradictoris, flags i HOLD).
- `run-uc009-record-binding-pure.php`: **12 PASS / 0 FAIL** (UUID, FK, ordre fiscal i identificadors no decimals).
- `run-uc009-latest-attempt-pure.php`: **20 PASS / 0 FAIL** (última attempt, empat, SELECT sota lock amb FakePDO i error PDO propagat).
- `php -l`: **6/6 PASS** (els sis fitxers exactes).

**Límit important:** autoload mínim local i `SifException::conflict` 409 simulat; aquests 57 casos purs no equivalen al bootstrap complet, MySQL real, transaccions concurrents, HTTP, mTLS ni proves d'entorn. GitHub Actions continua pre-runner; no atribuir-hi cap PASS.

## Correcció de clausura física 24/10/2026 — fonts de main omeses a l'inventari

La primera comprovació només demostrava que tots els fitxers **declarats** al manifest existien. Una segona verificació read-only ha inspeccionat **tots** els `sif/src/**/*.php`, `sif/public/api/**/*.php` i `sif/database/migrations/**/*.sql` de l'arbre Git recursiu actual: **847 fonts runtime PHP/SQL, 15 no declarades**. Els 15 fitxers són *ja presents a main* (UC-023/GRUP/PACK) i no s'han implementat de nou.

S'han afegit **només les 15 rutes a la llista `sifFiles`**, sense modificar codi UC-023/GRUP/PACK ni executar cap SQL. El paquet candidat conté ara **1064 SIF / 128 WEB / 676 WEB-runtime**, sense duplicats; el fitxer de manifest PAY i aquest recompte queden pinats al JSON de procedència. **847/847 fonts PHP/SQL declarades; 0 font física declarada absent.** El `main` base tenia 1042 entrades SIF i ometia aquests 15 runtime; el candidat recupera les 7 pròpies + 15 de clausura. Aquest pas **no** converteix cap funcionalitat d'altres UC en verificada ni desplegada.

**Estat de prova:** contrast estàtic amb Git tree SHA. El comparator PHP/Node complet contra un checkout executable de la branca encara és **NO EXECUTAT**, com també MySQL, migracions físiques i AEAT. La política del paquet no autoritza desplegar els 15 fitxers fins al GO separat.

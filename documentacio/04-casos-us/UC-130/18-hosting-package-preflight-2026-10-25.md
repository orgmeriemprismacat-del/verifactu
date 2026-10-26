# UC-130 · Paquet revisable i preflight de hosting

**25/10/2026 · Preparació tècnica; hosting no verificat; cap desplegament ni activació.**

L'allowlist [uc130-deployment-manifest.json](../../../intranet/config/uc130-deployment-manifest.json) separa els fitxers públics incrementals de la intranet, el PHP privat de SIF, la plantilla privada de configuració i els candidats SQL/eines/documents de revisió. El paquet no és una intranet autònoma. Requereix la sessió existent, ACL vigents, PHP 8.4, MySQL 8, WEB/INTRA/SIF coherents i el companion separat de l'owner PAY. No s'ha verificat cap d'aquests elements en hosting.

## Construcció revisable

Des de l'arrel del repositori, `python3 intranet/scripts/build-uc130-review-package.py` fa només inventari JSON. Comprova una allowlist explícita de fitxers Git seguits o staged, hashes dels bytes exactes, recorreguts i categories, i rebutja symlinks, binaris, secrets, `original/`, `codi-drive/`, tests i prototips. No executa filtres Git ni modifica l'índex. Per crear un artefacte local després de revisar/stagejar els fitxers:

```sh
python3 intranet/scripts/build-uc130-review-package.py --archive /workspace/work/uc130-review.tar.gz
```

La destinació només pot ser dins `/workspace/work/`; no s'escriuen binaris Git. L'arxiu conté `UC130-REVIEW-NOT-A-RELEASE/`, el pla i `SHA256SUMS`. **No s'ha d'extreure al DocumentRoot ni transferir-lo en bloc.** El DocumentRoot només rep els fitxers de categoria `public-intranet`, mantenint els camins relatius. Les eines CLI, SQL, documents, plantilla privada i SIF privat queden fora. El SHA HEAD, l'estat index/worktree i els hashes permeten revisar una preparació que encara tingui canvis locals; qualsevol edició posterior exigeix regenerar l'inventari i l'arxiu.

## Pla d'instal·lació per revisar abans d'autoritzar-lo

La següent seqüència no s'ha executat en hosting. L'operador ha de conservar `PRISMA_UC130_ENABLED` desactivat mentre recull evidències i prepara l'acceptació.

| Ordre | Candidat o dependència | Comprovació abans de continuar |
|---|---|---|
| 0 | Owner PAY canònic actual i companion separat | Reconciliar les dues branques owner i la seva única allowlist; veure el delta separat. No copiar tot `sif/`. |
| 1 | `uc130_commercial_groups_mysql8.sql` | Sis taules comercials INTRA; InnoDB, claus i expressió generated exactes. |
| 2 | `uc130_uc107_association_mysql8.sql` | Una taula INTRA i claus d'idempotència de registre/represa. |
| 3 | `uc130_payment_handoff_mysql8.sql` | Dues taules INTRA, snapshot immutable i journal de peticions. |
| 4 | `uc130_owner_checkout_mysql8.sql` | Una taula INTRA de coordinació/reconciliació de consentiment i owner. |
| 5 | `uc130_billing_consent_mysql8.sql`, al companion owner | Consentiment fiscal SIF explícit i previ a crear intents; revisió i autorització pròpies. |
| 6 | `uc130_receipt_fence_mysql8.sql` | Nou mutex SIF + sentinella `UC130-RF-1` + 27 triggers exactes sobre nou taules escriptores existents. Revisar contenció global i writers/replicació/cascades. |
| 7 | Fitxers públics incrementals + codi/configuració privats | Comprovar hashes instal·lats, DocumentRoot real, aliases, symlinks, usuari PHP i permisos d'accés. |
| 8 | Preflight i acceptació autenticada en entorn autoritzat | No convertir un PASS local en prova del hosting, banc o activació. |

Aquests candidats contenen `CREATE TABLE`/`CREATE TRIGGER` i no són un instal·lador idempotent. La represa segura és **inspeccionar primer**: si no hi ha cap objecte, preparar l'aplicació revisada; si tot coincideix exactament, no reexecutar; si hi ha instal·lació parcial o qualsevol diferència, aturar-se i preparar una reconciliació explícita. No afegir `IF NOT EXISTS` per ocultar divergències, no fer DROP ni tornar a aplicar el fitxer complet. MySQL pot fer commits implícits de DDL; una transacció embolcalladora no equival a rollback d'instal·lació.

## Configuració privada i permisos

La plantilla `intranet/uc130/runtime.example.php` és exemple de revisió. El runtime efectiu s'ha de crear fora del DocumentRoot, ser llegible per PHP i no quedar exposat per aliases o symlinks. `PRISMA_UC130_RUNTIME_FILE` apunta al fitxer privat. L'entrada manté fallada tancada sense `PRISMA_UC130_ENABLED=1`, entorn `development`/`test`, tres connexions MySQL separades amb les BD exactes, fence privat concret i configuració owner explícita. L'owner necessita autoload privat canònic, instància concreta del servei, secret HMAC de 32 bytes com a mínim i terminal; l'absència d'aquests elements no habilita substituts genèrics.

La plantilla només afegeix `owner_checkout` amb `PRISMA_UC130_OWNER_CONFIGURED=1` i tots els selectors explícits: `PRISMA_UC130_OWNER_AUTOLOAD`, DocumentRoot efectiu, `SIF_UC130_OWNER_DB_*`, `SIF_UC130_GRANT_SECRET`, `SIF_UC130_TERMINAL` i `SIF_UC130_PAY_BASE_URL`. Aquest selector de configuració no activa `PRISMA_UC130_ENABLED`, concedeix ACL ni autoritza el banc. Construeix l'owner canònic amb els col·laboradors existents de Prisma/USOC; no els elimina per adaptar UC130.

La plantilla privada PAY `intranet/uc130/pay-runtime.example.php`, seleccionada per `SIF_UC130_RUNTIME_FILE`, retorna només `commercial_db` i el mateix secret compartit. Usa `SIF_UC130_COMMERCIAL_DB_*` per una connexió comercial de lectura amb locking, separada del writer; la connexió SIF es carrega pel factory natiu de PAY. Aquesta plantilla exigeix `development`/`intra_dev`. El nou launch admet proves TEST locals, però el retorn de navegador canònic TEST encara no té un contracte acceptat; el circuit de navegador preparat queda limitat a DEV i no s'ha activat ni provat en hosting. Les credencials Redsys, callback i retorn segueixen el runtime privat natiu de PAY, sense duplicar-les en aquest exemple.

| Connexió | Capacitat mínima a revisar | Capacitat que no s'ha de concedir al lector |
|---|---|---|
| INTRA | SELECT a les dades necessàries i DML comercial delimitat; auditoria `uc130_audit_event` amb SELECT/INSERT | UPDATE/DELETE d'auditoria, DDL o GRANT d'ús ordinari |
| WEB comercial | SELECT a les sis fonts necessàries; `LOCK TABLES` per les cinc fonts bloquejades | INSERT/UPDATE/DELETE fiscal/econòmic, incloent `A_PAGAR` |
| SIF fence/lectura | SELECT a les nou fonts + mutex + `uc130_billing_consent`, UPDATE **només** al mutex, `REPLICATION CLIENT` i visibilitat exacta de triggers | INSERT/UPDATE/DELETE de les fonts financeres o del consentiment |
| SIF owner econòmic | PDO i credencials **separats** del lector; permisos canònics de l'owner, i SELECT/INSERT al consentiment immutable | UPDATE/DELETE del consentiment; no ampliar els permisos del lector amb els del writer |

MySQL 8.4 ha rebutjat `SELECT ... FOR UPDATE` amb SELECT sol en la fixture; SELECT + `LOCK TABLES` funciona en una connexió nova sense UPDATE fiscal. Els permisos nous poden requerir una nova connexió. La visibilitat del cos dels triggers exigeix revisar `TRIGGER`, que és també una capacitat DDL; no es presenta com un privilegi pur de lectura. El preflight manté aquest punt BLOCKED per revisió explícita d'operador i marca els permisos financers excessius com FAIL. Els rols/privilegis efectius no interpretables exigeixen revisió; no es publica `SHOW GRANTS` en brut.

## Preflight CLI i postcomprovacions

`intranet/scripts/uc130-preflight.php` només funciona per CLI i no s'ha de publicar. Sense arguments de BD no connecta ni avalua cap PHP de configuració privat. No mostra secrets, DSN, errors PDO en brut, cossos de configuració ni dumps d'entorn.

```sh
php intranet/scripts/uc130-preflight.php --document-root=/ruta/publica/intranet --runtime-file=/ruta/privada/uc130-runtime.php --receipt-fence-code=/ruta/privada/sif/src/Service/Uc130ReceiptFence.php --owner-autoload-code=/ruta/privada/sif/src/autoload.php
```

El mode `--database` usa només les credencials seleccionades per l'entorn (`SIF_LEGACY_INTRANET_DB_*`, `SIF_LEGACY_DB_*`, `SIF_DB_*`) i SQL de lectura/metadata. No passa contrasenyes per arguments. Només admet `SIF_ENV=development` amb `intra_dev/web_dev/sif_dev` o `test` amb `uc130_test/uc130_web_test/uc130_sif_test`. No té mode producció.

`--database --owner-database` afegeix la inspecció separada del writer amb `SIF_UC130_OWNER_DB_*`: mateixa BD SIF de l'entorn, MySQL 8, InnoDB, SELECT/INSERT de consentiment i absència d'UPDATE/DELETE de consentiment. No executa aquestes escriptures ni valida tots els permisos natius de l'owner, que romanen BLOCKED per revisió del seu contracte. El runtime exigeix `owner_checkout['sif']` com a PDO distint de les tres connexions comercials; no s'ha de reutilitzar ni ampliar la identitat `settings['sif']` de lectura/fence.

Comprova versions/extensions, hashes públics instal·lats i codi privat, engines InnoDB, claus úniques exactes, expressió `active_enrollment_id` stored i ordre de columna, sentinella, els 27 cossos/timing/events de triggers, cascades no protegides, flags `read_only/super_read_only`, absència de replicació entrant i capacitats de grants. Sense permís de metadata o sense visibilitat no inventa una instal·lació correcta. Una discrepància visible és FAIL; falta d'evidència és BLOCKED.

`--database --lock-probe` afegeix **explícitament** el fence concret: transacció de lectura amb locks transitoris, callback sense escriptures executat una vegada i rollback/alliberament. Aquest mode pot bloquejar breument writers i necessita coordinació en un entorn autoritzat; no crea rebuts/intents/factures. Sense aquest flag el probe queda BLOCKED. No s'executa cap DDL, GRANT, email, petició a PAY/banc ni canvi de flags.

La sortida és JSON amb checks `PASS`/`FAIL`/`BLOCKED`; exit 0/1/2 respectivament. `activation_authorized=false` i `hosting_flow_verified=false` es mantenen sempre. Un PASS només acredita el check amb aquell identificador; el runtime privat, el secret/terminal/objecte owner, aliases de vhost i acceptació humana no s'executen des del diagnòstic i queden explícitament pendents. L'operador ha de conservar el JSON junt amb la revisió privada, les proves autenticades de sessió/CSRF/rols i la decisió independent d'activació.

## Evidència local i dependències separades

`uc130_preflight_test.php`: **63 PASS**, fixtures locals aïllades PHP 8.4/MySQL 8.4.13, amb esquelet real dels candidats comercials i protocol real SIF; cobreix hashes/paths/config no executat, engine incorrecte, clau eliminada, generated alterat, body/sentinella/cascade incorrectes, permisos insuficients i grant de locking sense DML fiscal. No usa BD de hosting ni dades reals. `uc130_package_test.py`: **23 proves PASS** de límits de paquet, incloent dry-run sense escriptura/execució de filtres Git, índex en conflicte, arxiu determinista, hashes i rebuig de fonts no seguides, symlinks, binaris, secrets i destinacions insegures; les dues plantilles privades són una allowlist exacta i no poden entrar a l'àrea pública.

El [delta separat](../../../intranet/config/uc130-pay-manifest-delta.json) registra snapshots owner #976/#1099 i els fitxers privats a reconciliar. No modifica les allowlists compartides. El companion econòmic no s'inclou al paquet main: correspon al seu owner decidir la integració i manifest únic. No s'ha aplicat SQL/grants ni activat cap entorn, enviat correu o fet operació bancària.

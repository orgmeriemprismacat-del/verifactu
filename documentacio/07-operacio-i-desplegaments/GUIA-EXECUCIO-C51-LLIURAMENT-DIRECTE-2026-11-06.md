# Execució WEB/GESTIO/INTRA/SIF — lliurament directe C51


**Guia externa derivada per al lliurament directe del xat, 06/11/2026.**
Corregeix transport, rutes i instruccions d'execució. No altera el runtime,
els SQL, els inputs històrics, el perfil, el ledger ni els rebuts qualificats.

- Runtime immutable: commit `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`.
- Governança posterior: commit `1525a17e6c74f9d0d25be0b10bd12be7bb22335d`.
  `ACORD-APROVACIO-C51.md` aprova només les substitucions de cinc noms de
  trigger i dos CHECK delimitats. No cal repetir aquesta aprovació general.
- Guia de procedència conservada intacta a
  `runtime/source/documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C51-APLICACIO-2026-11-06.md`,
  SHA-256 `88b56d735bec18f18dae562bbe566c9aeacefed4c6a9ba6db1aca32b4a5d3bc8`.
- Correccions delimitades: arxiu únic amb sis originals; reutilització de la
  càpsula CODE-R3 sense checkout propietari; pla UPDATE C37 local; prefix PHP
  offline separat; aprovació general actual i enllaços relatius operatius.

**Límit:** les proves originals acrediten els seus àmbits i el tall aportat.
Aquest transport i aquesta revisió documental no són una nova migració
integral provada al nou entorn ni una confirmació de dades ja migrades.
L'entorn d'execució necessita Bash, PHP CLI, Python i accés MySQL real als
quatre destins per a les fases connectades; encara se n'ha de comprovar la
configuració. No s'executa SQL real des d'aquest xat.

Reservar almenys **5 GB d'espai privat disponible** per als 1,61 GB
d'originals descomprimits, el runtime, els 292 MB de preparació, els exports
i els logs. Els backups i el volum real dels exports poden exigir més espai.
La reconstrucció local del pla UPDATE ha mostrat un pic d'aproximadament
**1,05 GiB de RAM** en l'assaig offline; això no acredita els recursos de la
resta de fases ni la capacitat del nou entorn.

El complement d'un altre propietari es documenta separadament a
[suplement INTRA del propietari](suplement-intra-owner/LLEGIU-PRIMER.md).
La seva presència no és una instrucció d'aplicació automàtica ni substitueix
la revisió d'integració amb el runtime C51 immutable.

Els originals corresponen al tall aportat. No s'ha comparat un dump nou
amb totes les modificacions que ja s'hagin aplicat al destí. Abans de cada
fase connectada cal el preflight físic; un tercer estat queda en revisió.
No considerar suficients l'existència d'una taula ni l'absència d'un error
de phpMyAdmin per acreditar equivalència d'estructura i contingut.

Per aplicar la preparació lliurada no calen la fixture C41, els exports LAB
C50, el transport base de 504 MB ni el checkout UC011 independent. Es
conserven com a material històric. Regenerar completament la preparació
fiscal és una altra via, documentada a la guia de procedència, que sí exigeix
les seves dependències propietàries. Aquí es reutilitza la càpsula qualificada.

**Data:** 06/11/2026, Europe/Madrid. **PR:** #1410.
**Requisit pràctic:** PHP CLI i accés MySQL als quatre destins. phpMyAdmin
serveix per als diagnòstics i SQL revisats, però no executa els migradors PHP
ni els scripts Python d’aquest paquet. No s’instal·la cap entrada web nova
per exposar els migradors.
**Abast:** codi i procediment per aplicar una càrrega inicial del tall aportat,
verificar-la i incorporar més endavant un delta. Aquesta guia no registra
cap execució a les BD reals. L’excepció general estructural dels set objectes
exactes ja està aprovada a l’acord extern. La revisió física i el permís
específic del destí continuen sent obligatoris. Les proves s’acrediten amb els rebuts C51
que acompanyen la versió lliurada, sense reetiquetar els de C50.

La responsable no ha de dividir ni tornar a aportar els dumps per tancar el
codi d’aquesta versió. Els dumps del tall inicial serveixen per a la càrrega
inicial; els posteriors serviran per contrastar el que hagi canviat. El destí
real s’ha de comprovar abans d’aplicar el pla perquè ja conté dades i perquè
s’hi poden haver executat canvis parcials.

## Què és aquesta versió

C51 complementa la [guia C50](runtime/source/documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C50-2026-11-05.md) i conserva
el seu [mapa de taules i camps](runtime/source/documentacio/05-bases-de-dades/MIGRACIO-MATRIU-TAULES-CAMPS-2026-10-29.md),
els [ERD Mermaid](runtime/source/documentacio/05-bases-de-dades/MIGRACIO-MODELS-ERD-2026-10-29.md),
els materials i les decisions històriques. El canvi de C51 és la via d’aplicació
estructural DEV acotada dins del mateix `MigrationRunner`; no és un nou
importador fiscal, un segon ledger ni una reconstrucció de les BD.

Aquest kit s’utilitza per executar les eines revisades en espai privat fora
del DocumentRoot. El context de fonts és el de l’assaig de migració; no és
una instrucció per sobreescriure en bloc els canals del hosting o millores
posteriors de `main`. Qualsevol promoció o desplegament conserva el seu
procediment i revisió independents.

La [decisió EXEC51](runtime/source/00-control/01-governanca/EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51.md)
conserva la proposta històrica. L’acord extern posterior aprova les
substitucions exactes de cinc noms de trigger i dos noms de CHECK. La revisió
i el permís del destí concret encara són obligatoris: un permís pendent no
és aplicable. No es retira el guard LAB ordinari ni es pot esquivar canviant
el nom de la BD o repetint blocs de 14.

| Estat | Què acredita |
| --- | --- |
| Preparació i reproducció C50 | Les proves i els recomptes del tall aportat, el seu ZIP i els seus rebuts immutables. No acrediten el codi C51. |
| Implementació i assaig C51 | Només els fitxers revisats i els rebuts nous vinculats a la versió lliurada. El perfil `current91-c51` s’ha de verificar amb el seu SHA extern. |
| Preflight del destí | Servidor, esquema, permisos de lectura, metadades, dades i registres efectivament observats abans d’aplicar. Un dump anterior no substitueix aquesta lectura. |
| Aplicació DEV | Requereix operador autoritzat, pla físic actual, permís específic aprovat i comprovacions de cada fase. No s’afirma executada en aquesta guia. |
| Activació / hosting / tall | Acceptació dels canals i configuració efectiva; no queda autoritzada per la importació històrica ni per un resultat de laboratori. |

## Descàrrega, eines i espai privat

Descarregar del xat el paquet únic i contrastar-ne la suma SHA-256 externa.
Extreure'l en una carpeta privada nova. `MANIFEST-CONTINGUT.json` i
`SHA256SUMS.txt` descriuen el transport; `runtime-c51.zip` conserva intacte
el ZIP C51 qualificat de 55.019.398 bytes.

| Entrada a l'arrel | Ús |
| --- | --- |
| `runtime-c51.zip` | Runtime immutable; s'extreu a `runtime/`. |
| `originals/` | Sis fonts del tall; controls i preservació. No importar-les en bloc als destins. |
| `ACORD-APROVACIO-C51.md` | Aprovació general posterior al build; no és un permís físic de destí. |
| `GUIA-EXECUCIO-C51.md` | Aquestes tretze fases completes amb correccions de transport. |
| `MANIFEST-CONTINGUT.json`, `SHA256SUMS.txt` | Inventari i integritat del lliurament. |

Els noms exactes a `originals/` són `gestio (2).sql`, `web_dev (5).sql`,
`gestio_dev (5).sql`, `intra_dev (2).sql`, `intranet_prisma (3).sql` i
`sif_dev (5).sql`. El darrer és l'alternativa SQL acceptada i pinada pel
contracte, no un ZIP reanomenat. Les cinc primeres fonts sostenen els controls
C37 i de conflictes; SIF també és necessari per al postflight complet.
Els transports i les proves històriques es conserven separats, sense
reescriure'ls ni recalcular-ne hashes com si fossin C51.
Els materials personals, originals, deltes, plans, permisos, journals i rebuts
han de romandre fora de Git i del DocumentRoot, amb directoris 0700 i fitxers
0600. No publicar cap dump ni credencial a GitHub.

Calen Bash, PHP CLI amb PDO MySQL, mbstring i suport PharData/ZIP, i
Python 3.11 o superior; els helpers d’aquesta guia utilitzen `hashlib.file_digest`.
Les fases amb connexió Python usen PyMySQL. MySQL ha de ser compatible amb els contractes revisats; la versió
8.0.40 és la de les proves històriques. La configuració real i els privilegis
s’han de comprovar, inclosa la visibilitat completa de triggers. No hi ha
instal·lació de dependències ni GRANT/REVOKE implícits en el migrador.

Les ordres de lectura i d’aplicació d’aquesta guia són per a l’operador i la
finestra aprovats. L’agent del xat continua sense autorització per connectar
ni executar SQL real, incloses lectures, sobre els quatre noms DEV o producció.
Les credencials s’han de proporcionar pel mecanisme privat de l’entorn; no
les escriviu a les ordres, a captures o als fitxers de la PR.

Definiu aquests valors reals abans de seguir les ordres. El SHA del perfil es
pren del manifest extern revisat, no es tracta com autoritat pel simple fet
de calcular-lo sobre qualsevol fitxer local:

Primer, establir `C51_DELIVERY` amb el path absolut de la carpeta extreta,
fora de Git i del DocumentRoot. Els blocs comparteixen una sessió Bash
dedicada. Les primeres ordres només verifiquen i extreuen fitxers, sense SQL.

```sh
set -eu
set -C
umask 077
: "${C51_DELIVERY:?Path absolut de la carpeta privada extreta del paquet únic}"
C51_DELIVERY="$(cd "$C51_DELIVERY" && pwd -P)"
(cd "$C51_DELIVERY" && sha256sum -c SHA256SUMS.txt)
C51_KIT_ROOT="$C51_DELIVERY/runtime"
C51_CODE="$C51_KIT_ROOT/source"
C51_SOURCE_DIR="$C51_DELIVERY/originals"
C51_WORK="${C51_WORK:-$C51_DELIVERY/work-c51}"
C51_PROFILE_SHA256=e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302
C51_TOOLS="$C51_CODE/scripts/migration/4bd-2026-10-29"
C51_PREPARED="$C51_WORK/prepared-c51"
C51_ASSETS="$C51_KIT_ROOT/assets"
C51_APP_INPUT_INDEX="$C51_KIT_ROOT/application-inputs/application-input-index_PRIVATE.json"
C51_APP_INPUT_INDEX_SHA256=32b7c41d0d603c8ed9810accb99008f559fe0fa7dcb3ffcea855968369477290
c51_sha() {
  python3 - "$1" <<'PY_SHA'
import hashlib,sys
with open(sys.argv[1],'rb') as stream:
    print(hashlib.file_digest(stream,'sha256').hexdigest())
PY_SHA
}
python3 - "$C51_DELIVERY/runtime-c51.zip" "$C51_KIT_ROOT" "$C51_SOURCE_DIR" <<'PY_RUNTIME_EXTRACT'
import hashlib,os,stat,sys,zipfile
from pathlib import Path
os.umask(0o077)
archive=Path(sys.argv[1]);root=Path(sys.argv[2]);originals=Path(sys.argv[3])
assert root.is_absolute() and root.resolve()==root and not root.exists()
with archive.open('rb') as stream:
    assert hashlib.file_digest(stream,'sha256').hexdigest()=='76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde'
with zipfile.ZipFile(archive) as bundle:
    assert all(not info.filename.startswith('/') and '..' not in Path(info.filename).parts
               and not stat.S_ISLNK(info.external_attr>>16) for info in bundle.infolist())
    root.mkdir(mode=0o700)
    bundle.extractall(root)
for path in [root,*root.rglob('*')]:
    assert not path.is_symlink()
    os.chmod(path,0o700 if path.is_dir() else 0o600)
assert originals.is_dir() and originals.resolve()==originals
for path in [originals,*originals.iterdir()]:
    assert not path.is_symlink()
    os.chmod(path,0o700 if path.is_dir() else 0o600)
print('Runtime extret i originals en espai privat; cap SQL executat.')
PY_RUNTIME_EXTRACT
mkdir -m 700 "$C51_WORK"
```

En una represa, conservar el mateix `work-c51/`, els plans i journals. No
repetir els blocs d'extracció o creació de directoris exclusius: restablir les
variables i seguir la represa de la fase afectada amb noms de resultat nous.
Una extracció parcial es revisa; no es completa sobreescrivint a cegues.

Preparar un prefix PHP offline **sense PDO/mysqli**, amb ctype, mbstring i
PharData. El PHP d'aplicació necessita PDO MySQL i segueix separat. El bloc
següent comprova extensions sense carregar configuració d'aplicació ni BD;
no les instal·la. Si falta una extensió o PDO és estàtic i no es pot desactivar,
cal proporcionar un runtime offline compatible. `php -n` sol no és prova suficient:

Si el PHP habitual incorpora PDO estàtic, definir `C51_PHP_OFFLINE_BINARY`
amb el path privat d'un altre executable PHP compatible. El valor és una
ruta d'executable, no una cadena d'ordres ni credencials; el bloc el passa
com un únic argument. No s'assumeix que aquest runtime alternatiu ja existeixi.

```sh
C51_PHP_OFFLINE=("${C51_PHP_OFFLINE_BINARY:-php}" -n)
for C51_OFFLINE_EXTENSION in ctype mbstring phar; do
  if ! "${C51_PHP_OFFLINE[@]}" -r \
    'exit(extension_loaded($argv[1]) ? 0 : 1);' "$C51_OFFLINE_EXTENSION"; then
    C51_PHP_OFFLINE+=(-d "extension=$C51_OFFLINE_EXTENSION")
  fi
done
"${C51_PHP_OFFLINE[@]}" -r '
foreach (["ctype","mbstring","Phar"] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR,"PHP_OFFLINE_MISSING_EXTENSION\n"); exit(2);
    }
}
if (extension_loaded("PDO") || extension_loaded("mysqli") || !class_exists("PharData",false)) {
    fwrite(STDERR,"PHP_OFFLINE_RUNTIME_INCOMPATIBLE\n"); exit(2);
}
echo "PHP offline comprovat sense PDO/mysqli.\n";
'
```


El codi ha de pertànyer a la revisió C51 lliurada i el seu perfil ha de ser
`current91-c51`. Aplicar el perfil C50 sobre fonts C51 queda fora del contracte;
la verificació de hashes ha de rebutjar-ho. No adaptar a mà els pins o els
manifests per forçar l’admissió d’un conjunt diferent.

## Configuració de connexions sense secrets al paquet

| Consumidor | Variables privades i frontera |
| --- | --- |
| PHP SIF | `SIF_ENV=development`, `SIF_DB_DSN`, `SIF_DB_USER`, `SIF_DB_PASSWORD`. DSN explícit per a `sif_dev`; UUID verificat per les opcions del procediment. No carregar perfil productiu. |
| Lots Python WEB | `PRISMA_MIGRATION_WEB_DB_HOST`, `_USER`, `_PASSWORD`, `_PORT`, `_SERVER_UUID`. |
| Lots Python GESTIO | `PRISMA_MIGRATION_GESTIO_DB_HOST`, `_USER`, `_PASSWORD`, `_PORT`, `_SERVER_UUID`. |
| Lots Python INTRA | `PRISMA_MIGRATION_INTRA_DB_HOST`, `_USER`, `_PASSWORD`, `_PORT`, `_SERVER_UUID`. |
| Projecció documental WEB | Perfil JSON privat controlled-dev; entorn `WEB_BRIDGE_READ_DSN/USER/PASSWORD` i `WEB_BRIDGE_WRITE_DSN/USER/PASSWORD`. El compte de lectura i el d’escriptura tenen funcions diferents. |
| Postflight SIF | Perfil JSON privat controlled-readonly i compte SELECT-only; no requereix un compte d’escriptura. |

Els tres prefixos Python són les rutes dels lots no fiscals. Si hi ha un camp
scoped, el runner exigeix tots els camps de cada esquema seleccionat i no fa
fallback silenciós a un perfil compartit. `_PORT` és opcional i per defecte
3306. Cada `_SERVER_UUID` ha de ser real i revisat. No utilitzar el socket o
mapa LAB al hosting.

Els runners DDL WEB/INTRA/GESTIO i la finalització WEB conserven la seva
interfície global `PRISMA_MIGRATION_DB_*`. Per no confondre-la amb un únic
servidor compartit, aquest embolcall passa el perfil del canal **només a la
invocació corresponent**, sense editar fitxers o imprimir credencials:

```sh
c51_ddl_for() {
  C51_DDL_CHANNEL="$1"
  shift
  case "$C51_DDL_CHANNEL" in
    web)
      C51_DDL_HOST="${PRISMA_MIGRATION_WEB_DB_HOST:?}"
      C51_DDL_USER="${PRISMA_MIGRATION_WEB_DB_USER:?}"
      C51_DDL_PASSWORD="${PRISMA_MIGRATION_WEB_DB_PASSWORD:?}"
      C51_DDL_PORT="${PRISMA_MIGRATION_WEB_DB_PORT:-3306}"
      C51_DDL_UUID="${PRISMA_MIGRATION_WEB_DB_SERVER_UUID:?}" ;;
    gestio)
      C51_DDL_HOST="${PRISMA_MIGRATION_GESTIO_DB_HOST:?}"
      C51_DDL_USER="${PRISMA_MIGRATION_GESTIO_DB_USER:?}"
      C51_DDL_PASSWORD="${PRISMA_MIGRATION_GESTIO_DB_PASSWORD:?}"
      C51_DDL_PORT="${PRISMA_MIGRATION_GESTIO_DB_PORT:-3306}"
      C51_DDL_UUID="${PRISMA_MIGRATION_GESTIO_DB_SERVER_UUID:?}" ;;
    intra)
      C51_DDL_HOST="${PRISMA_MIGRATION_INTRA_DB_HOST:?}"
      C51_DDL_USER="${PRISMA_MIGRATION_INTRA_DB_USER:?}"
      C51_DDL_PASSWORD="${PRISMA_MIGRATION_INTRA_DB_PASSWORD:?}"
      C51_DDL_PORT="${PRISMA_MIGRATION_INTRA_DB_PORT:-3306}"
      C51_DDL_UUID="${PRISMA_MIGRATION_INTRA_DB_SERVER_UUID:?}" ;;
    *) return 2 ;;
  esac
  test -z "${PRISMA_MIGRATION_DB_SOCKET:-}" || return 2
  PRISMA_MIGRATION_DB_HOST="$C51_DDL_HOST" \
  PRISMA_MIGRATION_DB_USER="$C51_DDL_USER" \
  PRISMA_MIGRATION_DB_PASSWORD="$C51_DDL_PASSWORD" \
  PRISMA_MIGRATION_DB_PORT="$C51_DDL_PORT" \
  PRISMA_MIGRATION_DB_SERVER_UUID="$C51_DDL_UUID" "$@"
}
```

En el primer plan DDL, revisar explícitament `target_identity.schema` i
`target_identity.server_uuid` contra el destí aprovat; els apply tornen a
comparar la identitat inclosa al pla. No suposar que un host amb un nom de DEV
ja acredita el servidor. Les sessions mantenen FK/unique checks actius, UTC
i els modes estrictes exigits; no relaxar-los per encaixar una dada antiga.
No utilitzar `set -x`, imprimir l’entorn o incloure perfils amb secrets a Git.

El runner Python de lots exigeix, a cada connexió i abans d’escriure,
`STRICT_ALL_TABLES` i `NO_AUTO_VALUE_ON_ZERO` dins `@@SESSION.sql_mode`,
`@@SESSION.time_zone='+00:00'`, `foreign_key_checks=1` i `unique_checks=1`.
La ruta hosting fixa UTC però no estableix automàticament els modes SQL;
cal acreditar-los al compte/sessió real. Si no es compleixen, s’atura amb
`DATABASE_SESSION_GUARDS_MISSING`. Aquest és un requisit d’entorn, no una
fallada del hosting que s’hagi observat aquí: no s’hi ha connectat. No fer
SET GLOBAL ni relaxar modes/guards per obtenir un PASS. Qualsevol adaptació
requereix revisar la compatibilitat real i conservar la mateixa política de
files; no queda autoritzada per un resultat de laboratori.

## Ordre complet: les tretze fases

Aturar-se al primer error o REVIEW no explicat pel seu àmbit. Una sortida
correcta d’una fase no substitueix les comprovacions següents.

| Fase | Acció | Condició necessària per avançar |
| --- | --- | --- |
| 1 | Fixar i conservar el tall inicial i còpies de seguretat coherents dels destins | Hashes, recompte i procedència. L’original pot continuar operant després del tall inicial; el destí no ha de generar escriptures incompatibles durant la càrrega. No substituir el dump immutable. |
| 2 | Preflight de lectura dels quatre destins, inclosos canvis parcials ja efectuats | Servidor/UUID/esquema explícits; versió, taules, camps/defaults, índexs, FK/CHECK, engines, triggers/rutines, permisos de visibilitat, ledger i dades preexistents compatibles. Una col·lisió amb tercer contingut queda en revisió. |
| 3 | Estructura WEB/INTRA/GESTIO pels procediments existents | Plans frescos additius. Crear/verificar `idpag_sequence` amb el seu preparador, i revisar l’engine d’`estat` a GESTIO. No tornar a aplicar els SQL autònoms antics com a reparació cega. |
| 4 | Estructura SIF: revisar, obtenir proposta de permís, aprovar-la i aplicar pel mateix runner | 149 fonts canòniques; passos 1–90 del pla pendent via C51 i fase149 separada. Cap seed ni ledger manual. El permís extern ha de ser APROVAT i exacte; el pendent es rebutja. |
| 5 | Dades no fiscals: UPDATE aprovats i INSERT d’absents | Dry-run i verify de cada operació. Prioritat d’origen C37 només per a camps no fiscals aprovats; estat anterior o posterior exacte, sense sobreescriure un tercer estat. |
| 6 | Derivacions complexes i història administrativa GESTIO | Mateixos transformadors CURS/PACK/GRUP, alumnes i inscripcions; factures absents només amb còpia literal dels 24 camps. No convertir dades històriques en drets/pagaments operatius. |
| 7 | Permisos INTRA, finalització WEB i highwater IDPAG | Rols coneguts; 10/11/12/72 en quarantena. Finalització només després de verify complet dels lots. Highwater monòton amb escriptors aturats; no es reserva cap IDPAG. |
| 8 | Coexistència històrica UC011 | Estructura149 inactiva amb 148 predecessors exactes. Pla/permís històric finit i inspecció real del destí. Qualsevol activació del hold exigeix la seva aprovació operativa específica. |
| 9 | Import històric UC011 | Readiness específica conciliada, materials qualificats, originals abans de rectificatives, permisos corresponents i replay. No s’executen seeds per preparar l’històric. |
| 10 | Anotacions additives de duplicitat i llinatge | Documents ja presents; conservar material, imports i arestes crues. Parells d’event/auditoria i replays exactes, sense nous moviments fiscals o de diners. |
| 11 | Projeccions documentals WEB | Plans frescos amb UUID reals, preflight/apply/resume amb journal durable; conservar els 335 vincles anteriors i les sis exclusions individuals. Zero processats no prova compleció. |
| 12 | Postflight de les quatre BD i exports de resultat | Origen/destí/absents/divergents/orfes/exclosos per taula i cohort, relacions i preservació de dades preexistents. Comparar graf cru i efectiu, ledger, comptadors i absència d’efectes nous. Conservar REVIEW i desconeguts. |
| 13 | Acceptació dels propietaris i WEB→PAY al hosting | Configuració, URLs d’entorn, permisos efectius, lectors i circuits correctes. Migrar història no autoritza activar emissió, AEAT, Redsys, SMTP o nous cobraments. |

La càrrega inicial no necessita esperar un dump nou. Si el preflight mostra
que el destí ja no correspon al que es va comparar, es regeneren els plans
que depenen d’aquell estat; no es reescriuen els originals ni es força un
before antic sobre una dada nova.

## Matriu de controls, resultats i represa

| Procediment | Entrada que s’ha de conservar i revisar | Resultat / registre | Represa i motiu d’aturada |
| --- | --- | --- | --- |
| Preparador offline quatre BD | Sis originals, checkout propietari UC011 i perfil C51 amb SHA extern | `preparation_report.json`, deltes, lots i handoffs privats | Regeneració en directori nou; un hash o perfil diferent no s’adopta ni es reetiqueta. |
| Estructura WEB/INTRA/GESTIO | Pla privat per canal, identitat del destí i font canònica | Estat físic comprovable; els apply revaliden el mateix pla | Plans nous si canvia l’estat; un objecte divergent queda REVIEW. No usar SQL autònom SIF per registrar-lo a mà. |
| Estructura SIF prefix90 | Pla font, revisió física, proposta i permís extern aprovat, hashes i escriptors aturats | Resultat privat; 148 fonts totals registrades naturalment després de les postcondicions | Mateix pla/permís i output nou; seqüència contigua. Un tall DROP/CREATE trigger no és auto-recuperable. |
| Estructura149 | Pla font i revisió específica posterior als148 | Resultat privat i registre natural149 | Verificar els148 predecessors exactes; crear l’estructura no activa la barrera. |
| UPDATE C37 | Bundle i pla before/after dels976 conflictes aprovats | `source_update_execution_log.jsonl`, dry-run/apply/verify privats | Mateix pla/journal; before→after i after idempotent. Tercer estat, camp fora d’àmbit o canvi de metadades aturen. |
| INSERT no fiscal | Bundle, revisió de18 taules i prova viva dels conflictes | `batch_execution_log.jsonl`; verificació completa dels60 lots | Mateix bundle/journal, sense amagar taules. Comparar el resultat amb la prova UPDATE separada; REVIEW global conservat. |
| Còpia administrativa GESTIO | Bundle específic, SHA del manifest, aprovació i escriptors aturats | `administrative_invoice_copy_execution_log.jsonl`;24 camps originals | Missing-only i replay; una factura existent divergent o una col·lisió de numeració no es sobreescriu. |
| Finalització WEB / IDPAG | Revisió només15 taulesWEB, bundle i report de preparació | Pla/rebut de finalització i highwater monòton | Revalidació completa i mateix lock; no reservar IDPAG ni activar allocator. |
| RBAC INTRA | Export actual, snapshot/preview amb SHA, SQL missing-only revisat | SQL separat de prova ROLLBACK i aplicació COMMIT; nou snapshot posterior | Regenerar els absents des de snapshot nou. Rols absents en quarantena; cap grant inventat o sense font. |
| UC011 imports | Material374 qualificat, permís65 actual, permís8 finit i pares històrics preservats | Rebut per document/ronda, claim d’origen i auditoria canònica | Mateix input i idempotency key; mateix UUID al replay. Material, pare, número, cobertura, caducitat o hold divergents bloquegen. |
| Duplicitats / llinatge | Dos artefactes finits originals, els documents ja presents | Parells canònics event/auditoria i rebuts de les anotacions | Mateixos artefactes; replay sense un segon parell. No es canvien capçaleres, material o arestes crues. |
| Projecció WEB | Sis parells JSON/ZIP, perfil real, pla percohort i journal durable | Outbox i journal privats; `scope_remaining=0`, `outbox_scope_complete=true` | Repetir `apply` del mateix pla; revisar RETRY/REVIEW, lease perduda o falta de progrés. No existeix un mode històric `resume`. |
| Postflight | Bindings374 i perfil SELECT-only; quatre exports finals amb manifest i DATETIME INTRA explícit | Report global SIF i postflight offline quatreBD | Repetir en outputs nous. Un resum de selecció no accepta absències, divergències o revisió desconeguda del conjunt. |

Les ordres es fan en ordre, en una sessió Bash dedicada. `set -e` atura errors,
`set -C` impedeix sobreescriure reports per redirecció i cada directori nou
és una nova evidència. Les sortides de pla/revisió esperades es tracten
explícitament; no es desactiva l’aturada global per ignorar un error. Els punts
de revisió/aprovació que hi ha entre blocs són passos reals, no flags per
enganxar sense haver-ne complert les condicions.

## Recuperar i verificar el paquet de dades inicial ja preparat

Aquesta via reutilitza la càpsula CODE-R3; no executa `--mode prepare` ni
exigeix `C51_OWNER_CHECKOUT`. Manté els 861 fitxers preparats intactes. El
hash extern identifica la càpsula i el report qualificats. Aquestes ordres
són offline: no obren BD, no apliquen lots ni concedeixen permisos d'importació.

```sh
python3 - "$C51_KIT_ROOT/prepared/prepared-c51.zip" "$C51_WORK" <<'PY_PREPARED_EXTRACT'
import hashlib,os,stat,sys,zipfile
from pathlib import Path
os.umask(0o077)
archive=Path(sys.argv[1]);work=Path(sys.argv[2]);root=work/'prepared-c51'
assert work.is_dir() and work.resolve()==work and not root.exists()
with archive.open('rb') as stream:
    assert hashlib.file_digest(stream,'sha256').hexdigest()=='c0f9f86dcd43c561a48f04bf87e85be33a22537e593ca48cf57a8fc8de9cd539'
with zipfile.ZipFile(archive) as bundle:
    assert all(Path(info.filename).parts[0]=='prepared-c51'
               and not info.filename.startswith('/') and '..' not in Path(info.filename).parts
               and not stat.S_ISLNK(info.external_attr>>16) for info in bundle.infolist())
    bundle.extractall(work)
for path in [root,*root.rglob('*')]:
    assert not path.is_symlink()
    os.chmod(path,0o700 if path.is_dir() else 0o600)
print('Capsula preparada extreta amb modes privats, sense SQL.')
PY_PREPARED_EXTRACT
C51_REPORT_SHA256=50a91ea376209b090d499e8af74eab98530159ac71f1a282013a7ef57b3a1e8b
test "$(c51_sha "$C51_PREPARED/preparation_report.json")" = "$C51_REPORT_SHA256" || exit 2
python3 -B "$C51_TOOLS/prepare_four_db_migration.py" \
  --mode verify-package --prepared-dir "$C51_PREPARED" \
  --expected-report-sha256 "$C51_REPORT_SHA256" \
  --source-profile current91-c51 --source-profile-sha256 "$C51_PROFILE_SHA256"
```

La sortida esperada és `PREPARED_PACKAGE_VERIFIED_NOT_APPLIED`; no acredita el
destí. No passar `--source-dir`, `--uc011-owner-checkout` ni
`--prepare-invoice-migration` a `verify-package`: el CLI els rebutja.
La regeneració de la guia històrica es conserva documentada a la font
immutable; no forma part d'aquesta via de lliurament executable.

Revisar el report i la seva traça amb el manifest lliurat. Les dades sensibles
no van a stdout ni a Git. Els materials residuals, permisos finits i anotacions
C50 es conserven com a entrades qualificades separades; la generació genèrica
no converteix automàticament tots els candidats UC011 en un lot admès. Les
instruccions i controls locals del kit C50 continuen essent el contracte dels
374 materials, sense reusar els seus UUID o perfils de laboratori a DEV.

## Diagnòstic inicial a phpMyAdmin

Per obtenir l’UUID real i revisar metadades abans de preparar el perfil CLI,
seleccionar la BD SIF de destí a phpMyAdmin i executar només
[2026_11_06_sif_estructura_dest_readonly.sql](runtime/source/documentacio/05-bases-de-dades/diagnostics/2026_11_06_sif_estructura_dest_readonly.sql).
Conté set SELECT sobre variables de sessió/servidor i `information_schema`;
no fa USE, SET, DML, DDL ni CALL, i no consulta persones, factures, imports o
files del ledger. Conservar el resultat en privat amb servidor i moment de
captura. Una llista buida pot significar manca de visibilitat, no absència.
Aquest diagnòstic no acredita el contingut del ledger149, dades de governança
buides o permís d’aplicació; tampoc autoritza connexions de l’agent a DEV.

### Preflight de la sessió real dels comptes Python, abans de qualsevol DDL

La sessió de phpMyAdmin pot tenir modes diferents dels comptes i connexions
que usarà Python. L’operador ha d’executar aquest bloc de lectura **abans de
la fase3 estructural**, amb les mateixes rutes privades que els lots. Reutilitza
`nonfiscal_batch_runner.database_routes`; la connexió replica charset, UTC i
timeouts de la ruta hosting existent. Només consulta identitat i variables
de sessió, emet booleans/recomptes i es tanca sense modificar esquema o dades.
No fa SET SQL_MODE ni SET GLOBAL i no executa cap migrador.

```sh
: "${C51_SIF_SERVER_UUID:?UUID real del servidor SIF seleccionat i revisat}"
python3 - "$C51_TOOLS" <<'PY_ROUTE_SESSION_PREFLIGHT'
import json,sys
from pathlib import Path
try:
    sys.path.insert(0,str(Path(sys.argv[1]).resolve()))
    import pymysql
    import nonfiscal_batch_runner as batches
    schemas={'web_dev','gestio_dev','intra_dev'}
    routes=batches.database_routes(schemas)
    checked=0
    for schema in sorted(schemas):
        route=routes[schema]
        assert isinstance(route['expected_server_uuid'],str)
        db=pymysql.connect(host=route['host'],port=route['port'],user=route['user'],
            password=route['password'],database=schema,charset='utf8mb4',autocommit=True,
            cursorclass=pymysql.cursors.DictCursor,connect_timeout=8,read_timeout=30,
            write_timeout=30,init_command="SET SESSION time_zone='+00:00'")
        try:
            with db.cursor() as cursor:
                cursor.execute('SELECT DATABASE() AS name, @@server_uuid AS server_uuid, '
                    '@@SESSION.sql_mode AS mode, @@SESSION.foreign_key_checks AS fk, '
                    '@@SESSION.unique_checks AS uq, @@SESSION.time_zone AS tz')
                row=cursor.fetchone()
                assert row['name']==schema and row['server_uuid'].lower()==route['expected_server_uuid']
                valid=(row['fk']==1 and row['uq']==1 and row['tz']=='+00:00' and
                       {'STRICT_ALL_TABLES','NO_AUTO_VALUE_ON_ZERO'}.issubset(set(row['mode'].split(','))))
                if not valid:
                    print(json.dumps({'ok':False,'error_code':'DATABASE_SESSION_GUARDS_MISSING',
                                      'schema_or_data_writes':False}))
                    raise SystemExit(2)
                checked+=1
        finally:
            db.close()
    print(json.dumps({'ok':True,'schemas_checked':checked,'session_guards_verified':checked,
                      'schema_or_data_writes':False}))
except Exception:
    print(json.dumps({'ok':False,'error_code':'MIGRATION_ROUTE_SESSION_PREFLIGHT_BLOCKED',
                      'schema_or_data_writes':False}))
    raise SystemExit(2)
PY_ROUTE_SESSION_PREFLIGHT
```

Només continuar si comprova els tres esquemes. Un error de sessió, identitat,
visibilitat o credencials atura el procediment abans de qualsevol DDL. No
copiar-hi els modes observats en una altra connexió ni fer un canvi global
per obtenir un PASS: revisar la compatibilitat real amb el responsable de
l’entorn. El resultat d’aquest bloc també s’ha de conservar en privat; la
preparació del codi no afirma que ja s’hagi executat contra el hosting.

## Estructura dels canals WEB/INTRA/GESTIO

Amb connexions privades i UUID esperats configurats pels runners, preparar
plans nous. Aquest bloc és de lectura; no aplicar si conté REVIEW:

```sh
c51_ddl_for web python3 -B "$C51_TOOLS/additive_schema_runner.py" --mode plan   --schema web_dev --domain web --private-plan "$C51_WORK/web-structure-plan.json"
c51_ddl_for intra python3 -B "$C51_TOOLS/additive_schema_runner.py" --mode plan   --schema intra_dev --domain intra --private-plan "$C51_WORK/intra-structure-plan.json"
c51_ddl_for web python3 -B "$C51_TOOLS/prepare_idpag_sequence_schema.py" --mode plan   --schema web_dev --private-plan "$C51_WORK/web-idpag-structure-plan.json"
c51_ddl_for gestio python3 -B "$C51_TOOLS/prepare_gestio_estat_engine.py" --mode plan   --schema gestio_dev --private-plan "$C51_WORK/gestio-estat-engine-plan.json"   --zero-date-policy preserve-legacy
```

Després de la revisió i aprovació de cada pla, aplicar exactament els
fitxers revisats. Els guards exigeixen, segons l’operació,
`PRISMA_MIGRATION_DDL_APPROVED=YES`,
`PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES` i
`PRISMA_MIGRATION_ESTAT_WRITERS_QUIESCED=YES`. Aquests valors han d’expressar
la revisió i aturada d’escriptors reals; no s’estableixen automàticament en
l’exemple. No autoritzen els altres canals ni les excepcions SIF.

```sh
c51_ddl_for web python3 -B "$C51_TOOLS/additive_schema_runner.py" --mode apply \
  --schema web_dev --domain web --private-plan "$C51_WORK/web-structure-plan.json" \
  --confirm APPLY_REVIEWED_ADDITIVE_DDL
c51_ddl_for intra python3 -B "$C51_TOOLS/additive_schema_runner.py" --mode apply \
  --schema intra_dev --domain intra --private-plan "$C51_WORK/intra-structure-plan.json" \
  --confirm APPLY_REVIEWED_ADDITIVE_DDL
C51_IDPAG_CONFIRM="$(python3 - "$C51_WORK/web-idpag-structure-plan.json" <<'PY_IDPAG_ACTION'
import json,sys
with open(sys.argv[1],encoding='utf8') as stream:
    plan=json.load(stream)
assert plan['state']!='REVIEW'
action=plan['action']
assert action in ('CREATE_TABLE','ADD_SINGLETON_CHECK','NONE')
print('APPLY_REVIEWED_IDPAG_SCHEMA' if action=='CREATE_TABLE' else 'APPLY_REVIEWED_IDPAG_SINGLETON_CHECK')
PY_IDPAG_ACTION
)"
c51_ddl_for web python3 -B "$C51_TOOLS/prepare_idpag_sequence_schema.py" --mode apply \
  --schema web_dev --private-plan "$C51_WORK/web-idpag-structure-plan.json" \
  --confirm "$C51_IDPAG_CONFIRM"
c51_ddl_for gestio python3 -B "$C51_TOOLS/prepare_gestio_estat_engine.py" --mode apply \
  --schema gestio_dev --private-plan "$C51_WORK/gestio-estat-engine-plan.json" \
  --zero-date-policy preserve-legacy --confirm APPLY_REVIEWED_ESTAT_ENGINE
```

Els runners tornen a comparar l’estat físic abans d’escriure. Si ha canviat,
no es força el pla anterior. Després, repetir `--mode plan` amb noms de fitxer
nous per acreditar que no queden operacions pendents ni REVIEW. No reutilitzar
el SQL autònom antic que produïa l’error sintàctic d’`idpag_sequence`.

## Estructura SIF: revisió i aplicació C51

El `sif_pending_plan.json` preparat és el pla font revisat. La revisió física
C51 el vincula al servidor i a `sif_dev`. No utilitza el mètode ordinari
`MigrationRunner::migrate()` ni executa `seed()`. Les 149 fonts SQL i els
SHA del ledger es conserven; només el runner registra un pas complet.

El preparador i el handoff genèrics conserven les metadades
`prefix_above14_isolated_lab_only=true` i
`real_environment_transition_application_authorized=false`: descriuen la
via **ordinària**, que C51 manté bloquejada fora de LAB. No s’editen aquests
reports ni els 849 artefactes protegits per fer-los semblar autoritzats.
La via nova exigeix explícitament `--dev-transition-review` i, per escriure,
el permís extern `APPROVED` vinculat a la revisió concreta. És un gate separat;
ni el perfil C51 ni la generació del paquet aproven les substitucions a DEV.

El bloc següent fa la revisió de lectura quan l’operador té autorització per
al destí. El codi de sortida **1** és el de pla/revisió emesa i no és un PASS
d’aplicació; **2** és bloqueig. El mateix fitxer de sortida no pot preexistir.

```sh
C51_SOURCE_PLAN="$C51_PREPARED/sif_pending_plan.json"
C51_SOURCE_PLAN_SHA256="$(c51_sha "$C51_SOURCE_PLAN")"
C51_PREFIX_REVIEW="$C51_WORK/sif-dev-prefix90-review.json"
if php "$C51_CODE/sif/scripts/apply-structure-migration-prefix.php"   --plan --dev-transition-review   --reviewed-plan "$C51_SOURCE_PLAN"   --expected-plan-sha256 "$C51_SOURCE_PLAN_SHA256"   --expected-schema sif_dev --expected-server-uuid "$C51_SIF_SERVER_UUID"   --limit 90 --out-private "$C51_PREFIX_REVIEW"; then
  printf '%s\n' 'Codi de sortida inesperat: revisar abans de continuar.' >&2
  exit 2
else
  C51_REVIEW_RC=$?
  test "$C51_REVIEW_RC" -eq 1 || exit "$C51_REVIEW_RC"
fi
C51_PREFIX_REVIEW_SHA256="$(c51_sha "$C51_PREFIX_REVIEW")"
```

La revisió conté `permit_proposal`, amb estat
**PENDING_EXPLICIT_APPROVAL**. Extreure’n una còpia privada pendent; aquest
bloc no aprova res i no connecta la BD:

```sh
python3 - "$C51_PREFIX_REVIEW" "$C51_WORK/sif-dev-permit-proposal.json" <<'PY_PERMIT'
import json,os,sys
with open(sys.argv[1],encoding='utf8') as stream:
    proposal=json.load(stream)['permit_proposal']
assert proposal['status']=='PENDING_EXPLICIT_APPROVAL'
with os.fdopen(os.open(sys.argv[2],os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'w',encoding='utf8') as stream:
    json.dump(proposal,stream,indent=2,ensure_ascii=False)
    stream.write('\n')
PY_PERMIT
```

Revisar íntegrament el destí, fonts, ordre, contractes físics, dades, llista
de substitucions i condicions d’execució. Només després de l’acord humà
explícit, la persona autoritzada conserva un **fitxer nou** de permís aprovat,
canviant exclusivament `status` a `APPROVED` i completant `approval` amb les
claus `approved_by`, `approved_at`, `source_reference` i `scope_statement`.
Els primers tres camps identifiquen qui aprova, quan i la font verificable
de l’acord. El literal exacte de l’últim camp és
`ALLOW_ONLY_LISTED_TRIGGER_AND_CHECK_REPLACEMENTS_WITHOUT_DATA_DELETION_OR_HISTORICAL_INVOICE_OR_FISCAL_EFFECTS`.
No canviar cap binding, objecte, hash o contracte de la proposta. L’emissió
del permís pendent no és una aprovació, i emplenar el document sense l’acord
no n’estableix l’autoritat. Conservar el SHA revisat del fitxer aprovat.

Un cop existeix l’aprovació explícita i el permís aprovat corresponent, el
bloc d’execució real és aquest. Les variables de permís no són dades que el
migrador hagi d’inventar o emplenar amb un exemple:

```sh
: "${C51_DEV_PERMIT:?Fitxer privat del permís DEV aprovat per a aquesta revisió}"
: "${C51_DEV_PERMIT_SHA256:?SHA revisat del permís DEV aprovat}"
php "$C51_CODE/sif/scripts/apply-structure-migration-prefix.php"   --execute --dev-transition-review   --dev-transition-permit "$C51_DEV_PERMIT"   --expected-dev-transition-permit-sha256 "$C51_DEV_PERMIT_SHA256"   --reviewed-plan "$C51_SOURCE_PLAN"   --expected-plan-sha256 "$C51_SOURCE_PLAN_SHA256"   --expected-schema sif_dev --expected-server-uuid "$C51_SIF_SERVER_UUID"   --limit 90 --reviewed-prefix "$C51_PREFIX_REVIEW"   --expected-prefix-sha256 "$C51_PREFIX_REVIEW_SHA256"   --confirm APPLY_REVIEWED_DEV_SIF_STRUCTURE_WITH_APPROVED_OBJECT_REPLACEMENTS   --writers-quiesced --out-private "$C51_WORK/sif-dev-prefix90-result.json"
```

L’aprovació estructural només cobreix els cinc noms de trigger i dos de CHECK
finits d’EXEC51, repetits quan el pla canònic ho exigeix. No cobreix DROP TABLE,
DROP DATABASE, TRUNCATE, cap dada, seeds, GRANT/REVOKE o altres objectes. Es
refusen permís pendent, fonts divergents, ordre alterat, qualsevol destí o
servidor diferent i metadades/dades fora dels vectors qualificats.

Per a una represa o replay, usar el mateix pla, prefix, permís i hashes,
amb un nom nou per al fitxer de resultat. Comprovar primer l’estat que va
produir l’aturada. Un tercer estat no s’adopta: queda en revisió. No editar
el ledger. En particular, un tall entre DROP TRIGGER i CREATE deixa una
protecció absent i continua bloquejat; no s’afirma una reparació automàtica.
La represa després d’un CREATE complet abans del registre només s’admet
pels vectors exactes acreditats. MySQL DDL no és un rollback global.

Després dels 90 passos, la fase 149 utilitza la ruta específica existent:
`apply-structure-migration-prefix.php --coexistence-hold-schema`. Requereix
els 148 predecessors exactes. No activar el hold com a conseqüència de crear
l’estructura. El procediment i els requisits d’aquesta fase són els de la
secció de coexistència UC011 següent.

## Dades no fiscals, divisions i factures administratives

Els lots de `prepared-c51/batches/` provenen dels transformadors existents.
Inclouen còpies directes i projeccions de taules complexes; no cal executar
manualment un INSERT addicional per cada taula de destí. Els mapatges de
CURS/PACK/GRUP i inscripcions mantenen els seus IDs i relacions acreditades.
`gestio.intranet` és d’un altre circuit i continua exclosa; no és l’origen
`intranet_prisma` dels continguts INTRA.

Configurar les rutes privades per esquema amb els UUID esperats. El runner
admet rutes diferenciades; no pressuposar que els quatre canals resideixen
al mateix servidor o tenen el mateix compte. Els secrets no van al paquet.
No utilitzar `--lab-prefix` contra el hosting.

El manifest conserva els conflictes **del tall inicial** encara que les
actualitzacions s’hagin aplicat. No eliminar aquest índex per fer passar els
INSERT. Per al tall aportat són 979 files: 976 actualitzables C37 i tres
`web_dev.params` protegides fora de la còpia. El runner pot retornar **2 amb
REVIEW global esperat** i alhora tenir la selecció completament verificada;
no interpretar qualsevol sortida 2 com a èxit.

El pla UPDATE inclòs a la càpsula conserva paths forenses de la preparació.
No s'utilitza directament en una altra màquina ni se n'editen els paths a mà.
El bloc següent crida el mateix productor existent per generar un pla C37
local fora de la càpsula, a `work-c51/authoritative-local/`, amb els cinc
originals pinats i el mateix bundle. Crea `source_authoritative_updates.json`
i `summary.json`; revisar el resum abans d'aplicar: per aquest tall s'esperen
976 files de 18 taules i 2.790 camps canviats. Cal revisar el SHA del pla
local, que varia segons les rutes. No reutilitzar el SHA d'un altre ordinador.
El canvi de localització no canvia l'autoritat C37, els camps aprovats,
les dades before/after ni el bundle segellat.

El següent embolcall només desa el resultat i comprova les condicions
concretes del tall. No executa SQL propi, no canvia el JSON del runner ni
converteix el seu REVIEW global en PASS. Refusa errors, absències/divergències
inesperades, execucions parcials i qualsevol revisió pendent dins la selecció:

```sh
c51_capture_nonfiscal() {
  C51_CAPTURE_PHASE="$1"
  C51_CAPTURE_FILE="$2"
  shift 2
  test ! -e "$C51_CAPTURE_FILE" || return 2
  if "$@" > "$C51_CAPTURE_FILE"; then
    C51_CAPTURE_RC=0
  else
    C51_CAPTURE_RC=$?
  fi
  case "$C51_CAPTURE_RC" in 0|2) ;; *) return "$C51_CAPTURE_RC" ;; esac
  python3 - "$C51_CAPTURE_FILE" "$C51_CAPTURE_PHASE" <<'PY_BATCH_REPORT'
import json,sys
with open(sys.argv[1],encoding='utf8') as stream:
    report=json.load(stream)
phase=sys.argv[2]
assert report['all_batches_visited'] is True
assert report['all_selected_batches_visited'] is True
assert report['divergent']==0
assert report['initial_snapshot_conflict_rows']==979
if phase.startswith('update-'):
    assert report['operation']=='SOURCE_UPDATE_V1'
    assert report['missing']==0
    if phase=='update-dry':
        assert report['pending_updates']+report['already_present']==976
    else:
        assert phase in ('update-apply','update-verify')
        assert report['pending_updates']==0
        assert report['updated']+report['already_present']==976
        assert report['selected_review_required'] is False
        assert report['unresolved_snapshot_conflict_rows']==3
else:
    assert phase in ('copy-dry','copy-apply','copy-verify')
    assert report['verified_matching_snapshot_conflict_rows']==964
    assert report['unresolved_snapshot_conflict_rows']==15
    assert report['selected_review_required'] is False
    if phase!='copy-dry':
        assert report['missing']==0
print('Selecció comprovada; REVIEW global conservat al report original.'
      if phase!='update-dry' else 'Simulació C37 comprovada; cap dada aplicada.')
PY_BATCH_REPORT
}
C51_BATCHES="$C51_PREPARED/batches"
C51_UPDATES_LOCAL="$C51_WORK/authoritative-local"
python3 -B "$C51_TOOLS/prepare_private_authoritative_updates.py" \
  --source-dir "$C51_SOURCE_DIR" --bundle "$C51_BATCHES" \
  --out-private "$C51_UPDATES_LOCAL"
C51_UPDATES="$C51_UPDATES_LOCAL/source_authoritative_updates.json"
C51_UPDATES_SHA256="$(c51_sha "$C51_UPDATES")"
c51_capture_nonfiscal update-dry "$C51_WORK/nonfiscal-update-dry.json" \
  python3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode dry-run \
  --bundle "$C51_BATCHES" --update-plan "$C51_UPDATES" \
  --expected-update-plan-sha256 "$C51_UPDATES_SHA256"
```

Després de revisar el resultat i aprovar l’aplicació, conservar el pla i el
journal del mateix bundle. `PRISMA_MIGRATION_DEV_APPROVED=YES` i, per als lots
sensibles, `PRISMA_MIGRATION_REVIEWED_DATA_APPROVED=YES`, han d’expressar les
aprovacions reals prèvies; no s’estableixen automàticament per executar l’exemple.

```sh
c51_capture_nonfiscal update-apply "$C51_WORK/nonfiscal-update-apply.json" \
  python3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode apply --execute \
  --bundle "$C51_BATCHES" --update-plan "$C51_UPDATES" \
  --expected-update-plan-sha256 "$C51_UPDATES_SHA256" \
  --confirm APPLY_REVIEWED_NONFISCAL_SOURCE_UPDATES
c51_capture_nonfiscal update-verify "$C51_WORK/nonfiscal-update-verify.json" \
  python3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode verify \
  --bundle "$C51_BATCHES" --update-plan "$C51_UPDATES" \
  --expected-update-plan-sha256 "$C51_UPDATES_SHA256"
```

Reconstruir, amb l’eina existent, la prova dels 976 conflictes inicials
copiables. La llista prové de l’àmbit C37; s’exclouen els tres paràmetres de
configuració protegits. Aquesta preparació és offline i no dóna per resolta
cap fila: el runner tornarà a comparar-les en viu abans d’aplicar cada taula.

```sh
C51_CONFLICT_REVIEW="$C51_WORK/nonfiscal-postupdate-conflict-review.json"
python3 -B "$C51_TOOLS/snapshot_conflict_resolution.py" \
  --source-dir "$C51_SOURCE_DIR" --bundle "$C51_BATCHES" \
  --only-table gestio_dev.cobraments --only-table gestio_dev.informe_tutor \
  --only-table gestio_dev.mailing_centres --only-table web_dev.aula \
  --only-table web_dev.curs --only-table web_dev.cursos \
  --only-table web_dev.honoraris --only-table web_dev.info_pack \
  --only-table web_dev.informacio --only-table web_dev.inscripcions \
  --only-table web_dev.inscripcions_reptes --only-table web_dev.mailing \
  --only-table web_dev.packs --only-table web_dev.pagina \
  --only-table web_dev.perfils --only-table web_dev.personal \
  --only-table web_dev.recent_titulat --only-table web_dev.rel_cuho \
  --out-private "$C51_CONFLICT_REVIEW"
C51_CONFLICT_REVIEW_SHA256="$(c51_sha "$C51_CONFLICT_REVIEW")"
c51_capture_nonfiscal copy-dry "$C51_WORK/nonfiscal-insert-dry.json" \
  python3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode dry-run \
  --bundle "$C51_BATCHES" --conflict-review "$C51_CONFLICT_REVIEW" \
  --expected-conflict-review-sha256 "$C51_CONFLICT_REVIEW_SHA256"
c51_capture_nonfiscal copy-apply "$C51_WORK/nonfiscal-insert-apply.json" \
  python3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode apply --execute \
  --bundle "$C51_BATCHES" --conflict-review "$C51_CONFLICT_REVIEW" \
  --expected-conflict-review-sha256 "$C51_CONFLICT_REVIEW_SHA256" \
  --confirm APPLY_REVIEWED_NONFISCAL_DEV_BATCHES
c51_capture_nonfiscal copy-verify "$C51_WORK/nonfiscal-insert-verify.json" \
  python3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode verify \
  --bundle "$C51_BATCHES" --conflict-review "$C51_CONFLICT_REVIEW" \
  --expected-conflict-review-sha256 "$C51_CONFLICT_REVIEW_SHA256"
```

Només avançar si cada comprovació de selecció acaba correctament. L’UPDATE
cobreix els 976 conflictes i conserva REVIEW global de tres paràmetres. Els
INSERT visiten 37 taules amb lots i comproven 964 conflictes: el seu REVIEW
global conserva 15 files, de les quals 12 ja estan comprovades en el report
UPDATE de les quatre taules sense lot d’INSERT —6 a `gestio_dev.mailing_centres`,
4 a `web_dev.info_pack`, 1 a `web_dev.personal`, 1 a `web_dev.recent_titulat`—
i tres són els paràmetres protegits. Conservar els dos reports: el resum d’un
sol àmbit no constitueix prova global ni aprova aquests paràmetres. En la represa conservar els
mateixos bundles i journals i usar noms nous per als reports; no esborrar
journal ni limitar taules per amagar files encara pendents.

La còpia administrativa de factures GESTIO és un perfil diferent. Conserva
24 camps originals i no sobreescriu les factures existents. El lot de 65
absents és el del tall aportat; un dump posterior pot donar un recompte
nou i exigeix una reconciliació nova. Aquesta fase no escriu a SIF:

```sh
C51_ADMIN_COPY="$C51_PREPARED/administrative_missing_copy"
C51_ADMIN_MANIFEST_SHA256="$(c51_sha "$C51_ADMIN_COPY/manifest.json")"
python3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode dry-run   --bundle "$C51_ADMIN_COPY" --administrative-invoice-copy   --expected-administrative-manifest-sha256 "$C51_ADMIN_MANIFEST_SHA256"
```

Per aplicar-la, a més del guard DEV general s’exigeixen
`PRISMA_MIGRATION_ADMINISTRATIVE_INVOICE_COPY_APPROVED=YES` i
`PRISMA_MIGRATION_FACTURES_WRITERS_QUIESCED=YES`. Usar el mateix bundle amb
`--mode apply --execute --confirm APPLY_REVIEWED_ADMINISTRATIVE_INVOICE_COPY`
i després `--mode verify`, mantenint les dues opcions específiques de còpia
i SHA del manifest. No barrejar aquesta execució amb un update-plan no fiscal.

La finalització WEB requereix una revisió separada **només WEB**. La revisió
anterior també inclou GESTIO i no satisfà aquesta frontera. Generar el nou
control amb les 15 taules WEB copiables i fer plan/apply amb el mateix control:

```sh
C51_WEB_CONFLICT_REVIEW="$C51_WORK/web-postupdate-conflict-review.json"
python3 -B "$C51_TOOLS/snapshot_conflict_resolution.py" \
  --source-dir "$C51_SOURCE_DIR" --bundle "$C51_BATCHES" \
  --only-table web_dev.aula --only-table web_dev.curs --only-table web_dev.cursos \
  --only-table web_dev.honoraris --only-table web_dev.info_pack \
  --only-table web_dev.informacio --only-table web_dev.inscripcions \
  --only-table web_dev.inscripcions_reptes --only-table web_dev.mailing \
  --only-table web_dev.packs --only-table web_dev.pagina \
  --only-table web_dev.perfils --only-table web_dev.personal \
  --only-table web_dev.recent_titulat --only-table web_dev.rel_cuho \
  --out-private "$C51_WEB_CONFLICT_REVIEW"
C51_WEB_CONFLICT_REVIEW_SHA256="$(c51_sha "$C51_WEB_CONFLICT_REVIEW")"
c51_ddl_for web python3 -B "$C51_TOOLS/finalize_web_data_migration.py" --mode plan \
  --schema web_dev --bundle "$C51_BATCHES" \
  --preparation-report "$C51_PREPARED/preparation_report.json" \
  --conflict-review "$C51_WEB_CONFLICT_REVIEW" \
  --expected-conflict-review-sha256 "$C51_WEB_CONFLICT_REVIEW_SHA256" \
  --private-plan "$C51_WORK/web-finalization-plan.json"
```

Aquest plan requereix ja `PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES`. Revisar
el resultat: prova tots els lots WEB i les coincidències de les 15 taules
amb conflictes, incloses les que no tenien INSERT. El seu REVIEW global
d’àmbits aliens es conserva. Després de la revisió, aplicar el mateix pla:

```sh
c51_ddl_for web python3 -B "$C51_TOOLS/finalize_web_data_migration.py" --mode apply \
  --schema web_dev --bundle "$C51_BATCHES" \
  --preparation-report "$C51_PREPARED/preparation_report.json" \
  --conflict-review "$C51_WEB_CONFLICT_REVIEW" \
  --expected-conflict-review-sha256 "$C51_WEB_CONFLICT_REVIEW_SHA256" \
  --private-plan "$C51_WORK/web-finalization-plan.json" \
  --confirm APPLY_REVIEWED_WEB_DATA_HIGHWATER
```

La finalització ja utilitza el reconciliador canònic d’IDPAG sota el seu lock.
Si després hi ha una altra càrrega que conserva IDPAG, tornar a preparar i
revisar el highwater amb `reconcile_idpag_highwater.py --mode plan` i després
`--mode apply --confirm APPLY_REVIEWED_IDPAG_HIGHWATER`, `--schema web_dev` i
el mateix `--private-plan` nou, sempre amb escriptors aturats. No es redueix
un highwater existent ni es reserva un IDPAG nou.

## INTRA i permisos

Després de la còpia INTRA, obtenir un export actual coherent del destí i
conservar-lo en privat. El snapshot antic anterior a la còpia no serveix per
emetre permisos. Els scripts existents exporten el JSON a partir del dump,
previsualitzen, emeten INSERT missing-only i comproven el hash de cada camp
ACL a la mateixa inserció. No hi ha un nou escriptor de permisos C51.

```sh
: "${C51_INTRA_CURRENT_DUMP:?Export privat d’intra_dev posterior a la còpia}"
: "${C51_INTRA_CURRENT_DUMP_SHA256:?SHA revisat de l’export actual d’intra_dev}"
C51_RBAC_SNAPSHOT="$C51_WORK/intra-rbac-current.json"
python3 -B "$C51_TOOLS/export_intra_rbac_snapshot.py" \
  --current-target-dump "$C51_INTRA_CURRENT_DUMP" \
  --expected-sha256 "$C51_INTRA_CURRENT_DUMP_SHA256" \
  --source-schema intra_dev --out-private "$C51_RBAC_SNAPSHOT" \
  --private-report "$C51_WORK/intra-rbac-export-report.json"
python3 -B "$C51_CODE/scripts/migration/prepare_intra_rbac_backfill.py" \
  --input "$C51_RBAC_SNAPSHOT" --partial-known-only \
  --report "$C51_WORK/intra-rbac-preview.json"
C51_RBAC_PREVIEW_SHA256="$(python3 - "$C51_WORK/intra-rbac-preview.json" <<'PY_RBAC_SHA'
import json,sys
with open(sys.argv[1],encoding='utf8') as stream:
    print(json.load(stream)['snapshot_sha256'])
PY_RBAC_SHA
)"
```

Revisar `expected_rows`, `existing_rows`, `missing_rows`, camps normalitzats i
referències en quarantena. L’aprovació ja acordada és rols coneguts i navegació
READ amb identificadors exactes. Els flags següents expressen aquesta decisió
sobre el snapshot revisat concret; no inventen rols ni permisos:

```sh
python3 -B "$C51_CODE/scripts/migration/prepare_intra_rbac_backfill.py" \
  --input "$C51_RBAC_SNAPSHOT" --partial-known-only \
  --approve-sha256 "$C51_RBAC_PREVIEW_SHA256" \
  --approve-partial-known --approve-function-read \
  --emit-sql "$C51_WORK/intra-rbac-reviewed-rollback.sql" \
  --report "$C51_WORK/intra-rbac-emission-report.json"
```

El SQL existent acaba expressament en `ROLLBACK;`: importar-lo tal com surt
no conserva els permisos. El seu contracte exigeix revisió manual abans de
substituir aquell tancament per `COMMIT;`. Amb escriptors INTRA aturats, snapshot
encara vigent i aplicació aprovada, generar una còpia d’aplicació sense tocar
el fitxer revisat original ni els seus INSERT:

```sh
: "${C51_INTRA_SQL_APPLY_APPROVED:?L’operador ha d’acreditar YES després de revisar el SQL i aturar escriptors INTRA}"
test "$C51_INTRA_SQL_APPLY_APPROVED" = YES || exit 2
python3 - "$C51_WORK/intra-rbac-reviewed-rollback.sql" \
  "$C51_WORK/intra-rbac-reviewed-commit.sql" "$C51_RBAC_PREVIEW_SHA256" <<'PY_RBAC_COMMIT'
import os,sys
from pathlib import Path
source=Path(sys.argv[1]).read_text(encoding='utf8')
assert source.splitlines().count('ROLLBACK;')==1
assert source.splitlines().count('COMMIT;')==0
assert '-- PRIVATE DATA MIGRATION: verified snapshot SHA256: '+sys.argv[3] in source
approved=source.replace('\nROLLBACK;\n','\nCOMMIT;\n')
assert approved!=source
with os.fdopen(os.open(sys.argv[2],os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'w',encoding='utf8') as stream:
    stream.write(approved)
PY_RBAC_COMMIT
c51_sha "$C51_WORK/intra-rbac-reviewed-commit.sql"
```

Revisar el SHA de la còpia d’aplicació i importar-la només a `intra_dev`, amb
el compte i servidor del preflight. Si s’utilitza MySQL CLI, el perfil privat
ha d’estar fora de Git i contenir les credencials del destí correcte; no passar
la contrasenya per arguments:

```sh
: "${C51_INTRA_MYSQL_DEFAULTS:?Perfil privat MySQL revisat per al servidor INTRA correcte}"
C51_INTRA_ACTUAL_IDENTITY="$(mysql --defaults-extra-file="$C51_INTRA_MYSQL_DEFAULTS" \
  --database=intra_dev --batch --skip-column-names \
  --execute='SELECT DATABASE(), @@server_uuid')"
C51_INTRA_EXPECTED_IDENTITY="$(printf '%s\t%s' intra_dev "${PRISMA_MIGRATION_INTRA_DB_SERVER_UUID:?}")"
test "$C51_INTRA_ACTUAL_IDENTITY" = "$C51_INTRA_EXPECTED_IDENTITY" || exit 2
mysql --defaults-extra-file="$C51_INTRA_MYSQL_DEFAULTS" --database=intra_dev \
  < "$C51_WORK/intra-rbac-reviewed-commit.sql"
```

Després de l’aplicació, obtenir un **export nou** i repetir exportador i preview
amb noms de sortida nous. Per al subconjunt conegut, `missing_rows` ha de ser
zero en els tres dominis; no es permeten grants existents sense justificació
als originals. Si una guarda de camp impedeix alguna inserció, aturar-se,
conservar els reports i regenerar des del snapshot nou: no substituir-la per
un INSERT sense condició ni donar la còpia parcial per completada.

La política conserva els rols coneguts i deixa 10/11/12/72 en quarantena.
READ en funcionalitats és visibilitat i navegació del menú; no limita ni
concedeix les accions internes de les pantalles. No inventar rols absents,
grants o historial. La readiness de l’autoritzador INTRA es comprova amb el
propietari del canal. Aquesta operació no modifica el ledger de migracions SIF.

## UC011, coexistència i anotacions

Hi ha tres comprovacions diferents; no s’han de presentar com una sola:

1. **Estructura i ledger SIF:** les fonts i els passos físics de la fase4,
   inclosa la ruta149 quan correspongui. No executar seeds implícitament.
2. **Readiness específica d’importació UC011:** el servei propietari crida
   `HistoricalInvoiceLegacyCoveragePreflight` abans d’escriure. Exigeix
   `schema_state=APPLIED`, hash i registre canònics, backfill conciliat i
   totes les famílies de bloqueig presents i amb valor enter zero. Una taula
   creada amb el mateix nom no satisfà el contracte. Aquest gate no requereix
   executar automàticament tots els seeds. Els imports C50 acrediten el gate
   al seu fixture de laboratori, no al servidor DEV d’avui.
3. **Readiness operativa global:** `MigrationRunner::inspect()` informa
   separadament de tots els seeds i altres contractes de l’aplicació. Es
   preserven les files i registres ja existents. Una falta s’ha de tractar
   amb el propietari abans d’activar el servei, no afegir seeds a aquesta
   importació històrica ni modificar-ne manualment el ledger.

La fase149 crea la barrera de coexistència inactiva. Després dels 148
predecessors exactes, revisar-la i aplicar-la per la ruta canònica següent,
sense `--limit` ni el flag del permís prefix90:

```sh
C51_HOLD_SCHEMA_REVIEW="$C51_WORK/sif-coexistence-schema-review.json"
if php "$C51_CODE/sif/scripts/apply-structure-migration-prefix.php" \
  --plan --coexistence-hold-schema \
  --reviewed-plan "$C51_SOURCE_PLAN" \
  --expected-plan-sha256 "$C51_SOURCE_PLAN_SHA256" \
  --expected-schema sif_dev --expected-server-uuid "$C51_SIF_SERVER_UUID" \
  --out-private "$C51_HOLD_SCHEMA_REVIEW"; then
  printf '%s\n' 'Codi de pla inesperat: revisar abans de continuar.' >&2
  exit 2
else
  C51_REVIEW_RC=$?
  test "$C51_REVIEW_RC" -eq 1 || exit "$C51_REVIEW_RC"
fi
C51_HOLD_SCHEMA_REVIEW_SHA256="$(c51_sha "$C51_HOLD_SCHEMA_REVIEW")"
```

Després de revisar el resultat i aprovar l’aplicació estructural:

```sh
php "$C51_CODE/sif/scripts/apply-structure-migration-prefix.php" \
  --execute --coexistence-hold-schema \
  --reviewed-plan "$C51_SOURCE_PLAN" \
  --expected-plan-sha256 "$C51_SOURCE_PLAN_SHA256" \
  --expected-schema sif_dev --expected-server-uuid "$C51_SIF_SERVER_UUID" \
  --reviewed-prefix "$C51_HOLD_SCHEMA_REVIEW" \
  --expected-prefix-sha256 "$C51_HOLD_SCHEMA_REVIEW_SHA256" \
  --confirm APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA \
  --writers-quiesced --out-private "$C51_WORK/sif-coexistence-schema-result.json"
```

Aquesta ordre no activa el hold. No usa l’excepció del permís prefix90 per
saltar predecessors; si falta un registre o una definició exacta, queda
bloquejada. La barrier activa requerida pel permís històric65 és una operació
posterior explícita, descrita a continuació.

### Entrades privades i controls locals

El paquet incorpora `application-input-index_PRIVATE.json`, format
`C51_PRIVATE_APPLICATION_INPUT_INDEX_V1`, i les dependències materials que
assenyala. Els paths `.file` són relatius a l’arrel del kit extret; no usar els
paths `source_path` de procedència històrica com a dependències operatives.
El report ordinari65 es genera en la preparació nova; la resta de fitxers
històrics es conserva byte per byte, inclosos els onze dependencies del
manifest conegut R i els sis parells JSON/ZIP de projecció.

```sh
: "${C51_KIT_ROOT:?Arrel absoluta del kit privat C51 extret i verificat}"
: "${C51_APP_INPUT_INDEX:?Path absolut de application-input-index_PRIVATE.json lliurat}"
: "${C51_APP_INPUT_INDEX_SHA256:?SHA extern revisat de l’índex privat d’entrades}"
C51_ASSETS="$C51_KIT_ROOT/assets"
C51_CONTROLS="$C51_WORK/controls-c51"
python3 "$C51_ASSETS/tools/bootstrap-c50-controls.py" \
  --package-dir "$C51_ASSETS" \
  --assets-sha256 25374b46ac38681c72cb46133b803b9a27592534dc376c29142a0748a7023115 \
  --runtime-dir "$C51_CODE" --controls-dir "$C51_CONTROLS"
C51_LOCAL_CONTROL_SHA256="$(c51_sha "$C51_CONTROLS/local-controls_PRIVATE.json")"
"${C51_PHP_OFFLINE[@]}" "$C51_ASSETS/tools/verify-c50-offline.php" \
  "$C51_CONTROLS/local-controls_PRIVATE.json" "$C51_LOCAL_CONTROL_SHA256"
```

Són les eines de controls portables existents, reutilitzades amb fonts C51
revisades i actius immutables C50; no importen res ni carreguen configuració
de BD. Generen referències locals noves, mantenint els 374 inputs, materials
i permisos finits. El rebut C51 de la versió lliurada ha de vincular aquesta
combinació; un rebut R7 antic no és prova de les fonts C51.

Comprovar l’índex i crear només un fitxer de localitzacions privades. No es
modifica cap input històric ni es creen permisos aprovats:

```sh
C51_APP_LOCATIONS="$C51_WORK/application-input-locations.json"
python3 - "$C51_APP_INPUT_INDEX" "$C51_APP_INPUT_INDEX_SHA256" \
  "$C51_KIT_ROOT" "$C51_PREPARED" "$C51_APP_LOCATIONS" <<'PY_APP_LOCATIONS'
import hashlib,json,os,sys
from pathlib import Path
index_path=Path(sys.argv[1])
raw=index_path.read_bytes()
assert hashlib.sha256(raw).hexdigest()==sys.argv[2]
index=json.loads(raw)
assert index['format']=='C51_PRIVATE_APPLICATION_INPUT_INDEX_V1'
assert index['paths_relative_to']=='extracted_kit_root'
root=Path(sys.argv[3]).resolve()
prepared=Path(sys.argv[4]).resolve()
def ref(entry):
    relative=Path(entry['file'])
    assert not relative.is_absolute() and '..' not in relative.parts
    target=root/relative
    assert target.resolve()==target and target.is_file() and not target.is_symlink()
    with target.open('rb') as stream:
        actual=hashlib.file_digest(stream,'sha256').hexdigest()
    assert actual==entry['sha256'] and target.stat().st_size==entry['bytes']
    return {'file':str(target),'sha256':actual,'bytes':target.stat().st_size}
known=index['coex65']['known_r_manifest']
for dependency in known['bound_dependencies']:
    ref(dependency)
ordinary_relative=Path(index['coex65']['ordinary_report']['runtime_prepared_relative'])
assert not ordinary_relative.is_absolute() and '..' not in ordinary_relative.parts
ordinary=prepared/ordinary_relative
assert ordinary.resolve()==ordinary and ordinary.is_file()
with ordinary.open('rb') as stream:
    ordinary_sha=hashlib.file_digest(stream,'sha256').hexdigest()
cohorts=[{'name':row['name'],'count':row['count'],
          'source':ref(row['source']),'handoff':ref(row['handoff'])}
         for row in index['documentary_cohorts']]
assert len(cohorts)==6 and sum(row['count'] for row in cohorts)==368
locations={'coex65':{'ordinary_report':{'file':str(ordinary),'sha256':ordinary_sha},
                     'known_r_manifest':ref(known)},'documentary_cohorts':cohorts}
with os.fdopen(os.open(sys.argv[5],os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'w',encoding='utf8') as stream:
    json.dump(locations,stream,indent=2,ensure_ascii=False)
    stream.write('\n')
PY_APP_LOCATIONS
C51_APP_LOCATIONS_SHA256="$(c51_sha "$C51_APP_LOCATIONS")"
C51_ORDINARY65_REPORT="$C51_PREPARED/invoice_source_archive_candidates/source-archive-candidates-report.json"
C51_KNOWN_R_MANIFEST="$C51_KIT_ROOT/application-inputs/coexistence65/known-r/manifest.json"
c51_location_sha() {
  python3 - "$C51_APP_LOCATIONS" "$C51_APP_LOCATIONS_SHA256" "$1" <<'PY_LOCATION_SHA'
import hashlib,json,sys
from pathlib import Path
raw=Path(sys.argv[1]).read_bytes()
assert hashlib.sha256(raw).hexdigest()==sys.argv[2]
assert sys.argv[3] in ('ordinary_report','known_r_manifest')
print(json.loads(raw)['coex65'][sys.argv[3]]['sha256'])
PY_LOCATION_SHA
}
C51_ORDINARY65_REPORT_SHA256="$(c51_location_sha ordinary_report)"
C51_KNOWN_R_MANIFEST_SHA256="$(c51_location_sha known_r_manifest)"
```

### Permís65 i barrera de coexistència

El permís65 s’ha de generar per al servidor real, amb checkpoints i cadena
actuals i una caducitat futura explícita. El template UNBOUND o el permís de
laboratori no s’utilitzen. El CLI existent inspecciona el destí sense alterar
comptadors ni cadena:

```sh
C51_COEX_TARGET_PROFILE="$C51_WORK/uc011-coexistence-target-profile.json"
php "$C51_CODE/sif/scripts/process-historical-invoice-migration.php" \
  --inspect-coexistence-target "--output-file=$C51_COEX_TARGET_PROFILE"
C51_COEX_TARGET_PROFILE_SHA256="$(c51_sha "$C51_COEX_TARGET_PROFILE")"
: "${C51_COEX65_EXPIRES_AT:?Caducitat revisada de la finestra d’import i replay en UTC YYYY-MM-DDTHH:MM:SSZ}"
C51_COEX65="$C51_WORK/uc011-coexistence65"
php "$C51_CODE/sif/scripts/process-historical-invoice-migration.php" \
  --prepare-coexistence-plan \
  "--ordinary-report-file=$C51_ORDINARY65_REPORT" \
  "--ordinary-report-sha256=$C51_ORDINARY65_REPORT_SHA256" \
  "--rectification-manifest-file=$C51_KNOWN_R_MANIFEST" \
  "--rectification-manifest-sha256=$C51_KNOWN_R_MANIFEST_SHA256" \
  "--target-profile-file=$C51_COEX_TARGET_PROFILE" \
  "--target-profile-sha256=$C51_COEX_TARGET_PROFILE_SHA256" \
  "--expires-at=$C51_COEX65_EXPIRES_AT" "--output-dir=$C51_COEX65"
C51_COEX65_PERMIT="$C51_COEX65/permit.json"
C51_COEX65_PERMIT_SHA256="$(c51_sha "$C51_COEX65_PERMIT")"
php "$C51_CODE/sif/scripts/process-historical-invoice-migration.php" \
  --plan-coexistence-hold \
  "--coexistence-permit-file=$C51_COEX65_PERMIT" \
  "--coexistence-permit-sha256=$C51_COEX65_PERMIT_SHA256" \
  "--output-file=$C51_WORK/uc011-coexistence-hold-plan.json"
```

Revisar el pla, la identitat del servidor i els 65 inputs. El permís és finit,
no cobreix els 39 residuals ni qualsevol factura nova del sistema antic. Els
comptadors i la cadena han de continuar iguals entre la inspecció, el permís,
el pla i els imports. L’operador ha d’aturar escriptors i reservar una finestra
suficient per completar l’import i el replay abans de la caducitat.

El permís65 exigeix un hold **ACTIVE**. Crear l’estructura149 no el satisfà.
Activar el hold existent vol dir **bloquejar l’assignació fiscal mentre es
copia l’històric**; no activa emissió, cobraments o AEAT. Després de la revisió
i aprovació operativa de l’aplicació, l’ordre específica és:

```sh
C51_COEX_HOLD_PLAN="$C51_WORK/uc011-coexistence-hold-plan.json"
C51_COEX_HOLD_PLAN_SHA256="$(c51_sha "$C51_COEX_HOLD_PLAN")"
php "$C51_CODE/sif/scripts/process-historical-invoice-migration.php" \
  --activate-coexistence-hold \
  "--coexistence-permit-file=$C51_COEX65_PERMIT" \
  "--coexistence-permit-sha256=$C51_COEX65_PERMIT_SHA256" \
  "--hold-plan-file=$C51_COEX_HOLD_PLAN" \
  "--hold-plan-sha256=$C51_COEX_HOLD_PLAN_SHA256" \
  --confirm=ACTIVATE_REVIEWED_HISTORICAL_COEXISTENCE_HOLD \
  --operator-writers-quiesced \
  "--output-file=$C51_WORK/uc011-coexistence-hold-result.json"
```

La declaració de l’operador no demostra per si sola permisos efectius,
quiescència de workers o xarxa; aquests controls d’entorn es conserven
separats. El hold és persistent i no s’allibera quan caduca el permís.
No editar-ne la fila per renovar-lo ni generar un permís diferent a sobre
d’un hold vinculat al SHA anterior. Una caducitat o discrepància exigeix
revisió operativa abans de continuar, sense bypass. L’alliberament i el tall
de servei són fora de la importació històrica d’aquest paquet.

### Imports374 amb el CLI propietari i replay

El bucle següent només llança `process-historical-invoice-migration.php`
amb els inputs plans originals i desa els resultats. No és un segon importador
ni fa SQL o construcció fiscal propis. Manté els 335 primers i després els
39 residuals de l’ordre revisat. Els pares de totes les rectificatives són
identitats preexistents del baseline63977 i han de conservar els seus UUID.
Una discrepància de pare/claim/material es rebutja; no reassignar-la al vol.

Només els 65 IDs del permís reben flags de coexistència. Només els vuit casos
aprovats reben flags d’arxiu finit. No passar el permís65 a tots els documents:
el servei comprova el seu àmbit encara que el número sigui inferior al checkpoint.
El gate de cobertura UC011 es torna a comprovar abans de cada escriptura.

```sh
python3 - "$C51_CODE" "$C51_CONTROLS/local-controls_PRIVATE.json" \
  "$C51_LOCAL_CONTROL_SHA256" "$C51_COEX65_PERMIT" "$C51_COEX65_PERMIT_SHA256" \
  "$C51_WORK/uc011-import374-results" <<'PY_IMPORT374'
import hashlib,json,os,subprocess,sys
from pathlib import Path
code=Path(sys.argv[1]);control_raw=Path(sys.argv[2]).read_bytes()
assert hashlib.sha256(control_raw).hexdigest()==sys.argv[3]
controls=json.loads(control_raw)
permit_path=Path(sys.argv[4]);permit_raw=permit_path.read_bytes()
assert hashlib.sha256(permit_raw).hexdigest()==sys.argv[5]
permit=json.loads(permit_raw);coex_ids={row['legacy_id'] for row in permit['invoices']}
assert len(coex_ids)==65
def checked_json(ref):
    raw=Path(ref['file']).read_bytes()
    assert hashlib.sha256(raw).hexdigest()==ref['sha256']
    return json.loads(raw)
material=checked_json(controls['material374_control'])
finite_ref=controls['immutable_artifacts']['finite8'];finite=checked_json(finite_ref)
finite_ids={row['legacy_id'] for row in finite['invoices']}
all_cases=material['cases']
assert len(all_cases)==374
cases=([row for row in all_cases if row['source_batch']=='C46_FROZEN335']
       +[row for row in all_cases if row['source_batch']=='C50_NEW39'])
assert len(cases)==374 and len({row['legacy_source_id'] for row in cases})==374
assert len(finite_ids)==8 and not coex_ids.intersection(finite_ids)
assert all(row['source_batch']=='C46_FROZEN335' for row in cases[:335])
assert all(row['source_batch']=='C50_NEW39' for row in cases[335:])
assert coex_ids.issubset({row['legacy_source_id'] for row in cases[:335]})
result_dir=Path(sys.argv[6]);result_dir.mkdir(mode=0o700)
for round_name in ('apply','replay'):
    uuids={}
    for row in cases:
        legacy_id=row['legacy_source_id'];ref=row['source_flat_input']
        raw=Path(ref['file']).read_bytes()
        assert hashlib.sha256(raw).hexdigest()==ref['sha256']
        argv=['php',str(code/'sif/scripts/process-historical-invoice-migration.php'),
              '--payload-file='+ref['file'],'--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV']
        if legacy_id in coex_ids:
            argv+=['--coexistence-permit-file='+str(permit_path),
                   '--coexistence-permit-sha256='+sys.argv[5]]
        if legacy_id in finite_ids:
            argv+=['--finite-archive-permit-file='+finite_ref['file'],
                   '--finite-archive-permit-sha256='+finite_ref['sha256']]
        output=result_dir/(round_name+'-'+str(legacy_id)+'.json')
        with os.fdopen(os.open(output,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'wb') as stream:
            completed=subprocess.run(argv,stdout=stream,check=False)
        assert completed.returncode==0,'Import aturat: revisar rebut privat; no continuar.'
        result=json.loads(output.read_bytes())
        assert result['ok'] is True and result['aeat_status']=='NO_VERIFACTU'
        assert result['verifactu_record_created'] is False and result['aeat_queue_created'] is False
        if round_name=='replay':
            previous=json.loads((result_dir/('apply-'+str(legacy_id)+'.json')).read_bytes())
            assert result['idempotency_reused'] is True
            assert result['uuid_factura']==previous['uuid_factura']
        uuids[legacy_id]=result['uuid_factura']
    assert len(uuids)==374
    print(round_name+': 374 resultats del CLI verificats; cal completar el postflight global.')
PY_IMPORT374
```

El bucle s’atura al primer conflicte i no dóna atomicitat al lot sencer. Si es
produeix una interrupció, conservar els rebuts; abans de reprendre, comprovar
pla, permís/caducitat i destí. Es pot executar de nou el mateix conjunt amb un
directori de resultats nou: els casos ja presents han de retornar reutilització
i el mateix UUID. No esborreu els rebuts antics ni el journal per «reiniciar».
El servei pot afegir auditoria tècnica de replay; no es confon amb duplicar
factures o generar diners, drets, AEAT o cadena fiscal.

### Anotacions additives

Quan els documents ja són presents, qualificar i aplicar els artefactes
immutables amb els CLI existents. Nou membres de quatre grups i tres
correccions de llinatge són les expectatives del tall aportat. Es conserven
números, imports, material cru i arestes originals. Els ancoratges de
l’agregació no són una afirmació nova sobre una devolució efectiva.

```sh
C51_DUPLICATE_ARTIFACT="$C51_ASSETS/immutable/same-annulment9-artifact_PRIVATE.json"
C51_DUPLICATE_SHA256="$(c51_sha "$C51_DUPLICATE_ARTIFACT")"
C51_LINEAGE_ARTIFACT="$C51_ASSETS/immutable/lineage3-artifact_PRIVATE.json"
C51_LINEAGE_SHA256="$(c51_sha "$C51_LINEAGE_ARTIFACT")"
php "$C51_CODE/sif/scripts/annotate-historical-invoice-duplicates.php" \
  --mode=qualify-artifact "--artifact-file=$C51_DUPLICATE_ARTIFACT" \
  "--artifact-sha256=$C51_DUPLICATE_SHA256"
php "$C51_CODE/sif/scripts/annotate-historical-invoice-duplicates.php" \
  --mode=dry-run "--artifact-file=$C51_DUPLICATE_ARTIFACT" \
  "--artifact-sha256=$C51_DUPLICATE_SHA256" \
  "--expected-server-uuid=$C51_SIF_SERVER_UUID" \
  > "$C51_WORK/annulment9-dry.json"
php "$C51_CODE/sif/scripts/process-historical-lineage-annotations.php" \
  "--plan-file=$C51_LINEAGE_ARTIFACT" "--plan-sha256=$C51_LINEAGE_SHA256"
```

Revisar el dry-run i la qualificació. Després de l’aprovació d’aplicació:

```sh
php "$C51_CODE/sif/scripts/annotate-historical-invoice-duplicates.php" \
  --mode=apply "--artifact-file=$C51_DUPLICATE_ARTIFACT" \
  "--artifact-sha256=$C51_DUPLICATE_SHA256" \
  "--expected-server-uuid=$C51_SIF_SERVER_UUID" \
  --confirm=ANNOTATE_REVIEWED_HISTORICAL_ANNULMENTS_TO_SIF_DEV \
  > "$C51_WORK/annulment9-apply.json"
php "$C51_CODE/sif/scripts/process-historical-lineage-annotations.php" \
  "--plan-file=$C51_LINEAGE_ARTIFACT" "--plan-sha256=$C51_LINEAGE_SHA256" \
  --confirm=ANNOTATE_HISTORICAL_LINEAGE_ONLY_TO_SIF_DEV \
  > "$C51_WORK/lineage3-apply.json"
```

Repetir les mateixes dues ordres d’aplicació amb noms nous de resultat per
acreditar el replay; no s’han de crear parells d’anotació addicionals.
Aquesta idempotència d’anotacions és diferent de l’auditoria tècnica de replay
de l’importador. No reescriure un vincle cru per fer-lo coincidir amb el pare efectiu.

### Projeccions documentals WEB de les sis cohorts

Preparar un pla nou amb els UUID reals **després** dels imports i anotacions.
L’índex privat aporta els sis parells JSON/ZIP exactes, de 72, 10, 243, 2, 8 i
33 documents, total368. Els sis vincles individuals ajornats no hi són i no
s’inventen. El perfil privat de destí ha de tenir format
`PRISMA_WEB_HISTORICAL_TARGETS_V1`, `mode=controlled-dev` i parella real
`web_dev`/`sif_dev`, amb servidor/UUID, DSN estrictes i comptes corresponents.
A nivell superior, les claus de perfil són `format`, `mode` i `targets`;
`targets` conté `sif` i `web`, i cadascun ha d’incloure `database`,
`server_uuid`, `dsn`, `user` i `password`. Els valors `database` són
`sif_dev` i `web_dev`, respectivament. Cada DSN ha d’incloure host i port,
o socket Unix, la mateixa BD explícita i `charset=utf8mb4`, amb l’ordre
estricte que comprova el lector de perfils. No afegir contrasenyes a un
exemple públic. No convertir-hi un perfil de laboratori per canvi de nom
ni copiar credencials al pla o a Git. Conservar-ne el SHA extern revisat.

La preparació exigeix el gate específic
`SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED=1`; l’aplicació del worker exigeix a més
`SIF_WEB_FACT_RELS_WORKER_ENABLED=1` i `SIF_WEB_FACT_RELS_OUTBOX_ENABLED=1`.
Són controls operatius de projecció documental que només s’estableixen durant
l’aplicació revisada; no activen emissió fiscal o pagaments. El worker obté
comptes privats diferenciats de lectura/escriptura amb `WEB_BRIDGE_READ_*` i
`WEB_BRIDGE_WRITE_*`; han de correspondre a la parella de destins revisada.

```sh
: "${C51_WEB_HISTORICAL_TARGET_PROFILE:?Perfil privat controlled-dev revisat dels dos destins de projecció}"
: "${C51_WEB_HISTORICAL_TARGET_PROFILE_SHA256:?SHA extern revisat del perfil de projecció}"
python3 - "$C51_CODE" "$C51_APP_LOCATIONS" "$C51_APP_LOCATIONS_SHA256" \
  "$C51_WEB_HISTORICAL_TARGET_PROFILE" "$C51_WEB_HISTORICAL_TARGET_PROFILE_SHA256" \
  "$C51_WORK/documentary-projection" <<'PY_WEB_PROJECTION'
import hashlib,json,math,os,re,subprocess,sys
from pathlib import Path
code=Path(sys.argv[1]);location_raw=Path(sys.argv[2]).read_bytes()
assert hashlib.sha256(location_raw).hexdigest()==sys.argv[3]
locations=json.loads(location_raw)
profile=Path(sys.argv[4]);assert hashlib.sha256(profile.read_bytes()).hexdigest()==sys.argv[5]
rows=locations['documentary_cohorts']
assert len(rows)==6 and sum(row['count'] for row in rows)==368
output=Path(sys.argv[6]);output.mkdir(mode=0o700)
def run(argv,path):
    with os.fdopen(os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'wb') as stream:
        completed=subprocess.run(argv,stdout=stream,check=False)
    assert completed.returncode==0,'Projecció aturada: revisar rebut privat.'
    return json.loads(path.read_bytes())
for row in rows:
    name=row['name'];assert re.fullmatch(r'[A-Za-z0-9_-]+',name)
    for ref in (row['source'],row['handoff']):
        with open(ref['file'],'rb') as stream:
            assert hashlib.file_digest(stream,'sha256').hexdigest()==ref['sha256']
    plan=output/(name+'-plan.json');journal=output/(name+'-journal')
    prepared=run(['php',str(code/'sif/scripts/preview-web-sif-invoice-projection-uc011.php'),
        '--prepare-historical-plan','--source-cases='+row['source']['file'],
        '--source-cases-sha256='+row['source']['sha256'],'--handoff-zip='+row['handoff']['file'],
        '--target-profile='+str(profile),'--target-profile-sha256='+sys.argv[5],
        '--out-private='+str(plan)],output/(name+'-prepare-result.json'))
    assert prepared['status']=='PREPARED_READ_ONLY' and prepared['case_count']==row['count']
    plan_sha=hashlib.sha256(plan.read_bytes()).hexdigest()
    worker=['php',str(code/'sif/scripts/sync-web-invoice-relations.php'),
        '--historical-plan='+str(plan),'--historical-sha256='+plan_sha,'--journal-dir='+str(journal)]
    preflight=run(worker+['--mode=preflight'],output/(name+'-preflight.json'))
    assert preflight['status']=='QUALIFIED' and preflight['case_count']==row['count']
    complete=False
    for attempt in range(1,math.ceil(row['count']/20)+2):
        result=run(worker+['--mode=apply','--max=20'],output/(name+'-apply-'+str(attempt)+'.json'))
        assert result['mode']=='apply' and result['lease_lost']==0
        assert result['states']['REVIEW_REQUIRED']==0 and result['states']['RETRY']==0
        if result['scope_remaining']==0 and result['outbox_scope_complete'] is True:
            complete=True
            break
        assert result['processed']>0,'Cap progrés dins l’àmbit; revisar leases i journal abans de reprendre.'
    assert complete,'Cohort no completada: conservar pla i journal; no avançar.'
print('Sis cohorts documentals completades segons els reports del worker; cal postflight global.')
PY_WEB_PROJECTION
```

Els únics modes històrics del worker són `preflight` i `apply`. **No existeix
`--mode=resume`**: la represa és repetir `--mode=apply` amb el mateix pla,
SHA i journal durable, produint reports nous. No preparar un nou pla si hi
ha intents pendents sense conciliar-los. Cada invocació treballa un màxim de
20 elements; el resultat només es considera complet quan
`scope_remaining=0` i `outbox_scope_complete=true`. Zero processats per si
sol no prova res. No es confon el pla o el resum d’una cohort amb el
postflight complet de les quatre BD.

## Verificació final i criteri d’acceptació

Primer executar el lector global SIF existent amb el binding local generat
pel bootstrap i un perfil privat **SELECT-only** actual. Aquest perfil és
`PRISMA_UC011_READONLY_TARGET_PROFILE_V1`, `mode=controlled-readonly`, parella
`web_dev`/`sif_dev` i SIF DSN/servidor/UUID explícits. Les claus superiors són `format`, `mode` i `targets`; els descriptors
`targets.sif` i `targets.web` inclouen `database` i `server_uuid`, i el
SIF inclou també `dsn`, `user` i `password` del compte SELECT-only.
No reutilitzar el perfil LAB ni tractar el perfil de projecció amb compte
d’escriptura com a equivalent.

```sh
: "${C51_UC011_READONLY_PROFILE:?Perfil privat actual de lectura SIF amb identitat explícita}"
: "${C51_UC011_READONLY_PROFILE_SHA256:?SHA extern revisat del perfil de lectura}"
C51_GLOBAL_BINDINGS="$C51_CONTROLS/global-local-bindings_PRIVATE.json"
C51_GLOBAL_BINDINGS_SHA256="$(c51_sha "$C51_GLOBAL_BINDINGS")"
php "$C51_CODE/sif/scripts/postflight-uc011-historical-source-closure.php" \
  "--bindings-file=$C51_GLOBAL_BINDINGS" \
  "--bindings-sha256=$C51_GLOBAL_BINDINGS_SHA256" \
  --inspect=CONTROLLED_DEV_READ_ONLY \
  "--profile-file=$C51_UC011_READONLY_PROFILE" \
  "--profile-sha256=$C51_UC011_READONLY_PROFILE_SHA256" \
  "--output-file=$C51_WORK/uc011-source-and-material-postflight.json"
```

El resultat esperat és `QUALIFIED_SIF_SOURCE_AND_NEW_MATERIAL_SCOPE`: conjunt
exacte d’identitats, materials374 i anotacions. No és una recertificació fiscal
universal de les factures antigues ni un postflight de WEB/GESTIO/INTRA.

Obtenir exports finals coherents de les quatre BD i guardar-los en un
mateix directori privat dedicat amb noms `web_dev.sql`, `gestio_dev.sql`,
`intra_dev.sql` i `sif_dev.sql`. Conservar també metadades i evidència de
servidor/horari dels exports: un hash de fitxer acredita bytes, no frescor
ni procedència del servidor. L’export per a comparació offline no s’importa
com a substitut dels migradors ni restaura automàticament programes.

Crear el manifest V1 amb els quatre fitxers reals. V2 és per a esquemes LAB
i no serveix per presentar DEV com a laboratori:

```sh
: "${C51_FINAL_EXPORT_DIR:?Directori privat coherent dels quatre exports finals DEV}"
: "${C51_INTRA_AS_OF:?DATETIME explícit del tall de contrast INTRA en format YYYY-MM-DD HH:MM:SS}"
C51_TARGETS_MANIFEST="$C51_FINAL_EXPORT_DIR/CURRENT_TARGETS_MANIFEST_PRIVATE.json"
python3 - "$C51_FINAL_EXPORT_DIR" "$C51_TARGETS_MANIFEST" <<'PY_TARGET_MANIFEST'
import hashlib,json,os,sys
from pathlib import Path
root=Path(sys.argv[1]).resolve()
assert root.is_dir() and root.stat().st_mode&0o077==0
targets={}
for name in ('web_dev','gestio_dev','intra_dev','sif_dev'):
    path=root/(name+'.sql')
    assert path.resolve()==path and path.is_file() and not path.is_symlink()
    with path.open('rb') as stream:
        digest=hashlib.file_digest(stream,'sha256').hexdigest()
    targets[name]={'path':path.name,'sha256':digest}
with os.fdopen(os.open(sys.argv[2],os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'w',encoding='utf8') as stream:
    json.dump({'format':'PRISMA_CURRENT_TARGET_EXPORTS_V1','targets':targets},stream,indent=2)
    stream.write('\n')
PY_TARGET_MANIFEST
C51_TARGETS_MANIFEST_SHA256="$(c51_sha "$C51_TARGETS_MANIFEST")"
if python3 -B "$C51_TOOLS/prepare_four_db_migration.py" \
  --mode postflight --scope all --source-dir "$C51_SOURCE_DIR" \
  --out-private "$C51_WORK/postflight-c51" --zero-date-policy preserve-legacy \
  --current-targets-manifest "$C51_TARGETS_MANIFEST" \
  --current-targets-manifest-sha256 "$C51_TARGETS_MANIFEST_SHA256" \
  --intra-as-of "$C51_INTRA_AS_OF" \
  --source-profile current91-c51 --source-profile-sha256 "$C51_PROFILE_SHA256" \
  > "$C51_WORK/postflight-c51-summary.json"; then
  printf '%s\n' 'Sortida genèrica inesperada: revisar el report abans de continuar.' >&2
  exit 2
else
  C51_POSTFLIGHT_RC=$?
  test "$C51_POSTFLIGHT_RC" -eq 2 || exit "$C51_POSTFLIGHT_RC"
fi
python3 - "$C51_WORK/postflight-c51-summary.json" <<'PY_POSTFLIGHT_SUMMARY'
import json,sys
with open(sys.argv[1],encoding='utf8') as stream:
    report=json.load(stream)
assert report['ok'] is True and report['status']=='POSTFLIGHT_PREPARED_REVIEW_REQUIRED'
assert report['review_required'] is True and report['ready_for_cutover'] is False
print('Postflight emès amb REVIEW real: cal revisar el report complet i els àmbits qualificats.')
PY_POSTFLIGHT_SUMMARY
```

El codi 2 anterior només s’admet si hi ha resum i report complets amb aquests
estats; un error que també acabi amb 2 no el satisfà. La comprovació del resum
no accepta les divergències del report: s’han de llegir i explicar amb les
proves dels àmbits corresponents. No activar serveis com a diagnòstic.

Conservar backups, snapshots, plans, permisos, journals i exports finals de
cada servidor. Reconciliar les quatre BD amb els originals del mateix tall i
el baseline anterior a l’aplicació. Els diagnòstics SELECT-only compatibles
amb phpMyAdmin de `scripts/migration/4bd-2026-10-29/` es poden utilitzar per
àmbit; no executar en bloc SQL de l’esquema equivocat.

Comprovar, per cada taula/cohort, origen, destí, coincidents, absents,
divergents, extres, orfes i exclusions. La suma de les particions ha d’explicar
tot l’origen; una taula operacional sense backfill aprovat no es marca com a
buit erroni ni s’omple amb dades inventades. Preservar totes les files i
columnes originals, relacions, ledger, comptadors i cadena fiscal. Una fila
amb la mateixa clau però un tercer contingut queda en revisió, mai REPLACE.

Per al tall aportat, les expectatives C50 són 64.472 factures GESTIO,
121 SL només a GESTIO, 64.351 identitats SIF, 374 imports/replays i 368 vincles
WEB; els sis vincles individuals continuen ajornats. Es conserven les
31 diferències fiscals conegudes, amb els 17 àlies D i 14 casos protegits.
Són expectatives d’aquest tall, no recomptes en directe del hosting ni
constants per aplicar als dumps futurs.

El postflight offline complet C50 té sortida real 2 / REVIEW. No alterar-la:
els complements qualificats de preservació de `commercial_operation_party`
i permisos coneguts expliquen àmbits concrets, sense convertir els NULL o les
revisions genèriques en PASS global. El nou destí requereix el seu report
real. Els 63.977 documents SIF antics no queden fiscalment recertificats pel
fet de completar la presència de les identitats de font.

No afirmar «migració aplicada» fins que cada fase d’escriptura tingui un
resultat verificat del destí real, i no afirmar «servei activat» fins a
l’acceptació dels propietaris i del hosting. El paquet i les proves locals
són preparació; aplicar-lo i acceptar-lo són fets separats.

## Proves C51 acreditades i límits dels rebuts

El [dossier de proves C51](runtime/source/documentacio/05-proves-i-evidencies/MIGRACIO-C51-APLICACIO-I-REPRODUCCIO-2026-11-06.md)
separa els contextos i els rebuts reals. La font actual CODE-R3 usa el perfil
`current91-c51`, SHA `e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`.
Les fonts PHP i 149 SQL conserven els bytes de l’assaig CODE-R2; CODE-R3
corregeix el comparador finit i les seves metadades. No usar els perfils
anteriors ni reetiquetar-ne les execucions com a reproduccions noves.

| Rebut privat | Resultat real | Abast |
| --- | --- | --- |
| Sis suites de fonts/perfil CODE-R3, SHA `df63f843d39da07f2d1783f6fdebd309101a8a83ba509e7c902596499df2d163` | 202 casos reportats: 187 executats correctament i 15 salts condicionals C50-only | Font actual amb perfil `e6d5…`; sense SQL ni connexions. |
| Comparador amb tercer pin finit C51, SHA `956a6130539a243140df81f79d0d095c5b9cefb746da0feebb155a49e2db3ada` | 83 proves, sortida 0, 13,21s; sis regressions noves | No amplia les llistes C50/altres perfils. Les 11 fonts PHP i 149 SQL de R2 romanen literals. És prova unitària, no comparació real del preparat nou. |
| Reproducció completa CODE-R3, handoff `7e5eeae4163fad6460e3ac0602aa902d194de923e25644c6a5c16aceddc1da1d` | Les sis fases acaben realment amb sortida 0: preflight 51,86s; prepare 693,60s/RSS1.117.080 KiB; verify 3,31s; referència 3,07s; compare 19,81s; shared 0,68s | Report nou `50a91ea376209b090d499e8af74eab98530159ac71f1a282013a7ef57b3a1e8b`; 861 fitxers /292.060.709 bytes, 860 artefactes; 60 lots /3.075 files /37 destins. Preparació offline, sense connexions o migració real. |
| Comparació canònica CODE-R3, report `484f641f6e8bd0c145cd6e64751722addd0b0ed3b4edc5ead582c97efbd68e62` | 860 artefactes: 849 protegits byte exactes i 11 metadades acotades; 393 paths de la clausura de codi revalidats | Execució `83f037cf8049bea18f841c9f9bbaa51f29bed3a1aaa29a65e7bf051808f1b000` amb sortida 0. Els flags de dades migrades, aplicació i readiness continuen false. |
| Contrast de base comuna C43, report `fa9909566f9829470c9958692a4174154f9fe31bc8cb6457d9818595efa619bf` | 849 hashes coincidents i bytes C51 actuals comprovats; les 11 metadades es qualifiquen separadament contra C43 | S’usen el rebut i la càpsula C50 ja verificats. No es reobren els 860 fitxers C50 ni es presenta com una comparació directa C50→C51 que l’eina no fa. |
| Clausura67 actual CODE-R3, rebut `7843eb3f5270d473db2cba7830506d3e98a40dbfd087a305ab06ccf93bf61915` | 64 JSON +3 JSONL reconstruïts i rehashats, 720.785 bytes | Report ordinari actual `5391fb5acf61328ca0509e08259c4023b44e01eb682e08f4c8e7fbb19a90d987`, vinculat al report C51 nou. Cap input o material reescrit; no s’invoca l’importador. |
| Sis suites de fonts/perfil CODE-R2, SHA `e375e537ca1aaa7d832a6dbd16882f5966f969039eeb6ec8eda92bdfc548733e` | 196 casos reportats: 181 executats correctament i 15 salts condicionals C50-only | Qualificació actual de fonts, pins i comparadors. Els salts no es compten com PASS. |
| Preflight offline R2, SHA `5a6b36fcdd2ffcbadf33f320213a05944419aacd487fe6cd17f5754eec1ec5a6` | Sortida real 0, 56,54s | Qualifica els inputs abans de generar; no connecta BD. |
| Preparació completa R2, SHA `985c6202c6e6c31d09c2d23c3ad5c0c466732dc7366523aeaebf782c31952319` | Sortida real 0, 615,17s, pic RSS 1.115.588 KiB; 861 fitxers totals /860 artefactes, 60 lots /3.075 files /37 destins | Report nou `4f124347155aa4f67f69f5a4c2f839c5f3ee436920724c7573290e26dfce425f`. És preparació offline: `application_allowed=false`, `all_target_data_migrated=false` i `full_package_certified_complete=false` es conserven. |
| Verificador del preparat R2, SHA `4521d06b232a1b87de7a11ffd085e9db8a16848da0be81031171392a67eec556` | Sortida real 0, 3,83s, pic RSS 31.200 KiB | Verifica el report nou i la clausura del paquet; no equival a la comparació canònica posterior. |
| Entrades ordinàries65, SHA `e5ab3887b77cea8959a93c3399e6091f3561f8689197305245f5c6ab8792af2e` | 67 referències reconstruïdes i rehashades: 64 JSON +3 JSONL, 720.785 bytes | Report ordinari R2 `5391fb5acf61328ca0509e08259c4023b44e01eb682e08f4c8e7fbb19a90d987`, nou i dinàmic. No es força el SHA del report R7. |
| Comparació canònica R2, SHA `f9b2f3e4e9e9076af50b9ab84c51583ea168846007f561af9772ac79a9d71cfc` | Fallada real amb sortida 2, 10,97s: `BASELINE_OUTSIDE_ALLOWED_TIMESTAMP` | Identificat un tercer pin de codi de `Uc010MigrationSafetyGuard.php` al baseline17 que el comparador anterior no admetia. No s’afirma comparació completa superada ni s’edita el rebut fallit. |
| PHP R2, SHA `6b570149b1d7fb545328596a73b0d7392d9f085e207dec73f3848645f73de114` | 11 lints i 599 comprovacions correctes: 52 de política sense PDO +547 unitàries existents | Les quatre suites existents usen dobles PDO sintètics; no són SQL ni execucions natives MySQL. |
| MySQL natiu, SHA `21365311d757914cfd454139faab894d6a9fd971f714481e54e04f3451fcc946` | R1 aplica/reexecuta90 i149; una repetició90 posterior falla i es conserva. R2 produeix revisió/permís LAB nous i supera els replays90, la compatibilitat ordinària LAB i el replay149, tots amb zero DDL/DML | Fixture propi parcial: 95 projeccions de taules originals i 324.032 files carregades preservades; ledger149 i 58 registres inicials intactes. No es va restaurar tot SIF ni els triggers originals del dump. No es presenta R1 com una primera aplicació R2. |

El qualificador natiu final del fixture, rebut
`3c31f6c19daeba24173d697b2dba03e8f225de16c99b8ef6ffb0edcee6db66a3`,
compta 170 taules i 388.100 files: 324.032 originals carregades, 63.977
identitats tècniques i 91 registres naturals de migració nous. No hi ha files
noves fiscals, financeres o de pagament; seeds i hold continuen buits.
Les 215 FK físiques tenen zero orfes nous respecte del fixture parcial
inicial; els pares originals no carregats s’identifiquen separadament.
El diagnòstic phpMyAdmin de set SELECT també s’ha executat en aquell LAB,
amb zero warnings, rebut
`5997429a893dca00ffaa5d2e24a768900a7dcf2a64c66906ca6b63664df13b69`:
acredita sintaxi i àmbit del SQL, no dades o permisos del hosting.

La fallada nativa R1 després149 va revelar un problema de comptabilització del
successor al runner. R2 només modifica aquesta comprovació posicional; les
149 fonts SQL es conserven. El dossier conserva també els rebuts fallits,
la correcció i els límits de les proves. Les execucions completes C50 amb
1.914.344 files originals i programes emmagatzemats es mantenen com a proves
històriques separades, sense traslladar-ne el resultat al codi R2.

Els rebuts de comprovació sintàctica i revisió independent de la guia es
lliuren externament amb el seu hash de document. Una revisió estàtica no
acredita una aplicació. La preparació i el verificador R2 conserven els seus rebuts, i la seva
comparació fallida continua registrada com a fallada. CODE-R3 té una
regeneració nova, verificació, comparació canònica i contrast de base comuna
reals correctes amb la font actual. Això qualifica la reproducció del tall
aportat, sense autoritzar diferències genèriques ni editar un report anterior.
La clausura documental global i el transport final es vinculen amb els
manifests i rebuts externs que acompanyen el lliurament: no s’insereixen
hashes futurs del mateix ZIP dins dels documents que aquest conté. La
preparació qualificada no és autorització d’aplicació ni validació del hosting. Cap resultat local acredita migració a DEV,
configuració efectiva del hosting o aprovació de l’excepció estructural.

## Actualització posterior amb nous dumps

Fer una càrrega inicial ara i un delta posterior és el procediment previst.
La càrrega inicial ha de conservar el seu tall, les claus, els valors before
qualificats i els resultats finals perquè la comparació següent sigui
**origen anterior / origen nou / destí actual**, no només origen nou contra
una destinació que també pot haver canviat.

1. Conservar immutables els originals i exports finals del tall inicial.
   Obtenir nous originals coherents mentre l’antic sistema funciona; per al
   tall definitiu, aturar-ne temporalment els escriptors i obtenir l’export final.
2. Exportar també els destins actuals i els seus registres, sense reutilitzar
   perfils de servidor ni plans vells. Fer una comparació completa per clau i
   contingut, inclosos canvis en files antigues. `MAX(ID)` o un filtre de data
   no detecten totes les correccions.
3. Classificar registres nous, idèntics, canviats i absents d’origen. Les
   absències no autoritzen DELETE. Generar i revisar nous lots d’INSERT i,
   només per als camps no fiscals aprovats, plans UPDATE amb before/after.
   Un destí que ja és after és idempotent; un destí que és un tercer estat
   requereix revisió. Conservar IDs, IDPAG i relacions.
4. Per a factures noves, conciliar la còpia literal GESTIO i preparar UC011
   amb el propietari i els materials nous. No ampliar automàticament els
   permisos finits dels 374 casos, de numeració/checkpoint o dels vuit arxius;
   un permís del tall anterior no autoritza un document que no hi figura.
   Les factures existents i els seus hashes/arestes no es reemeten ni es
   sobreescriuen. Els dubtes nous de classificació material es revisen per cas.
5. Verificar de nou l’estructura només si el codi o el destí han canviat.
   Les fonts registrades exactes se salten naturalment; no tornar a substituir
   objectes o seeds per rutina. Una versió nova requereix un pla i permís
   nous: no canviar el SHA d’un permís vell per cobrir-la.
6. Executar dry-run, aplicar el delta en ordre de dependències, comprovar
   replay i repetir el postflight complet. Publicar els recomptes del nou
   tall i l’explicació de cada exclusió/revisió, sense heretar el PASS d’un
   cas antic ni confondre nous registres tècnics amb diners o drets.

Els nous dumps poden requerir un perfil de font i materials nous. El perfil
C51 fixa el tall aportat: canviar els arxius sota el mateix nom o relaxar-ne
els hashes per acceptar un dump posterior és incorrecte. La comparació i la
preparació d’aquell delta s’han de versionar com una entrada nova revisada,
amb les mateixes eines i proteccions; no invalida la càrrega inicial.

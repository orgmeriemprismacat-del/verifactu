# Kit privat de reproducció de les migracions — C44

Aquest kit reuneix els inputs per tornar a preparar i comprovar C43 fora de
l'espai de treball original. Reutilitza `prepare_four_db_migration.py`,
els seus 90 pins de codi i 58 contractes, els productors i els verificadors
existents. El launcher nou ordena operacions offline; no és un migrador de
BD ni substitueix MigrationRunner.

La reproducció C44 requereix un rebut propi d'execució i comparació. Els
resultats C43 citats aquí són antecedents verificats; no acrediten per si
sols una nova execució del kit.

## Peces que cal conservar juntes

El kit complet és privat. Conservar `reproduction_manifest.json`, els
fitxers que enumera i el checkout revisat que acompanya el launcher. El SHA
del manifest s'ha de contrastar amb el lliurament extern: calcular el SHA
del mateix fitxer rebut no acredita la seva procedència.

| Peça | Funció i condició |
| --- | --- |
| `reproduction_manifest.json` | Inventari externament pinat; paths relatius al kit, sense dependències de `/workspace` |
| `sources/originals/` | Sis entregues originals exactes: GESTIO antic, WEB inicial, GESTIO inicial, INTRA inicial, intranet Prisma original i SIF inicial; baselines, no exports actuals del hosting |
| `sources/uc011-reviewed-profile/` | 32 fitxers del perfil de projecció `126b54e3f1051af3ef550e44be46d2d2eb60da3c`; comprovació per bytes i ref complet, sense executar PHP |
| Checkout canònic revisat | Codi, contractes, components del catàleg, evidències consumidores i SQL canònics: 148 anteriors i nou 149; conservar l'estructura de paths |
| `original/intranet/Intranet.php`, dins el checkout | Renderer antic immutable, només llegit i pinat; evita dependre d'un objecte Git o d'una descàrrega durant la reproducció |
| `migracio-C43/preparat/continuation43-prepared-r1/` | Paquet de referència: 860 artefactes i report final; SHA extern del report `e9eb72bc6338bf6490e3a4b9d9fa39fe7f0e4030616a383eada0b2aea399187d` |
| `lab/current_targets_manifest_c43_lab_v2.json` i quatre exports associats | Entrades del postflight de laboratori, amb declaracions físiques i bytes originals; el manifest del kit identifica els quatre paths |
| Suplements i rebuts del lliurament | Materials revisats de les R, preparació de coexistència UNBOUND, dossiers i evidències; manifests propis, sense incorporar-los retrospectivament al report C43 |

Al directori d'originals seleccionat hi ha d'haver una sola entrega
acceptada de cada font. El preparador rebutja trobar simultàniament el ZIP
SIF i el SQL alternatiu. Cada entrega conserva el seu fingerprint aprovat;
no s'afirma que dos contenidors diferents siguin el mateix snapshot.

Els 90/58 pins no cobreixen per si sols tots els inputs del catàleg.
El manifest també vincula els 350 paths canònics de components, consumidors,
evidències i fonts SQL que resol l'inspector existent, inclosos els 149 SQL
SIF. Es comproven els bytes del checkout que realment s'utilitzarà; una
altra versió d'un consumidor obliga a revisar el lliurament, encara que
aquell fitxer no formi part dels 90 pins del preparador.

La intranet antiga `gestio.intranet` continua exclosa. No és
`intranet_prisma` ni una font de permisos d'INTRA.

Els sis dumps originals i els quatre exports LAB són inputs dels lectors
i de les proves. **No són SQL per importar a DEV amb phpMyAdmin.** Es
preserva el seu DDL/DML original com a evidència, sense executar-ne cap
sentència. Els SQL de migració són els canònics del checkout, aplicables
només pels executors i plans revisats corresponents. No fer DROP/TRUNCATE,
reparar el ledger a mà ni activar cap circuit fiscal amb aquest kit.

## Entorn necessari

Python 3 amb biblioteca estàndard; C43 es va executar amb Python 3.12.14.
Un cop distribuïts els checkouts i inputs, els quatre modes no necessiten
PHP, MySQL, PyMySQL, credencials de BD,
secrets HMAC, `.env` del hosting ni xarxa. Sense el renderer immutable
indicat, el productor existent requeriria Git i l'objecte local exacte;
el kit inclou la referència per evitar aquesta dependència.

Descomprimir fora dels dos checkouts i del webroot, amb directoris privats 700 i
fitxers 600, sense symlinks ni hardlinks. Els arguments de paths del
launcher són absoluts. Els paths interns dels manifests continuen sent
relatius, tal com exigeixen els lectors existents.

Reservar espai per al kit, una preparació nova i quatre còpies dels exports
durant el postflight. C43 va mesurar aproximadament 1,1 GiB de RSS per
preparar i 1,7 GiB per al postflight, amb límits de procés d'1,5 GiB i 3 GiB.
Són mesures d'aquell assaig, no una garantia per a altres entrades.
Executar les fases pesades consecutivament i conservar stdout, stderr i
exit real.

## Ordres del launcher

Definir `REPO_DIR`, `CANONICAL_C43_DIR`, `KIT_DIR` i
`KIT_MANIFEST_SHA256` segons el lliurament. `REPO_DIR` apunta a les eines
C44; `CANONICAL_C43_DIR`, al checkout C43 congelat; `KIT_DIR`, a l'arrel
privada amb `reproduction_manifest.json`. Contrastar el SHA amb el
lliurament extern. Les ordres no depenen de paths fixos de l'entorn de
desenvolupament.

Preparar un worktree separat del commit C43 publicat
`b09f9272d346cfb4f387a211ea3e6f71e151e852`, amb Git i el commit ja
disponible localment. El seu arbre és
`966f7f7818125d8b33a28cc0063f264fc31269d5`. Si falta l'objecte Git,
obtenir-lo i contrastar-lo abans d'iniciar el recorregut offline:

```sh
git -C "$REPO_DIR" worktree add --detach "$CANONICAL_C43_DIR" b09f9272d346cfb4f387a211ea3e6f71e151e852
```

El worktree és una selecció de codi per a la reproducció, no un segon PAY
desplegat. C44 afegeix documentació i governança; el registre de decisions
també és input pinat del catàleg C43. Per preservar exactament aquell
context, el launcher rep `--canonical-checkout` en tots els modes i
comprova els 90/58 i 350 pins abans d'importar el preparador d'aquell
checkout. No reancla els informes a la governança C44 ni n'afebleix els
hashes. Inputs i sortides han de romandre fora dels dos checkouts.

Inspecció dels inputs i pins, sense generar fitxers:

```sh
python3 "$REPO_DIR/scripts/migration/reproduce_4bd_release.py" \
  --mode inspect \
  --canonical-checkout "$CANONICAL_C43_DIR" \
  --kit-root "$KIT_DIR" \
  --expected-manifest-sha256 "$KIT_MANIFEST_SHA256"
```

Verificació del paquet preparat C43 transportat:

```sh
python3 "$REPO_DIR/scripts/migration/reproduce_4bd_release.py" \
  --mode verify-prepared \
  --canonical-checkout "$CANONICAL_C43_DIR" \
  --kit-root "$KIT_DIR" \
  --expected-manifest-sha256 "$KIT_MANIFEST_SHA256"
```

Passa al verificador existent el directori preparat i el SHA extern del
report que declara el manifest. El verificador canònic comprova els 860
artefactes, 60 lots, 3.075 files i 37 taules sense consultar les fonts
originals. El launcher comprova abans tot el kit i rellegeix els sis
originals i quatre exports per verificar-ne els hashes; no els interpreta
ni els executa. Per tant, aquest mode del launcher requereix el kit
complet. El resultat esperat del verificador és
`PREPARED_PACKAGE_VERIFIED_NOT_APPLIED`. Aquests dos modes no admeten
`--out-private`.

Preparació completa en un directori privat que encara no existeixi:

```sh
python3 "$REPO_DIR/scripts/migration/reproduce_4bd_release.py" \
  --mode prepare \
  --canonical-checkout "$CANONICAL_C43_DIR" \
  --kit-root "$KIT_DIR" \
  --expected-manifest-sha256 "$KIT_MANIFEST_SHA256" \
  --out-private "$NEW_PREPARATION_DIR"
```

Reutilitza el CLI canònic amb `--mode prepare --scope all --batch-size 100
--zero-date-policy preserve-legacy`, el perfil extern 126b,
`--prepare-invoice-migration --invoice-candidate-scope all-sif-id-gaps` i
els originals del kit. No genera permisos fiscals ni executa imports.

Postflight complet dels quatre exports de laboratori del kit:

```sh
python3 "$REPO_DIR/scripts/migration/reproduce_4bd_release.py" \
  --mode postflight \
  --canonical-checkout "$CANONICAL_C43_DIR" \
  --kit-root "$KIT_DIR" \
  --expected-manifest-sha256 "$KIT_MANIFEST_SHA256" \
  --out-private "$NEW_POSTFLIGHT_DIR"
```

Els modes generadors creen `child.stdout.log`, `child.stderr.log`,
`reproduction_receipt.json` i `canonical/`, on el CLI existent publica el
marcador final. Conservar una execució interrompuda per revisar-la i triar
una sortida nova.

Per al postflight, el launcher copia els quatre exports byte a byte a
`targets/` dins la sortida privada, conservant el format SQL o ZIP.
Genera un `current_targets_manifest.json` nou amb paths relatius a les
còpies i el SHA extern per al CLI canònic. La plantilla V2 del kit queda
intacta. Els hashes dels exports, esquemes físics, UUID declarats i context
`ISOLATED_LABORATORY` es conserven; la còpia no certifica el servidor.

El CLI rep també `--zero-date-policy preserve-legacy` i
`--intra-as-of '2026-11-04 16:00:00'`, l'instant explícit de l'assaig,
que no acredita el rellotge del hosting. El resultat vàlid C43 és
`POSTFLIGHT_PREPARED_REVIEW_REQUIRED`, exit 2 i report final publicat.
Exit2 sense marcador i vinculació completa és un error. Conservar l'exit
original; no convertir-lo automàticament en PASS.

## Igualtat de dades i variacions de metadades

Amb els mateixos sis originals, perfil 126b, codi 90/58 i opcions C43,
s'espera el mateix inventari de 860 artefactes i les mateixes dades de
negoci. No s'espera el mateix SHA del report final en una altra ruta o
execució.

| Producte | Comprovació |
| --- | --- |
| 60 lots INSERT | Mateixos paths i bytes: 3.075 files, 37 taules, IDs i IDPAG originals |
| Pla UPDATE C37 | 976 files i 2.790 camps; igualtat exacta de `schema`, `table`, `pk`, `columns`, `update_columns`, `before_values`, `after_values` |
| Material UC011 | 64 inputs plans, quatre CSV d'identitat i cinc CSV acadèmics byte a byte; mateix material, exclusions i revisions |
| Catàleg i estructura | Mateixes 95 regles de negoci, 903 camps, 302 destins i polítiques;149 SQL i perfil `current91-c43` |
| Resta d'artefactes | Mateixos paths i bytes, llevat dels quatre JSON indicats a continuació |

Variacions legítimes, validades en paths JSON concrets:

1. `administrative_missing_copy/manifest.json`: només `source_paths`
   de `legacy_gestio` i `gestio_dev`, amb els mateixos originals pinats.
2. `authoritative_nonfiscal_updates/source_authoritative_updates.json`:
   només `source_paths` de les cinc fonts declarades. Les 976 files i els
   seus set camps contractuals es conserven exactament.
3. `authoritative_nonfiscal_updates/summary.json`: SHA i bytes del pla
   anterior dins `files_sha256` i `files_bytes`, calculats dels fitxers.
4. `sif_registered_baseline58_data_review.json`: només `completed_at_utc`,
   data UTC vàlida de l'auditoria nova; les troballes es conserven.

Al report final només poden propagar-se aquelles metadades: SHA i bytes
dels quatre artefactes dins `generated_artifacts`, les referències al
manifest administratiu, el resum UPDATE, la còpia de `completed_at_utc`
i `uc011_student_history_handoff_artifact_binding.directory_identity`.
Aquesta última ha de coincidir amb el dispositiu/inode del directori nou.
No editar aquests valors per igualar el report antic.

El comparador offline `scripts/migration/compare_4bd_reproduction.py`
reutilitza la verificació dels dos paquets amb SHA externs, comprova els
fingerprints dels originals a les rutes noves i limita les diferències a
aquells camps. No ignora globalment tots els hashes, timestamps o paths.
Canvis de dades, camps desconeguts, polítiques o artefactes fora de l'abast
exigeixen revisió. El SHA del report reproduït i el rebut de comparació
formen part del lliurament nou; no substitueixen els anteriors.

Amb el SHA nou contrastat amb el rebut de la reproducció, comparar els
paquets sense modificar-los. `COMPARISON_RECEIPT_FILE` és un fitxer nou
fora dels dos paquets i del checkout:

```sh
python3 "$REPO_DIR/scripts/migration/compare_4bd_reproduction.py" \
  --canonical-checkout "$CANONICAL_C43_DIR" \
  --reference-prepared-dir "$KIT_DIR/migracio-C43/preparat/continuation43-prepared-r1" \
  --reference-report-sha256 e9eb72bc6338bf6490e3a4b9d9fa39fe7f0e4030616a383eada0b2aea399187d \
  --reproduced-prepared-dir "$NEW_PREPARATION_DIR/canonical" \
  --reproduced-report-sha256 "$NEW_PREPARATION_REPORT_SHA256" \
  --out-private "$COMPARISON_RECEIPT_FILE"
```

La reproducció real del postflight conserva 14 dels 15 artefactes byte a
byte. A `copies/commercial_diagnostic/delta_report.json`, només canvien
dues claus de `input_sha256`: els basenames anteriors dels exports WEB i
GESTIO passen a `web_dev.sql` i `gestio_dev.sql`. Cada correspondència
s'ha de comprovar pel rol lògic als manifests V2 anterior i nou, amb el
mateix hash real de l'export. Els valors dels hashes, la tercera entrada
de la font GESTIO original i la resta de l'informe es conserven. Cal
comprovar també la serialització exacta del productor.

Al report final només es propaguen tres camps: el SHA del manifest nou a
`/current_target_manifest_sha256`, i el SHA i els bytes del diagnòstic a
`/generated_artifacts/files/copies~1commercial_diagnostic~1delta_report.json/sha256`
i `/generated_artifacts/files/copies~1commercial_diagnostic~1delta_report.json/bytes`.
Cada valor ha de coincidir amb el fitxer efectivament generat. La resta de
camps, inclosos context del servidor, revisions i flags, es conserva.

La previsió estàtica anterior havia comprovat rutes absolutes i dates;
va passar per alt els basenames relatius utilitzats com a claus. La
reproducció ha acreditat aquesta variació de metadades amb els mateixos
hashes i resultats de dades. Es conserva el primer intent de comparació,
sense editar cap informe generat ni convertir el REVIEW en acceptació.

Una còpia preparada es pot verificar sense les fonts. L'execució dels
plans administratius i UPDATE reconstrueix el que s'ha aprovat a partir
dels originals exactes. En una ubicació diferent, regenerar amb aquest
procediment i revisar els SHA nous. No editar `source_paths` d'un pla ja
aprovat ni presentar un ZIP de SQL com si fos suficient.

## Suplement de les vuit R revisades

Després de l'`inspect` del kit complet, el validador específic comprova
les dependències declarades del suplement. Aquí
`SUPPLEMENT_MANIFEST_SHA256` correspon a
`sources/reviewed-supplement-provenance/manifest.json`, contrastat amb
l'inventari externament pinat. **No és el SHA de
`reproduction_manifest.json`.**

```sh
python3 "$REPO_DIR/scripts/migration/verify_4bd_reviewed_supplements.py" \
  --kit-root "$KIT_DIR" \
  --expected-manifest-sha256 "$SUPPLEMENT_MANIFEST_SHA256" \
  --canonical-checkout "$CANONICAL_C43_DIR"
```

Sense PHP, el resultat d'abast és
`SUPPLEMENT_INPUTS_VERIFIED_NOT_REQUALIFIED`: hashes i contractes del
suplement comprovats, sense tornar a qualificar els payloads.

La requalificació pura és explícita. Afegir
`--php-binary "$PHP_BINARY_PATH"`, amb el path absolut del runtime PHP
revisat, `mbstring` i `ctype` disponibles i configuració CLI neta. El
recorregut de proves es qualifica amb PHP 8.4; no deduir compatibilitat amb
altres runtimes a partir de la sola presència del binari.

El Python només pot invocar el companion fix
`scripts/migration/verify_4bd_reviewed_supplements.php`. Aquest reutilitza
el normalitzador i builder canònics C43 per als vuit inputs arxivats,
comprova el material i conserva les identitats. No carrega Bootstrap,
configuració del hosting, servei d'importació o connexions. PDO pot estar
instal·lat; això no significa que s'hagi obert una connexió.

Només una execució completa correcta amb PHP pot retornar
`SUPPLEMENTS_VERIFIED_CURRENT_EIGHT_R_REQUALIFIED`. Els dos estats d'èxit
tenen exit 0 dins del seu abast; un error té exit 2. La sortida conté
agregats, amb `application_allowed=false` i readiness falsa. Els inputs i
rebuts antics 126b es conserven com a antecedent: no s'executen ni es
reescriuen. Aquesta comprovació no importa les R, no amplia el permís
acotat de 65 ni tanca les altres revisions materials.

## Relació amb l'aplicació

Les dotze fases d'una aplicació futura continuen a la
[guia C43 de traspàs](MIGRACIO-TRASPAS-CONTROLAT-C43-2026-11-04.md), amb
executors, plans revisats i guards existents. El kit reprodueix preparació,
verificació i postflight offline. L'aplicació d'estructura i dades té els
assaigs natius de laboratori documentats a C43; aquests modes no la tornen
a executar.

La projecció externa 126b/32 fonts i el runtime UC011 promogut selectivament
des de 06d són contractes diferents. El kit conserva aquesta distinció.
No incorpora un writer alternatiu, no assumeix integrada tota #870 ni
activa hold 149, permís acotat, numeració, cobrament, devolució o AEAT.

Continuen vigents les 121 SL només a GESTIO, els 302 casos materials en
revisió, els sis vincles ajornats, la quarantena dels rols 10/11/12/72 i el
writer del pont documental històric WEB pendent d'UC011. Un report REVIEW,
la igualtat dels artefactes o un launcher acabat correctament no acrediten
GO global, totes les taules poblades, hosting validat o dades migrades a DEV.

La CI incorpora les tres suites pures del kit, launcher i comparador al job
offline existent. Les tres ordres afegides s'han executat localment amb
fixtures sintètiques: 17, 21 i 25 proves correctes, respectivament. Tenen
rebuts independents, com les comprovacions de sintaxi dels set fitxers
Python i del companion PHP. Els filtres del workflow cobreixen els nous
fitxers C44. Aquests resultats no acrediten una execució completa ni
l'estat verd de la CI remota.


## Lliurament i resultats executats C44

El paquet privat complet es lliura al Drive autoritzat. Els enllaços consten
al xat i al registre privat de lliurament, fora de Git.
El ZIP té 440.967.613 bytes i s'ha transportat en cinc fragments automàtics.
Descarregar els fragments i els helpers a la mateixa carpeta i executar
`python3 -I reuneix_kit_C44.py` —Windows:`py -3 -I reuneix_kit_C44.py`—.
No cal dividir cap original. El helper comprova el manifest i els fragments;
la seva recomposició real, replay i replay del shell s'han executat amb èxit.
PowerShell només s'ha revisat estàticament. Drive ha confirmat mides, carpeta
i permisos privats; el connector no exposa readback criptogràfic remot.

SHA extern del ZIP complet:
`7286e84821b697bf04b43fac287a1e2334830966e65bf3aac8784f91a55eb2d4`.
SHA extern de `reproduction_manifest.json`:
`6449aa061b78e87bd61f05de08e694bf3ad1a518402e1e8d23b6554e558cf16a`.
L'extracció nova ha comprovat 1.254 fitxers, 2.473.667.484 bytes i permisos
0700/0600. Els sis originals, 32 fitxers de perfil i 158 inputs de procedència
es conserven fora de Git.

| Execució real | Resultat i límit |
| --- | --- |
| Preparació completa des del kit extret | exit 0, 742,856 s; 860 artefactes i 63 directoris. El verificador canònic torna a comprovar-los després de generar-los |
| Comparació amb C43 | exit 0, 15,022 s; 856 artefactes idèntics i 4 JSON amb metadades limitades; mateixes dades de 3.075 INSERT i 976 UPDATE |
| Postflight independent | exit 2, 1.136,218 s; marcador final REVIEW qualificat i 15 artefactes vinculats; cap connexió a BD |
| Comparació del postflight | 14 artefactes idèntics i dues claus de nom de fitxer al diagnòstic, comprovades amb hashes; les tres propagacions del report es conserven exactes |
| Requalificació pura amb PHP 8.4.27 | Vuit normalitzacions/payloads/materials coincideixen amb els arxivats; no importa ni autoritza les R |
| Regeneració de les 65 UNBOUND | 81 fitxers idèntics des del report intern i la R transportats; cap hold, perfil de destí o import activat |

El report preparat nou té SHA
`f7abdba9893cb7417b716f609e078c956a21a0bdc467fb8e33f15d4032c93286`;
el report de postflight nou,
`957206ce25d0951a0593dfeb645bffa6f3abcb5dc0144a0923e575b820881b50`.
No substitueixen els reports C43. Cada operador ha de regenerar a la seva
ubicació i conservar el SHA nou, sense editar paths d'un pla preexistent.

La comprovació contra l'arbre públic B09 ha verificat 8.402 fitxers
materialitzats amb els mateixos bytes, sense fitxers aliens. També ha
contrastat les seleccions dinàmiques i les importacions: no cal una
dependència oculta del checkout parcial. Els 467 fitxers de la unió de pins
de metadades no són una traça exhaustiva d'obertures; els SQL IDPAG literals
addicionals també s'han contrastat amb Git i els guards existents. Aquesta
equivalència de fonts no és una nova execució de tots els 43.691 fitxers de Git.

Rebuts públics: [preparació](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation44-complete-kit-preparation-reproduction-verification.json),
[postflight](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation44-independent-postflight-reproduction-verification.json),
[fonts de Git](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation44-full-public-checkout-input-equivalence-verification.json),
[eines i CI](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation44-offline-tooling-and-workflow-verification.json) i
[transport](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation44-private-transport-roundtrip-verification.json).

El kit de reproducció està empaquetat i provat en aquest abast. La migració
real completa continua pendent dels materials, ponts i validacions indicats
a la guia C43: cap resultat d'empaquetat els dona per resolts.

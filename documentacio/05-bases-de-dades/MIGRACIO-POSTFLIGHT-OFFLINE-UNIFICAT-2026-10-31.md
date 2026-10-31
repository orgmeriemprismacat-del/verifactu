# Migració — postflight offline unificat (C30)

Continuació de #1410 a la [PR #1441](https://github.com/orgmeriemprismacat-del/verifactu/pull/1441),
sobre `92b3700d`, sota
[EXEC30](../../00-control/01-governanca/EXEC-MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31-30.md).
El preparador existent incorpora `--mode postflight` per executar els
reconciliadors existents sobre el mateix conjunt explícit de quatre exports.
Conserva els modes `preflight` i `prepare`, els 148 SQL, MigrationRunner,
ledger i plans88/89/90. No aplica migracions ni dades.

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| Reconciliador de totes les projeccions copiables | Composició dins `prepare_four_db_migration.py --mode postflight` | Els reports separats podien correspondre a conjunts diferents de destins | Aportar un manifest privat revisat del mateix conjunt WEB/GESTIO/INTRA/SIF |
| Diagnòstics de referències i ponts WEB/SIF | Mateixa composició, amb export SIF obligatori | El mode global no ha d’ometre ponts perquè falti el quart destí | Conservar els estats de revisió i comprovar separadament les FK físiques |
| Conciliació dels 24 camps administratius de factures | Report privat inclòs en el postflight conjunt | Les factures administratives no formen part de la còpia no fiscal genèrica | Revisar absències i divergències amb UC011; no copiar ni sobreescriure factures |
| Exportador INTRA i analitzador RBAC estricte | Export del mateix destí i anàlisi estricta, sense generador de grants | Un resultat parcial de rols coneguts no acredita els permisos | Revisar semàntica i ambigüitats amb el propietari INTRA |
| Binding de productes i publicació final del preparador | Perfil de publicació postflight separat | Un report antic o parcial no ha de representar el conjunt reconciliat | Usar una carpeta nova i revalidar inputs, productes i marcador final |

## Entrades i procedència

El mode usa dos originals aprovats: `legacy_gestio` i `intranet_original`.
Els contrasta amb els pins existents; no admet substituir-los per una
exportació nova ni reinterpretar els antics pins de destí com a nous.
La carpeta d’originals conserva els noms declarats al contracte del projecte.

Els quatre destins WEB, GESTIO, INTRA i SIF són obligatoris. El seu manifest
privat ha de declarar exactament `PRISMA_CURRENT_TARGET_EXPORTS_V1`, els
quatre paths relatius i els quatre SHA-256 revisats. La CLI també exigeix
el SHA-256 extern del mateix manifest. Aquest acord identifica els bytes;
no prova quan es van exportar, quin servidor els va generar, coherència
temporal entre servidors o estat actual del hosting.

Exemple de forma, amb paths sintètics i empremtes pendents de substituir
per les externament revisades; els placeholders no són un manifest executable:

```json
{
  "format": "PRISMA_CURRENT_TARGET_EXPORTS_V1",
  "targets": {
    "web_dev": {"path": "exports/web.sql", "sha256": "<SHA256_WEB_REVISAT>"},
    "gestio_dev": {"path": "exports/gestio.sql", "sha256": "<SHA256_GESTIO_REVISAT>"},
    "intra_dev": {"path": "exports/intra.sql", "sha256": "<SHA256_INTRA_REVISAT>"},
    "sif_dev": {"path": "exports/sif.sql", "sha256": "<SHA256_SIF_REVISAT>"}
  }
}
```

Cada empremta real ha de ser una cadena de 64 dígits hexadecimals minúsculs.
Els paths es resolen respecte del manifest. Es rebutgen conjunts parcials,
claus duplicades, camps extra, paths absoluts o amb `..`, symlinks,
hardlinks i fitxers reutilitzats per a més d’una entrada. Els inputs i
sortides han de ser fora de qualsevol repositori Git.
La CLI no descobreix nous destins pel nom ni crea pins de confiança;
calcular una empremta no equival a aprovar un origen o les seves dades.

## Comanda i lectura del resultat

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode postflight \
  --source-dir /privat/originals-aprovats \
  --current-targets-manifest /privat/export-revisat/current-targets.json \
  --current-targets-manifest-sha256 '<SHA256_EXTERN_REVISAT_DEL_MANIFEST>' \
  --out-private /privat/postflight-c30-nou \
  --zero-date-policy preserve-legacy
```

`preserve-legacy` és una opció explícita per conservar els literals de dates
zero; el valor per defecte continua sent `review`. No és una correcció de
dates ni una aprovació material. El mode exigeix `scope=all` i rebutja els
arguments de checkout/ref UC011: no selecciona o executa cap runtime propietari.

L’argument opcional `--intra-as-of` exigeix un instant explícit sota el
contracte existent, sense inferir rellotge actual o zona horària. Si manca,
l’àmbit de responsabilitats temporals continua `NOT_ASSESSED`.

Una execució vàlida publica `postflight_report.json`, format
`PRISMA_CURRENT_FOUR_DB_POSTFLIGHT_V1`, amb estat
`POSTFLIGHT_PREPARED_REVIEW_REQUIRED`, i retorna **exit 2**. Conserva tots
els estats de revisió dels productors, encara que algun recompte sigui zero.
No cal convertir-los en errors ni en acceptació del cutover.

Una fallada fatal també retorna exit 2, però no deixa el marcador final
de conjunt complet. S’ha de distingir per la resposta `ok` de la CLI i
l’absència o presència del report final qualificat, mai només pel número
d’exit. Les sortides parcials privades es conserven. El marcador temporal
propi és `.postflight-report.pending`; no es reutilitzen els noms del mode
de preparació ni es sobreescriuen carpetes existents.

El report vincula els inputs, el manifest, el codi, les evidències i els
outputs de cada productor quan retorna. El preparador revalida el conjunt
abans i després de publicar el marcador final. Els deltes que produeix el
diagnòstic de còpies són privats i no són un paquet autoritzat d’execució.
No es generen lots aplicables ni SQL de grants des d’aquest mode. El
finalitzador WEB existent rebutja aquest format de report com a autoritat
d’execució; els reports de preparació anteriors conserven el seu contracte.

## Cobertura i límits

La còpia comprova totes les files projectables, incloses les preexistents
fora dels lots candidats. Les exclusions i la projecció inert de credencials
i configuració es conserven, igual que el comparador temporal C29. Els ponts
WEB/SIF i les referències acadèmiques es comproven amb els lectors existents.
L’anàlisi administrativa compara 24 camps; una coincidència literal no
valida factura, fiscalitat, custòdia documental o autoritat del seu origen.

RBAC reutilitza l’analitzador estricte, sense `allow_partial`. Una ambigüitat
de tipus `ReviewRequired` produeix un estat fix de revisió, sense publicar
missatges que puguin contenir identificadors. Un recompte desconegut no és
zero. No s’invoquen el builder de grants ni els autoritzadors.
Si les taules base del destí encara són buides, els zero del model esperat
descriuen aquell snapshot buit: no acrediten un postflight de permisos
després de copiar les dades. Cal l’export postcòpia i la revisió canònica
del significat dels permisos abans d’interpretar-ne les absències.

El collector de FK existent connecta a la BD i no s’executa. El report
conserva els requisits SELECT-only; `physical_fk_orphan_counts` continua
desconegut, i no acredita la integritat completa de referències o readiness
d’esquema. `application_allowed`, `ready_for_cutover`,
`historical_reconciliation_complete` i completitud global continuen false.

La CLI de postflight s’ha executat sobre els originals i exports privats
aportats: **exit 2 esperat en 173,841 s**, report de revisió vàlid, 40
fitxers i sis directoris revalidats. No són exports nous del hosting.
La còpia conserva 3.075 absències i 976 divergències; la conciliació
administrativa separada conserva 65 absències i 31 divergències. Les set
taules RBAC d’aquest destí són buides: l’anàlisi estricta preparada no és
validació de permisos postcòpia. Les referències observen anomalies;
l’àmbit temporal continua NOT_ASSESSED sense instant explícit i les FK
físiques continuen desconegudes.

La preparació integral existent també s’ha reexecutat: **exit 0 en
423,747 s**, 95 taules/903 camps classificats i 3.075 files candidates en
60 lots per a 37 destinacions, sense aplicació. Els 782 productes i 56
directoris han estat revalidats; el finalitzador WEB pur accepta el paquet
de preparació i rebutja el report postflight com a autoritat d’execució.
Els lots, els nou artefactes UC011 i els quatre CSV d’identitat són
byteidèntics a C29. No s’afirma que els nou siguin idèntics a C25.

Passen 279 proves pures, inclosos 23 mètodes nous, i 91 comprovacions de
fonts SIF. Les 57 fonts runtime i 43 contractes continuen coincidint amb
els dos assajos reals. Aquests resultats qualifiquen la preparació i
conciliació offline, sense resoldre les revisions materials pendents.

## Ordre posterior i propietaris

El [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
conserva la preparació d’estructura amb el runner existent, ledger i guards,
el dry-run i l’aplicació controlada posterior dels lots qualificats. Aquest
postflight també pot diagnosticar exports històrics aportats, però aquests
resultats no són una certificació d’una aplicació o d’exports nous. El
postflight posterior a una futura aplicació necessita el seu conjunt
d’exports revisats; aquest treball no els recull de cap servidor.

- WEB/GESTIO/INTRA: les PK, camps divergents, configuració, IDPAG i absències
  conserven les revisions materials. Les files preexistents no se sobreescriuen.
- UC011/#870: claims, factures administratives, lineage, material i custòdia
  continuen sota el seu propietari. Perfil seleccionat126b/32 pins i
  contracte font a44 separats, sense adoptar el nou publicador ni invocar-lo.
- INTRA/permisos: el snapshot i els comptadors són diagnòstics; cal revisar
  significat de rols/funcions, ambigüitats, grants i autoritzadors.
- UC090 i història CURS/PACK/GRUP/USOC: es conserven el guard existent,
  els models, l’evidència de preu i els gates materials. Aquest mode no
  sintetitza snapshots comercials o permisos a partir de la còpia legacy.
- Regals UC017/UC018 i consentiments UC125: els serveis i els efectes
  continuen separats. El candidat `subscriptors` ja existent a main és
  proposat i no s’adopta o duplica per retirar una revisió; `mailing` no
  acredita sol·licituds o consentiments històrics.
- SIF/consumidors: esquema, fiscalitat i cutover requereixen les seves
  evidències; hosting, activació i validació funcional són passos posteriors.

Les sis suites PHP C28, 541 comprovacions sobre 16 fonts intactes, es
conserven únicament amb el seu abast; no s’han reexecutat a C30. Les
evidències C29 i els intents/fallades anteriors continuen immutables.

Cap SQL o connexió a DEV/producció, ledger manual, grant/seed, factura
modificada/reemesa, cobrament, hash fiscal/AEAT, HMAC, importador propietari,
activació, desplegament o merge. `gestio.intranet` continua exclosa. Dumps,
exports, dossiers, IDs, paths privats i empremtes de dades queden fora de Git.
La migració global no es declara completa.

[Proves i límits C30](../05-proves-i-evidencies/MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-PROVES-2026-10-31.md).
Els Mermaid ERD existents es conserven: la composició no canvia el model.

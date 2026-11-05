# Migració de quatre BDs: procediment vigent i límits d'aplicació

**Entrada vigent C40 — 04/11/2026.** Aquesta és la guia única de preparació i
d'aplicació controlada posterior de #1410 i la seva continuació #1441.
Sota [EXEC40](../../00-control/01-governanca/EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40.md), els antecedents i les proves anteriors es conserven al final; els seus límits
històrics no substitueixen l'ordre actual d'aquesta secció.

[Preparació C40 de permisos i factures des de la font original](MIGRACIO-ROLS-CONEGUTS-I-REVISIO-65-FACTURES-2026-11-04.md): la responsable aprova preparar els rols coneguts, la quarantena de referències10/11/12/72 i READ com a navegació amb IDs exactes. El builder prepara 737 relacions candidates. `gestio.factures` és la font dels 24 camps originals: l'opció explícita `--prepare-invoice-migration` afegeix el perfil administratiu de només absències, amb 65 files i 64 JSON plans PROCESS per al builder/importador històric UC011 existent. Una R continua en revisió fiscal; la confirmació de cancel·lació total i retorn no equival a classificar-la o executar un reemborsament. Defaults, exclusions genèriques,31 divergències preexistents i ledger conservats. Cap aplicació DEV o hosting acreditat.

**Antecedent C39:** [Compleció C39 i matriu de mecanismes existents](MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04.md): integració conservadora de main a #1410, contracte WEB de36 operacions amb UC118 atòmic i postflight de preservació de79 taules SIF i dos ponts WEB. Cinc separadors ACL buits s'expliquen per equivalència nativa; quatre referències a rols absents i la semàntica READ continuen pendents. Disset divergències de número són àlies històrics aprovats, sense modificar factures. Les65 absències administratives i14 altres divergències no es presenten com resoltes. La classificació tècnica dels destins no aprova població, buits o provisió. Cap aplicació DEV o hosting acreditat.

**Antecedent C38:** [Consolidació i tancament tècnic C38](MIGRACIO-CONSOLIDACIO-I-TANCAMENT-PENDENTS-2026-11-04.md): dues ascendències conservades i cinc resolucions revisades; 14 polítiques ja acreditades reflectides al catàleg, 146 destins amb disposició explícita i 155 revisions de dades/preservació. Les tres diferències WEB d'autenticació SMTP es preserven segons la política DEV existent: no calen valors nous per preparar la migració. No hi ha aprovació de buits o població material. Les decisions ACL, UC011 i les comprovacions del destí efectiu conserven els seus gates.

La responsable ha fixat que els arxius originals aportats prevalen per als
camps no fiscals divergents. El mateix runner incorpora un pla privat
d'actualitzacions abans/després, separat dels INSERT de files absents.
[Procediment C37 complet, abast, represa i límits](MIGRACIO-ACTUALITZACIO-NOFISCAL-DES-DELS-ARXIUS-2026-11-03.md).
La prohibició antiga de sobreescriure aquests camps queda superada només
dins aquest abast; factures històriques, configuració i permisos es preserven.

[Proves i evidències C40](../05-proves-i-evidencies/MIGRACIO-ROLS-I-FACTURES-PROVES-2026-11-04.md)
recull les execucions reals del tall actual; les qualificacions següents
conserven el seu abast històric i no es reetiqueten com a noves passades.

**Qualificació C39 executada:**580 proves conjuntes sense errors/skips,133
fonts compilades i163 comprovacions SIF de fonts correctes.43 casos WEB/
identitat,25 dels quals sobre MySQL8.0.40 descartable. Control estàtic77 i
YAML local correctes; no s'afirma GitHub Actions PASS. Preparació integral
exit0/613,096s amb790 artefactes/58directoris; postflight dels dumps aportats
exit2 REVIEW/487,539s amb42 artefactes/6directoris, preservació79SIF+2WEB i
17àlies explicats. Mateixos60 lots INSERT/3.075 candidats i976UPDATE;
59 implementacions/55 contractes estables. [Evidència C39 i límits](../05-proves-i-evidencies/MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-PROVES-2026-11-04.md).

**Qualificació C38 executada:** 488 proves pures i 155 comprovacions de fonts
SIF correctes, zero omissions; 129 fonts compilades, 59 pins de codi i
50 contractes estables. Preparació integral exit0/747,871s, 789 artefactes;
postflight dels snapshots aportats exit2 REVIEW/220,612s. Els 976 UPDATE i
els 60 lots de 3.075 candidats INSERT es conserven. Els deu casos MySQL C37
i 146 PHP C35 només es retenen per blobs de codi immutables: no s'han
reexecutat en C38. [Evidència, resolucions i límits C38](../05-proves-i-evidencies/MIGRACIO-CONSOLIDACIO-BRANQUES-I-TANCAMENT-PROVES-2026-11-04.md).

**Qualificació C37 executada:**484 proves pures,147 comprovacions de fonts
SIF i10 casos nous amb MySQL8.0.40 real, sense omissions en aquestes passades.
Preparació integral exit0/605,426s:789 artefactes, pla de976 files/2.790
camps/18 taules i60 lots INSERT de3.075 candidats conservats. Reconstrucció
independent amb originals i transport ZIP verificats; postflight dels dumps
antics exit2 REVIEW/184,004s. [Resultats, matriu i límits](../05-proves-i-evidencies/MIGRACIO-ACTUALITZACIO-NOFISCAL-ARXIUS-PROVES-2026-11-03.md).
No s'han actualitzat dades a DEV ni s'ha validat el hosting. Les afirmacions
C36 i anteriors que segueixen conserven el seu tall històric.

L'encàrrec vigent és preparar tot el necessari; la responsable ha deixat
l'aplicació i l'accés real per més endavant. La preparació offline no requereix
credencials dels servidors ni autorització d'aplicació. El mode `verify-package`
comprova un paquet complet abans/després del seu trasllat, sense obrir BD.

**Estat del conjunt:** preparació ampliada amb inventari de destins i connexions
per esquema; dades en revisió i migració real no executada.
La conclusió anterior de tancament C31 queda acotada pels dos buits identificats
a EXEC32: cobertura de fonts sense inventari exhaustiu de destins i connexió
global que pressuposava un únic servidor.
La preparació del codi i els SQL, les decisions materials, l'aplicació de
migracions i la validació del hosting són quatre estats independents.
Cap instrucció d'aquesta guia s'ha executat sobre WEB/GESTIO/INTRA/SIF DEV o
producció en aquest encàrrec. Els exemples amb connexió són passos futurs,
subjectes als gates indicats. No habiliten activació, cobrament, fiscalitat o merge.

## Abast finit del desenvolupament

La matriu executable cobreix **95 taules originals i 903 camps**: 82 COPY,
tres COPY_AND_DERIVE, set EXCLUDE, un OWNER_HANDOFF i dos REVIEW. Les
**201 polítiques de destí** cobreixen taules, patrons i columnes: les46
del tall C38 i155 disposicions individuals acreditades a C39. Aquestes155
es divideixen en81 preservacions (79SIF i dos ponts WEB),68 productors
canònics PHP, cinc contractes de provisió externa i una taula de hold
inactiva sense autoritat de productor acreditada. No equivalen a201 taules
que s'hagin d'omplir. Les **20 regles entre serveis** inclouen preservació,
còpia, derivació condicionada i exclusions; no són
20 transformadors de dades pendents.

La [matriu camp a camp](MIGRACIO-MATRIU-TAULES-CAMPS-2026-10-29.md), el
[pla executable](../../scripts/migration/4bd-2026-10-29/table_migration_plan.json)
i les [regles de transformació](../../scripts/migration/4bd-2026-10-29/data_transformations.json)
conserven el detall complet de les fonts, exclusions i destins.

### Cobertura de cada taula de destí

El mateix planificador incorpora `target_table_coverage`: **301 taules previstes**,
90 WEB, 15 GESTIO, 27 INTRA i 169 SIF, incloses les taules físiques del snapshot
i les definicions canòniques pendents. Cada fila declara estat estructural,
orígens, polítiques de taula i de columna, fonts DDL i estat de revisió.
Les quatre BDs físiques actuals s'han de contrastar posteriorment: un catàleg
previst no prova que l'estructura o les dades ja siguin al servidor.

`complete_target_inventory=true` significa que s'han enumerat tots els destins.
`coverage_known` exigeix una ruta de font o una política explícita de taula;
una política de columna no cobreix tota la taula. Les files
`OWNER_DATA_REVIEW_REQUIRED` conserven la manca de disposició acreditada;
no es converteixen automàticament en taules runtime ni en buits acceptats.
Els camps `row_counts=null` i `all_data_migrated=false` són deliberats fins
a obtenir proves de dades després de l'aplicació.

Les [170 anotacions històriques de revisió](diagnostics/migracio_comptes_destins_2026_10_31/target_population_review.json)
aporta590 referències de codi i decisions, contrastades amb els fitxers actuals.
Revisa81 taules SIF del baseline existent,68 taules SIF noves i21 casos
WEB/GESTIO; identifica169 funcions o rutes de preservació. Això prepara
instruccions concretes per al propietari; no aprova les polítiques de població
ni converteix els170 casos en migradors absents. La funció operativa actual
de `web_dev.estat` continua sense acreditar; es preserva sense crear un segon
mestre administratiu. Les funcions de holds, revocacions USOC i referències
genèriques WEB→SIF queden aclarides, però no es presenta cap productor
administratiu pendent com si ja estigués implementat o autoritzat.

Els holds no poden allargar la retenció documental aprovada; les revocacions
no es reconstrueixen de baixes o descomptes; `web_sif_resource_link` no es
confón amb `WEB.fact_rels`. Es preserven els registres existents i no s'inventa
història per omplir aquests destins. C36 va reflectir l’exclusió ja aprovada
de `gestio_dev.intranet`. C39 completa la classificació tècnica de301/301
destins amb evidència individual: zero mancances de disposició tècnica,
**sense aprovar dades, buits, grants o provisions**. La
[matriu de tancament C39](diagnostics/migracio_comptes_destins_2026_10_31/target_population_closure_c39.json)
conserva els set gates de dades/aplicació en false. En particular,
`discount_evidence_hold` no té productor autoritzat acreditat i roman
inactiu; no queda desplegat o funcional pel fet de tenir una classificació.
L’anotació històrica i el tancament C38 es conserven.

El paquet privat emet `target_coverage/target_table_coverage.json` i els
quatre `target_coverage/<schema>_exact_counts_readonly.sql`, vinculats al
mateix report de preparació. Les còpies versionades de metadades i SQL
SELECT-only permeten revisar-los sense publicar dades de negoci:

| Fitxer | Abast |
| --- | --- |
| [Inventari dels destins](diagnostics/migracio_comptes_destins_2026_10_31/target_table_coverage.json) | Una fila per cadascuna de les301 taules previstes, amb la disposició coneguda o la revisió pendent. |
| [Recompte WEB](diagnostics/migracio_comptes_destins_2026_10_31/web_dev_exact_counts_readonly.sql) | Les90 taules WEB previstes. |
| [Recompte GESTIO](diagnostics/migracio_comptes_destins_2026_10_31/gestio_dev_exact_counts_readonly.sql) | Les15 taules GESTIO previstes. |
| [Recompte INTRA](diagnostics/migracio_comptes_destins_2026_10_31/intra_dev_exact_counts_readonly.sql) | Les27 taules INTRA previstes. |
| [Recompte SIF](diagnostics/migracio_comptes_destins_2026_10_31/sif_dev_exact_counts_readonly.sql) | Les169 taules SIF previstes. |

Els SQL SELECT-only de recompte exacte generats per esquema s'executen
posteriorment, amb l'estructura completa i la BD correcta seleccionada.
Si falta una taula, el SELECT falla: no es tracta l'absència com zero files.
Un recompte no comprova per si sol la identitat, els valors, les relacions
o la política de població. No omplir taules de consentiments, operacions,
notificacions o registre fiscal per fer desaparèixer un recompte zero.

| Obligació | Implementació única existent | Tancament del desenvolupament i límit |
| --- | --- | --- |
| Classificar cada font i camp | `build_table_migration_plan.py`, `audit_components/*.json`, `table_migration_plan.json` | Cap font o camp sense disposició; discrepàncies bloquegen. La classificació no aprova valors. |
| Estructura WEB/INTRA | `additive_schema_runner.py`, contractes físics i SQL canònics | CREATE/ADD o no-op acreditat; objectes divergents en REVIEW. No repetir compilats SQL autònoms. |
| Nou registre WEB de sol·licituds | Contracte C31 `subscriptors` dins el mateix runner additiu | Model nou buit explícit, amb prerequisit `mailing.mail` acreditat i revisió DBA. No reconstrucció del DDL original ni història o consentiment inferits de `mailing`. |
| Estructura GESTIO | `prepare_gestio_estat_engine.py`; staging canònic opcional | `estat` conserva files/metadades; diagnòstic amb13 taules actives requerides, intranet retirada permesa i staging opcional. L'origen staging aportat és buit. |
| Estructura SIF i ledger | `MigrationRunner`, inspectors i `apply-structure-migration-prefix.php` | 148 SQL/58 registrats/90 pendents. Mateix ledger i fonts; prefix superior a14 continua LAB-ONLY. |
| Claims tècnics històrics SIF | Migració `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` i guard de recuperació del prefix8 | Estructura i reconciliació tècnica són de #1410. Només identitats existents acreditades; cap factura, UUID fiscal o hash nou. |
| Còpia no fiscal i represa | `generate_private_commercial_delta.py`, `generate_private_intra_delta.py`, `nonfiscal_batch_runner.py` | INSERT només absents; C37 afegeix UPDATE separat sobre abans/després revisat de18 taules. PK, IDPAG i camps no aprovats conservats; perfils per esquema, mateixos guards i represa. Un tercer estat queda en revisió. |
| Còpia INTRA inert | Mateix generador INTRA | Usuaris/configuració sense secrets importats; no pressuposa login usable ni configuració DEV resolta. |
| Divisió RBAC | `export_intra_rbac_snapshot.py` → `prepare_intra_rbac_backfill.py` | Una sola derivació de rols, pàgines i funcions; snapshot postcòpia i significat dels permisos aprovats abans d'emetre SQL. |
| Prerequisit i highwater IDPAG | `prepare_idpag_sequence_schema.py` → `finalize_web_data_migration.py` → `reconcile_idpag_highwater.py` | Estructura buida abans de copiar; comptador monòton després de verify complet. Cap ID reservat o allocator habilitat. |
| Còpia administrativa de factures | Comparador existent i perfil C40 de `nonfiscal_batch_runner.py` | Comparació per defecte només de lectura; opt-in prepara els24 camps de les65 absències en un manifest separat. Només INSERT absent/no-op idèntic; cap UPDATE de les31 divergents ni connexió SIF. |
| Descomposició/importació fiscal | Eines UC011 de #870; material, CSV i opt-in `invoice_source_archive_candidates` a #1410 |64 JSON plans per al PROCESS propietari existent; registre/renderer originals pinats i detall conservat en una sola línia. R amb classificació pendent. Cap segon writer o importació executada. |
| Coherència després de copiar | `prepare_four_db_migration.py --mode postflight` | Un mateix manifest extern de quatre exports; còpies, referències, administració, RBAC estricte i preservació SIF/WEB amb originals pinats. API sense baselines: NOT_ASSESSED/REVIEW. Autocomparació declarada, mai prova de destí migrat. |
| FK físiques | SQL SELECT-only i `collect_declared_fk_orphans.py` | Mecanisme preparat; recompte actual exigeix lectura autoritzada posterior. Desconegut no és zero. |

El camp genèric `preparation_status=REVIEW` no és una llista de migradors
absents. El classificador l'utilitza també quan hi ha una observació de
consumidor, una dependència d'entorn o una política històrica explícita.
Al tall C30 hi havia52 files amb aquest estat; no significava52 transformadors
pendents. El detall vigent es consulta a la matriu executable.

## Destins nous i regles de divisió

| Família de destins | Política de dades històriques | Mecanisme o propietari |
| --- | --- | --- |
| `course_enrollment_pricing_snapshot`, `course_enrollment_temporal_snapshot`, `course_enrollment_stacked_coupon_snapshot`, `usoc_affiliate_enrollment_price_snapshot` | Sense backfill històric o preu sintètic. Absència de prova original no es corregeix amb catàleg actual. | DDL canònic i lector existent; cohorts a `prepare_commercial_history_review.py`. |
| `usoc_enrollment_contract_quote`, `inscripcions.USOC_PAYMENT_MODEL`, `descomptes.USOC_*` | Contracte aprovat original o NULL històric; `TIPUS_DESC=4` no tria un model de pagament. | Propietaris USOC/comercial; copia original conservada. |
| `uc130_*`, moviments de fons i resultats/consentiments UC090 | Cap reconstrucció d'operacions o consentiments antics a partir del grup o IDPAG compartit. | Operacions canòniques dels propietaris; no ETL històric paral·lel. |
| `commercial_operation`, `commercial_entitlement`, `commercial_entitlement_event` de regals | Eina propietària existent amb efectes PAID/BILLABLE/ACTIVE; no autoritzada implícitament per copiar `regal`. | UC017/UC018; còpia legacy a WEB independent. |
| `payment_transaction`, `payment_allocation`, intents i notificacions Redsys | Preservació d'existents i proves bancàries originals; cap CHARGE, callback o assignació inventats. | SIF/UC011 segons el seu contracte; `gestio.cobraments` és remuneració de tutors. |
| `factura_registres` i circuit AEAT | Cap registre o hash fiscal històric nou. | Importació històrica no activa el circuit fiscal. |
| `historical_invoice_legacy_coverage` | Claims tècnics canònics a partir de relacions/UUID/idempotència existents; duplicitat o absència en REVIEW. | #1410, guard/prefix8; importació de factures separada a #870. |
| `commercial_course_invoice_coverage`, `factura_documents` | Només claim propietari condicional o bytes originals verificats; no dret deduït del grup. | Propietaris comercials/UC011/documentació. |
| `intra_user_role`, `intra_apartat_permission`, `intra_role_permission` | C40 aprova coneguts/quarantena i READ de navegació amb IDs exactes; regenerar sobre el destí postcòpia. | Únic builder RBAC, mateixos gates; no substitueix l’autoritzador legacy per si sol. |
| `intra_sif_action_journal`, `notificacions`, `notificacions_usuaris` | No poblar amb història fabricada; només operacions, esdeveniments i audiència autoritzats. | Productors runtime existents. |
| `subscriptors` | Registre nou buit de sol·licituds WEB; no còpia de `mailing` ni consentiment històric. | Contracte estructural C31 i consumidor WEB. |

Les20 regles entre serveis queden cobertes per: una còpia d'identitat
d'inscripcions, quatre prohibicions de síntesi de snapshots, una preservació
de relacions SIF, una comparació administrativa de factures, cinc destins
propietaris de factura, una custòdia documental, un pont de grup, tres
divisions RBAC i tres destins propietaris de regals. Les201 polítiques de destí detallades
i els95 mapes camp a camp continuen a `table_migration_plan.json` i
`data_transformations.json`; no s'inventa una correspondència que no hi figura.

## Ordre per a una aplicació DEV posterior

| Pas | Acció i resultat requerit | Gate abans de continuar |
| --- | --- | --- |
| 1 | Fixar checkout, contractes, originals aprovats i sortida privada nova. Inventariar canvis parcials i exclusions. | Cap reemplaçament de fonts o de IDs; `gestio.intranet` fora del circuit. |
| 2 | Executar preflight i prepare offline; conservar reports, deltes, lots i handoffs. | Errors fatals bloquegen; REVIEW material és explícita i no s'aprova automàticament. |
| 3 | Recollir metadades i exports actuals consistents de cada servidor, amb identitat i hashes externs revisats. | No deduir hosting, frescor o coherència temporal dels dumps inicials. |
| 4 | Revisar plans de l'estructura WEB/INTRA, `estat` GESTIO i IDPAG. | Aprovar cada pla físic actual; objectes divergents no es reparen per sobrescriptura. |
| 5 | Aplicar només l'estructura qualificada. Crear IDPAG buit si falta; crear `subscriptors` buit segons el contracte nou. | DDL revisat i escriptors aturats quan el runner ho exigeix; cap dades/consentiment importats en aquesta fase. |
| 6 | Revisar el pla SIF canònic amb el ledger i els inspectors. | Per sobre14 només laboratori: aturar DEV fins autorització d'entorn específica que encara no està concedida. No canviar el nom del destí per esquivar-la. |
| 7 | Aplicar l'autoritat C37 als camps no fiscals de les18 taules i mantenir la resta de revisions amb els propietaris. | Abans/després fixats als arxius; un tercer estat viu continua REVIEW. Factures, configuració i permisos no queden aprovats per C37. |
| 8a | Fer dry-run, aplicar quan estigui autoritzat i verificar el pla UPDATE C37 amb el mateix runner. | Mateixos guards/UUID; zero absents, divergències de tercer estat o actualitzacions pendents dins l'àmbit al verify final. |
| 8b | Reconstruir les proves SELECT-only de coincidència:18 taules per als lots globals i15 WEB per al finalitzador. | Dos artefactes/SHA externs separats; el destí efectiu ja ha de coincidir amb els originals. |
| 8c | Fer dry-run del paquet INSERT no fiscal seleccionat complet, amb els comptes i metadades revisats. | Motors/PK/columnes/triggers visibles, quiescència i zero conflictes no resolts dins l'àmbit seleccionat. |
| 9 | Aplicar i reprendre els lots autoritzats amb el mateix journal. | Conservar payloads, manifest i IDs originals; verificació abans/després de cada lot. |
| 10 | Fer verify complet de WEB/GESTIO/INTRA. | Sense límit de lots o selecció parcial presentada com a verificació global. |
| 10a | Tractar les absències administratives amb el perfil C40 separat: dry-run, aplicació autoritzada i verify. | Manifest/SHA extern, reconstrucció original, UUID/BD i gates específics; les31 divergents es preserven i una clau sobrevinguda diferent bloqueja. |
| 11 | Exportar el destí postcòpia i executar postflight unificat amb quatre exports i manifest extern. | Còpies, referències, administració i RBAC són àmbits diferents; cap zero parcial es converteix en GO. |
| 12 | Recollir i revisar recomptes SELECT-only de FK físiques i les referències PHP. | Permisos insuficients, pares externs o conjunt desconegut continuen UNKNOWN. |
| 13 | Preparar pla fresc de finalització WEB/highwater i aplicar-lo si es compleixen els gates. | Verify complet, identitat del servidor, escriptors IDPAG aturats i comptador només monòton; allocator encara desactivat. |
| 14 | Reexportar RBAC del destí poblat i preparar l’abast conegut C40, inclòs READ de navegació. | Quarantena explícita, SHA canònic fresc, flags de parcialitat/READ; cap validació de permisos basada en taules buides o revocació legacy presumpta. |
| 15 | Lliurar material, identitats,64 JSON PROCESS, R i lineage al propietari UC011 seleccionat. | Contracte i preflights sobre destí fresc, autorització pròpia i R classificada quan correspongui; no executar un HEAD nou només perquè existeixi. |
| 16 | Validar els consumidors i hosting, i decidir cutover/activació en un encàrrec separat. | Preparació o aplicació de dades no equivalen a circuits funcionals/fiscals habilitats. |

### Preparació offline executada en aquest encàrrec

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode preflight --source-dir /privat/fonts-aprovades \
  --out-private /privat/preflight-sense-sortides \
  --zero-date-policy preserve-legacy \
  --uc011-owner-checkout /privat/uc011-126b-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c

python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode prepare --source-dir /privat/fonts-aprovades \
  --out-private /privat/paquet-nou \
  --zero-date-policy preserve-legacy \
  --uc011-owner-checkout /privat/uc011-126b-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c
```

`preserve-legacy` és una política explícita de preservació; el default continua
`review`. No corregir dates o executar imports per fer desaparèixer revisions.
Les credencials només es configuren fora de Git per l'operador del pas futur.

### Preparació opt-in C40 de les factures originals

Les ordres anteriors conserven el seu comportament per defecte. Per afegir
els dos circuits de factura, usar explícitament `--prepare-invoice-migration`
en `preflight` i `prepare`, sempre amb `--scope all`, el mateix checkout/ref
UC011 revisat i una sortida privada nova:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode preflight --scope all --prepare-invoice-migration \
  --source-dir /privat/fonts-aprovades --out-private /privat/preflight-factures-nou \
  --zero-date-policy preserve-legacy \
  --uc011-owner-checkout /privat/uc011-126b-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c

python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode prepare --scope all --prepare-invoice-migration \
  --source-dir /privat/fonts-aprovades --out-private /privat/paquet-factures-nou \
  --zero-date-policy preserve-legacy \
  --uc011-owner-checkout /privat/uc011-126b-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c
```

Revisar al `preparation_report.json` els blocs
`administrative_missing_invoice_copy` i `uc011_source_archive_candidates`,
a més del marcador final i de tots els artefactes vinculats. El generador
no connecta a BD ni executa PHP propietari; la qualificació prèvia dels64
inputs s'ha fet separadament amb la classe pura del builder. No confondre
un report preparat amb un import executat.

| Sortida del paquet | Contracte i ús |
| --- | --- |
| `administrative_missing_copy/manifest.json` i lots | Perfil separat de65 absències originals;24 camps i PK `id`. Fixar el SHA extern del manifest per a cada mode del mateix runner. |
| `invoice_source_archive_candidates/source-archive-candidates-report.json` | Procedència, pins de material/renderer/propietari,64 candidats i una revisió; no autoritza importació. |
| `invoice_source_archive_candidates/payload-inputs/case-NNNNN.json` | Cada fitxer és un únic objecte pla per a `--payload-file` del PROCESS propietari. El nom és un índex de paquet, no un nou ID de factura. |
| `source-archive-candidates.jsonl` i `source-archive-review.jsonl`, dins la mateixa carpeta | Wrappers auditables i cas R pendent; no són un payload únic per passar a la CLI de factures. |

CONCEPTE1 es conserva a `CONCEPTE` i CONCEPTE2 a `DETALL` (tipus TEXT), amb una sola
línia/import segons el renderer original; no es trunca text ni es divideix
l'import. Es preserva la declaració fiscal de la font, sense inventar una
causa AEAT, revisor humà, CHARGE o relació d'inscripció/IDPAG.

L'opció és rebutjada en `postflight` i `verify-package`; aquests modes mantenen
les seves ordres pròpies. El postflight compara els exports posteriors
revisats i no prepara ni aplica la còpia. L'aplicació administrativa i el
handoff SIF s'expliquen més avall com a passos futurs separats.

### Materials que cal conservar i lliurar

| Material | Preparació i ubicació |
| --- | --- |
| Codi executable | Checkout complet del commit revisat, amb els directoris canònics i dependències; els59 pins d’implementació i56 contractes del preparador no són un paquet PHP autònom. |
| Originals | Els sis dumps aprovats fora del repositori, sense modificar-los o substituir-los pels exports nous. |
| Paquet privat | Directori generat sencer: report, matriu, deltes, lots, revisió de conflictes, diagnòstics i handoffs. No publicar-lo al GitHub o al DocumentRoot. |
| Empremta externa | SHA-256 del `preparation_report.json` d'origen revisat, conservada separadament del paquet transferit. |
| Prerequisits locals | Python3.11+; per a fases futures amb BD, la dependència pinada a [requirements.txt](../../scripts/migration/4bd-2026-10-29/requirements.txt). SIF requereix el PHP CLI i extensions del checkout revisat, incloent `pdo_mysql`; els consumidors UC011 tenen prerequisits propis. |
| Entrades de l'operació futura | [Plantilla sense secrets](../../scripts/migration/4bd-2026-10-29/operator_inputs.example.json): paths privats, commit, empremtes, perfils i evidències pendents. És una checklist documental; els executors no carreguen aquest JSON. |

El paquet conté dades personals. Si s'arxiva o es transfereix, conservar noms,
bytes i permisos privats:0700 als directoris i0600 als fitxers; cap enllaç
simbòlic o dur. No transferir-lo a carpetes públiques. Una nova ubicació no
hereta les identitats físiques del directori anterior: s'ha de verificar.

### Verificar el paquet complet sense accedir a cap BD

Des del checkout revisat, amb el SHA d'origen acreditat independentment:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode verify-package --prepared-dir /privat/paquet-nou \
  --expected-report-sha256 '<SHA_EXTERN_REVISAT_DEL_REPORT_ORIGEN>'
```

Repetir la mateixa ordre sobre el directori de destí després de transferir-lo.
No calcular l'argument a partir d'un report de destí desconegut i donar-lo
automàticament per revisat: això eliminaria l'ancoratge extern.

El mode no necessita `--source-dir`, credencials, MySQL o PHP, no crea fitxers
i no aplica deltes. Reutilitza els pins actuals i `GeneratedOutputBinding`
per comprovar tots els artefactes, directoris, noms i bytes; comprova també
el report i el manifest. Rebutja un paquet de postflight, un marcador pendent,
JSON ambigu, elements absents o inesperats, permisos insegurs i codi divergent.
Exit0 significa integritat del paquet respecte de l'empremta i el codi revisats;
exit2 bloqueja l'ús d'aquell paquet. Cap resultat concedeix autorització ni
declara dades migrades al servidor.

Aquesta comprovació és per a un paquet **pristí, abans d'executar lots**.
Els journals creats després per dry-run/apply/verify són elements nous i el
verificador estricte els rebutja. No esborrar-los per aconseguir un resultat
positiu: conservar l'original verificat i usar el mateix journal de treball
amb les comprovacions del runner per a execució i represa. La verificació
offline no substitueix el dry-run viu ni el postflight posterior.

### Lliurament privat comprimit

El paquet generat es conserva fora de Git també en format ZIP, amb el report
final i tots els artefactes. No és una còpia completa del repositori ni un
SQL únic per executar: conté deltes, lots i handoffs amb funcions diferents.
No importar indiscriminadament els seus fitxers a phpMyAdmin.

El comprovant privat separat identifica el commit de codi, el perfil UC011
revisat, la mida i SHA-256 del ZIP i l'empremta externa del report. Conservar-lo
fora del paquet pristí: afegir-lo a dins faria fallar el verificador estricte.
L'empremta externa s'ha de contrastar amb la còpia revisada del comprovant,
no calcular-la sobre un report desconegut per donar-lo per vàlid.

Traslladar ZIP i comprovant per un canal privat. Extreure en un directori nou
fora del checkout i del DocumentRoot, amb `umask 077`, fitxers 0600 i
directoris 0700, preservant noms i contingut. Fixar el checkout al commit del
comprovant i executar `verify-package` amb l'empremta externa abans de crear
cap journal. Si falla, aturar-se i conservar el material per investigar.
La verificació d'integritat no resol les revisions de dades ni aprova
l'aplicació. Per treballar, preservar l'original i seguir els executors,
gates i journals de represa d'aquesta guia.

### Credencials, servidors i custòdia dels resultats

Preparar els comptes i secrets fora del checkout i del DocumentRoot, sense
copiar-los a ordres, historial de terminal, reports o GitHub. Mantenir un
manifest privat de l'operació amb checkout revisat, hashes, servidor/BD
esperats, plans, selecció de lots i resultats de cada pas. Les sortides noves
no poden sobreescriure reports previs; la represa conserva els mateixos lots
i el seu `batch_execution_log.jsonl`.

El runner de lots admet perfils complets per servidor:

| Destí lògic | Variables privades del perfil |
| --- | --- |
| WEB | `PRISMA_MIGRATION_WEB_DB_HOST`, `PRISMA_MIGRATION_WEB_DB_USER`, `PRISMA_MIGRATION_WEB_DB_PASSWORD`, `PRISMA_MIGRATION_WEB_DB_SERVER_UUID`; `PRISMA_MIGRATION_WEB_DB_PORT` opcional, default3306. |
| GESTIO | Mateixos sufixos amb prefix `PRISMA_MIGRATION_GESTIO_DB_`. |
| INTRA | Mateixos sufixos amb prefix `PRISMA_MIGRATION_INTRA_DB_`. |

Si es configura algun perfil per esquema, tots els esquemes seleccionats han
de tenir el seu perfil complet. No hi ha fallback parcial al perfil global.
Tots es qualifiquen abans de la primera connexió; l'UUID observat ha de
coincidir amb l'esperat abans dels locks i les escriptures. Els perfils no
es publiquen al journal. El socket de laboratori exigeix el mapatge explícit
existent i no es barreja amb perfils de hosting.

El perfil global del runner de lots requereix `PRISMA_MIGRATION_DB_HOST`,
`PRISMA_MIGRATION_DB_USER`, `PRISMA_MIGRATION_DB_PASSWORD` i ara també
`PRISMA_MIGRATION_DB_SERVER_UUID`; PORT és opcional. Només serveix quan el
mateix servidor/compte cobreix tots els esquemes seleccionats i no hi ha
perfils per esquema. L’UUID absent o invàlid bloqueja abans de connectar;
una identitat efectiva diferent bloqueja abans de GET_LOCK o INSERT.
Recollir i contrastar l’UUID en les metadades revisades del servidor; el
primer SELECT del diagnòstic FK existent també l’exposa. No copiar una
identitat desconeguda del mateix error per donar-la automàticament per bona.
Els sockets de laboratori continuen exigint el mapa explícit migration_lab_*.
La represa conserva el journal i rellegeix cada fila dels lots registrats;
no fa skip cec ni autoritza un altre destí pel fet de tenir les mateixes PK.

Els executors DDL WEB/INTRA, `estat`, IDPAG i el col·lector FK continuen
usant el perfil **global per invocació**: carregar-hi les credencials del
servidor del pas concret, revisar el pla/UUID i canviar-les entre servidors.
El finalitzador WEB combina aquella connexió global WEB amb el verificador
de lots; si s'usen perfils per esquema, el global WEB i el perfil WEB han
d'apuntar al mateix servidor/BD. No sumar tres verificacions parcials com
si fossin una verificació global. SIF usa la seva configuració privada
existent `SIF_ENV` i `SIF_DB_DSN`, amb l'UUID explícit de la CLI.

### Plans estructurals dels passos futurs amb connexió

No s'han executat aquests passos en aquest encàrrec. La CLI de pla de DDL
també connecta i consulta la BD: necessita autorització posterior encara
que no apliqui DDL.

Els plans dels quatre executors següents incorporen `target_identity`, amb
BD i UUID normalitzat del servidor. Un nom de BD i una estructura idèntics
no fan intercanviables dos servidors. Abans d'aprovar un pla, contrastar
aquesta identitat amb el destí esperat de l'operació:

| Executor | Format de pla vigent |
| --- | --- |
| Additiu WEB/INTRA | `PRISMA_ADDITIVE_SCHEMA_PLAN_V2` |
| Engine GESTIO estat | `PRISMA_GESTIO_ESTAT_ENGINE_PLAN_V2` |
| Estructura IDPAG | `PRISMA_IDPAG_SINGLETON_SCHEMA_PLAN_V3` |
| Highwater IDPAG autònom | `PRISMA_IDPAG_HIGHWATER_PLAN_V2` |

L'aplicació rebutja una identitat diferent abans de GET_LOCK i d'escriptures,
i conserva la recomprovació del pla després del lock. Els plans antics sense
identitat s'han de regenerar i revisar; no afegir-hi l'UUID a mà. Els noms
de flags i les confirmacions de les ordres següents no canvien.

El postflight additiu exigeix tots els objectes ALREADY_PRESENT i cap REVIEW.
Un objecte que canvia després del seu check individual impedeix declarar
èxit global; el lock s'allibera també quan aquesta comprovació bloqueja.

```sh
python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --mode plan --schema web_dev --domain web --private-plan /privat/web-plan-nou.json
python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --mode plan --schema intra_dev --domain intra --private-plan /privat/intra-plan-nou.json
python3 scripts/migration/4bd-2026-10-29/prepare_gestio_estat_engine.py \
  --mode plan --schema gestio_dev --private-plan /privat/estat-plan-nou.json \
  --zero-date-policy preserve-legacy
python3 scripts/migration/4bd-2026-10-29/prepare_idpag_sequence_schema.py \
  --mode plan --schema web_dev --private-plan /privat/idpag-estructura-plan-nou.json
```

La comanda INTRA anterior cobreix la **fase bàsica de17 taules previstes**
(les cinc operacions bàsiques i els objectes base). Les deu taules candidates
UC130 són opcionals i necessiten revisió del propietari/DBA. Després d’aquella
revisió, generar un pla separat i conservar `--include-optional` també en apply:

```sh
python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --mode plan --schema intra_dev --domain intra --include-optional \
  --private-plan /privat/intra-opcional-plan-nou.json
python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --mode apply --schema intra_dev --domain intra --include-optional \
  --private-plan /privat/intra-opcional-plan-nou.json \
  --confirm APPLY_REVIEWED_ADDITIVE_DDL
```

El flag selecciona el contracte candidat, no aprova el seu contingut ni activa
UC130. Es mantenen els gates DDL/DBA i els prerequisits del pla. No presentar
la fase bàsica com si hagués creat les27 taules: el SELECT de recompte INTRA
complet requereix també aquestes deu taules. Si encara no estan aprovades o
presents, deixar explícit aquest àmbit pendent; no comptar absències com zero.
El mateix criteri val per taules retirades o staging opcional GESTIO: la seva
absència admesa no obliga a crear-les per fer passar un recompte de catàleg.

`preserve-legacy` només correspon a una revisió explícita de dates zero;
el default de `estat` és `review`. L'aplicació reutilitza la política
conservada al seu pla, sense canviar dates per fer passar el preflight.

Les variants `apply` són dels mateixos executors i exigeixen el pla revisat
i les confirmacions existents. No hi ha una ordre global que converteixi
la preparació en autorització per aplicar totes les fases. SIF continua
utilitzant exclusivament MigrationRunner; cap SQL autònom o escriptura manual
del ledger el substitueix. Les excepcions dels cinc triggers i dos noms de
CHECK continuen restringides als laboratoris autoritzats; no s'amplien a DEV.

### Estructura SIF amb el mateix MigrationRunner

Preparar i inspeccionar primer el pla offline sobre el checkout revisat i
el dump exacte que correspon al pla. No genera autorització d'aplicació:

```sh
python3 scripts/migration/4bd-2026-10-29/sif_dev/prepare_pending_migrations.py \
  --checkout /checkout/revisat \
  --sif-dump /privat/sif-export-revisat.zip \
  --out-manifest /privat/sif-pla-revisat.json
php sif/scripts/plan-structure-migrations.php \
  --reviewed-plan=/privat/sif-pla-revisat.json \
  --expected-plan-sha256=SHA256_REVISAT_DEL_PLA
```

El segon comandament retorna **exit1 amb pla generat**; exit2 és bloqueig.
La inspecció física i el prefix següents obren connexió i requereixen
autorització posterior, configuració SIF privada i UUID revisat. Substituir
els marcadors amb el destí i el límit aprovats; no canviar el nom d'una BD
real per superar el guard. Prefixos superiors a14 només `migration_lab_*`.

```sh
php sif/scripts/apply-structure-migration-prefix.php --plan \
  --reviewed-plan=/privat/sif-pla-revisat.json \
  --expected-plan-sha256=SHA256_REVISAT_DEL_PLA \
  --expected-schema=ESQUEMA_AUTORITZAT \
  --expected-server-uuid=UUID_SERVIDOR_REVISAT \
  --limit=LIMIT_REVISAT \
  --out-private=/privat/sif-prefix-nou.json
```

El planificador del prefix també retorna exit1. Revisar les postcondicions,
les recuperacions i tots els efectes del prefix abans de l'aplicació:

```sh
php sif/scripts/apply-structure-migration-prefix.php --execute \
  --reviewed-plan=/privat/sif-pla-revisat.json \
  --expected-plan-sha256=SHA256_REVISAT_DEL_PLA \
  --reviewed-prefix=/privat/sif-prefix-nou.json \
  --expected-prefix-sha256=SHA256_REVISAT_DEL_PREFIX \
  --expected-schema=ESQUEMA_AUTORITZAT \
  --expected-server-uuid=UUID_SERVIDOR_REVISAT \
  --limit=LIMIT_REVISAT --writers-quiesced \
  --confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX \
  --out-private=/privat/sif-prefix-resultat-nou.json
```

Exit0 acredita aquella execució acotada; no tota la migració ni les dades
fiscals. Si s'interromp, conservar el pla, resultat i ledger; tornar a
planificar la situació efectiva amb el mateix runner. No reconstruir el
ledger a mà ni executar fragments SQL fora dels guards per forçar represa.
El límit del prefix es refereix a la sèrie revisada, no a un recompte
arbitrari de fitxers que l'operador pot substituir.

### Aplicació explícita dels plans futurs

Aquests arguments descriuen les interfícies existents; no concedeixen les
aprovacions ni estableixen els flags automàticament.

| Executor | Arguments d'aplicació després de revisar el seu pla | Gates existents |
| --- | --- | --- |
| `additive_schema_runner.py` | `--mode apply --schema <WEB_O_INTRA> --domain <web_o_intra> --private-plan <PLA> --confirm APPLY_REVIEWED_ADDITIVE_DDL` | `PRISMA_MIGRATION_DDL_APPROVED=YES` i, per operacions amb revisió DBA com `subscriptors`, `PRISMA_MIGRATION_DBA_APPROVED=YES`. |
| `prepare_gestio_estat_engine.py` | `--mode apply --schema gestio_dev --private-plan <PLA> --confirm APPLY_REVIEWED_ESTAT_ENGINE` | DDL aprovat i `PRISMA_MIGRATION_ESTAT_WRITERS_QUIESCED=YES`. |
| `prepare_idpag_sequence_schema.py` | `--mode apply --schema web_dev --private-plan <PLA> --confirm APPLY_REVIEWED_IDPAG_SCHEMA` per CREATE buit; `APPLY_REVIEWED_IDPAG_SINGLETON_CHECK` per l'ADD del CHECK | `PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES`; CREATE exigeix SCHEMA; per ADD del CHECK, usar la confirmació específica CHECK (l'alias genèric és compatible). |
| `nonfiscal_batch_runner.py` | `--mode apply --bundle <LOTS> --execute --confirm APPLY_REVIEWED_NONFISCAL_DEV_BATCHES` | `PRISMA_MIGRATION_DEV_APPROVED=YES`; dades sensibles requereixen també `PRISMA_MIGRATION_REVIEWED_DATA_APPROVED=YES`. Cap conflicte no resolt dins l'àmbit. |
| `finalize_web_data_migration.py` | `--mode apply --schema web_dev --bundle <LOTS> --preparation-report <REPORT_PREPARACIO> --private-plan <PLA_NOU> --confirm APPLY_REVIEWED_WEB_DATA_HIGHWATER` | Escriptors IDPAG aturats, verify fresc complet i mateix manifest/servidor; no usar el report de postflight com a paquet. |

Per als quatre plans estructurals anteriors, després de revisar cada resultat
i configurar el compte del seu servidor, les ordres corresponents són:

```sh
python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --mode apply --schema web_dev --domain web \
  --private-plan /privat/web-plan-nou.json \
  --confirm APPLY_REVIEWED_ADDITIVE_DDL
python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --mode apply --schema intra_dev --domain intra \
  --private-plan /privat/intra-plan-nou.json \
  --confirm APPLY_REVIEWED_ADDITIVE_DDL
python3 scripts/migration/4bd-2026-10-29/prepare_gestio_estat_engine.py \
  --mode apply --schema gestio_dev --private-plan /privat/estat-plan-nou.json \
  --confirm APPLY_REVIEWED_ESTAT_ENGINE
python3 scripts/migration/4bd-2026-10-29/prepare_idpag_sequence_schema.py \
  --mode apply --schema web_dev --private-plan /privat/idpag-estructura-plan-nou.json \
  --confirm APPLY_REVIEWED_IDPAG_SCHEMA
```

La comanda anterior usa la confirmació de `CREATE_TABLE`. Si el pla qualifica
`ADD_SINGLETON_CHECK`, usar `APPLY_REVIEWED_IDPAG_SINGLETON_CHECK`. El CLI també
admet la confirmació genèrica SCHEMA per compatibilitat en aquest segon cas;
això no substitueix el pla, l’UUID, la quiescència o la prova de files.
Un pla `NONE` no és un CREATE pendent. Qualsevol canvi parcial de metadades
obliga a generar un pla nou i revisar-lo abans de continuar.

### Revisió de divergències i còpia no fiscal completa

**C37:** abans dels INSERT següents, preparar, aplicar quan estigui autoritzat
i verificar el [pla d'actualitzacions no fiscals](MIGRACIO-ACTUALITZACIO-NOFISCAL-DES-DELS-ARXIUS-2026-11-03.md).
El paquet integral ja el genera. El verificador de conflictes següent continua
sent SELECT-only: acredita que les files actualitzades ja coincideixen amb els
originals. Les factures i la configuració queden fora d'aquest pas.

El preparador ja genera el dossier privat inicial. Si cal reconstruir-lo
separadament, conservar el mateix bundle i les fonts aprovades:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_private_divergence_dossier.py \
  --source-dir /privat/fonts-aprovades --bundle /privat/paquet-nou/batches \
  --all-copy-conflicts --out-private /privat/revisio-divergencies-nova
python3 scripts/migration/4bd-2026-10-29/snapshot_conflict_resolution.py \
  --source-dir /privat/fonts-aprovades --bundle /privat/paquet-nou/batches \
  --only-table web_dev.TAULA_REVISADA \
  --out-private /privat/conflictes-reconstruits-nous.json
```

Repetir `--only-table` per les taules que es revisen. El segon artefacte
reconstrueix la font en conflicte i permet comprovar-la contra el destí actual;
no accepta manualment una diferència, no modifica files ni resol els976 casos.
Si una taula encara divergeix, la seva aplicació continua bloquejada.

Amb tots els perfils seleccionats configurats, estructura qualificada,
escriptors aturats i l'àmbit de dades autoritzat, executar la mateixa selecció
completa del bundle. La sessió necessita `STRICT_ALL_TABLES`,
`NO_AUTO_VALUE_ON_ZERO`, FK i UNIQUE actius i zona UTC; un guard fallit és
motiu d'aturada, no d'eliminar restriccions o relaxar modes per importar.

```sh
python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode dry-run --bundle /privat/paquet-nou/batches
python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode apply --bundle /privat/paquet-nou/batches --execute \
  --confirm APPLY_REVIEWED_NONFISCAL_DEV_BATCHES
python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode verify --bundle /privat/paquet-nou/batches
```

Quan s'usa la prova de conflictes reconstruïda, afegir **a cada fase**:

```sh
--conflict-review /privat/conflictes-reconstruits-nous.json \
--expected-conflict-review-sha256 SHA256_REVISAT_DE_LA_PROVA
```

En una interrupció, repetir l'ordre `apply` amb els mateixos lots, perfils,
confirmacions i journal. Els lots ja confirmats es llegeixen i verifiquen;
no s'insereixen de nou per confiar només en una línia del journal. No esborrar
el journal, editar payloads o regenerar un manifest damunt del bundle executat.
Després de reprendre, fer `verify` complet, sense límit, de totes les taules.

El resultat complet exigeix `all_batches_visited=true`,
`all_selected_batches_visited=true`, `missing=0`, `divergent=0` i cap revisió
de conflictes pendent dins l'àmbit. El report conserva la identitat observada
de cada esquema. Aquests camps només cobreixen els lots del manifest: cal
igualment el postflight de totes les còpies, incloses files fora dels lots.
Un resultat d'una fase o d'un únic servidor no és una prova global.

La selecció `--only-table` o `--max-batches` és per a operacions acotades i
represa; no s'ha de presentar una verificació parcial com a verificació de
tot el paquet. La reconstrucció de conflictes amb `snapshot_conflict_resolution.py`
prepara evidència privada; el runner encara comprova les files efectives.
No permet acceptar manualment un contingut divergent. Pujar els deltes SQL
a phpMyAdmin per saltar aquests passos eludiria la comprovació viva, el journal
i la represa; són fonts del paquet revisat, no una alternativa equivalent.

### Finalització WEB i highwater IDPAG després de verify

Amb el perfil global configurat per a WEB i coincident amb qualsevol perfil
WEB per esquema, aturar tots els escriptors IDPAG i declarar
`PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES`. Generar un pla nou:

```sh
python3 scripts/migration/4bd-2026-10-29/finalize_web_data_migration.py \
  --mode plan --schema web_dev --bundle /privat/paquet-nou/batches \
  --preparation-report /privat/paquet-nou/preparation_report.json \
  --private-plan /privat/highwater-pla-nou.json
```

Si el verify WEB necessita prova de conflictes, aportar també a plan i apply
`--conflict-review` i `--expected-conflict-review-sha256` de la **prova només
WEB**: les15 taules WEB en conflicte, incloses les que no tenen INSERT
pendents. La prova de18 taules WEB+GESTIO usada per al runner global no és
vàlida per al finalitzador WEB; conservar dos artefactes i SHA separats.
Revisar la identitat, l'abast verificat i les revisions globals que el pla
conserva. Aplicar només aquell pla revisat i fresc:

```sh
python3 scripts/migration/4bd-2026-10-29/finalize_web_data_migration.py \
  --mode apply --schema web_dev --bundle /privat/paquet-nou/batches \
  --preparation-report /privat/paquet-nou/preparation_report.json \
  --private-plan /privat/highwater-pla-nou.json \
  --confirm APPLY_REVIEWED_WEB_DATA_HIGHWATER
```

El finalitzador torna a verificar les files WEB del paquet i només permet
una reconciliació monòtona. No reserva ID, no habilita l'allocator i no
certifica tota la història a partir de les files que eren absents al tall.
Si canvia el manifest o el servidor, conservar el pla antic i preparar-ne un
de nou; no editar el JSON revisat per fer-lo coincidir.

### Permisos INTRA derivats del destí poblat

C40 aprova la preparació dels coneguts i la quarantena de referències als
rols absents10/11/12/72, amb els literals originals conservats. També confirma
READ com a navegació de funcionalitats, amb IDs exactes:1 no és10. No es creen
permisos WRITE/APPROVE/ADMIN de funció; `ROLS_EDITAR` d'apartat és un domini
separat. El codi legacy continua llegint les ACL antigues: omplir les taules
normalitzades no substitueix l'autoritzador ni revoca els seus accessos.

Després de copiar i verificar les taules base, exportar un destí real poblat
i revisar el seu nou snapshot. L'INTRA buit dels dumps aportats no valida
permisos; la projecció privada737 provinent dels originals és preparació,
no un export postcòpia.

```sh
python3 scripts/migration/4bd-2026-10-29/export_intra_rbac_snapshot.py \
  --current-target-dump /privat/exports-revisats/intra.sql \
  --expected-sha256 '<SHA256_INTRA_REVISAT>' --source-schema intra_dev \
  --out-private /privat/rbac-postcopia.json \
  --private-report /privat/rbac-postcopia-procedencia.json

python3 scripts/migration/prepare_intra_rbac_backfill.py \
  --input /privat/rbac-postcopia.json --partial-known-only --permission-scope all \
  --report /privat/rbac-preview-coneguts-nou.json

python3 scripts/migration/prepare_intra_rbac_backfill.py \
  --input /privat/rbac-postcopia.json --partial-known-only --approve-partial-known \
  --permission-scope all --approve-function-read \
  --approve-sha256 '<SNAPSHOT_SHA256_CANONIC_REVISAT_DEL_PREVIEW>' \
  --report /privat/rbac-emissio-coneguts-nova.json \
  --emit-sql /privat/rbac-coneguts-revisat.sql
```

La projecció comprovada prepara54 relacions usuari/rol,596 permisos d'apartat
i87 READ de funció:737 candidats. El recompte del snapshot fresc pot diferir;
no forçar-lo a coincidir amb aquests nombres. Revisar `ambiguous_field_review`
i les quatre referències en quarantena, sense inventar rols. Els cinc
separadors buits equivalents mantenen la normalització acreditada C39 i el
rol textual0. El mode estricte continua disponible i bloqueja les referències
absents; l'abast conegut requereix els flags de parcialitat explícits.

`--approve-sha256` és el `snapshot_sha256` canònic del preview, no el hash del
JSON amb format. El report d'emissió completa reflecteix el significat
`READ_NAVIGATION_EXACT_ROLE_IDS` aprovat; no esborra la quarantena o els
controls d'aplicació. El SQL es genera en ROLLBACK per defecte. La substitució
per COMMIT i l'aplicació de permisos requereixen revisió futura del destí i
posterior reexportació/verificació; cap grant s'executa en aquesta preparació.

Si es vol separar el desplegament dels dominis, usar el mateix builder amb
`--permission-scope user-and-apartat`, mantenint SHA i parcialitat. No passar
`--approve-function-read` en aquest abast: no emet `intra_role_permission` i
les87 associacions de funció queden ajornades. El candidat anterior650 es
conserva com a antecedent, sense eliminar la preparació completa737.

### Postflight offline amb exports revisats

El manifest `PRISMA_CURRENT_TARGET_EXPORTS_V1` declara exactament WEB,
GESTIO, INTRA i SIF amb paths relatius i SHA-256 externs, i la CLI exigeix
també l'empremta externa del manifest. Ha de correspondre als exports del
pas11, no als antics destins substituïts silenciosament.

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode postflight --source-dir /privat/fonts-aprovades \
  --current-targets-manifest /privat/exports-revisats/current-targets.json \
  --current-targets-manifest-sha256 '<SHA256_EXTERN_REVISAT_DEL_MANIFEST>' \
  --out-private /privat/postflight-nou --zero-date-policy preserve-legacy
```

Una execució vàlida publica `postflight_report.json` i retorna exit2 amb
`ok=true` i revisió obligatòria. Una fallada fatal també retorna2, però
sense marcador final qualificat. `--intra-as-of` és opcional i explícit;
sense instant, l'àmbit temporal queda NOT_ASSESSED. Aquest format és
rebutjat pel finalitzador WEB com a paquet executable.

C39 afegeix `sif_existing_data_preservation.json` i
`web_existing_data_preservation.json`, vinculats al mateix report. La CLI
resol també els dos baselines pinats a `--source-dir`; els compara amb SIF
i WEB del mateix manifest de destins, conservant separats els originals de
còpia i els quatre destins. La conciliació administrativa usa aquest mateix
SIF actual. El prepare emet `preservation_postflight_requirements.json`,
que enumera els requisits i no acredita cap destí futur. Les APIs antigues
sense baselines retornen NOT_ASSESSED/REVIEW. Una autocomparació dels dumps
és explícita; dues normalitzacions UC010 requereixen qualificació canònica
separada encara que la projecció original coincideixi.


### Referències i FK físiques de cada servidor

El postflight offline contrasta còpies i referències llegibles als quatre
exports, però no substitueix les metadades físiques i els permisos efectius.
Amb els escriptors aturats i el compte global del servidor corresponent,
recollir separadament WEB, GESTIO, INTRA i SIF. Repetir aquesta plantilla
amb la BD, l'UUID revisat i una sortida nova per cada servidor:

```sh
python3 scripts/migration/4bd-2026-10-29/collect_declared_fk_orphans.py \
  --schema BD_REVISADA --expected-server-uuid UUID_SERVIDOR_REVISAT \
  --writers-quiesced --out-private /privat/fk-BD-nou.json
```

`BD_REVISADA` és exactament un dels quatre noms DEV quan l'aplicació futura
estigui autoritzada; no posar les quatre BDs en un sol compte assumint que
comparteixen host. El col·lector és de lectura: no crea FK ni corregeix orfes.
Revisar `catalog_before`, `catalog_after`, els recomptes de cada relació i
qualsevol error o pare extern. Exit0 no acredita visibilitat total:
`metadata_visibility_automatically_verified=false` i
`schema_wide_fk_coverage_certified=false` es conserven. La qualificació DBA
del catàleg i les referències entre serveis continua sent una prova separada.

### Còpia administrativa C40: mateix runner, perfil separat

Aquesta fase futura usa `administrative_missing_copy`, no els lots genèrics
`batches`. La factura continua exclosa per defecte del perfil no fiscal.
Fixar independentment el SHA del manifest administratiu revisat: és un
ancoratge diferent del SHA del report de preparació o d'un pla UPDATE.

El manifest conté `source_paths` absoluts dels originals i del snapshot
inicial de GESTIO: el loader necessita aquests fitxers accessibles per
reconstruir les absències. El ZIP sol no és un SQL autònom; també calen
les fonts pinades i el mateix codi revisat fora del DocumentRoot. Si canvia
la màquina o la ruta, regenerar en rutes privades noves amb els mateixos
originals i snapshot inicial pinats, i revisar un nou SHA extern del manifest.
No editar `source_paths` o recalcular un SHA sobre un manifest retocat per
fer-lo passar com l'original revisat.

Amb els perfils de servidor complets, UUID/BD, metadades i preflight físic
revisats segons aquesta guia, les ordres són:

```sh
python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode dry-run --bundle /privat/paquet-factures-treball/administrative_missing_copy \
  --administrative-invoice-copy \
  --expected-administrative-manifest-sha256 '<SHA_EXTERN_REVISAT_MANIFEST_ADMIN>'

python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode apply --execute \
  --bundle /privat/paquet-factures-treball/administrative_missing_copy \
  --administrative-invoice-copy \
  --expected-administrative-manifest-sha256 '<SHA_EXTERN_REVISAT_MANIFEST_ADMIN>' \
  --confirm APPLY_REVIEWED_ADMINISTRATIVE_INVOICE_COPY

python3 scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py \
  --mode verify --bundle /privat/paquet-factures-treball/administrative_missing_copy \
  --administrative-invoice-copy \
  --expected-administrative-manifest-sha256 '<SHA_EXTERN_REVISAT_MANIFEST_ADMIN>'
```

No s'han executat sobre DEV en aquest encàrrec. `apply` exigeix tots quatre
valors d'autorització/quiescència, configurats privadament per a l'operació:
`PRISMA_MIGRATION_DEV_APPROVED=YES`,
`PRISMA_MIGRATION_REVIEWED_DATA_APPROVED=YES`,
`PRISMA_MIGRATION_ADMINISTRATIVE_INVOICE_COPY_APPROVED=YES` i
`PRISMA_MIGRATION_FACTURES_WRITERS_QUIESCED=YES`. La configuració de connexió
ha d'identificar GESTIO i el seu UUID esperat; no crear una ruta SIF per a
la còpia ni retirar els guards perquè el pla inicial no coincideixi amb el
servidor actual.

El mateix motor reconstrueix el manifest des de les fonts pinades i tracta
només `gestio_dev.factures`,24 camps i PK `id`. La clau sobrevinguda amb els
mateixos valors és no-op; contingut diferent o número/emissor/seqüència ocupats
provoquen revisió/rollback. Motors, FK/UNIQUE/triggers, locks/MDL, transacció i
represa continuen qualificats. Cap UPDATE de les31 divergències existents i
cap importació SIF. No barrejar aquest perfil amb `--update-plan` o
`--conflict-review`, ni editar manifest, payloads o ledger per fer-los passar.

Conservar el journal específic `administrative_invoice_copy_execution_log.jsonl`
i reprendre amb el mateix paquet de treball. Verificar el paquet pristí
abans de crear journals i conservar-lo separat. Després, exportar el destí
fresc i repetir el postflight/reconciliador complet: cal acreditar les65
absències tractades i les31 divergències inicials preservades, sense exigir
un zero fictici de totes les diferències literals.

### Handoff de factures i reconstrucció propietària UC011

El preparador general ja conserva, fora de Git, els subpaquets
`uc011_review_csv`, `uc011_material_handoff`, `uc011_rectification_handoff`,
`uc011_existing_lineage_projection` i `uc011_student_history_handoff` amb
els seus manifests/hashes i estats. Lliurar-los al propietari amb el report
de preparació i les revisions privades: identitats originals, material,
documents originals, relacions i modes de rectificació s'han de qualificar
segons el perfil seleccionat. Les empremtes de fonts, la selecció de perfil
i els literal SQL no són una aprovació del contingut econòmic o fiscal.

C40 prepara64 JSON plans PROCESS per al builder/importador històric UC011
existent, seleccionats des del registre original `gestio.factures`; no
inventa un revisor humà ni exigeix universalment una segona base de dades,
PDF o prova bancària. L'absència de relacions `facts_rels` es conserva i es
revisa separadament: no es fabriquen links per grup/IDPAG. El contracte
propietari, els preflights de destí i les autoritzacions d'execució segueixen
sent obligatoris; no s'ha invocat la CLI d'importació real.

Cada `payload-inputs/case-NNNNN.json` es lliura intacte com a
`--payload-file` del `sif/scripts/process-historical-invoice-migration.php`
del checkout/ref propietari revisat. No passar-hi el JSONL de wrappers,
confondre el format amb l'entrada del LegacyPayloadAdapter humà o adoptar
un HEAD nou sense qualificar-ne el contracte. El consumidor històric manté
HISTORICAL/NO_VERIFACTU i els controls d'identitat/idempotència/represa;
preparar un JSON no autoritza executar-lo. La còpia administrativa és una
fase diferent i no s'omple executant l'importador fiscal.

Per a l'única R, la responsable confirma cancel·lació total per reclamació i
retorn. El [contrast documental ja efectuat](MIGRACIO-RECTIFICATIVA-HISTORICA-REVISIO-2026-11-04.md)
acredita l'original i una única inscripció per l'enllaç explícit
`FACTURA_RELACIONADA`, sense inventar una relació fiscal d'inscripció.
El `MOTIU_BAIXA` original corrobora el relat i és buit al snapshot WEB;
la seva correcció, amb `DATA_BAIXA` i `QUI_BAIXA`, ja forma part del pla
UPDATE C37. No cal un altre migrador de baixes ni repetir aquesta revisió
com si el vincle fos desconegut.

DIFERENCIES és la representació proposada del delta d'anul·lació íntegra;
**R1 continua com a proposta pendent de criteri jurídic/fiscal justificat**,
segons el contracte i els propietaris UC-074/UC-005 indicats al suplement.
No generar la R amb un tipus/mode suposat ni presentar la devolució com a
executada. La còpia administrativa conserva el registre R original; el
handoff SIF s'haurà de completar quan la classificació concreta estigui
fixada, sense modificar la factura original.

Conservar el retorn verificable del propietari: versions exactes de consumidor
i contractes, abast del lot aplicat, identitats/material acceptats, exclusions,
errors, represa i postflight del seu importador. Un handoff preparat sense
aquell retorn no permet declarar migrades les taules de factura, línies,
claims, documents o relacions. Tampoc genera cobraments, hashes fiscals nous,
registres AEAT o una reemissió de documents històrics.

### Quins SQL es poden lliurar a phpMyAdmin

Els diagnòstics SELECT-only versionats o generats poden servir per obtenir
metadades i recomptes en una aplicació futura autoritzada, seleccionant la BD
correcta i conservant tots els resultats o errors. Els fragments SIF de
`structure-2026-10-29/sif_dev` són **SOURCE ONLY**; els SQL autònoms antics
d'estructura estan superats com a via d'aplicació. Cap dels dos substitueix
MigrationRunner i el seu ledger. Els deltes no fiscals són inputs dels lots,
i el SQL RBAC és un candidat revisable en ROLLBACK. La disponibilitat d'un
fitxer `.sql` no concedeix autorització per importar-lo directament.

## Evidència necessària per declarar totes les dades migrades

El resultat final s'ha d'avaluar sobre els exports i rebuts posteriors a
l'aplicació, amb el mateix manifest d'orígens i les excepcions explícites:

1. Totes les taules de destí de l'inventari tenen una disposició acreditada;
   cap `OWNER_DATA_REVIEW_REQUIRED` es converteix en buit acceptat per defecte.
   Les taules runtime sense història només es deixen buides quan la política
   de taula ho determina, preservant qualsevol dada ja existent.
2. L'estructura efectiva coincideix amb els plans revisats, inclosos índexs,
   FK, defaults i restriccions. El ledger SIF és el del runner canònic, sense
   registres introduïts manualment ni seeds executats per aquesta preparació.
3. La còpia de totes les files originals en l'abast, incloses les que no eren
   als lots, acredita zero absents i divergents no resolts, PK i IDPAG originals,
   transformacions permeses i exclusions documentades. Un dry-run o el verify
   dels3.075 candidats per si sols no comproven la resta de files preexistents.
4. Les divisions RBAC i les fases propietàries UC011 tenen proves pròpies de
   dades i represa; una entrega de fitxers o un conjunt parcial no les tanca.
   Les dades administratives, secrets/configuració i decisions comercials
   pendents s'avaluen al seu àmbit, sense cap autoritat fiscal inferida.
5. Els recomptes exactes de cada taula, les comparacions de valors i identitats,
   la conciliació de relacions i la qualificació de visibilitat FK concorden.
   L'existència de files o de zero orfes en un subconjunt no prova el conjunt.
6. Es conserva la traça dels servidors/BDs, versions, plans, manifests, lots,
   journal, incidències i postflights. El hosting i el cutover es validen en
   l'encàrrec corresponent; aquesta preparació no els acredita.

Els reports d'aquest paquet conserven `application_allowed=false` i no són
una autorització d'aplicació ni un certificat global. No editar aquests flags
o eliminar casos en revisió per produir un «PASS». Fins que els criteris
anteriors tinguin evidència efectiva, l'estat correcte és **migració de dades
pendent d'aplicació i conciliació completa**, encara que el codi estigui preparat.

## Què manca d'entrada o autorització, sense inventar més codi

| Tipus de pendent | Fet acreditat als snapshots aportats | Acció i propietari |
| --- | --- | --- |
| Dades copiables | 976 files divergents; 3.075 absències candidates als snapshots | Autoritat d'origen fixada per C37. Pla UPDATE guardat i INSERT separats preparats; aplicar i verificar posteriorment. Tercer estat viu en revisió, sense sobreescriure'l. |
| Còpia administrativa |65 absències i31 divergències brutes:17 àlies explicats i14 altres casos | C40 implementa el perfil missing-only preparat de les65; aplicació posterior amb guards,31 existents protegides. SIF usa64 inputs PROCESS propietaris i una R amb classificació pendent. |
| Identitat i material històric | 81 identitats no qualificades i evidència propietària pendent | Revisió d'identitats, línies, imports, documents i relacions amb UC011. |
| Configuració | Valors de configuració pendents i projeccions inerts | Valors DEV/secrets fora de Git; no restaurar secrets de producció. |
| Permisos | C39 resol5 separadors buits; C40 posa4 referències en quarantena i aprova READ de navegació. Les taules ACL del destí aportat són buides | Preparació737 ja acreditada; cal export postcòpia fresc, SHA revisat i aplicació posterior. La semàntica/subconjunt no tornen a ser decisions pendents; els zeros del dump no validen permisos. |
| Referències i metadades actuals | FK físiques no recollides; snapshots no acrediten frescor o servidor | Recollida autoritzada posterior i revisió d'orfes/pares/visibilitat. |
| Autorització SIF real | Prefix superior a14 continua LAB-ONLY abans de PDO | Autorització/qualificació d'entorn futura; no està concedida per preparar la migració. |
| Consumidors, fiscalitat i activació | No verificats al hosting | Propietaris dels canals i UCs; validació separada, sense AEAT, cobrament o hashes nous en aquesta migració. |

UC011 manté separat el perfil de factures126b/32 pins del contracte dels
cinc CSV: nou fonts de l'snapshot afcda, incorporades exactament de #1410.
La suite propietària de #1440 e466 acredita146/146 casos sintètics amb els
13 pins i les nou fonts contrastats. Això no selecciona un consumidor nou
ni autoritza importar factures o reconstruir dades personals amb HMAC reals.
UC090, regals, consentiments, permisos i responsables conserven els seus
propietaris i gates. Un HEAD nou es revisa; no s'adopta només pel nom.

## Qualificació C36 i antecedents

La revisió final corregeix l’UUID global ignorat i aplica al catàleg
l’exclusió de gestio_dev.intranet ja aprovada a EXEC04. Passen **437 proves
locals** (incloses nou regressions globals noves) i **139 comprovacions de
fonts SIF**, amb 478 pins estables. La passada compila 118 fonts; el test
natiu afegit després es compila i executa separadament. El control estàtic
passa amb 59 fonts i YAML vàlid; no s’atribueix GitHub Actions PASS.

S’han executat **quatre casos reals amb dos MySQL 8.0.40** sense xarxa,
UUID diferents i el mateix nom de laboratori en cada servidor: els quatre
executors rebutgen pla A al servidor B amb només el SELECT d’identitat abans
de locks/escriptures; apply, postflight i replay al servidor A preserven
mailing, estat, comptador i IDPAG. La prova portada al repositori també
passa 4/4. No s’han simulat resultats SQL o catàlegs. No és una prova dels
90 pendents SIF ni del hosting, i no s’amplia el gate SIF>14 LAB-ONLY.
Els dos processos propis s’han aturat preservant els rebuts.

El [test natiu versionat](../../scripts/migration/4bd-2026-10-29/test_mysql_server_identity.py)
és opt-in: necessita dues instàncies privades 8.0.40 amb skip_networking i
sockets propis en directoris 0700. No prepara un servidor ni usa credencials
DEV; crea només esquemes aleatoris migration_lab_* i no executa DROP/TRUNCATE.
La suite PHP146 de C35 es reté únicament pels 13+9 inputs comprovats
immutables; no es presenta com una nova execució C36.

La preparació final acaba amb exit0 en 498,732 s: 787 artefactes/57 directoris,
60 lots per 3.075 absències candidates en 37 destins. El postflight dels exports
històrics acaba amb exit2 de revisió vàlida en 188,786 s i 40 artefactes.
Els 827 artefactes es rehashen independentment ; 57 runtime/49 contractes
estables. Vuit fitxers UC011 conserven els bytes C35, inclòs el descriptor;
només el report actualitza la procedència d’implementació. Lots i quatre CSV
d’identitat conserven bytes. Cap canvi de registres o importació històrica.

verify-package passa original (2,619 s), reanomenat i restaurat (2,572 s), i
sobre una extracció real nova del ZIP amb inodes diferents (3,084 s).
El ZIP conté 788 fitxers/58 directoris incloent report, amb noms, bytes,
modes, CRC i SHA comprovats; comprovant extern separat lligat al commit real.
El paquet C35 es conserva, però no es pot combinar amb els pins del codi nou.

Els [resultats C36 i la matriu de correccions](../05-proves-i-evidencies/MIGRACIO-REVISIO-FINAL-I-PERFIL-GLOBAL-PROVES-2026-11-03.md)
conserven els límits: 95 fonts/903 camps/301 destins, 132 coberts i 169 amb
política pendent. Les 976 divergències, 65 absències/31 divergències de factures,
nou anomalies ACL, FK desconegudes i conciliació material continuen en revisió.
Cap SQL a DEV/producció, factura modificada/reemesa, cobrament, ledger manual,
registre/hash fiscal, AEAT, activació, desplegament o merge a main.

### Resultats C35, conservats amb els seus inputs

C35 incorpora exactament els tres fitxers del tall fcb701398 de #1410:
contracte de nou fonts afcda, digest del productor i regressió de pins.
No substitueix la resta de la continuació ni incorpora cap writer UC011.
Passen **427 proves locals**, 116 compilacions i **131 comprovacions SIF**
amb 475 pins estables. El control estàtic passa amb 56 fonts i YAML vàlid;
no s'afirma una execució de GitHub Actions.

La suite propietària existent de #1440 e466 s'ha executat amb PHP 8.4.24:
**146/146 casos correctes**, 14 lint, 13 pins de suite i nou fonts de contracte
verificats abans/després. Són fixtures i HMAC exclusivament sintètics, sense
BD ni dades personals reals. Això tanca els 116 casos d'execució integrada que
el dossier 49 del 02/11 encara declarava pendents per a aquest conjunt exacte
de fonts. No acredita MySQL, conciliació material, hosting o fiscalitat.

La preparació integral actual acaba amb exit0 en 463,055 s, 787 artefactes/
57 directoris i 60 lots per 3.075 absències candidates en 37 destins.
El postflight sobre els exports històrics aportats acaba amb exit2 de revisió
vàlida en 243,193 s i 40 artefactes; 827 artefactes rehashats independentment.
Els mateixos 57 pins de runtime i 48 de contractes concorden amb el codi final.
Els lots i quatre CSV d'identitat conserven bytes; del handoff UC011 es
conserven els set fitxers de dades, inclòs el manifest. Només dos fitxers de
metadades actualitzen owner_ref, les fonts revisades i la procedència de codi.
Cap identitat, IDPAG, import o contingut històric reconstruït per aquest canvi.

verify-package passa al paquet original (2,770 s), reanomenat i restaurat
(2,679 s), i després d'extreure realment el ZIP en un directori privat nou
amb tots els inodes diferents (2,433 s). El ZIP conté 788 fitxers/58 directoris
inclòs el report, amb bytes, noms, modes, CRC i SHA comprovats. El paquet C34
es conserva, però el codi actual el rebutja pels pins diferents: no barrejar
reports antics i checkout nou ni editar els hashes per fer-los passar.

Els [resultats C35 i la matriu de consolidació](../05-proves-i-evidencies/MIGRACIO-CONSOLIDACIO-UC011-I-PAQUET-PROVES-2026-11-03.md)
distingeixen proves locals, suite propietària, integritat del paquet i dades
pendents. El perfil de factures 126b/32 pins, MigrationRunner, ledger i 148 SQL
es conserven. Les revisions materials i SIF>14 LAB-ONLY continuen explícites;
cap aplicació a DEV/producció, activació, desplegament o merge a main.

### Resultats C34, conservats amb els seus inputs

Passen 426 proves locals i 123 comprovacions de fonts SIF amb 472 pins estables;
es compilen 115 fonts Python. Els 36 casos nous cobreixen identitat dels quatre
plans i el bloqueig del postflight additiu global si queda REVIEW o PENDING.
El control estàtic passa amb 55 fonts revisades i el workflow YAML és vàlid.
La preparació integral final R2 acaba amb exit0 en 388,211 s, 787 artefactes/
57 directoris i 60 lots per 3.075 candidates en 37 destins. El postflight acaba
amb exit2 de revisió vàlida en 148,281 s i 40 artefactes; 827 artefactes revalidats,
57 runtime/47 contractes estables. verify-package passa al directori original
(1,919 s) i reanomenat (1,943 s), després restaurat.

El ZIP privat conté 788 fitxers/58 directoris inclòs el report: noms, bytes,
modes, CRC i SHA verificats, amb l'origen conservat. També s'ha extret realment
en un directori privat nou TMPFS, amb tots els inodes nous, i verify-package
hi passa amb exit0 en 1,906 s. És un assaig de transport entre emmagatzematges
locals; no una prova entre servidors o del hosting. El comprovant extern es
finalitza contra el commit real, fora del paquet pristí.

Els [resultats i límits C34](../05-proves-i-evidencies/MIGRACIO-PLANS-SERVIDOR-I-TRANSPORT-PROVES-2026-11-01.md)
distingeixen els casos simulats, el paquet real i el transport assajat.
No s'ha pogut executar una prova nova amb dos MySQL reals: restriccions de
namespace/chroot i capacitat de disc. No s'afirma validació al hosting o
dades migrades. Les proves MySQL anteriors mantenen el seu abast original.

### Resultats C33, conservats amb els seus inputs

Passen388 proves locals, incloses36 proves noves del verificador de paquets,
i115 comprovacions de fonts SIF amb469 pins estables. Es compilen113 fonts
Python a la passada local. El control estàtic passa amb53 fonts revisades,
148 SQL SIF i35 operacions WEB; els recomptes antics146/34 s'han corregit.
Les ordres noves de verificació no obren connexions ni creen fitxers.
La preparació actual acaba amb exit0 en400,722s i787 artefactes vinculats;
el postflight acaba amb exit2 de revisió vàlida en170,752s. La nova CLI
verifica els787 artefactes en2,159s i2,525s a les dues ubicacions privades
assajades. Els [rebuts i límits C33](../05-proves-i-evidencies/MIGRACIO-VERIFICACIO-PAQUET-PREPARAT-PROVES-2026-11-01.md)
distingeixen el trasllat assajat, la còpia sintètica i les dades pendents.

### Resultats C32, conservats amb els seus inputs

Passen352 proves locals, incloses14 proves d'encaminament amb tres connexions
simulades,15 de cobertura de destins i cinc de vinculació dels artefactes.
Passen107 comprovacions de fonts SIF amb466 pins estables; es compilen111
fonts Python a la passada local. No s'han obert connexions reals en aquestes
proves ni s'afirma una nova qualificació MySQL dels perfils per esquema.
Els rebuts conserven els inputs exactes i els límits de cada execució.
La preparació integral acaba amb exit0 en420,536s, amb787 fitxers vinculats;
el postflight offline acaba en180,073s amb exit2 de revisió vàlida. Es
verifiquen independentment els787+40 artefactes, i les cinc sortides de
cobertura publicades coincideixen amb les del paquet privat. Els
[resultats C32 i les limitacions](../05-proves-i-evidencies/MIGRACIO-COBERTURA-DESTINS-I-CONNEXIONS-PROVES-2026-10-31.md)
conserven els recomptes pendents i no declaren la migració real completa.
Les ordres d'aplicació anteriors són instruccions futures; no són un registre
d'execucions fetes ni una nova prova de dades migrades.

### Resultats acreditats C31, conservats amb el seu abast

Els resultats següents corresponen als rebuts C31 executats amb els seus
inputs exactes. Les proves C30 i anteriors mantenen el seu abast; aquesta
correcció de la guia no és una nova execució de les proves MySQL o de dades.

La reconstrucció MySQL8.0.40 reprodueix les35 operacions WEB; les34 anteriors
es conserven. Passen14 mètodes reals MySQL, inclosos increment sobre dades,
replay/no-op, preservació de mailing i peticions existents, objectes divergents
i prerequisits. Els10 casos purs WEB i10 del diagnòstic SQLite formen part de
les299 proves pures actuals. Cinc escenaris MySQL executen els set SELECT
GESTIO sobre esquemes locals exclusius; quatre Mermaid ERD són vàlids.
Passen99 comprovacions de fonts SIF amb463 pins, sense nova autoritat fiscal.

La CLI integral acaba amb exit0 en401,946s:95 taules/903 camps,782 fitxers/56
directoris verificats i3.075 files candidates/60 lots/37 destinacions. El
postflight acaba amb exit2 de revisió vàlida en145,212s,40 fitxers/sis directoris.
Els lots, vuit artefactes de dades UC011 i quatre CSV d’identitat conserven els
bytes C30. El novè artefacte UC011, el report, només actualitza la procedència
del runner additiu; no s’ha reexecutat el consumidor propietari.

Continuen en revisió976 divergències de còpia,65 absències/31 divergències
administratives i81 identitats. La projecció privada que simula les1.896 files
base INTRA identifica nou camps ACL ambigus sobre403 camps; l’analitzador
estricte els bloqueja, sense grants ni aprovació parcial. El destí aportat
encara té les set taules RBAC buides; cal l’export real postcòpia.

Les dues alertes estructurals restants són objectes amb DDL i recuperació
existents pendents de prova al destí: staging GESTIO opcional i coverage SIF.
No són dos migradors per escriure. La conclusió C31 de preparació tancada
queda precisada pels dos buits de cobertura i connexions d'EXEC32; aquests
resultats es conserven com a proves dels inputs C31. Aplicació DEV completa,
qualificació d’entorn i conciliació material continuen separades. SIF per sobre14 segueix LAB-ONLY;
aquesta guia no amplia l’autorització de DROP o habilita aquell recorregut DEV.

[Proves C31 i abast](../05-proves-i-evidencies/MIGRACIO-TANCAMENT-PREPARACIO-PROVES-2026-10-31.md).

<details>
<summary>Antecedents fins a C30: fonts i límits històrics conservats</summary>

# Procediment de migració consolidat després de l'auditoria

**Continuació 27 vigent (30/10):** [preflight compartit i integritat del report](MIGRACIO-PREFLIGHT-COMPARTIT-I-INTEGRITAT-REPORT-2026-10-30.md). La CLI qualifica fonts, estructura i contractes abans de generar dades, i revalida el seu marcador final després de publicar-lo. Commits externs del guard preservats; mateix MigrationRunner, ledger i 148 SQL. Les revisions de dades continuen obertes; cap SQL real, activació o merge.

**Antecedent26 (30/10; preflight només de hashes superat parcialment per C27):** [preparació unificada del handoff UC011](MIGRACIO-PREPARACIO-UNIFICADA-I-HANDOFF-UC011-2026-10-30.md). El preparador general reutilitza el productor dels cinc CSV dins scope=all, amb pins i comprovació del paquet final. Es conserven els quatre CSV d’identitat, material i perfil seleccionat. Dades en revisió; cap importació habilitada, SQL real, canvi de ledger, activació o merge.

**Antecedent25 (30/10; orquestració separada superada parcialment per C26):** [transport UC011 i revisió d’identitats](MIGRACIO-TRANSPORT-I-REVISIO-IDENTITAT-UC011-2026-10-30.md). El preparador emet els cinc CSV i el manifest compatibles amb el lector existent, amb tots els literals conservats. Les 81 identitats no qualificades continuen en revisió; cap importació habilitada. Mateix MigrationRunner, ledger i 148 SQL. Cap SQL real, activació o merge.

**Antecedent24 (30/10; criteri de manifest superat parcialment per C25):** [contractes històrics UC011, postflight temporal INTRA i inventari de transformacions](MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md). Cinc exports privats per al reconciliador existent, amb REVIEW sense manifest acceptat als casos no qualificats; ETL INTRA reutilitzat i permisos sense falsos recomptes d’origen. Els 148 SQL i el ledger es conserven. Cap SQL real, importació fiscal, activació o merge.

**Antecedent23 (30/10):** [lectures qualificades, represa ordinària dashboard i revisió de responsabilitats](MIGRACIO-LECTURES-QUALIFICADES-I-REPRESA-DASHBOARD-2026-10-30.md). Mateix MigrationRunner/ledger,148 SQL i plans88/89/90 conservats. Validació DDL/INSERT abans dels filtres, errors de lectura bloquejats i progrés físic qualificat abans del registre. Cap SQL a DEV, seeds, importació fiscal, activació o merge.

**Antecedent22 (30/10):** [guard de capacitat UC090 al runner ordinari, diagnòstic PACK i postflight WEB](MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30.md).148 SQL i plans88/89/90 conservats; mateix runner/ledger. La revisió de components PACK no modifica preus, marcadors o IDs. Només laboratori i fitxers privats; cap SQL real, seeds o activació.

**Antecedent21 (30/10):** [auditoria del baseline, reconciliació additiva i estat de dades](MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md).148 fonts/58 inicials/90 pendents; mateix MigrationRunner i ledger. Els52 CHECKs absents del baseline es reconcilien amb una migració nova; els146 SQL originals es conserven. Només proves locals, cap SQL a DEV, seeds o activació. Les continuacions anteriors mantenen el seu abast històric.

**Via vigent de preparació de #1410.** Aprovat reprendre-la amb «comença doncs»:
[EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08](../../00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08.md).
Reutilitza els instruments existents i en delimita la composició. No implica
migració real, activació, desplegament, merge ni certificació del paquet global.

**Antecedent20 (30/10):** el mateix MigrationRunner implementa el
prefix1–89: els88 pendents originals i una correcció additiva de capacitat UC090.
[Contractes, ERD, diferències, proves i dependències](MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md).
Les set substitucions de CHECK sobre dos noms estan autoritzades per EXEC20
només als laboratoris aïllats; el límit90 es rebutja abans de PDO. Les fonts146
anteriors, el ledger i els exports històrics es conserven. La qualificació tècnica
no resol divergències històriques, UC011, permisos o model de mailing, ni
acredita aplicació real. La modalitat per sobre14 continua bloquejant DEV.

**Antecedent19:** el mateix MigrationRunner prepara el prefix original
**1–37**; per sobre de14 només laboratoris aïllats. Els onze CREATE27–37
incorporen estructura sense backfill comercial o financer. El mateix ledger,
ordre i fonts immutables es conserven. Replay sense feina: dos plans globals
amb postflight de cada fitxer; controls complets abans dels canvis pendents.
El límit38 es rebutja abans de connectar. Resten51 fitxers per qualificar i
les substitucions de CHECK proposades encara no estan autoritzades.
[Contractes, consumidors, ERD i proves](MIGRACIO-SIF-CREACIONS-COMERCIALS-LAB-2026-10-29.md) ·
[Proposta limitada de CHECK](MIGRACIO-SIF-PROPOSTA-TRANSICIONS-CHECK-2026-10-29.md).
Aquest estat no acredita aplicació a DEV, importació UC011 o activació.

**Antecedent17, amb abast històric:** el mateix MigrationRunner prepara el prefix original
**1–20**, amb governança/declaracions/USOC buits i singleton inicial.
Per sobre de14 el destí és **exclusivament laboratori aïllat**, rebutjat abans
de connectar si és DEV. [Contracte del prefix](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md)
i [implementació/proves de transicions](MIGRACIO-SIF-TRANSICIONS-LAB-IMPLEMENTACIO-2026-10-29.md),
sota [EXEC17](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md).
Només sis substitucions de cinc noms als passos15/16/18; cap DROP CHECK/TABLE.
Procedència segons ledger, vectors parcials del primer pendent i cossos/context
exactes. La finestra DROP/CREATE no és atòmica: absència d’un predecessor
registrat → revisió, sense avançar el ledger. Els previews futurs no autoritzen
fragments executables. El17 crea/verifica l’estructura del ledger de seeds
sense seeds; el20 prova zero efecte i omet l’UPDATE. Límit21 no qualificat.
Resten68 fitxers amb desenvolupament/qualificació pendent, no només desplegament.
Els talls15/16 i les seves proves es conserven com a antecedents amb els seus SHA.

Els quatre SQL autònoms anteriors es conserven com a antecedent, **fora del camí
d'aplicació**. Especialment al SIF, el DDL creat sense completar els fitxers
canònics deixa guards/ledger descoordinats. No executar després `migrate()` per
intentar reparar-ho ni escriure el ledger manualment. Si hi hagué aplicació
parcial, cal primer inventari de lectura del seu estat real.

## Matriu operativa única

| Fase | Eina / propietari | Entrada → resultat | Escriptures i límit |
| --- | --- | --- | --- |
| Classificació | `build_table_migration_plan.py`, decisions i components #1410 | Fonts pinades + DDL/codi → propietat de taules/camps | Offline; cobertura de classificació, no conciliació material. |
| Preparació | `prepare_four_db_migration.py` | Sis dumps pinats + ref propietària → deltes, lots, dossier de divergències, diagnòstics i plans privats | Offline, cap connexió; `application_allowed=false`. |
| Revisió material privada | `prepare_private_divergence_dossier.py` reutilitza captures i comparadors | PK conflictives i camps diferents d'origen/destí inicial → JSONL privat amb credencials redactades | No resol conflictes ni genera SQL corrector; configuració exclosa i manifest intacte. |
| Còpia administrativa de factures | `reconcile_administrative_invoice_history.py` reutilitza parser, PKmap,24 columnes i comparador exactes | Original pinat + export GESTIO amb SHA extern → agregats i índex privat dels casos | Només lectura de fitxers; no es reclassifica com a taula copiable ni s'importa/corregeix cap factura. |
| Estructura WEB/INTRA | `additive_schema_runner.py` i SQL canònics | Metadades actuals → pla físic revisable → aplicació/postflight | DDL explícit, fora de transaccions de lots; objectes divergents en revisió. |
| Estructura GESTIO | `prepare_gestio_estat_engine.py` | Pla actual d'`estat` → conversió InnoDB amb preservació | Només motor, dades/metadades preservades; dates zero revisades. |
| Prerequisit IDPAG | `prepare_idpag_sequence_schema.py` | Estat actual → CREATE_TABLE / ADD_SINGLETON_CHECK / NONE / REVIEW | Crea estructura buida si falta; cap inicialització/reserva. |
| Pla SIF | `sif_dev/prepare_pending_migrations.py` → `sif/scripts/plan-structure-migrations.php` | Pla offline existent + inspectors canònics → bloquejos coherents amb ledger/context | Planner de lectura; la modalitat executable següent és separada. No certifica tota la ruta. |
| Preflight ordinari del primer bloc SIF | `Uc010MigrationSafetyGuard`, invocat per runner i inspectors | Metadades/dades actuals → qualificació o bloqueig dels tres primers noms pendents | Conserva el contracte ordinari. No adopta pointer ni qualifica tots els pendents. |
| Prefix canònic SIF i identitat tècnica | `MigrationRunner::planStructurePrefix/migrateStructurePrefix` → `sif/scripts/apply-structure-migration-prefix.php` | Pla actual90 + revisió privada de fonts/context/ledger → prefix1–90 | Mateix lock/ledger; governança/declaracions buides i singleton inicial. El8 només claims tècnics;15/16/18 transicions exactes dels cinc noms aprovats, només laboratori. El17 no aplica seeds;20 sense UPDATE. Límit91 rebutjat; CHECKs atòmics sota EXEC20, capacitat89 i reconciliació additiva90; absència després de DROP TRIGGER en revisió. |
| Prova de conflictes inicials | `snapshot_conflict_resolution.py` + comparadors existents | Cinc dumps pinats + manifest immutable → revisió privada SHA → comprovació actual de totes les PK conflictives | SELECT a la mateixa connexió/lock/transacció; cap acceptació de divergències o modificació d'índex. |
| Còpia incremental | `generate_private_commercial_delta.py`, `generate_private_intra_delta.py` → `nonfiscal_batch_runner.py` | Deltes privats → dry-run/apply/verify amb represa | Només WEB/GESTIO/INTRA autoritzats. No sobreescriu mateixa PK divergent; SIF/factures/RBAC exclosos. |
| Efectes laterals de la còpia | Gate del mateix `nonfiscal_batch_runner.py` | Grants directes i catàleg actual, sota bloqueig de metadades → absència acreditada de triggers | En tots els modes MySQL i represa, abans d'INSERT i abans de finalitzar; desconegut o trigger present queda en revisió. Cap GRANT o canvi de triggers. |
| Preflight de la família outbox SIF | `WebInvoiceRelationOutboxMigrationGuard` reutilitzat per runner i inspectors | Primer fitxer pendent de la família i estat físic → controls seleccionats abans del DDL/no-op/registre | Cobreix els dos preludes i el fitxer històric; no acredita equivalència completa ni recuperació global. |
| Postflight de totes les projeccions copiables | `reconcile_current_copy_targets.py` reutilitza els dos generadors | Originals pinats + exports actuals amb SHA explícits → comparació de totes les files d'origen | Offline; inclou ALREADY_PRESENT fora dels lots. No prova frescor/servidor dels exports ni orfes/esquema/fiscalitat. |
| Referències i FK | `reconcile_current_references.py`, builders de lineage/ponts, SQL de FK i `collect_declared_fk_orphans.py` | Originals + exports actuals amb SHA → candidats/PHP/ponts; connexió dedicada SELECT-only → recompte de FK visibles vinculat a esquema/UUID/SHA | Preparador offline només emet requisits; recollida posterior separada. Quiescència declarada, visibilitat global no certificada. Cap acceptació global. |
| Finalització tècnica WEB | `finalize_web_data_migration.py` → verify existent + highwater existent | Paquet i procedència + verify fresc + pla revisat → mínim monòton IDPAG | Només INSERT monòton existent; no DDL, IDs nous o activació. Abast WEB_PACKAGE_ROWS_ONLY o paquet + conflictes WEB pinats revalidats; revisió global separada. |
| Permisos INTRA | `export_intra_rbac_snapshot.py` → `scripts/migration/prepare_intra_rbac_backfill.py` | Export fresc del destí postcòpia → candidats revisats | Única generació RBAC; significat dels permisos i grants existents revisats; SQL candidat conserva ROLLBACK. |
| Històric UC011 | CSV/material #1410 → eines propietàries #870; perfil126b afegeix handoff tècnic R | Fonts i proves → conciliació per SOURCE_ID/UUID; dos CSV exactes → builder/preview R propietaris invocats separadament | #1410 no importa ni duplica el writer o classificador; ready/eligible continuen false sense gates materials. |
| Postflight comercial PACK/GRUP/USOC | `prepare_commercial_history_review.py` | Fonts inicials pinades o export WEB amb SHA extern → candidats per matrícula i JSONL privat | Comprova també packs(ID_PACK,ID_CURS), cobertura DDL/INSERT i identitat; sense preus, marcadors, deduplicació, elegibilitat o backfill històric. |
| Descomposició condicional de rectificatives | Component econòmic + `data_transformations.json` → UC011 seleccionat126b | Claim canònic de la R + proves externes → contracte de4 camps de `factura_rectificacio` | `source_fields=[]`, `UC011_OWNER_REVIEW_ONLY`, `automatic_data_write=false`; cap original/mode/motiu inferit de grup o IDPAG. |
| Relacions de rectificatives existents | `prepare_uc011_existing_lineage_projection.py` reutilitza lector SIF i cobertura CREATE/INSERT existents | Snapshot SIF pinat → CSV tècnic4 camps + JSONL privat lossless | Preserva totes les files i multiplicitats; no canvia els quatre CSV previs ni el descriptor126b i no selecciona un consumidor nou. |
| Consumidors administratius GESTIO | Cinc mètodes existents d’`Intranet` → `AdministrativeGestioConnection` | Observacions i destinataris/estat de trobades → GESTIO; catàleg de trobades → WEB | Cinc operacions tancades, configuració DEV/TEST separada sense fallback; lector històric SELECT-only intacte. Provisionament i permisos pendents, sense SMTP activat. |
| Consumidors i sincronització | WEB/PAY, workers existents de relacions/resums i autoritzadors | Dades conciliades + contractes → verificació funcional | Fase pròpia: estructura/còpia no acrediten cutover o dret comercial. |
| Assaig de còpia amb destí complet dins l'abast | `test_full_existing_copy_mysql.py` reutilitza bootstrap, parsers i runner de lots existents | Totes les files inicials de23 taules sense conflictes → preservació abans/després de la còpia | Només laboratori; no restaura tota la BD ni triggers, no aplica taules divergents i no prova el DDL sobre tot el destí poblat. |
| Regressió del prefix14 SIF | `test_sif_first_block_snapshot_mysql.py` + runner/CLI canònics |95 taules/307 CREATE-ALTER i58 registres originals →72 registres via14 passos | Només nou laboratori; interrupció real, represa/replayCLI i originals preservats. Aquest assaig no carrega totes les dades SIF o triggers originals. |
| Assaig d’identitat amb històric SIF | `test_sif_populated_identity_preflight_mysql.py` reutilitza l’exercici canònic del prefix | Totes les files originals de `factura`, `factura_linia` i `fact_rels` → preflight de lectura, prefix14 i comprovació de preservació | Només còpia nova aïllada; claims tècnics des de relacions originals, sense importador o writer fiscal. No restaura dades de totes les95 taules ni els triggers originals. Estat i resultat a la continuació16. |
| Assaig DDL sobre dades ja poblades | `test_populated_ddl_mysql.py` reutilitza les dues fases del mateix helper |119.200 files inicials en10 taules afectades → DDL canònic → preservació/postflight/replay | Inclou409 inscripcions divergents que no es resolen; només laboratori, sense SIF, UC130 opcional o triggers originals del dump. |

## Eines conservades amb ús delimitat

`copy_web_production_to_development.php` és el copiador antic de destinació
buida. No és la via incremental actual: el manifest antic encara inclou la
intranet retirada i té altres condicions. Bootstrap legacy, greenfield i
migracions incrementals tampoc són intercanviables. No esborrem aquests fitxers
ni n'ampliem implícitament l'autorització.

El reconciliador antic per `(sèrie,any,número)` queda com a diagnòstic històric
explícit, mai com a comprovador d'absència que autoritzi importar. La via
propietària usa identitat d'origen/UUID i contempla aliases d'arxiu.

## Preparació offline i procedència UC011

El preparador segueix amb preflight dels pins, classificació abans de files,
sortides privades i SHA dels scripts, contractes i manifest de lots. El resum
ara inclou `batch_manifest_sha256`, que el finalitzador exigeix.

`--uc011-owner-checkout` i `--uc011-owner-ref` s'apliquen també al material UC011.
Els perfils revisats són `3cd6e2c6...`, `335c85c7...`, `90b2a1e2...` i
`126b54e3...`: el perfil90b2 vincula20 fitxers de font/decisió/proves, inclòs el gate propietari
de claims i les entrades CLI. R, data de pagament i conciliació identity-first
tenen implementació en aquestes refs; això no prova integració a main, proves
materials, correcció funcional completa o desplegament. Una ref desconeguda
declara capacitats UNKNOWN; una ref coneguda amb bytes diferents es rebutja.
No s'executa ni copia la implementació propietària a #1410.
La continuació10 prepara amb checkout/ref90b2 explícits; els perfils i paquets
anteriors335 es conserven sense reetiquetar-los. El nou servei propietari exigeix
claims nets/aplicats canònicament abans d'importar. [Contracte i límits](MIGRACIO-UC011-CONTRACTE-CLAIMS-2026-10-29.md).
No es presenta cap perfil com a revisió automàtica de qualsevol HEAD futur.

La continuació11 selecciona explícitament126b54e3, amb32 fitxers pinats, sense
canviar la selecció per defecte ni reetiquetar els paquets anteriors. Afegeix
la provenance de font/implementació als quatre CSV tècnics existents i compon
el [handoff tècnic R](MIGRACIO-UC011-RECTIFICATIVES-HANDOFF-2026-10-29.md):
dues projeccions exactes, duplicats i orfes preservats, descriptor del builder
propietari. Les altres refs retornen explícitament que aquest handoff nou no
s'ha preparat. Cap comanda propietària s'executa des del preparador general.
Els pins de tots els dumps es tornen a verificar abans del report final.

La continuació12 contrasta també la ref propietària dd905b3f, sense adoptar-la:
conserva la compatibilitat de dues CSV però afegeix lineage opcional que el
perfil126b no revisa. Un harness sintètic offline ha reproduït un camp
`candidate` de tipus i valor dependents de les relacions/ordre en aquella ref.
Els gates continuen falsos; no s'ha modificat el propietari ni aprovat les145
relacions que aquest cita. [Contracte observat, SHA i límits](MIGRACIO-UC011-REVISIO-LINEAGE-CONTRACTE-2026-10-29.md).
El preview126b de436 R no acredita una revisió completa del lineage existent.

La continuació13 prepara separadament la projecció tècnica de145 relacions,
amb143 UUID de R i dues multiplicitats. Conserva quatre literals originals
per fila en JSONL, a més del CSV compatible amb el contracte propietari.
NULL/cadena buida es poden distingir al JSONL, i no es col·lapsen parents.
El defecte de representació continua observat als mateixos bytes en35a99ab9;
no s'ha repetit el harness ni canviat perfil o descriptor. Dades preparades
no equivalen a consumidor seleccionat, lineage validat o imports autoritzats.
[Projecció, contracte i límits](MIGRACIO-UC011-PROJECCIO-LINEAGE-EXISTENT-2026-10-29.md).

La continuació15 manté seleccionat126b i torna a verificar els seus32 pins.
Corregeix les metadades antigues que encara presentaven R/data de pagament com
a absents, i explicita el destí condicional `factura_rectificacio`: els quatre
camps exigeixen proves propietàries externes, sense còpia directa de columnes
legacy. El material segueix sense elegibilitat/importació aprovades. La ref
propietària observada2562697 afegeix múltiples originals i preflights més amplis,
però no s’ha seleccionat: conserva els bytes del defecte `candidate` ja reproduït.
No es copia ni executa el seu writer. [Fonts i límits actuals](MIGRACIO-UC011-REVISIO-LINEAGE-CONTRACTE-2026-10-29.md).

També es compon la comparació dels24 camps de la còpia administrativa
`gestio_dev.factures`, fins ara exclosa del postflight copiable. Els snapshots
aportats tenen64.472 files origen i64.407 destí:64.376 coincidències literals,
65 absents i31 divergències, sense només destí, PK NULL o duplicats. Cap de
les31 és només una igualtat Decimal amb diferent representació numèrica;
el canvi de tipus FLOAT→DECIMAL es revisa separadament. Això no prova corrupció
fiscal ni tria una font d'autoritat. L'índex privat96 casos permet revisar-los
sense generar SQL corrector. [Contracte de conciliació administrativa](MIGRACIO-FACTURES-HISTORIC-ADMIN-CONCILIACIO-2026-10-29.md).

El component econòmic i el pla regenerat precisen la regla: es preserven
íntegres les files existents, sense pressuposar que la còpia sigui completa.
`automatic_data_write=false` i la propietat UC011 dels absents/divergències
continuen intactes. No s'amplien les allowlists del runner ni es creen
fallbacks WEB per amagar absències de GESTIO.

Els paquets materials mantenen `evidence={}`, revisió obligatòria i importació
desautoritzada. No s'infereixen CHARGE, devolucions, saldos o elegibilitat del
camp PAGAMENT o d'un IDPAG compartit. El resum ja no publica afirmacions fixes
que R/data_pagament no existeixin a tot el projecte.

Exemple de preparació offline, sense credencials. La carpeta de sortida ha de ser
nova i externa al checkout. La política per defecte `review` deixa les dates zero
en revisió; `preserve-legacy` és una opció explícita, no una conversió de dates.

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode preflight --source-dir /privat/fonts --out-private /privat/paquet-nou
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode prepare --source-dir /privat/fonts --out-private /privat/paquet-nou \
  --uc011-owner-checkout /privat/uc011-126b-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c
```

## Ordre de dades WEB i IDPAG

El contracte privat `web_data_execution_sequence.json` descriu:

1. Inventari actual i revisió de possibles canvis parcials.
2. Plans estructurals revisats: IDPAG buit si falta, altres deltes WEB i motor
   GESTIO quan pertoqui. Quiescència, sessió dedicada i postflight.
3. Dry-run, resolució explícita de conflictes i aplicació dels lots autoritzats.
4. Verify de tots els lots WEB del paquet, sense límits o seleccions parcials.
5. Postflight dels originals amb exports nous, incloses files que ja existien.
6. Pla nou de finalització tècnica i highwater, sense habilitar assignadors.

La revisió del punt3 parteix ara d'`initial_divergence_review/divergences.jsonl`
privat: PK i camps divergents, no una aprovació. El preparador també produeix
`reference_diagnostics.json` i conserva les tres sortides antigues de lineage/ponts
reutilitzant els mateixos builders una sola vegada. En aquest preparador els
destins són els snapshots inicials pinats, no un postflight live. Per al punt5,
repetir els comparadors amb exports nous consistents i seguir els
[diagnòstics SELECT-only de FK físiques](MIGRACIO-POSTFLIGHT-REFERENCIES-2026-10-29.md).

La continuació11 emet `declared_fk_postflight_requirements.json` offline i
aporta el [collector de recomptes SELECT-only](MIGRACIO-POSTFLIGHT-FK-RECOLLIDA-2026-10-29.md).
Aquest reutilitza el generador SQL i tokenizer existents; fixa identitat,
sessió i catàlegs visibles abans/després. No fa SET, transaccions o locks i
exigeix quiescència declarada. El rebut només cobreix les FK declarades visibles
per aquella connexió; `schema_wide_fk_coverage_certified=false` sempre, també
amb zero orfes coneguts. Zero FK, truncacions i pares fora d'esquema segueixen
UNKNOWN. S'ha exercit només en laboratoris nous, no en les quatre BD DEV.

La política3 del diagnòstic de ponts afegeix el discriminador ENROLLMENT que
consulta el lector econòmic PHP acreditat. Es compta separadament com a
`READER_CANDIDATE_REFERENCE_ONLY`, amb IDs i tags no canònics en revisió.
Conserva INSCRIPCIO, la comparació exacta d'UUID i els gates globals; no afirma
un alias universal, una FK física, identitat d'origen o dret sobre factures.
[Evidències PHP i comptadors](MIGRACIO-ENROLLMENT-REFERENCIES-LECTOR-2026-10-29.md).
La preparació12 amb els sis dumps ha observat zero tags ENROLLMENT en les
dues taules SIF avaluades. Són zeros explícits d'aquells snapshots, no una
certificació de totes les referències o dels registres actuals del hosting.

El manifest no executa aquests passos ni certifica haver-los completat. El
finalitzador sí reutilitza mecànicament el verify fresc en cada `plan` i `apply`,
exigeix totes les taules WEB del paquet i comprova manifest, tots els payloads,
pins originals, report de preparació i identitat UUID de servidor/esquema.
Un canvi entre lots es rebutja abans d'escriure el següent lot.

El finalitzador rebutja paquet WEB buit, verify parcial, conflictes, absents,
divergències o pla desactualitzat. Reutilitza el lock i l'INSERT monòton canònics:
no crida l'allocator operatiu. Manté sempre
`historical_reconciliation_complete=false` i `allocator_enabled=false`.
Les files ALREADY_PRESENT fora dels lots, la frescor d'un export i els gates
operatius/fiscals requereixen la conciliació separada; no hi ha GO automàtic.

**Continuació14: protecció d'efectes laterals al runner existent.** El readback
de la fila no detectaria un trigger que escriu una altra taula, inclosa MyISAM.
Ara tots els modes MySQL i la represa exigeixen visibilitat de triggers amb
grants directes i absència de qualsevol trigger de la taula legacy copiable.
S'adquireix un bloqueig de metadades dins la transacció abans de comprovar
motor/columnes/PK/triggers; es manté fins al COMMIT/ROLLBACK i es revalida el
gate abans de finalitzar. Sense visibilitat acreditada, el lot queda en revisió
abans d'inserir. El control s'estén des del que ja hi havia a tres taules
GESTIO, amb el mateix contracte conservador del servei SIF de grants directes.
No s'afegeixen comptes/grants o fingerprints al journal, ni es concedeixen
permisos, es canvien triggers o s'amplien allowlists. La preparació offline no
certifica l'estat futur del servidor.
[Ordre, proves MyISAM/concurrència i límits](MIGRACIO-LOTS-GUARD-TRIGGERS-2026-10-29.md).

**Continuació09: contracte tècnic de coincidència actual implementat.**
El verifier conserva l'índex immutable dels979 conflictes de tota la preparació.
El nou [reconstructor de conflictes](MIGRACIO-REVISIO-CONFLICTES-SNAPSHOT-2026-10-29.md)
permet acreditar només els que ara coincideixen exactament amb la projecció
pinada, després de comprovar-los a la connexió efectiva abans del lot i abans
del highwater. Inclou taules WEB amb conflictes sense cap lot. El manifest no
s'edita i els conflictes GESTIO/configuració mantenen revisió global.

La reconstrucció offline real ha reproduït els979 conflictes i ha preparat
un contracte per als963 de15 taules WEB copiables. **No ha resolt les divergències
reals ni les ha comprovat al hosting.** Sense aquella coincidència actual,
el paquet continua bloquejat. Acceptar valors divergents o triar una altra
font d'autoritat exigeix decisió dels propietaris i no està implementat aquí.
El preparador continua fixant els dumps inicials; no s'han substituït per exports
nous per alterar el recompte. El postflight nou continua sent una comparació,
no una resolució automàtica o un GO global.

Per al prerequisit IDPAG, seguir les [accions V2 i precondicions](MIGRACIO-DADES-IDPAG-PREREQUISIT-2026-10-29.md).
Per als lots, conservar el dry-run, journal i verify de
[`nonfiscal_batch_runner.py`](../../scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py).
La finalització tècnica exigeix credencials privades, destí explícit i escriptors
realment aturats (`PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES`); exemple de pla
només sobre laboratori:

```sh
python3 scripts/migration/4bd-2026-10-29/finalize_web_data_migration.py \
  --mode plan --schema migration_lab_web --bundle /privat/paquet-nou/batches \
  --private-plan /privat/finalitzacio-web.json
```

El postflight complet de les projeccions es fa **offline amb exports nous i
consistents**, substituint els tres SHA pels revisats. Rebutja la deriva dels
inputs i no escriu a cap BD. Exit 2 indica revisió pendent.

```sh
python3 scripts/migration/4bd-2026-10-29/reconcile_current_copy_targets.py \
  --legacy-gestio /privat/fonts/gestio-original.sql \
  --intranet-original /privat/fonts/intranet-original.sql \
  --web-dev /privat/exports-nous/web.sql --web-dev-sha256 SHA_WEB_REVISAT \
  --gestio-dev /privat/exports-nous/gestio.sql --gestio-dev-sha256 SHA_GESTIO_REVISAT \
  --intra-dev /privat/exports-nous/intra.sql --intra-dev-sha256 SHA_INTRA_REVISAT \
  --out-private /privat/postflight-nou
```

Comparar amb la mateixa política de dates aprovada durant la preparació. Els noms
dels dos originals poden variar, però el seu contingut ha de coincidir amb els pins.

## INTRA: una sola via de permisos

Els deltes INTRA només emeten els tres SQL base de dades. Ja no divideixen
ROLS ni generen la família paral·lela `04_*_CANDIDATE.sql`. El report delega
permisos amb `rbac_handoff`: no s'han analitzat/autoritzat grants.

L'export RBAC produït durant preparació prové del dump inicial pinat, no del
destí postcòpia. Després de copiar/verificar cal exportar el destí actual i
reutilitzar el generador existent, que revisa rols desconeguts, privilegis ja
existents, significat READ i digest exacte. Poblar taules no substitueix els
autoritzadors runtime legacy/normalitzats ni prova revocacions o cutover.

## SIF: pla canònic i prefix delimitat del primer bloc

### Continuació16: abast actual i verificació

El prefix1–14 conserva la selecció original i no llisca al repetir-lo. Vincula
nou helpers, tots els146 SQL i els defaults heretats d’outbox/declaracions.
El default de la columna STATUS pot canviar ACTIVE→APPROVED només en una
taula buida; el default de TAULA queda fixat a la revisió. Els triggers
complexos es comparen sencers, inclòs BEGIN…END. El context buit dels
mètodes anteriors manté el rebuig dels triggers extra, com abans.

Proves focals amb el guard reforçat:26 casos MySQL/228 comprovacions i100 pures
de governança, més158 pures prèvies del primer bloc repetides;46/598 i21 pures
del guard additiu ampliat;53 pures prefix/CLI,13 del planner i lints correctes.
Tot CHECK addicional desconegut de declaracions queda en revisió, inclosos els
permissius, sense DDL ni registre. El reassaig estructural14 amb el guard
reforçat ha passat58→72 en112,553s, amb interrupció, represa i replayCLI,
preservant els58 i el singleton.

La prova poblada r3 amb el guard reforçat és correcta en531,778s: carrega
63.977 factures,63.977 línies i77.390 relacions originals,205.344 files en total,
amb FK i unicitat actives. El mateix runner crea63.977 claims tècnics des de
relacions originals existents;10 grups abans i12 després tenen recompte zero.
Conserva totes les columnes originals, governança/singleton, els58 registres
originals del ledger i els comptadors carregats al laboratori. Els14 registres
nous només els crea el runner; resultat72, postflight `APPLIED`, guard `DO 0`
i replay sense registres nous. No importa ni modifica factures, crida el writer
fiscal o certifica les dades/triggers de totes les95 taules, els comptadors
originals del dump o la custòdia documental.

La suite Python completa anterior al reforç ha executat430 casos:429 correctes
i un error del fixture nou, amb nom temporal massa llarg, abans de CREATE.
S’ha escurçat només aquell prefix; aquella passada no es presenta com a suite
correcta del codi reforçat, que té les proves focals actuals separades.
El reassaig r2 s’ha interromput abans de desar la comprovació
final de preservació; no acredita PASS encara que el runner hagués completat
els14 passos a la còpia. El resultat acreditat és la còpia nova r3, amb fonts i
runtime actuals revalidats; no es reconstrueix la prova perduda del reassaig r2.
[Evidència final16 i límits](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix14-historic-sif.json).

La preparació offline final conserva3.075 candidates/60 lots/37 taules,
amb40 pins runtime i13 contractes actuals; els lots són byte a byte idèntics
als assajats. No obre connexions i manté `application_allowed=false`.

Els CSV i recomptes de preparació provenen del snapshot original: el fitxer de
claims inicial pot tenir0 files encara que el backfill posterior en creï63.977.
Després de qualsevol aplicació controlada, cal reexportar claims/relacions i
repetir preflight i conciliació abans del handoff UC011. No usar els CSV
anteriors com si acreditessin l’estat postmigració o autoritzessin importar.

### Antecedents15 i anteriors, amb l’abast del seu tall


La [matriu executiva dels88 fitxers](MIGRACIO-SIF-MATRIU-EFECTES-2026-10-29.md)
compon els inventaris existents:21 amb DROP,4 amb DML persistent,12 amb triggers
i3 amb DDL dinàmic; precondicions,121 prerequisits declarats i recuperació global
pendent. Routing acreditat per23 fitxers i65 UNKNOWN; la continuació14 afegeix
la procedència documental UC013 del prelude estàtic. No és un graf semàntic
complet ni l’executor. També explicita el risc condicional d’ordre dels passos42/43.
La continuació15 afegeix a la matriu la referència a la modalitat delimitada,
sense canviar els efectes inventariats dels SQL originals o el routing UNKNOWN.

El pla Python existent continua descrivint els 88 pendents del snapshot.
`StructureMigrationPlan` comprova aquest report contra
`MigrationRunner::files()/seedFiles()`; en mode live de lectura compon
`Uc010MigrationReadinessInspector` i `MigrationRunner::inspect()` i contrasta
esquema, UUID i ledger real. No executa ni analitza de nou SQL amb un parser
alternatiu, no adopta objectes ni registra migracions parcials.

Exemple offline, sense credencials ni connexió:

```sh
php sif/scripts/plan-structure-migrations.php \
  --reviewed-plan=/ruta/privada/sif_pending_plan.json \
  --expected-plan-sha256=SHA256_REVISAT_DEL_FITXER
```

Exit 1 indica pla de revisió produït, no autorització; exit 2 indica entrada
bloquejada. El mode live-readonly exigeix esquema/UUID/DSN explícits. En aquest
encàrrec només es prova en laboratori, sense connexions DEV/producció.

**IMPLEMENTACIÓ15:** el mateix `MigrationRunner` ofereix
`planStructurePrefix()` i `migrateStructurePrefix()`, amb CLI
`apply-structure-migration-prefix.php`. L’abast desenvolupat s’amplia del
primer bloc de tres als vuit primers fitxers del prefix original revisat,
sense desplaçar la finestra
en un replay. Comparteix inventari complet, lock, hashes i registre canònic;
exigeix ledger existent exacte i no el crea ni repara. Revalida la revisió
privada, la identitat servidor/esquema, sessió/context de triggers, fonts,
ledger i estat físic abans/després de cada fitxer. Només el runner registra
el fitxer complet després del postflight. No executa seeds.

La recuperació és específica per l’estat buit inicial acreditat: zero execucions
USOC, versions i activacions, i singleton inicial ID1/pointer NULL/lock0.
El CHECK final absent s’afegeix; columna generada/índex/CHECKs/triggers existents
només s’accepten si són exactes. Objectes divergents o el CHECK predecessor
antic queden en revisió. No s’executen DROP ni l’UPDATE de pointer del tercer
original: es prova el seu efecte nul en aquell estat, sense adoptar ACTIVE,
modificar el singleton o inventar història. Els passos4–7 afegeixen la
serialització USOC per inscripció, RELEASE_ID/índex AEAT, dues taules de
reclamació buides amb les seves FK/CHECK i unicitat del canvi de curs actiu.
No activen els circuits. Objectes divergents, duplicats o pares incompatibles
queden en revisió. El pas8 crea/verifica el registre de cobertura tècnica
i completa només les identitats absents des de `fact_rels`/factures existents,
amb el classificador canònic `HistoricalInvoiceLegacyCoveragePreflight`.
No importa factures, genera UUID/hashes fiscals o crida el writer #870.
L’assaig integrat ampliat té una evidència pròpia al tall final següent.
[Contracte, CLI i precondicions](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md).

L’assaig natiu restaura95 definicions/307 CREATE-ALTER del snapshot, els58
registres originals del ledger i el singleton inicial en un esquema nou.
Una interrupció després del primer DDL i abans del registre deixa aquell pas
pendent; el mateix pla reprèn, completa i registra tres fitxers. Ledger final61,
els58 registres originals i tots els camps del singleton intactes; replay
amb zero registres nous, també mitjançant el CLI real. Aquell assaig limitava
el suport a3 i rebutjava4; es conserva com a prova històrica, no com a prova
dels nous4–7. No és
una restauració de totes les dades SIF ni dels triggers originals del dump.
La passada r2 va detectar collation de connexió diferent entre el PDO de la
prova i ConnectionFactory; r3 usa el context real del CLI i passa, sense
relaxar el guard. Els intents anteriors es conserven amb el seu resultat.

El guard focal d’identitat tècnica té45 casos purs i19 casos MySQL amb120
comprovacions correctes, més tres lint PHP. Verifica taula absent, parcial
exacta i completa, i rebutja divergències sense sobreescriure. Reutilitza el
classificador existent i registra només mitjançant el runner. És una prova
acotada del guard8; el resultat integrat final és separat a continuació.

Assaig final amb fonts congelades: **429 proves Python correctes, zero omissions**,
amb tots els opt-in de fonts privades/MySQL activats. El snapshot SIF restaura95
definicions/307 CREATE-ALTER i els58 registres originals del ledger; el mateix
runner completa els vuit passos, ledger66, després d’una interrupció real entre
DDL i registre. Conserva tots els registres originals i camps del singleton;
replay i CLI real afegeixen0, límit9 rebutjat. No restaura totes les dades SIF
ni els triggers originals; el backfill8 amb història es prova separadament amb
fixtures sintètiques, no sobre tot el dump fiscal. La preparació offline genera
3.075 candidates/60 lots/37 taules, amb39 pins runtime i13 contractes, sense
connexions. [Evidència final15](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix-canonic-consumidors.json). Cap autorització d’aplicació integral.


**Al tall15 faltaven80 fitxers; al tall16,74; al tall17,68.**
`STRUCTURE_ONLY_EXECUTION_NOT_IMPLEMENTED` continua descrivint aquest límit
global. Els59 fitxers assajats o95 DDL compilats no equivalen a aplicar i
registrar els88 originals. En aquell tall15 el límit9 es rebutjava; al tall16
el límit rebutjat era15; al tall17 és21, només laboratori per sobre14. No hi ha fallback automàtic. No forçar
`migrate()`, que manté tots els pendents i després seeds, ni fer-lo passar per
només estructura. #1410 ha de continuar qualificant els passos additius,
mixtos i backfills que li pertoquen. En particular, el pas8 d’identitat legacy
pertany a l’estructura/backfill de #1410, no a l’importador fiscal de #870;
la seva recuperació tècnica ja forma part del prefix de8. Les
substitucions de triggers/restriccions i altres estats no provats requereixen
revisió pròpia. [Ruta pendent i conflictes concrets de triggers](MIGRACIO-SIF-RUTA-PENDENT-RESOLUCIO-TRIGGERS-2026-10-29.md).

**Distinció dels recomptes:** el prefix dels SQL originals executats literalment
sota prohibició de DROP continua sent zero, perquè el primer fa DROP CHECK.
La modalitat delimitada té una ampliació implementada fins a vuit fitxers,
amb INSERT tècnic explícit al vuitè. L’assaig natiu anterior dels tres primers
i les proves focals són diferents de l’assaig integrat final58→66. Cap dels dos recomptes autoritza SQL al hosting: no s’ha fet
cap aplicació real ni s’ha certificat l’estat actual de les BD DEV.

La continuació14 corregeix un buit concret posterior: el guard d'outbox només
es cridava al prelude dinàmic, però el prelude estàtic anterior podia fallar
abans amb FK3780 o registrar un no-op sobre filles divergents. La mateixa
classe protegeix ara els dos preludes i el fitxer històric posterior, abans
i després de cadascun al runner. Amb alguna filla absent, el pare ha de ser
compatible amb els bytes del fitxer estàtic corresponent (unicode_ci al
prelude, ascii_bin a l'històric); no s'adapta SQL. Si les dues filles existeixen,
s'apliquen els controls seleccionats abans del no-op. Els inspectors existents
consulten el mateix guard quan un d'aquests tres noms és el primer pendent;
`StructureMigrationPlan` n'hereta el bloqueig. No qualifiquen CHECK, defaults,
prefixos d'índex, índex del pare o triggers d'aquestes taules com a equivalència
completa, ni la concurrència DDL al SIF.
SQL/hashes, seeds, ordre i registre canònic es conserven. Aquesta correcció14,
per si sola, no
desbloquejava els tres primers pendents SIF ni creava un executor estructural;
aquest buit acotat el cobreix la modalitat15 descrita més amunt.
[Controls i assaig dels tres fitxers](../05-proves-i-evidencies/MIGRACIO-SIF-OUTBOX-PREFLIGHT-PRELUDE-2026-10-29.md).

La continuació11 reforça el guard existent
`SifUnregisteredDashboardSchemaGuard`:52 columnes físiques, índexs, totes les
FK i triggers, inclosa prova conservadora de visibilitat amb grants directes
i `partial_revokes`. Conserva els estats admesos de zero taules o cinc completes
sense CHECK. No adopta objectes, no modifica SQL canònics ni ledger i no crea
un executor alternatiu. [Proves i límits del guard](../05-proves-i-evidencies/MIGRACIO-SIF-DASHBOARD-GUARD-2026-10-29.md).
[Dossier concret del primer bloc canònic pendent](MIGRACIO-SIF-PRIMER-BLOC-CANONIC-2026-10-29.md).

La continuació12 omple el dispatch d'aquests tres noms al guard existent.
El primer exigeix el CHECK predecessor exacte i ENFORCED i dades compatibles.
El segon rebutja columna/índex/CHECKs/triggers preexistents sense registre;
el tercer exigeix singleton/pointer/lock/journal coherents i bloqueja qualsevol
adopció NULL→ACTIVE pendent de conciliació. Això no declara invàlids tots els
altres estats legacy: els deixa sense qualificar per a revisió material.

`DirectTriggerMetadataVisibility` extreu el gate ja provat del dashboard,
sense duplicar-lo. Manté els grants directes i `partial_revokes`; els dos
guards amb noms de CHECK/trigger d'esquema exigeixen visibilitat de tot aquell
namespace, no només de les taules visibles. Grants només de taula, rols o
estats no qualificables deixen revisió. No es concedeixen privilegis.
En aquell tall12, els inspectors reutilitzaven automàticament aquest guard
sense canviar la via executiva de MigrationRunner, SQL, seeds o ledger. La
modalitat delimitada15 s’afegeix després, mantenint el contracte ordinari.
[Controls i proves del primer bloc](MIGRACIO-SIF-PREFLIGHT-PRIMER-BLOC-2026-10-29.md).

**SUPERADA PARCIALMENT PER15** la conclusió anterior que no existia cap
recuperació del primer bloc: l’absència del CHECK final i la columna/índex
exactes preexistents tenen ara la via additiva acotada. Els estats divergents,
la governança no buida, ACTIVE/pointer i qualsevol cas fora del contracte
continuen bloquejats. El routing funcional no s’infereix d’aquesta qualificació
tècnica; les revisions materials i d’entorn segueixen pendents.

## Seqüència pendent fins al resultat conjunt

1. **Entorn/DBA:** obtenir l’inventari i exports actuals consistents, amb
   identitat de servidor/esquema i backups, inclosos canvis parcials des del
   snapshot. Els assaigs locals no substitueixen aquest pas d’aplicació posterior.
2. **Migració #1410:** revisar i aplicar separadament els DDL WEB/GESTIO/INTRA
   i prerequisit IDPAG, dry-run i lots copiables, represa/verify i postflight
   de totes les projeccions i referències. Mantenir les PK divergents en revisió;
   el propietari de dades ha de resoldre’n l’autoritat abans d’un resultat global.
3. **INTRA/permisos:** exportar el destí postcòpia i fer servir l’únic generador
   RBAC existent, amb revisió de semàntica/grants i autoritzadors. #1410 no
   transforma el candidat amb ROLLBACK en una autorització de permisos.
4. **SIF/runner:** revisar l’estat actual i el prefix privat nou. Si satisfà
   el contracte exacte i la verificació corresponent, la modalitat delimitada
   prepara els primers catorze, amb el backfill tècnic d’identitat inclòs, per a
   una actuació posterior autoritzada. Implementar/qualificar els altres74, efectes
   mixtos i estats de represa; no augmentar el límit sense prova ni usar
   `migrate()` per eludir els bloquejos. Els58 fitxers marcats sense revisió
   estàtica entre els88 no són58 execucions qualificades.
5. **UC-011/#870:** seleccionar un perfil propietari compatible i corregit,
   conciliar claims, factures administratives absents/divergents i lineage,
   revisar evidències fiscals/materials i custòdia real. #1410 lliura material
   i contractes; no decideix originals, modes, motius o elegibilitat d’importació.
6. **Consumidors/UC-090 i altres propietaris:** validar els ponts i resums amb
   les fonts conciliades, provisionar el connector administratiu GESTIO i
   comprovar els lectors/escriptors pendents de cutover. No sintetitzar notificacions,
   imports comercials o esdeveniments històrics per omplir taules noves.
7. **Verificació conjunta posterior:** recomptes origen/destí/absents/divergents/
   orfes actuals, exclusions preservades, idempotència i funcionalitat del codi
   al seu entorn. La revisió, activació, desplegament i merge són passos separats;
   aquest desenvolupament i les proves locals no els acrediten.

## Exclusions, proves i treball pendent

Es mantenen fora del circuit `gestio.intranet`, credentials/configuració reals,
esdeveniments/notificacions històriques inventades i snapshots amb NO historic
backfill. WEB.fact_rels inicial no es reimporta a cegues. UC011 conserva originals,
emissor, receptor, rectificatives, aliases, relacions i conciliació material.

Continuen pendents les autoritats de dades divergents, l'estat real dels destins,
les decisions materials de conflictes que encara difereixen, la qualificació
executiva dels74 pendents SIF restants, les proves materials i els consumidors WEB que
encara accedeixen a factures amb connexió WEB o no tenen contracte DDL acreditat.
No es creen WEB.factures o subscriptors per amagar aquests problemes.

La continuació15 corregeix els cinc mètodes administratius d’Intranet que
encara llegien/escrivien `aobservacions` i `mailing_trobades` a WEB. El connector
administratiu separat només admet cinc operacions tancades; el lector històric
GESTIO continua SELECT-only i les lectures del catàleg de trobades segueixen
WEB. Hi ha65 comprovacions de configuració,110 dels mètodes amb dobles i15
natives correctes. La configuració privada DEV/TEST, el compte efectivament
separat i els permisos es provisionen després, sense GRANT/REVOKE en aquest
encàrrec. No s’activa SMTP ni es reprodueixen avisos històrics.
[Consumidors, proves i límits](MIGRACIO-CONSUMIDORS-ADMIN-GESTIO-2026-10-29.md).

L'[assaig de totes les files destí de23 taules](../05-proves-i-evidencies/MIGRACIO-ASSAIG-DESTI-COMPLET-23-TAULES-2026-10-29.md)
amplia la mostra81 anterior:301.797 files inicials i una sentinella sintètica
només destí,2.831 files noves, represa/replay i preservació de totes les
preexistents dins l'abast. El bootstrap DDL precedeix aquesta càrrega; aquest
assaig no és una prova dels ALTER sobre301.797 files ja carregades ni del
comportament dels triggers originals. Les taules amb conflictes i les taules
sense lots continuen fora d'aquest assaig, amb revisió global pendent.

La continuació13 afegeix un [assaig DDL poblat separat](../05-proves-i-evidencies/MIGRACIO-ASSAIG-DDL-POBLAT-2026-10-29.md):
carrega primer119.200 files de les10 taules existents afectades, incloses
118.621 inscripcions, i aplica després34 operacions WEB,5 INTRA core, motor
GESTIO i prerequisit IDPAG. Verifica totes les columnes originals, PK,
comptador IDPAG, comentaris, camps històrics nous NULL i21 taules WEB noves
buides, amb replay sense DDL pendent. Els modes SQL canònics del laboratori
es conserven. Les409 inscripcions divergents es preserven tal com són; no és
una resolució de divergències o una verificació de tot el hosting.

La continuació10 corregeix un consumidor concret segons la propietat ja aprovada:
`SifLegacyInvoiceMutationGuard` llegeix factures històriques a GESTIO i matrícules
a WEB, mantenint primera consulta SIF i bloqueig sense fallback. Els lectors UC001
que ja estaven ben separats es conserven. Els callbacks legacy escriptors són
dependències de cutover UC014/UC017 i `subscriptors` de UC125; no es traslladen
escriptors a GESTIO ni s'inventen taules. [Evidència de consumidors](MIGRACIO-CONSUMIDORS-GESTIO-WEB-2026-10-29.md).

[Continuació13: DDL poblat, còpia administrativa i projecció del lineage existent](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-ddl-poblat-historic-admin-lineage.json).
La preparació final revalida també aquests dos reports de lectura i els
mateixos sis pins de fonts. Les sortides privades amb PK/valors no es publiquen
a Git. El primer intent parcial aturat per precisar el text de política es
conserva sense report final; no es reetiqueta com a paquet complet.

[Continuació14: guards d'efectes laterals i preparació actual](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-guards-efectes-laterals.json).
426 proves Python correctes, zero omissions, amb tots els opt-in de dades i
MySQL; 15 casos natius PHP d'outbox amb 243 comprovacions, més 98 i 13 regressions
pures. S'han repetit la preservació de 301.797 files existents i l'assaig DDL
després de carregar 119.200 files. El paquet offline conserva les 3.075 candidates,
60 lots i 37 taules; manifests/payloads idèntics als assajats, amb els pins de codi
actuals. La classificació només refresca el SHA del registre de governança,
sense canviar propietat, 95 taules, 903 camps o polítiques d'escriptura.
La matriu executiva es regenera amb les notes actuals; l'inventari estàtic
anterior d'efectes es conserva íntegre. Cap resultat és un GO global.

[Continuació12: preflight canònic SIF, candidats del lector i destí complet dins l'abast](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-preflight-enrollment-desti-complet.json).
L'assaig final qualifica també els bytes actuals dels tests després del petit
ajust de selectors Docker; els logs previs es conserven amb els seus pins.
La matriu d'efectes s'ha regenerat amb els intervals revisats del guard ampliat.

[Continuació11: collector FK, guard físic SIF, handoff R i preparació final](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-fk-uc011-guards.json).
La prova del preview complet registra el primer error de memòria128MiB i la
repetició correcta amb512MiB; no acredita capacitat del hosting o importació.

[Continuació10: diagnòstics, dossier privat, consumidors i perfil UC011](../05-proves-i-evidencies/migracions-4bd-2026-10-29/diagnostics-consumidors.json).

[Continuació09:248 proves, reconstrucció de conflictes i preparació final](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-conflictes-sif.json).
[Tall anterior de consolidació i límits](../05-proves-i-evidencies/migracions-4bd-2026-10-29/consolidacio-postauditoria.json).
Les proves distingeixen sintètics, dades privades de laboratori, mostres prèvies
i plans read-only. Cap resultat acredita una migració integral al hosting.
Sense SQL a BD reals, activació, desplegament o merge.


## Continuació18: estructura21–26 i corpus incremental

[Implementació, recuperació i límits](MIGRACIO-SIF-ADDITIUS-I-DASHBOARD-LAB-2026-10-29.md).
El guard UC010 conserva les traces existents al21. El mateix guard additiu
completa journal22, hashes nullable23, índexs24 i lookup26. El25 reutilitza
el guard dashboard existent, amb perfil estable legacy/canònic al binding;
els vuit CHECKs absents del snapshot es difereixen al88, sense atribuir-los
al no-op del25. El context i els postflight cobreixen els contractes complets.

L’increment observat78→84 conserva294.413 originals en quatre taules,63.977
claims i totes les cel·les/timestamps del ledger anterior. El controlador de
l’assaig inicial es va interrompre; les comparacions i dos replays es van
recuperar des dels checkpoints, amb rebut separat. No es reetiqueta aquella
execució com a unittestPASS. El codi reforçat posteriorment es vincula a les
seves pròpies proves i revisió actual, sense canviar els SHA dels talls previs.

UC011 HEAD observat d88f5a0: cinc commits/tretze paths des de303a40f,48 blobs
verificats;35 fonts crítiques i els32 pins del perfil126b conservats. Canvis
privats de publicació CSV/manifest i preflight d’inscripcions, sense adopció
automàtica de perfil o execució del writer. El defecte CandidateIndex conserva
els mateixos bytes. El tram27–37 continua dins #1410;38 necessita tractament
del CHECK, fora de l’excepció de cinc triggers. Globalment encara NO-GO.


## Continuació19: creacions comercials i contractes pendents

Els onze CREATE27–37 són recuperables amb qualificació completa, mantenint
ASCII de hashes, generated, claus i CHECKs. El snapshot real té un default0900
en un pare amb UUID explícitament Unicode; el guard admet aquell perfil
acreditat i conserva estrictes les claus. No es converteix cap columna del pare.
L’assaig conjunt detectà aquesta diferència respecte l’oracle sintètic inicial;
el fracàs i els bytes antics es conserven, i les proves actuals tenen SHA propi.

Els dos pins d’evidència de classes R propietàries UC011 es comproven al
checkout126b seleccionat, mentre els77 de repositori es comproven al candidat
actual. No igualar fitxers perquè tinguin el mateix nom o copiar-los per fer
passar els hashes. El preparador conserva40scripts/13contractes, tots els
mapeigs95taules/903camps i els mateixos lots no fiscals, sense connexió.

La proposta següent identifica set substitucions sobre dos CHECKs exactes,
sense ampliar la regla de cinc triggers d’EXEC17. UC090 presenta dos defectes
concrets de codi/DDL: quatre accions no admeses pel constructor i ACTION_CODE30
insuficient per a l’acció de35caràcters. Cinc proves PHP reprodueixen el primer;
no s’ha ampliat l’allowlist ni afegit una migració fora del ledger per amagar
el segon. No són simples pendents de hosting. L’aplicació integral continua NO-GO.

</details>


<details>
<summary>Aportació concurrent de #1410, 2dfad43b: estat de les proves al seu origen</summary>

### 03/11/2026 — prova de completesa del paquet privat abans del dry-run

Comprovació addicional implementada al mateix preparador/repositori, sense
crear un runner alternatiu: [`verify_nonfiscal_batch_bundle.py`](../../scripts/migration/4bd-2026-10-29/verify_nonfiscal_batch_bundle.py).
Després de `prepare_four_db_migration.py --mode prepare` i abans de
`nonfiscal_batch_runner.py --mode dry-run`, verificar **el paquet sencer**
de dades no fiscals, no només un chunk seleccionat:

```sh
python3 scripts/migration/4bd-2026-10-29/verify_nonfiscal_batch_bundle.py \
  --bundle /privat/preparacio-nova/batches
```

Opcionalment passar `--expected-manifest-sha256` extret del report
privat de la mateixa preparació per fixar la identitat exacta. L'eina
refusa lots omesos/renumerats, SHA manipulats, PK repetides, rangs de
recompte inconsistents, destinacions SIF/UC011, canvis de categoria
REVIEW i inconsistència dels conflictes existents. Només retorna
recomptes i codis tècnics; **sempre** `application_allowed=false`.
Codi 0 = integritat offline, **no** GO a MySQL.

[Contracte i proves](MIGRACIO-VERIFICACIO-COMPLETESA-LOTS-NOFISCALS-2026-11-03.md).
S'han executat 11 casos sintètics locals PASS amb helpers simulats
del runner; execució de la suite sobre tot el repo i CI pendent de
confirmació independent. L'aplicació a MySQL 8 descartable i
els bloquejos d'UC011/propietaris continuen pendents.




</details>

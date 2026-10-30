# Migració — guard ordinari UC090 i postflight PACK

Continuació22 de #1410,30/10/2026, sota
[EXEC22](../../00-control/01-governanca/EXEC-MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30-22.md).
Conserva el [tall21](MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md)
i les seves proves. Els148 SQL, els plans88/89/90 i el manifest dels53 CHECK
no canvien. No hi ha migració nova, dades reparades o aplicació real.

## Existent / construït aquí / justificació / acció

| Existent | Compleció22 | Justificació | Acció i límit |
| --- | --- | --- | --- |
| MigrationRunner ordinari executava89 com ALTER cru | Mateix guard de capacitat abans de DDL/no-op/registre i abans del salt registrat | Evitar reduir128 a64 o ocultar una columna/CHECK divergent |30 exacte→64;64 exacte→cap DDL; altres estats→revisió |
| Qualificador físic UC090 del camí delimitat | Extracció del mateix comprovador per a dues entrades additives tancades | No duplicar columnes/PK/FK/parents/CHECK/triggers/dades | Les entrades de DROP continuen exigint context de laboratori |
| Manifest147 de fonts del baseline | Loader pur compartit amb el guard90 | No crear una segona llista de SHA o un altre ledger |146 predecessors exactes;147 exacte quan registrat; successors actuals verificats |
| Preparador comercial i lineage de components | Relació de cada matrícula PACK amb packs(ID_PACK,ID_CURS) | Capçalera i curs per separat no acrediten la parella | Absència/repetició/ambigüitat al mateix JSONL privat; cap reconstrucció |
| CLI de cohorts per dues fotografies pinades | Export WEB amb SHA extern explícit i cobertura de camps | Permetre repetir el diagnòstic després de la còpia | El pin original legacy no es pot substituir; no certifica hosting o elegibilitat |
| Compositor de90 fonts i notes històriques | Perfil de revisió C22 i matriu separada | Acreditar rutes amb decisions, contracte i consumidor | Cap aprovació d'efectes; notes anteriors exactes i perfil històric explícit |

## Coordinació amb el runner i el ledger

El guard ordinari89 reconsulta el ledger real en cada crida, perquè el snapshot
inicial del bucle és anterior a les migracions que el mateix bucle acaba de
registrar. Exigeix les146 fonts predecessores amb SHA exacte, incloses87/88.
Un registre posterior no pot tapar89 absent. Al salt d'un89 registrat exigeix
que el registre encara existeixi i que el camp sigui el successor64 exacte.

L'ALTER fa commit implícit. Si hi ha interrupció després del DDL però abans
del registre,146 predecessors més columna64 exacta permeten reprendre sense
repetir DDL; el mateix runner registra147 després del postflight. El fitxer
SQL no es reescriu i no s'adopta cap fila manualment.

No s'exigeix governança buida a aquesta ampliació additiva ordinària. Es
comproven el contracte físic complet de grants UC090, dades, orfes respecte
el pare, absència acreditada de triggers i les fonts canòniques. Un successor
addicional només es reconeix amb nom/ordre/fitxer/SHA actuals; un canvi futur
del contracte UC090 continua en revisió. No hi ha count(glob)==148 que bloquegi
automàticament un fitxer posterior aliè.

L'autorització de DROP continua separada. Cap entrada ordinària permet
desactivar el guard lab, reconstruir un CHECK substituït o ampliar l'excepció
d'EXEC17/20. El recorregut delimitat continua1–90 i, per sobre14, rebutja DEV
abans de connectar. **migrate() ordinari conserva els seeds del seu contracte
general**; les proves els intercepten abans de qualsevol SQL de seed.

El nou loader forma part de la binding de revisió del recorregut delimitat
i dels inputs del preparador. Després d'un canvi de codi cal una revisió nova:
les bindings emeses per cfe5eb3 no s'accepten com a revisió dels bytes22.

## PACK i postflight comercial

El diagnòstic llegeix les mateixes matrícules i marcadors originals. Només
relaciona una edició de curs única i un PACK_ID qualificat amb els literals
packs(ID_PACK,ID_CURS). Conserva els VARCHAR i IDs originals dels components.
Una edició o un marcador ambigu dona count=None, no una falsa absència.
Un lookup complet sense parella dona0; una parella repetida queda en revisió.

| Candidats literals als dumps aportats | Origen | WEB inicial |
| --- | ---: | ---: |
| Matrícules PACK |679|661|
| Component candidat absent |6|6|
| Absents actius |3|3|
| Parella repetida |141|130|
| Repetides actives |99|92|
| Candidat únic encara sense qualificació |478|473|
| Marcador no qualificat |54|52|

Hi ha3.037 cohorts totals d'origen i3.014 de WEB. Aquestes categories no són
FK declarades, drets comercials o autoritzacions per cobrar. Ni una parella
única ni uns marcadors complets certifiquen el preu històric. Les sis absències
ja existeixen a la font; el migrador no les resol reassignant IDs o usant la
tarifa actual. No es deduplica packs ni es canvia cap IDPAG.

Es comproven DDL i capçaleres INSERT amb els helpers existents. Una taula
renomenada o un camp requerit no acreditat atura el procés abans d'emetre un
dossier que pogués presentar absències falses. SHA de dades i codi es comparen
abans/després; sortida nova, privada i sense sobreescriptura.

Per a una revisió posterior autoritzada d'un export WEB, amb SHA revisat:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_commercial_history_review.py \
  --dump /privat/web-export-actual.sql --snapshot-key web_dev \
  --current-web-sha256 SHA256_REVISAT \
  --out-private /privat/revisio-comercial-nova
```

El mateix argument amb legacy_gestio es rebutja. Sense l'argument es mantenen
els pins inicials. La prova del mode extern s'ha fet amb els bytes del dump
WEB inicial i produeix el mateix JSONL que el mode pinat: **no és un export
fresc del hosting**. ready_operational i historical_writes_allowed continuen
false en tots els modes.

## Rutes, propietaris i treball encara separat

La [matriu C22](MIGRACIO-SIF-EFECTES-90-C22-2026-10-30.md) reutilitza el
compositor existent. El perfil actual és el predeterminat; current90 permet
reproduir la fotografia21 sobre el seu commit. Les referències runtime que
han canviat de rang es revisen explícitament amb path, anchor i SHA anterior
i actual; no hi ha ampliació automàtica d'evidència.

Una ruta identifica on revisar una regla; no aprova els seus efectes ni un
backfill. Es conserva semantic_effects_approved=false. Les regles antigues
superades, variants fiscals pendents i criteris de pagador s'han de distingir
de la presència física d'una taula o d'un consumidor.

S'han examinat totes les65 rutes abans no acreditades:59 tenen ara governança,
contracte i consumidor acreditats;84 dels90 fitxers tenen ruta funcional.
Les sis restants també s'han revisat, amb responsabilitat tècnica separada:

| Passos | Límit de l'acreditació funcional |
| --- | --- |
|6/10| UC012 conserva contractes d'arquitectura incompatibles documentats; consumidor present no resol el conflicte |
|25/88| Dashboard tècnicament governat per #1410, sense propietari funcional exclusiu acreditat |
|32| Mutex de matrícules compartit per diversos circuits; no atribuir-lo a un sol propietari |
|43| Prelude dinàmic d'outbox; el contracte del prelude estàtic UC013 no és equivalent |

La matriu conserva els sis UNKNOWN funcionals amb els seus motius i fonts.
El flux PAY ordinari continua sense aprovador per rebut. El fallback històric
de shared_receipt_verified_owner i la prova independent d'un superàvit real
tenen contractes específics; cap fila d'aquella taula es fabrica per satisfer
el diagnòstic.

UC011 manté el perfil126b seleccionat i els32 pins. El HEAD propietari s'ha
contrastat fins a3503583 sense adoptar-lo:21 commits/14 paths/19 blobs, cap
DDL nou i CandidateIndex encara amb els mateixos bytes. El nou validador ZIP
és només integritat. Els preflights de cobertura de #870 i #1410 tenen
diferències acreditades: cal conciliar-les abans d'una importació històrica
real; un claim tècnic no substitueix els gates materials del propietari.

Els976 conflictes copiables,3de configuració,65/31factures administratives,
UC011/UC044, permisos i model UC125 conserven les seves revisions. No es
creen snapshots històrics amb preus actuals per fer desaparèixer aquests gates.

## Proves i aplicació posterior

Els [resultats i límits C22](../05-proves-i-evidencies/MIGRACIO-SIF-ORDINARI89-PACK-PROVES-2026-10-30.md)
i l'[evidència agregada](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation-ordinary89-pack-c22-lab.json)
distingeixen components amb ledger simulat, registre canònic real, dades
originals en fixture separada, exports inicials i intents fallits.

La reconstrucció nativa nova parteix de90 taules del snapshot(fresh sense les
cinc de dashboard),58 registres originals fidels i el singleton inicial.
El runner executa els88 passos i registra146 de manera natural: no es copia
un ledger146 fabricat. El89 ordinari executa un únic ALTER; una interrupció
abans del registre deixa146. La represa no repeteix DDL i registra147.
El salt registrat reconsulta el ledger i rebutja una simulació de metadades128;
la columna real64 i les dades continuen intactes.

El mateix assaig executa després90 pel recorregut delimitat fins a148 i
192 CHECK. Replay: cap execució o preparació d'INSERT, dos plans globals i
90 postflights. El camí ordinari148 comprova també els dos guards abans
d'aturar-se abans de qualsevol SQL de seed. El PHP i el collector tenen
sortida real0, amb1.210 pins estables i els58 timestamps originals preservats.
El resultat conté149 files totals(148 ledger+singleton), sense carregar dades
de negoci originals en aquesta fixture. No és una restauració completa del SIF.

La CLI pública actual també té prova positiva independent: plan90 retorna1
per contracte i replay90 retorna0/new0, amb1.212 pins i les169 taules,
148 registres/timestamps,192 CHECK i comptadors preservats. Els dos
reproductors versionats són
[l'assaig ordinari canònic](../../scripts/migration/4bd-2026-10-29/test_sif_capacity_ordinary_mysql.py)
i [l'adaptador de la CLI existent](../../scripts/migration/4bd-2026-10-29/test_sif_capacity_cli_mysql.py).
El segon exigeix primer el PASS natiu i el collector del primer; no és un
executor SQL nou ni accepta una fixture amb ledger146 fabricat.

La prova separada de preservació amb el guard22 revisa les132.337 files
originals de fons/procedència/participants ja carregades: totes les cel·les, comptadors
i54 CHECK existents queden iguals,53 predicats independents sense infraccions.
Són totes les13.853 files originals dels19 contractes CHECK rellevants(17
taules eren buides), més118.484 participants. Aquesta prova és SELECT-only,
sense DDL, DML o ledger; no es barreja amb el registre real de la fixture nova.

El preparador integral final ha passat en443,169s, amb51 fonts runtime,
34 contractes,79 evidències(77 repositori+2 propietari),15 referències,
148 SQL i32 pins UC011 estables. Les3.075 candidates/60 lots/37 destins són
idèntiques als paquets C12/C19/C20/C21. La classificació inicial95 taules/903
camps i les seves tres revisions es conserven; no s'actualitza la fotografia
inicial amb dades de laboratori per fer desaparèixer els conflictes.

Hi ha57 proves Python actuals(19 cohorts,19 pipeline,19 classificació),634
comprovacions pures del nucli(315/209/96/14),116 de guards i64 casos MySQL
de component(15 baseline/49 CHECK-capacitat). Les repeticions de suites no
es sumen com a casos nous. El ledger d'alguns components és simulat; el registre
canònic real necessita el seu assaig independent i la sortida del collector.

Es conserven els intents fallits: preparació inicial bloquejada, seguida
d'ENOSPC en escriure el rebut exterior; primer refresh pur interromput per
espai; i primer postflight que va executar per error el guard21 malgrat pins22.
Aquest darrer és fora d'abast22, sense DDL o ledger, i no es compta com a PASS.
Els successors tenen sortides i SHA propis. Només s'han retirat contenidors
de prova propis i aturats després d'arxivar-ne les evidències, sense volums.

El [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
continua sent l'ordre de preparació: exports i pins actuals, inventari de
canvis parcials, revisió de divergències, estructura amb el mateix runner,
lots no fiscals, postflights i handoffs. Una aplicació a DEV és una fase
posterior expressa; no s'ha executat ni habilitat en aquesta continuació.
Les proves locals no són activació fiscal, validació funcional al hosting,
desplegament o merge.

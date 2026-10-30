# Migració — lectures qualificades i represa del dashboard

Continuació23 de #1410 sota
[EXEC23](../../00-control/01-governanca/EXEC-MIGRACIO-LECTURES-QUALIFICADES-I-DASHBOARD-2026-10-30-23.md),
posterior a `d43da0a`. Es conserven els148 SQL, els plans88/89/90, els
registres històrics i les proves de les continuacions anteriors. Aquest tall
reforça la preparació i el mateix MigrationRunner; no aplica la migració a DEV.

## Existent / construït aquí / justificació / acció necessària

| Existent | Compleció23 | Justificació | Acció i límit |
| --- | --- | --- | --- |
| Parsers i comparadors dels dumps | Validació compartida del DDL i de totes les capçaleres INSERT abans del filtre de files | Una taula renomenada podia ocultar anomalies o un grant ADMIN; camps INSERT absents al DDL podien donar un fals postflight correcte | Reutilitza les gramàtiques; rebutja cobertura desconeguda. No executa SQL dels dumps |
| CommercialPdoBoundary | MigrationReadOnlyPdo reutilitza prepare/execute, escalar i files del companion canònic | false, NULL, un valor malformat o SQLSTATE fallit no poden significar COUNT zero o taula absent | Lectures internes estrictes; no és un segon executor, parser o repositori comercial |
| Guards UC010, UC011, fons, dashboard i outbox | Mateixos SQL i regles amb transport de lectura qualificat | Bloquejar diagnòstics que abans podien continuar després d'una lectura fallida | No incorpora els nous predicats materials de la branca UC011 |
| Guard físic dashboard del recorregut delimitat | Entrada ordinària25/88 al mateix guard, abans de DDL/no-op/registre/salt registrat | El SQL literal88 qualificava noms, sense acreditar sempre clàusula i enforcement | Mateix ledger i fragments canònics. Les entrades de DROP continuen limitades al laboratori |
| Catàleg dashboard de columnes, índexs i FK | Perfils exactes de defaults/options/comments i binding del perfil de taula | Coincidència de columnes no acredita el default de la taula o una opció addicional | Només perfils CANONICAL_CREATE i LEGACY_INITIAL95 acreditats per les fonts i MySQL8.0.40 |
| Guard additiu debt_claim_case/event | Dos recomptes d'orfes abans d'adopció i al postflight | Una FK existent no demostra que s'hagin comprovat les files carregades amb FK_CHECKS desactivat | Cap reparació de files, canvi de FK o importació de deute |
| Compositor i notes C22 | Perfil C23 separat, amb domini i responsabilitat tècnica compartida | Els sis casos abans UNKNOWN no tenen tots el mateix tipus de propietat |86 rutes de domini,4 tècniques compartides,0 sense revisar;0 aprovacions funcionals noves |

## Runner, represa i ledger

El runner ordinari usa una sola instància del guard per cada fitxer dashboard.
Reconsulta el ledger real i l'estat físic abans i després de cada fragment;
el conjunt de taules/CHECKs només pot avançar i el perfil de taula no pot
canviar. Els82 predecessors del25 i els145 del88 exigeixen nom i SHA exactes.
Un registre posterior no cobreix un predecessor absent.

Al25, cinc taules legacy compatibles es poden adoptar sense DDL; una creació
nova es divideix en els cinc CREATE canònics. Al88 només s'emeten els ADD dels
vuit CHECKs absents. Si MySQL ha fet commit del fragment però el procés s'atura
abans del registre, una revisió nova reconeix el progrés físic i reprèn els
fragments restants. El runner registra el fitxer després del postflight complet.
No s'escriu ni es corregeix manualment el ledger.

Un CHECK de mateix nom amb clàusula diferent, no ENFORCED, un objecte parcial
desconegut, un retrocés o un perfil divergent queda en revisió. La binding
inclou el perfil de taula, el helper de lectura i les dependències reals;
una revisió antiga no autoritza els bytes nous. Els53 contractes CHECK del
baseline i les migracions89/90 conserven les seves fonts.

El recorregut delimitat continua1–90; per sobre14 el CLI rebutja DEV abans
de crear PDO. L'API que rep una connexió ja creada rebutja el destí abans
de consultar el prefix.
`migrate()` ordinari conserva el contracte general de seeds: els assaigs
l'intercepten abans de qualsevol SQL de seed. Això no converteix el camí
ordinari complet en un procediment autoritzat per aplicar a DEV.

## Dades, exclusions i propietaris

El control de dumps comprova totes les taules/capçaleres INSERT, encara que
després no formin part de la projecció demanada. També exigeix les columnes
necessàries quan una taula és buida. Els lectors de fragments sense DDL
conserven el contracte; la qualificació més estricta s'aplica als diagnòstics
de dumps complets. Les sortides continuen privades, noves i sense sobreescriure.

La còpia conserva IDs i IDPAG, i deixa les mateixes claus divergents en revisió.
Inscripcions, components PACK/GRUP, preus i factures no es reconstrueixen per
fer quadrar un recompte. `gestio.intranet` continua exclosa; no es relaciona
amb intranet_prisma o intra_dev.

Els [dos diagnòstics de deute SELECT-only](../../scripts/migration/4bd-2026-10-29/sif_dev/08_debt_claim_orphans_readonly.sql)
es poden revisar a phpMyAdmin quan les taules existeixin. Respecten la FK
nullable de UUID_FACTURA: un NULL permès no es compta com a orfe. No s'han
executat a cap BD real durant aquesta continuació.

| Frontera | Estat i pas separat |
| --- | --- |
| UC011 #870 | Perfil seleccionat126b i32 pins conservats. El HEAD observat no s'adopta. Pas8 només identitat tècnica; writer, elegibilitat, línies i rectificatives són responsabilitat propietària |
| Tres predicats addicionals UC011 | Contrast offline separat, sense copiar-los al gate tècnic8. El primer tracta HISTORIC_WEB_FACTURES/HISTORIC_LINK; no es pot descriure com un control d'INSCRIPCIO/ORIGIN. El tercer no compara issuer |
| UC090 | Capacitat i contracte físic qualificats pel guard existent; dades divergents, aprovacions i efectes econòmics continuen separats |
| INTRA/permisos | Export real de grants abans del builder existent; no convertir una lectura fallida en absència de permisos ni inventar grants |
| UC125 | Model sense DDL canònic acreditat; no crear una taula per inferència |
| Factures administratives |65 absents i31 divergents conservades en revisió, sense INSERT corrector o reemissió |
| Copiables |976 divergències i3 casos de configuració; cap sobreescriptura automàtica |

La [matriu C23](MIGRACIO-SIF-EFECTES-90-C23-2026-10-30.md) acredita el6 al domini
UC012 actual i el10 a l'outbox compartida UC058, amb consumidors UC012/UC049.
Els25/88,32 i43 tenen responsabilitat tècnica compartida. La fotografia C22
es conserva: la seva conclusió de sis UNKNOWN funcionals queda superada per
aquesta distinció acreditada, sense atribuir propietat funcional exclusiva
als quatre casos tècnics o aprovar-ne els efectes.

## Verificació i ordre posterior

Els [resultats C23](../05-proves-i-evidencies/MIGRACIO-LECTURES-QUALIFICADES-DASHBOARD-PROVES-2026-10-30.md)
separen les proves de components amb ledger simulat de les reconstruccions
amb registre canònic real. Inclouen els intents fallits i les limitacions;
no s'atribueixen proves antigues a bytes nous.

La preparació integral offline ha acabat amb sortida0 en411,341s:55 fonts
runtime,35 contractes,79 evidències,15 referències,148 SQL i32 pins UC011
estables. Les3.075 files candidates/60 lots/37 destins són byteidèntiques
al paquet C22 i als talls anteriors contrastats. El pla de classificació
de les fonts legacy continua cobrint95 taules/903 camps, amb les mateixes tres revisions documentades;
aquest resultat no concilia les976 divergències ni executa cap lot.

El [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
continua sent l'ordre d'aplicació preparat:

1. Exports externs pinats i inventari SELECT-only dels canvis parcials, inclosos
   els SQL autònoms antics si es van arribar a executar. No repetir-los per reparar.
2. Classificació de totes les taules/camps, preparació offline i revisió privada
   de divergències, exclusions, grants i dependències propietàries.
3. Pla físic actual i revisió vinculada als bytes actuals; estructura amb els
   runners existents i el ledger canònic, sense seeds o circuits fiscals.
4. Dry-run dels lots no fiscals, còpia només de claus absents autoritzades i
   verify/postflight sobre totes les projeccions, també ALREADY_PRESENT.
5. Referències/FK, reconciliació IDPAG i handoffs UC011/INTRA amb els seus gates.
   L'elegibilitat econòmica i la validació funcional WEB→PAY són comprovacions pròpies.

Aquests són passos d'una aplicació posterior controlada. No s'ha executat SQL
a cap BD DEV/producció, migració històrica fiscal, cobrament, hash nou, AEAT,
SMTP, activació, desplegament o merge. El desenvolupament i les proves locals
no acrediten que totes les dades històriques estiguin conciliades o que el
hosting estigui validat.

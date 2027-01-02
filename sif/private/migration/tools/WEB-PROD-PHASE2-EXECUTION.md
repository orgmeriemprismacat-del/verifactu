# Segon pla WEB PROD: previsualització i futur executor documental independent

Pla de Meriem verificat: `plan.json` SHA-256
`908d6e44a3447f95c948c883db86f5edb31de733ba93bd0430318913ae64aea1`.
118.986 matrícules examinades i 118.137 candidates (683 document no
classificable, 55 identitat DEV divergent, 111 absents a DEV). 238 lots
de matrícula; els 63 lots de projecció no són executables en aquest motor.
No s'apliquen domicili, model USOC, ni cap vinculació, cotització, notificació,
pagament o factura. 1.165 canvis històrics presents i coincidents no es copien;
22 projeccions requereixen prova original. No es copia cap UUID DEV.

## Preparar el preview a PAY PROD

1. A `htdocs/private/migration/tools/` de PAY PROD pujar en FTP binari només
   `web-prod-phase2-execute-cron.php` i `web-prod-phase2-execute.local.example.php`.
   Duplicar aquest darrer com a `web-prod-phase2-execute.local.php` amb mode
   `preview`, permisos 0600. No crear cap permís d'aplicació.
2. De PAY DEV copiar a la mateixa ruta privada de PAY PROD, preservant els bytes:
   `htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/`
   amb `plan.json` i els 238 fitxers `doc-000000.json` fins `doc-000237.json`.
   No cal copiar els 63 `projection-*.json`, el `state.json` ni el report DEV.
   Els directoris privats han de tenir permisos 0700.
3. Reutilitza només els perfils GESTIO i WEB de
   `htdocs/private/migration/produccio/config.php` (0600) de PAY PROD.
   No obre SIF ni canvia el seu motor/config/estat. Si el compte WEB difereix
   del lector observat, cal recuperar la identitat **original** privada del
   primer informe (schema, server UUID, account) i verificar-la contra el pin
   del pla, no inventar un pin. El servidor i esquema del writer han de coincidir.
4. Cron CLI sense arguments cada minut:
   `htdocs/private/migration/tools/web-prod-phase2-execute-cron.php`.
   Previsualitza amb transaccions de només lectura, revalidant totes les files
   de GESTIO, les propietats i les dades originals a WEB, els valors nous i
   els checksums. No fa DML. Pot coexistir amb la migració SIF; si hi ha drift,
   es bloqueja en lloc de replanificar automàticament.
5. Resultats: `htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/execution/report.json`
   i, quan FINISHED, `preview.json`. Enviar tots dos per revisió. Parar només
   aquest cron. No passar a apply sense autorització explícita.

## Aplicació futura (NO AUTORITZADA ara)

L'executor conté una ruta d'aplicació separada que exigeix un preview complet
lligat al codi i identitats, autorització privada explícita amb hash del pla i
del preview i caducitat, comprovant l'empremta del rebut de còpia, tall de
writers i SIF quiescent. No activar flags. Revalida cada pàgina en transacció
WEB, amb bloqueig de files i el mateix lock nominal WEB del motor SIF, sense
tocar-ne el progrés. Actualitza exclusivament `TIPUS_DOCUMENT` i
`PAIS_EMISSOR_DOCUMENT`; `antibug=antibug` conserva la marca original i
una relectura completa comprova que no hi ha cap canvi lateral. SQL warnings
o qualsevol canvi inesperat fan rollback. Reintents d'una pàgina ja confirmada
no repeteixen updates: els valors finals exactes es reconeixen com PRESENT.
No s'ha creat cap permís ni executat l'aplicació real. Validació MySQL/hosting
pendent; el preview és el primer control operatiu.

## Incidència de l'últim lot, 01/01/2027

El preview real va verificar 237/238 lots (118.500 files, 117.810
candidates) i es va aturar al lot `doc-000237.json` amb
`WEB2_ORIGINAL_OR_OWNER_DRIFT`. Cap escriptura. Estat exacte
`preview-state.json` SHA-256
`28373d5b3cd553b19a5ad548157d99a3bc94074ca720b6a957d25af38c6bd957`.
No esborrar-lo, canviar-ne l'empremta o forçar el cursor.

Pujar únicament `tools/web-prod-phase2-last-page-diagnostic.php` a
`htdocs/private/migration/tools/` de PAY PROD. Parar només el cron WEB
d'execució/preview mentre s'inspecciona. Executar el diagnòstic una vegada,
PHP CLI sense arguments. Reutilitza la configuració existent en mode preview,
el pla i el lot segellats, transaccions de només lectura, el binding original
i el lock del preview. No modifica ni substitueix l'executor ni el seu estat.
Resultat:
`htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/execution/last-page-diagnostic.json`.
Envia aquest informe privat. Separa els candidats amb divergència dels casos
ja exclosos, els hashes de propietat i les columnes originals divergents, sense
exportar valors personals. NO_GO: no reclassifica candidats ni autoritza DML.

## Represa amb quarantena exacta

Diagnòstic real `last-page-diagnostic.json` SHA-256
`f544376280161639d08c984482b83da3fd51a0ee2c9b7fd457aaf8219659801f`.
El lot original de 486 files és íntegre a GESTIO; 325 candidates coincideixen,
159 ja exclosos coincideixen, 2 candidates han divergit a WEB PROD (ID 125548:
IDPAG i antibug; ID 125549: INSC CURS i antibug). El claim original de totes
dues continua acreditat. No revertir els seus canvis ni alterar el claim.
Només aquestes dues queden en quarantena; 118.135 candidates elegibles
en lloc de 118.137. Les 849 excepcions inicials i les projeccions segueixen fora.

1. Deixar aturat l'executor WEB original. Pujar únicament
   `tools/web-prod-phase2-recovery-cron.php` a PAY PROD. No substituir ni
   modificar l'executor original, la configuració, el pla, l'estat o el
   diagnòstic. El motor SIF continua independent.
2. Executar el fitxer nou una vegada, CLI sense arguments. La configuració
   existent ha de continuar amb mode preview. Per defecte el motor nou és
   només de lectura; no cal cap configuració nova. Reutilitza el prefix
   de 237 lots verificats i revalida el darrer lot amb les dues exclusions
   explícites. Si apareix una divergència en un altre candidat, bloqueja.
3. Resultat:
   `htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/execution/recovery/report.json`
   i `preview.json`. Enviar tots dos quan FINISHED. És un rebut nou, no
   una escriptura ni una autorització. No s'ha de canviar el mode a apply.

El futur apply de la recuperació és un cursor independent des de 0, amb
revalidació de les 238 pàgines, el mateix lock WEB de producció, transaccions
i readback complet. El prefix només acredita l'observació, no aplicació.
Es prohibeix qualsevol UPDATE sobre els dos IDs en quarantena, fins i tot si
els valors coincideixen després. La resta de discrepàncies no s'ometen.
Requereix un nou fitxer privat de mode, permís traçable amb l'empremta del
rebut, scope de recuperació, tall de writers, SIF quiescent i comprovació
del rebut de còpia. Cap permís creat. Proves de contracte local; MySQL i
l'aplicació real pendents.

## Aplicació online separada (WEB i SIF operatius)

L'operadora ha demanat no aturar serveis només per emplenar els dos camps
documentals. Es conserva **sense canvis** el rebut de recuperació
`execution/recovery/preview.json` SHA-256
`a344fd16aed3d912f4d7667cad61e581a7990843bc02f224c2036499a3a79822`.
La via anterior d'aplicació congelada i tots els motors existents es mantenen
intactes, però no s'han d'armar alhora amb aquesta via.

El nou `web-prod-phase2-online-cron.php` revalida el pla, les identitats de
connexió, el binding original i els tres rebuts originals/recuperació. Recorre
només els IDs del manifest segellat (238 pàgines/2.380 trams de màxim 50
files), sense exigir un cens global constant: les noves inscripcions no formen
part del pla. GESTIO és només de lectura, consultat per claus segellades. Es
deté cada candidat si l'origen segellat ha canviat, falta la fila, no és el
propietari acreditat o ha canviat el DNI o un valor documental incompatible.
Es poden conservar diferències no documentals a WEB i completar un camp si
l'altre ja coincideix. Els IDs 125548 i 125549 continuen exclosos expressament.
No es sobreescriu cap valor documental no buit incompatible; no s'apliquen
les 849 exclusions ni projeccions. La lectura completa bloquejada, la
transacció InnoDB i el readback exigeixen igualtat de tots els altres camps.
Les comprovacions de PK, triggers, FK entrants i warnings són fail-closed.

Es comprova si el lock nominal del migrador SIF està lliure **sense adquirir-lo**:
si està ocupat, es torna al següent tick. Si un procés arrenca després de la
comprovació, els locks de files i el timeout local d'1 segon permeten cedir
davant contenció o deadlock. No hi ha LOCK TABLES, bloqueig global de negoci,
changes de flags ni actualitzacions SIF. Es conserva el flock de l'executor
WEB per evitar executors alternatius simultanis. És operació online, no
absència de breus esperes sobre la mateixa fila. El pressupost de temps de
l'executor original es conserva; és cooperatiu entre trams, no un límit
dur de temps de consulta. Si hi ha un commit abans de persistir el rebut,
la represa reconeix les dades ja correctes com PRESENT; no afirma una xifra
exacta d'UPDATEs en aquest cas. Reconciliació final dels 2.380 rebuts privats;
la cobertura és per tram compromès, no un cens viu posterior al tall.

### Procediment PAY PROD

1. Aturar només els crons de preview/aplicació de WEB phase2 antics
   (`web-prod-phase2-execute-cron.php` i `web-prod-phase2-recovery-cron.php`).
   Conservar els seus fitxers i mode preview. No aturar SIF, WEB ni pagaments.
   Pujar només `sif/private/migration/tools/web-prod-phase2-online-cron.php`
   a `htdocs/private/migration/tools/` en binari. No pujar directoris
   sencers, ni substituir cap fitxer de lots, producció o panell.
2. Executar el fitxer nou com a cron CLI privat sense arguments. Sense
   `web-prod-phase2-online.local.php` fa `check`, no DML. Crea:
   `htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/execution/online/report.json`.
   `BACKUP_REQUIRED` significa preflight correcte, pendent de rebut de
   còpia. En cas d'ERROR, no crear un permís: revisar stage/code.
3. Fer una còpia real de WEB PROD que inclogui `inscripcions`. No pujar la
   còpia SQL al servidor PAY ni al xat. A `execution/online/`, crear
   `backup-receipt.json` (0600) amb aquestes claus:
   `database` (nom exacte retornat a report.json), `includes_inscripcions`
   (true només si s'ha inclòs realment), `backup_at` (ISO-8601 amb zona,
   hora real de creació; còpia de menys de 48h) i `backup_reference`
   (nom/referència real del fitxer de còpia guardat). El programa valida
   la declaració i la seva empremta; no acredita per si sol la restaurabilitat
   de la còpia.
4. Tornar a executar en check. `READY_NO_WRITES` retorna
   `permit_template` amb els valors exactes del pla, preview, scope,
   binding de l'executor, backup i caducitat UTC (23 h des del check).
   Copiar **només l'objecte** `permit_template` a
   `execution/online/permit.json` (0600), després de revisar-lo
   i decidir que es vol aplicar. No alterar hashes ni confirmar una còpia
   no feta. Cap permís s'escriu automàticament.
5. Crear a `htdocs/private/migration/tools/web-prod-phase2-online.local.php`
   (0600) el contingut `<?php return ['mode'=>'apply'];`. Aquesta és
   l'autorització operativa privada del cron, no un flag d'aplicació.
   Executar el mateix cron repetidament, per exemple cada minut. Els
   estats `WAITING_MIGRATION_LOCK` i `WAITING_ROW_LOCK` són represa
   segura; no esborreu els locks ni els rebuts. `IN_PROGRESS` continua.
   Si el permís caduca, retornar a check i generar un nou permís legítim
   sobre la mateixa còpia vigent i el mateix binding, sense reiniciar cursors.
6. Quan `FINISHED` o `FINISHED_WITH_HOLDS`, aturar el cron nou i retornar
   el seu local.php a check. Enviar els fitxers `execution/online/report.json`
   i `execution/online/holds.json`; revisar holds nous abans de considerar
   completa l'enriquiment. Els rebuts de trams, preview i originals no
   s'han d'esborrar. Cap altra fase és autoritzada amb aquest permís.

Validació: contractes PHP 8.3, PDO simulat (canvis no documentals, camps
parcialment emplenats, nova matrícula, owners/document divergents,
quarantena original, readback i warnings, reexecució idempotent, caducitat i
bounds dels trams) i verificació del preview JSON real. No s'ha connectat a
MySQL de producció ni executat l'aplicació d'aquesta etapa.

### Via simplificada: un únic cron d'aplicació explícit

A petició de l'operadora, és alternativa a les instruccions 2–5 de permisos
manuals de l'apartat online. S'afegeix
`web-prod-phase2-online-apply-cron.php`; no es modifica el motor
`web-prod-phase2-online-cron.php`, que s'utilitza com a llibreria amb
empremta exacta. La invocació deliberada del nou fitxer privat CLI és
l'autorització operativa d'aquest únic pla/preview; el cron anterior continua
sent check per defecte. El nou punt d'entrada no fa cap DML propi, reutilitza
les mateixes funcions, comprovacions, transaccions, bloquejos, binding, cursor,
rebuts i conciliació de l'executor online. Si hi ha progrés online previ,
el reprèn sense reiniciar-lo.

1. Pujar a `htdocs/private/migration/tools/` de PAY PROD el
   `web-prod-phase2-online-apply-cron.php` i, només si encara no s'ha pujat,
   el `web-prod-phase2-online-cron.php` de la PR anterior (mateix SHA).
2. Fer una còpia de seguretat real que inclogui WEB `inscripcions` abans
   d'executar. No cal elaborar ni penjar un justificant, un permís JSON o
   una configuració nova. La via simplificada deixa explícit a l'informe
   que NO ha verificat la còpia (`OPERATOR_BACKUP_NOT_VERIFIED_BY_CRON`).
   No confondre els rebuts de lot amb una còpia restaurable.
3. Aturar només els altres crons d'aquest pla WEB; si existeix configuració
   online anterior en mode apply, retornar-la a check. No aturar WEB/SIF.
   Executar únicament `web-prod-phase2-online-apply-cron.php` sense arguments
   com a cron privat repetit. Aquesta invocació **sí aplica** els dos camps,
   després dels controls previs, sense modificar flags ni el motor SIF.
4. Mateixos estats que la via online: `IN_PROGRESS`, esperes de lock, error
   o finalització. Quan `FINISHED` / `FINISHED_WITH_HOLDS`, parar el cron i
   enviar `execution/online/report.json` i `holds.json`. No esborrar els
   rebuts ni recuperar el mode apply anterior; cap permís separat necessari.

### Reexecució després de PREPARATION_HASH (entrada simplificada)

El report de les 04:49 UTC va fallar en PROOF abans d'obrir l'estat i abans
de l'aplicació. El lector de l'entrada simplificada identifica ara cadascuna
de les quatre evidències: PREFIX, DIAGNOSTIC, PREVIEW i PLAN. Manté l'SHA
aprovat: si el fitxer no és exactament idèntic, reprodueix en memòria el
serialitzador JSON original i, només per DIAGNOSTIC i PREVIEW, la data de
generació original (updated_at/completed_at). Accepta exclusivament si
aquests bytes reprodueixen l'SHA aprovat; les altres claus, valors i ordre
es mantenen estrictes. No reescriu cap fitxer; els hashes segellats de lots,
els bindings, comprovacions de identitat, progressió i SQL no canvien.
El report inclou `proof_evidence` amb empremta observada/aprovada,
normalització i resultat. Si hi ha una divergència real, retorna
`WEB2O_PROOF_<EVIDENCIA>_HASH` abans d'aplicar. No regenerar plans ni cursor.
Pujar només el nou `web-prod-phase2-online-apply-cron.php` i continuar
el mateix cron. Validat amb els quatre documents reals aprovats, el
diagnòstic regenerat real i versions formatades i amb timestamps nous;
els canvis de contingut es rebutgen. L'origen exacte del report del servidor
no s'ha pogut observar fins a la reexecució amb el diagnòstic ampliat.

### Diagnòstic regenerat després d'actualitzar documentació

El report de les 05:17 UTC va identificar DIAGNOSTIC/CONTENT_MISMATCH. El
fitxer real posterior confirma el mateix hash normalitzat de contingut i
l'única diferència no temporal: les 325 candidates de l'última pàgina han
passat de `CANDIDATE_BEFORE_MATCH` a `CANDIDATE_ALREADY_PRESENT`.
Es mantenen 159 excloses, 2 holds, les claus 125548/125549, tots els detalls i
tot el pla. L'entrada simplificada només permet reconstruir la prova
històrica si l'observació té 325 candidates totals abans/presents, 159
excloses, 2 holds i cap altre outcome; després de restaurar en memòria
la distribució original i la data, exigeix l'SHA original exacte. Registra
`DOCUMENT_PROGRESS_ONLY` i els recomptes observats al report. No acredita
l'aplicació de tot el pla, no salta ni un sol tram, ni modifica/força l'estat:
l'executor online valida els camps i identitats en viu i reconeix les dades
ja correctes com PRESENT sense UPDATE. Les dues exclusions continuen
immutables. Validat amb el diagnòstic real regenerat i casos parcials;
rebutjats canvis d'identitat, recomptes o outcomes aliens. Pujar únicament
el cron d'entrada actualitzat i continuar la mateixa execució.

### Correcció del CHECK del panell mestre · 01/01/2027

L'informe PROD `report(20270101-162225).json` conté `ERROR`,
`mode=check`, `stage=PROOF`, `code=PREPARATION_HASH`, `state=null`,
amb data 14:29:01 UTC. El CHECK antic encara feia una comparació física
estricta dels quatre documents; la via simplificada ja contenia el lector
de proves ampliat aprovat. L'informe genèric no identifica encara quin
dels quatre fitxers difereix: no inferir que el diagnòstic sigui l'única
causa. No acredita cap DML d'aquesta invocació ni l'estat d'aplicacions
anteriors.

Nou propietari de només lectura `web-prod-phase2-online-check-cron.php`.
Carrega els dos executors originals exclusivament en mode llibreria i amb
SHA exactes; reutilitza la classe de validació de proves. No modifica
els binaris originals, el binding, els estats, la quarantena, els rebuts,
els plans, les configuracions o les dades; no és una entrada APPLY.
Verifica les quatre evidències amb les mateixes excepcions estrictes
ja aprovades per a la via simplificada, identitats, connexions només
lectura, esquema, binding i els 238 lots segellats. Compara novament
les empremtes observades de les proves abans d'emetre el report. Només
escriu `execution/online/report.json`; cap permís automàtic. Per a una
prova normalitzada reporta `proof_compatibility=DIRECT_ONLY` i omet
`permit_template`: l'antic APPLY requereix bytes exactes i la cua l'atura
davant aquesta evidència. La via simplificada continua protegida,
amb còpia real i autorització separades. En mode check una divergència
real retorna `WEB2O_PROOF_<EVIDENCIA>_HASH`; conservar els fitxers originals.

**Desplegament pel mateix panell, quan hagi acabat el cens priority-check
i no hi hagi cap altre encàrrec actiu:** pujar `sif/private/migration/tools/web-prod-phase2-online-check-cron.php`
a `htdocs/private/migration/tools/`; pujar `tasks.php`, `workflow.php`,
`catalog.php` i `panel.php` de `sif/private/migration-master/` a
`htdocs/private/migration-master/`. Verificar les versions originals
`web-prod-phase2-online-cron.php` i `web-prod-phase2-online-apply-cron.php`
amb els SHA del CHECK nou (només promocionar la versió exacta si manca o
és antiga, amb els propietaris aturats). No tocar el cron mestre,
`local.php` vigent en mode check, `public/migracio.php` ni cap altre estat.
No programar cron separat ni repetir els lots anteriors.
Al panell, procés `web-check`, run `web-prod-phase2-20270101-01`,
confirmació `REPRENDRE web-check web-prod-phase2-20270101-01` per al report
ERROR existent. Revisar nou informe amb stage/code i les proves; no
encarregar APPLY automàtic. Si està complet, no reexecutar. El panell
mostra els estats de prova i el codi sense exposar expedients privats.
Proves locals PHP 8.3 WASM, contractes d'entrada, proves, cua i panell;
validació MySQL/hosting pendent. NO_GO.

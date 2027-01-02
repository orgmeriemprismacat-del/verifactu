# PROD · Pas final PACK · normalització comercial independent

[Decisió aprovada](../../00-control/01-governanca/DEC-MIG-PACK-FINAL-2027-01-01-01.md). **La ruta històrica completa** continua exigint la conciliació fiscal prèvia. La nova ruta operativa restringida es pot preparar abans (vegeu a continuació). No s'aplica res des de GitHub.

> **Vigent des de DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01: NOMÉS PACK íntegrament actius i no cobrats.** [Decisió](../../00-control/01-governanca/DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01.md). La ruta històrica que es documenta més avall es conserva com a referència, però no s'ha d'executar ara: PREVIEW/PREPARE/APPLY històrics nous bloquejats. Una família amb qualsevol C/X o amb identitat que no acredita el conjunt actual publicat es difereix íntegrament. No tocar packs antics fins al canvi de curs. No modificar cap run aplicat o en curs; conserva l'evidència i la versió exacta per a recuperació.

## Ruta A · PACK actius no cobrats (abans de l'auditoria global)

[DEC-MIG-PRIORITY-REBUILD-2027-01-01-01](../../00-control/01-governanca/DEC-MIG-PRIORITY-REBUILD-2027-01-01-01.md). Mateix panell, mateix propietari i journals. Aturar priority-check després del tick i conservar el checkpoint; no repetir migracions. Fer servir runs nous i no barrejar els dos abasts.

`htdocs/private/pack-final-normalization/preview.local.php` privat (0600), conservant la capçalera/guard de la plantilla:
```php
return [
    'scope'=>'OPERATIONAL_UNPAID',
    'run'=>'prod-pack-operatiu-20270101-01',
    'audit_run'=>'',
    'audit_report_sha256'=>'',
    'budget_seconds'=>12,
    'ca'=>[],
    'fees'=>[],
];
```
Panell: procés **pack-preview**, run `prod-pack-operatiu-20270101-01`, text `PREPARAR pack-preview prod-pack-operatiu-20270101-01`. El mateix cron mestre avança el lector fins FINISHED amb una sola passada operativa (PREPARE revalida cada candidat i APPLY comprova el cens i totes les precondicions sota freeze); només cens de famílies amb membre actiu, inspecció completa de cada família (no retalla membres). No activar cron independent. El report és `private/migration-data/pack-final-normalization/prod-pack-operatiu-20270101-01/report.json`.

Després PREPARE: a final.local.php posar scope=OPERATIONAL_UNPAID, mode=PREPARE, run=prod-pack-operatiu-exec-20270101-01, preview_run=prod-pack-operatiu-20270101-01, preview_report_sha256 dels bytes reals, execution_plan_sha256 buit, fees=[] i ca iguals. Panell: `PREPARAR pack-prepare prod-pack-operatiu-exec-20270101-01`. Només READY amb A_PAGAR repartit exactament, PAGAMENT zero, sense despeses, snapshot natiu, factures originals, pagaments, intents, fons o altres indicis de procedència. Es verifica el claim WEB i el graf; qualsevol altra família queda DEFERRED_FISCAL_REVIEW o REVIEW. No s'afegeixen rebuts, transferències o factures. No implica autoritzar GO.

APPLY: les mateixes guardes i el mateix journal/reconciliació de l'executor final. Cal còpia recuperable, congelació real, DDL additiva del journal ja validada/aplicada, execució segellada, permís privat i aprovació del lot (incloure `operational_review_evidence` i `backup_evidence` en comptes de l'evidència d'auditoria global). **No usar l'exemple com a permís.** En cap cas s'encarrega automàticament APPLY. Els casos ja journalats es bloquegen per reconciliar el run original, no es reescriuen. RECONCILE mateix run; les famílies diferides segueixen pendents i el resultat no és GO. Els packs cobrats, despeses o casos amb graf fiscal continuen amb el propietari de reconstrucció i la ruta B completa. Validar l'executor en hosting abans d'autoritzar escriptures.

## Ordre B · ruta històrica completa (DIFERIDA; referència no executable ara)

1. Acabar i aturar tots els crons de migració. Fer l'auditoria [final SIF PROD](../../sif/private/migration/lots/PROD-FINAL-SIF-AUDIT.md). Aturar el cron d'auditoria quan sigui FINISHED; conservar exactament el report i el SHA-256 dels bytes. El lector exigeix els set plans de l’auditor vigent (constant PLAN_COUNT), cadena completa i dues passades estables (pot mostrar REVIEW_REQUIRED: no autoritza una correcció).
2. Assegurar una finestra de fonts i destinacions estables, sense escriptors comercials concurrents. El lector no certifica el tall: GESTIO pot ser MyISAM i els snapshots de servidors/ticks no són una transacció global.
3. PENJAR els PHP privats de sif/private/pack-final-normalization/ a htdocs/private/pack-final-normalization/ de PAY PROD: plan.php, reader.php, preview-cron.php, preview.local.example.php, reconcile.php, executor.php, final-cron.php, final.local.example.php, apply.local.example.php. Cal també el nou allocator al mirall privat PAY i els consumidors de snapshot coordinats. No substituir cap fitxer de private/migration/.
4. Copiar la plantilla com a `preview.local.php` amb permisos 0600. Valors de configuració (emplenar els dos buits amb el run real i el hash de report.json, no el hash del pla):

```php
return [
    'run'=>'prod-pack-final-20270101-01',
    'audit_run'=>'',
    'audit_report_sha256'=>'',
    'budget_seconds'=>12,
    'ca'=>[],
    'fees'=>[],
];
```

Per despeses de gestió només amb evidencia: afegir al mapa privat `fees` l'ID de matrícula, `idpag` real, `before_a_pagar` decimal exacte i `fee` decimal acreditat. El previsualitzador verifica el marcador original, IDPAG, import anterior i coincidència del total amb la tarifa històrica. Sense prova, revisió. No copiar IDs o dades reals a GitHub.
5. Via panell Comvive, PHP CLI, **sense arguments**: `htdocs/private/pack-final-normalization/preview-cron.php`. Cada invocació avança fins a 12 rebuts (pressupost entre rebuts; cada consulta té timeout del lector original). Es pot repetir cada minut. Aturar quan FINISHED o ERROR.
6. Recuperar `htdocs/private/migration-data/pack-final-normalization/<run>/report.json`. Els detalls privats són `pass-1/page-000001.json`, `pass-2/page-000001.json`, etc.; estat i pàgines segellades per run. Si canvien el codi, fees, report d'auditoria o pins, cal run nou; mai editar estat. El hash acumulatiu permet comprovar dues passades idèntiques; DRIFT_REVIEW no és un resultat final utilitzable.

## Classificació i resultat

- `CANDIDATE_COMMERCIAL_ONLY`: nou repartiment calculable, sense evidència observada de pagament/factura/fons/intent. **No** autorització automàtica ni demostració completa d'absència de cobrament.
- `REVIEW_FISCAL_OR_PAYMENT`: proposta aritmètica, cal conciliació individual amb dades econòmiques i propietaris SIF/WEB; no modificar originals.
- `REVIEW_CHECKOUT_SNAPSHOT`: l'alta ja inclou snapshot de preu; no reescriure'l retroactivament.
- `ALREADY_NORMALIZED`: no cal canvi; `PRESERVE_HISTORY`, `EXCLUDED_DUPLICATES`: intactes. `REVIEW_HISTORICAL_MEMBERS`, `REVIEW`: motiu concret, no inferir import; absències d'IDPAG comptades separadament.
- Els totals només sumen famílies amb proposta aritmètica acreditable. Les línies indiquen A_PAGAR abans/després, PAGAMENT abans/proposat, tarifa individual, despesa i excés preservat, tots en cèntims; no contenen PII ni contingut lliure. La tarifa s'observa a la data de matrícula, amb composició exacta i coincidència dels dos catàlegs, mai utilitzant la tarifa comercial actual.
- L'observació SIF és acotada a relacions INSCRIPCIO, moviments de fons i intents Redsys per IDPAG (no és una auditoria fiscal completa ni un lector de tots els pagaments). Es vincula a la conciliació fiscal final prèvia. Cap emissió, reassignació, devolució ni cobrament.

## EXECUTOR FINAL (preparat; no executat)

[DEC-MIG-PACK-FINAL-2027-01-01-02](../../00-control/01-governanca/DEC-MIG-PACK-FINAL-2027-01-01-02.md). No s'ha modificat ni l'empremta ni el codi del migrador actiu. No s'ha executat cap SQL ni activat cap flag. La nova alta WEB usa el mateix allocator proporcional que el pla; actualitzar a la vegada WEB i el release privat PAY corresponent (inclòs el manifest). Els snapshots originals i intents ja creats no es recalculen.

### 1 · PREPARE (READ ONLY)
Amb preview FINISHED i estable, copiar final.local.example.php a final.local.php (0600). Posar mode=PREPARE, run nou diferent del preview, preview_run, SHA exacte dels bytes de report.json del preview i les mateixes fees i TLS. Sense apply.local.php. Programar PHP CLI **sense arguments**:
htdocs/private/pack-final-normalization/final-cron.php.

El cron avança amb pressupost de 10 s; al final retorna PACK_EXECUTION_PLAN_SEALED. Llegir <run>/prepare-report.json i execution-plan.json privats. El pla inclou cada IDPAG i les precondicions completes: import original, nou import, claim de migració, hash de files, catàleg, documents, rebuts, fons i, si escau, transferències exactes. Els casos REVIEW (incloent incoherències no reconstruïdes) no són escriptors. Desglossar i resoldre els REVIEW abans del GO final.

### 2 · APPLY (només després d'una aprovació nova)
**No fer ara.** Acabar la reconstrucció necessària i fer tall real d'escriptors (WEB, INTRANET, SIF, workers, crons). Revisar l'auditoria i els casos, i tenir còpia/recuperació verificable. Aplicar manualment la DDL additiva journal.sql **només** contra les dues destinacions WEB i factures; no contra GESTIO. Aquest és un pas separat amb autorització; no és part del migrador ni cron automàtic. El codi verifica InnoDB dels writers.

En final.local.php, posar mode=APPLY i execution_plan_sha256 exacte. Copiar apply.local.example.php a apply.local.php privat 0600; emplenar run, mateix SHA, autoritzador, evidència real de tall i revisió de l'auditoria, writers_stopped=true (declaració operativa, no flag del runtime), caducitat UNIX màxim 24 h i comptadors aprovats de READY i de transferències. El fitxer d'exemple denega sempre. Autoritzar explícitament també les transferències neutres del pla (si n'hi ha); no generar-ne fora del pla. Repetir el mateix cron: un pack per invocació, conservar la congelació fins a reconciliar. El SIF persisteix primer el journal i, si cal, les noves atribucions exactes de fons; després WEB actualitza únicament A_PAGAR/PAGAMENT amb CAS, preserva antibug i claim inicial; ACK SIF tanca. Una interrupció entre les dues BD es reprèn amb el mateix pla i els mateixos journals. No es pot saltar un pack no reconegut. Si hi ha ERROR, no editar journals o regenerar imports; conservar tall, obtenir diagnòstic i reprendre amb pla idèntic.

Es preserven total pack, cobraments i deute. Les reatribucions només cobreixen receipts directes completament conciliats, dins la mateixa factura compartida i amb procedència exacta; no són nous cobraments, devolucions, rectificatives o edicions de factures. No hi ha transferència automàtica de fons històrics, virtuals, parcials, reservats o amb diversos propietaris fiscals. Els casos amb comanda oberta, pagament històric no reconstruït, baixa/canvi mixt, composició/preu dubtós o despesa pendent no representable romanen REVIEW. La resta de dades, snapshots originals, documents fiscals, moviments i claims originals romanen intactes. El lector de checkout pot derivar els marcadors comercials de l'entrada WEB_APPLIED si falten o no coincideixen amb A_PAGAR, verificant membres, imports i empremta de les observacions; no edita les observacions originals.

### 3 · RECONCILE (READ ONLY)
Treure apply.local.php un cop completat APPLY; posar mode=RECONCILE i conservar la mateixa resta de configuració. Repetir cron fins a reconciliation-report.json terminal (RECONCILED o REVIEW_REQUIRED). El report valida la diferència legítima WEB contra GESTIO i el claim inicial, la identitat fiscal i rebuts originals i el resultat d'atribució SIF, journal WEB i ACK SIF. Si cal repetir l'observació, custodiar el report i el checkpoint i fer un nou recorregut operatiu autoritzat (no editar l'estat per ocultar incidències). L'auditoria inicial segueix essent l'evidència del tall original; no fer-la passar amunt/avall reescrivint el claim. L'observador de delta explica només packs aplicats; qualsevol altre canvi segueix essent incidència. Els casos que no es poden provar no es normalitzen automàticament ni autoritzen GO.

Proves locals PHP 8.3 WASM (sense BD): aritmètica i 10.000 propietats, contractes purs de pla, snapshot i procedència, sintaxi. No s'ha executat MySQL ni hosting. Cal validar el cens real, l'esquema i el circuit de recuperació amb una còpia DEV abans de l'aplicació productiva. No es publica cap dada personal ni s'afegeix cap flag.


## Validació DEV sense modificar dades (abans del pas PROD)

[DEC-MIG-PACK-FINAL-QA-2027-01-01-01](../../00-control/01-governanca/DEC-MIG-PACK-FINAL-QA-2027-01-01-01.md). Pujar els PHP nous i corregits de pack-final-normalization i les dependències de checkout del mateix main a PAY DEV. No copiar configuracions PROD ni executar journal.sql, preview-cron.php o final-cron.php per aquesta comprovació. No cal crear cap configuració local ni canviar flags.

Executar **només** el PHP CLI privat `htdocs/private/pack-final-normalization/dev-check-cron.php`, sense arguments, via cron cada minut. Lector limitat a les identitats DEV (gestio_dev, web_dev, sif_dev), import local, sessions READ ONLY i snapshots per tick. No invoca APPLY, no emet factures ni registra moviments. Repetir fins a FINISHED o ERROR. Recuperar `htdocs/private/pack-final-dev-check-data/report.json` per revisar; el checkpoint local permet reprendre. Per una nova execució, custodiar el report anterior i moure la carpeta d'estat amb el cron aturat.

El report diferencia origen GESTIO_DEV de WEB_DEV_ONLY (no prova de l'original), validació de claims, precondicions fiscals i projecció en memòria del verificador definitiu; també contrasta els journals si existeixen. No és una conciliació posterior a un APPLY real. Les incidències queden en revisió, i cap resultat és autorització de GO productiu. Les passades no acrediten estabilitat global entre ticks.

Si el primer report era `DEV_ONLY` a RUNTIME: actualitzar només els dos fitxers del diagnòstic `dev-check-cron.php` i `dev-check.php` a la mateixa carpeta PAY DEV i repetir **el mateix cron**. No cal desactivar ni activar AEAT o QR ni editar secrets. El diagnòstic ja no obre el propietari de migració: valida el context development i les tres DSN DEV abans de connectar, denega la configuració AEAT de producció i exigeix sessions READ ONLY. Si no és DEV, retorna `DEV_CHECK_ENV_NOT_DEVELOPMENT`; si falla l'obertura, identifica la fase i esquema sense revelar credencials. L'error inicial no ha creat checkpoint; si en una execució anterior ja existia state.json, conservar l'evidència i iniciar la nova execució amb el cron aturat i carpeta d'estat arxivada.

## Addenda 01/01/2027 · correcció composició del PACK operatiu

[DEC-MIG-PACK-ACTIVE-COMPOSITION-2027-01-01-01](../../00-control/01-governanca/DEC-MIG-PACK-ACTIVE-COMPOSITION-2027-01-01-01.md). L'informe antic de 264 famílies i zero candidats es conserva; no és apte per a PREPARE amb la versió `20270101-PACK-COMPOSITION-03`. La composició exacta i les tarifes originals es revaliden en el nou PREVIEW. Casos incomplets, ambigus, amb prova fiscal o imports divergents continuen en revisió; no se'n garanteix un recompte de resolució abans del nou informe.

1. Amb la cua mestre lliure i sense APPLY/RECONCILE PACK en curs, pujar de main a `htdocs/private/pack-final-normalization/` **plan.php, reader.php, executor.php, reconcile.php, preview-cron.php, final-cron.php** i a `htdocs/private/migration-master/` **catalog.php, panel.php, progress.php, workflow.php**. Conservar tots els fitxers locals, checkpoints, journals, permisos, secrets, informes antics i crons independents aturats. No repetir cap pla documental ni activar flags. No substituir un propietari mentre tingui un run no finalitzat.
2. A `preview.local.php` conservar TLS i la resta de la configuració, posar run `prod-pack-operatiu-20270101-02` (si existeix, un run nou), scope `OPERATIONAL_UNPAID`, audit_run i audit_report_sha256 buits, fees buit. Mantenir el mateix cron mestre i al panell /migracio.php seleccionar pack-preview; confirmació `PREPARAR pack-preview prod-pack-operatiu-20270101-02`.
3. Quan FINISHED, consultar el resum PACK amb candidats, motius, protecció, SHA exacta de report.json. Si zero candidats, no preparar ni aplicar. Revisar els nous motius privats. Si hi ha candidats, posar a `final.local.php` scope OPERATIONAL_UNPAID, mode PREPARE, run nou `prod-pack-operatiu-exec-20270101-02`, preview_run del nou PREVIEW, preview_report_sha256 mostrat al panell, execution_plan_sha256 buit, fees buit i mateixa ca. Confirmació `PREPARAR pack-prepare prod-pack-operatiu-exec-20270101-02`. PREPARE només escriu fitxers privats.
4. PREPARE SEALED: verificar READY real, motius, SHA del pla i còpia. Si zero READY, APPLY bloquejat. Qualsevol APPLY necessita autorització explícita separada, freeze i còpia real, recompte exacte i mateix run segellat; no s'autoritza aquí. RECONCILE després d'APPLY. No reobrir ni esborrar els runs aplicats.

El percentatge PREVIEW usa volum inicial acotat del conjunt actiu (orientatiu en una lectura rolling), amb famílies/progrés; PREPARE usa unitats reals de la compilació. Status FINISHED no és aplicació ni GO.


## Addenda vigent · només PACK actius (01/01/2027)

- Versió `20270101-PACK-ACTIVE-ONLY-04`. No preparar ni aplicar els informes de versions anteriors. Si el PREVIEW -02 està en curs, aturar després del tick, conservar-ne els fitxers i esperar cua lliure. No iniciar cap APPLY anterior. Si hi ha un APPLY ja en curs o incert, no substituir el codi: recuperar el run exacte amb la seva versió i conciliació.
- FTP de main: `htdocs/private/pack-final-normalization/` **plan.php, reader.php, executor.php, preview-cron.php, final-cron.php**, i `htdocs/private/migration-master/` **catalog.php, panel.php, tasks.php, workflow.php**. Si encara no s'ha desplegat la correcció anterior, també **reconcile.php** i **progress.php** dels directoris corresponents. No sobreescriure locals, secrets, permisos o checkpoints. No cal cron nou.
- `preview.local.php`: `scope=OPERATIONAL_UNPAID`, `run=prod-pack-operatiu-20270101-03` (si existeix, un nou run), `fees=[]`, `audit_run=''`, `audit_report_sha256=''`, conservar CA i pressupost. Mateix panell, `PREPARAR pack-preview prod-pack-operatiu-20270101-03`. PREPARE només amb candidats del nou report i autorització separada d'APPLY. Les famílies diferides no són candidates; el panell les compta separadament.
- Els PACK actius s'acrediten per cohort completa no D en 0/1/M i composició exacta actual de checkout a les dues fonts, amb imports originals i les precondicions econòmiques. No és un criteri de data acadèmica: un pack no ofert sense prova continua diferit. La ruta econòmica i documental independent no es modifica. NO GO.

# Trasllat històric massiu i incremental SIF DEV → PROD

Decisió [DEC-MIG-SIF-DEV-TRANSFER-2026-12-31-01](../../../../00-control/01-governanca/DEC-MIG-SIF-DEV-TRANSFER-2026-12-31-01.md). **NO GO.** No s'ha executat cap migració, DDL, flag, cobrament o escriptura de negoci. No és un bolcat de la base DEV.

La font original continua essent GESTIO; es reutilitzen els detalls materials de l'històric reconstruït a SIF DEV i els ponts acreditats WEB DEV, no les proves. La coincidència de número, import, titular, família i dates no acredita automàticament impost, línia, document o pagament. Cada candidat requereix revisió explícita i justificant original real. Els UUID interns DEV no es converteixen en autoritat PROD: la via canònica crea/resol els UUID PROD per ID original i les claus de moviment estables, mantenint la procedència i l'assignació. No es copia físicament cap taula fiscal.

## 1. Ara, només PAY-DEV

Pujar des de main, dins l'arrel FTP de PAY-DEV, els fitxers següents, en binari i sense exposar `private/`:

- `private/migration/lots/sif-dev-transfer.php`
- `private/migration/lots/sif-dev-transfer-cron.php`
- `private/migration/lots/sif-dev-transfer-compile.php`
- `private/migration/lots/sif-dev-transfer-delta.php`
- `private/migration/lots/analysis-view.php`
- `private/migration/produccio/jobs.php`

Es reutilitzen `analysis.local.php` i les credencials existents, la biblioteca del migrador i `SIF_ENV=development`. No afegir secrets a Git ni canviar flags. El lector reforça READ ONLY; no hi ha connexió a factures PROD ni entrada d'aplicació. Amb els altres crons acabats podem deixar-los aturats per càrrega, però no cal desactivar-los per seguretat: el nou programa té un lock propi. Configuració privada opcional:

    'sif_transfer_run'=>'sif-historic-20261231-01',
    'sif_transfer_batch_rows'=>200, // 1..1000, per defecte 200; reduir si hi ha timeout
    // Només per obtenir les diferències entre dues fotografies acabades:
    'sif_transfer_baseline_run'=>'sif-historic-20261231-00',

Executar el cron privat `private/migration/lots/sif-dev-transfer-cron.php` sense arguments fins a FINISHED. Escriu `private/migration-data/sif-dev-transfer/status.json` des de l'arrencada i `report.json` amb recomptes. El panell de migració només llegeix els recomptes. Cada tick reobre connexions lectores, comprova pins, avança per ID amb pressupost de temps i persisteix pàgines amb SHA-256; no fa OFFSET ni pressuposa que el tall estigui congelat. Els artefactes (incloses dades personals) es guarden sota el run privat 0700 / fitxers 0600. No publicar pàgines ni justificants.

Inventari de totes les taules SIF: `SCAN` (factures, transaccions, fons i saldos), `CANONICAL_PARENT_ONLY` (línies, relacions, rectificatives, documents, cobertura, assignacions i procedència) i `NO_AUTOMATIC_TRANSFER` (runtime, proves, cues, AEAT, cadena fiscal, numeració, configuracions, auditories, diaris i casos no qualificats). El recompte d'inventari és estimat per MySQL; els recomptes de la passada són files observades i candidats, no aprovacions. Una factura pot donar també un candidat de pont.

- Factures: cobertura única HISTORIC_WEB_FACTURES amb original GESTIO generat, HISTORICAL / NO_VERIFACTU / MIGRACIO, titular/import/número/data coincidents, línies amb origen original, relació històrica única i família original completa; no registres fiscals/queue, no relacions de TPV ni línies arbitràries. DATE vs DATETIME només s'accepta a mitjanit exacta. Document privat arxivat i hash comprovat, rectificació amb original identificat i mode/reason. Camps addicionals no representables: revisió, no pèrdua silenciosa. L'estat pagat/ DATA_PAGAMENT de DEV no s'importa: es projecta a partir dels llibres econòmics acreditats.
- Pont WEB: només una relació DEV del mateix document/família, tipus i forma de pagament explícits; el pont PROD resol el UUID del seu propi document. Sense ACK inventat.
- CHARGE: journal MIG3 amb prova original, cobrament confirmat MIGRATION, referència exacta, assignacions a factures històriques i arrels per matrícula i línia exactes. Es comproven imports i membre original GESTIO. No es dedueix un cobrament de PAGAMENT, E_FACT, una factura o un menú TPV. Un rebut real requereix justificant original, no un justificant de QA.
- TRANSFER, EXIT, CREDIT i REFUND: únicament assentaments MIG3 amb journal i prova pròpia, procedència exacta i claus estables dels pares amb journal, verificació de titular i matrícules. Crèdits consumits, compensacions, reversals, devolucions multilínia o ambigus, recursos especialitzats no qualificats: revisió separada; no s'inventa cap lot. Els fons es resolen en PROD per clau i evidència del journal predecessor (mai per UUID DEV).
- No es copia cap intent, notificació, sol·licitud, cua, document de prova, registre AEAT ni hash/sequence; no hi ha acció bancària.

## 2. Incremental

Fer la fotografia definitiva quan estiguin completes les correccions DEV i les exclusions de proves, sense passar per PRE; la neteja real requerirà autorització separada (es pot fer una observació prèvia sense compromís). Per afegir les últimes dades, nou `sif_transfer_run` i nova passada completa, perquè canvis antics no s'identifiquen prou per timestamp. Opcionalment definir `sif_transfer_baseline_run` amb el run acabat anterior i executar `sif-dev-transfer-delta.php` sense arguments, després de FINISHED: compara els índexs compactes segellats i crea `delta-report.json`, fitxers privats de NEW / CHANGED_REVIEW / REMOVED_REVIEW. UNCHANGED només indica mateixa empremta, no que existeixi al destí. No s'elimina cap registre desaparegut. El comparador de fitxers usa memòria acotada a 300.000 claus per fotografia; si el hosting no el pot completar, la via segura és recompilar els candidats revisats i deixar que el journal del motor distingeixi els ja aplicats.

El motor PROD comprova `prisma_migration_v3`: un job idèntic ja confirmat és ALREADY_COMMITTED (amb postflight), una discrepància és LEDGER_CONFLICT (no actualitza ni duplica). Cal revisar diferències i no reaplicar a cegues. Els lots dependents només procedeixen quan els predecessors existeixen i són vàlids.

## 3. Més endavant, revisió i empaquetat (encara sense migrar)

Amb `manifest.json` acabat, un revisor aporta `review-info.json` i `reviewed.jsonl` dins del run, amb permisos 0600. Exemple **només de contracte**, emplenar les empremtes reals; no publicar ni crear justificants artificials:

    review-info.json:
      {"format":"SIF_DEV_TRANSFER_V1","reviewed":true,"manifest":"<SHA del manifest del run>","snapshot":"<SHA del tall productiu acordat>","review_sha256":"<SHA dels bytes de reviewed.jsonl>"}

    reviewed.jsonl (una línia per candidat individual revisat):
      {"key":"INVOICE:123","approved":true,"source_digest":"<SHA original>","dev_digest":"<SHA graf DEV>","proof":"<SHA justificant original>"}

Claus `INVOICE:<id>`, `BRIDGE:<id>`, `EVENT:<kind>:<ref>`. Mateix fitxer de revisió pot reutilitzar-se en un nou run només si es torna a lligar explícitament a la nova fotografia i tots dos digests coincideixen; els nous o canviats requereixen les seves validacions. Per moviments econòmics el SHA de prova ha de ser exactament el del journal original. Els bytes originals han d'existir a `private/migration-data/evidencies/<SHA>`; PDFs originals a la ruta privada documentada, no PDFs generats amb les proves.

Executar `sif-dev-transfer-compile.php` per cron sense arguments fins a FINISHED. El compilador només treballa amb fitxers i fa checkpoint per pàgina; publica `compiled/<binding>/index.json` al final, amb manifests de màxim 100 entrades en ordre: F1, rectificatives, ponts, CHARGE, altres fons en ordre de dependència DEV. Una prova alterada, una aprovació sense candidat exacte o un duplicat atura la compilació; no utilitzar índexs d'un altre binding. Zero aprovacions per defecte; es poden fer diverses cohorts revisades. Cap secret ni dada de negoci es posa al repositori.

## 4. Coordinació obligatòria i futura aplicació (NO autoritzada ara)

**SUPERADA la via de carregar aquest índex independent directament a PROD:** [pla únic DEV → PROD](DEV-PROD-COORDINATION.md). Coordinar el lliurament #3049, els dos compiladors i el delta, i transferir només els manifests seleccionats pel coordinador, amb `document_plan` i la llista exacta.

**No penjar artefactes al públic ni executar l'apply en aquesta tasca.** En un tall autoritzat, els manifests (nom SHA exacte) i els justificants originals es transfereixen per FTP binari a la carpeta privada del motor PROD, conjuntament amb els documents originals verificats. Actualitzar `produccio/jobs.php` i resta de dependències versionades. `INITIAL_DOCUMENTS` és el scope existent, `size<=20` inicial, `permit=null`; cal configurar snapshot, còpia/restauració, pins independents, aturar escriptors, preview i autorització de cada lot. El motor reconsulta GESTIO i comprova els digests de les famílies, factures originals i de la prova; conserva totes les barreres fiscals. Els UUID DEV es remapen pel document original i la clau estable del journal de fons; no es copien taules brutes ni claus internes.
 
La mida lectora és configurable 1..1000, manifests fins a 100, i el motor existent aplica finestres de fins a 20 documents i fins a 32 passos per tick segons temps. No equival a un benchmark d'escriptura; cal mesurar a MySQL equivalent abans de modificar els límits. La via no duplica el motor existent ni activa la migració. Acceptació real, conciliació de totes les exclusions, restauració i validació fiscal dels casos pendents abans d'obertura. 

## Correcció d'arrencada PAY-DEV (31/12, 13:04 CET)

En observar `READ_ONLY_CONNECTIONS`, `RUNNING`, zero pàgines i sense codi, s'ha revisat el camí `MigrationAnalysisDb::open()` → `connection-check.php`: faltava el mateix marcador privat CLI que es va corregir al lector DEV completion (#3037). La dependència podia acabar amb `exit(1)` abans d'obrir PDO. **Substituir només `htdocs/private/migration/lots/sif-dev-transfer-cron.php`** a PAY-DEV i tornar a executar el mateix cron privat, sense arguments. Conservar run, lock, fitxers i configuració. Es publica ERROR també si una dependència surt anticipadament; nous subpassos SESSION_UTC, SOURCE_PIN, INVENTORY, LOAD_STATE i temps transcorregut. No hi ha canvi de credencials, flags, SQL de negoci, aprovacions o destins. Si encara falla, aportar només el `status.json` actualitzat (i `report.json` si existeix). La causa al codi i el pas de la dependència s'han reproduït/verificat localment, no s'afirma que MySQL real estigui operatiu. NO GO.

## Registres sense PDF (31/12/2026)

[DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01](../../../../00-control/01-governanca/DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01.md) supera per a aquesta via el requisit `generada`, PDF arxivat i d'aprovació individual de registres històrics verificats. **No emetre ni fabricar PDFs, ni marcar com pagat, ni modificar seqüències o flags.** Els registres natius/QA i les discrepàncies queden fora. Les revisions econòmiques i la via GESTIO original es mantenen separades. El nou informe dirà quants registres són realment aptes.

### PAY DEV: iniciar la preparació ara

1. Amb FTP binari, actualitzar `htdocs/private/migration/lots/` amb `sif-dev-transfer.php`, `sif-dev-transfer-cron.php`, `sif-dev-transfer-compile.php`, `document-plan.php`, `initial-documents-compile.php`, `document-coordinate-cron.php`; també `htdocs/private/migration/produccio/jobs.php` i `htdocs/private/migration/incremental-dev/panell/runner.php`. No substituir fitxers locals ni secrets. PAY PROD necessita els tres darrers fitxers comuns d'execució: `lots/document-plan.php`, `produccio/jobs.php`, `incremental-dev/panell/runner.php`; esperar que acabi o s'aturi netament un run PROD actiu abans del canvi, perquè canvia l'empremta del codi del controlador.
2. En `htdocs/private/migration/lots/analysis.local.php` (PAY DEV, array existent), canviar només `'sif_transfer_run' => 'sif-registres-20261231-01'` (o nom nou no utilitzat); preservar `initial_run`, `dev_completion_run`, credencials i resta. Si no hi ha decisions directes GESTIO ja revisades, afegir `'document_snapshot' => '<SHA-256 exacte del snapshot verificat del motor PAY PROD>'`, consignant el mateix tall, no un valor inventat. No és un flag d'aplicació. Si ja hi ha índex i decisions originals, reutilitzar els fitxers reals i el seu snapshot; no esborrar res ni generar PDFs.
3. Executar per CLI privat `htdocs/private/migration/lots/sif-dev-transfer-cron.php` repetidament fins que `htdocs/private/migration-data/sif-dev-transfer/report.json` indiqui `FINISHED` **del run nou**. Es pot fer mentre avança la càrrega de matrícules; no torna a executar els crons de cens GESTIO/WEB. Conservar les fotografies anteriors.
4. Si el compilador original GESTIO encara no té el seu índex acabat, executar `htdocs/private/migration/lots/initial-documents-compile.php`. Amb el snapshot indicat i absència de tots dos fitxers de revisió, emet un índex buit explícit (zero decisions GESTIO), no un vistiplau fiscal. Si hi ha decisions, les compila de la manera habitual. Després executar `htdocs/private/migration/lots/sif-dev-transfer-compile.php` repetidament fins a `htdocs/private/migration-data/sif-dev-transfer/sif-registres-20261231-01/compile-status.json FINISHED`. No cal crear `reviewed.jsonl` per a cada registre o preparar el seu PDF.
5. Quan el `final-report.json` de DEV final ja sigui FINISHED, executar `htdocs/private/migration/lots/document-coordinate-cron.php` fins `htdocs/private/migration-data/document-coordination/status.json FINISHED`. Compartir únicament aquest agregat i recompte. El fitxer privat `document-coordination/ftp-files.json` enumera `plan`, `snapshot`, `manifests` i `evidencies` (noms SHA exactes).

### PAY PROD: primer lot real

Només després de la conciliació d'inscripcions WEB PROD, còpies i restauració verificades, tall d'escriptors i permisos operatius existents. No canviar un run actiu de WEB. Per FTP binari, copiar `document-coordination/plans/<plan>` i cada `document-coordination/plans/<manifests[i]>`, i cada `evidencies/<evidencies[i]>` al directori privat `$engine['private']` de PAY PROD, sense extensió i amb permisos 0600. No copiar PDFs, ni estats ni fitxers de configuració DEV. El fitxer `ftp-files.json` és un inventari per a l'operadora, no un permís.

A `htdocs/private/migration/lots/local.php` (mantenir contrasenyes, pins i configuració efectiva), després del run WEB i en un **nou run**:

```php
'environment' => 'production',
'run' => 'prod-sif-registres-20261231-01',
'scope' => 'INITIAL_DOCUMENTS',
'tables' => [],
'size' => 20,
'initial_manifest' => null,
'document_plan' => '<plan del status.json FINISHED>',
'manifests' => [/* llista exacta en ordre de ftp-files.json */],
'interval' => 60,
'permit' => null,
```

Conservar snapshot i rebut de còpies vigents del tall verificat. A `https://pay.prisma.cat/migracio.php`: «Calcula el volum sense migrar» → «Comprova el lot sense aplicar». Si PASS, seguir el procediment d'autorització temporal i primera execució de [PROD-INSCRIPCIONS-FIRST](PROD-INSCRIPCIONS-FIRST.md#3-primer-lot-real-i-continuació); en aquest cas scope documental, no WEB. Només després de validar els registres del lot es pot autoritzar l'execució successiva via `htdocs/private/migration/lots/cron.php`. No usar el lector DEV per escriure PROD. No habilitar cap funcionalitat de facturació. Si apareix conflicte de seqüència fiscal actual, de família, de prova o de font, no el saltis: conserva el run i concilia.

Els registres històrics sense document es poden completar posteriorment amb custòdia real; **no** s'han de tornar a emetre ni duplicar com a factures noves.

## 31/12/2026 · Justificant de còpies opcional per a aquesta càrrega inicial

[DEC-MIG-PROD-COPIA-OPCIONAL-2026-12-31-01](../../../../00-control/01-governanca/DEC-MIG-PROD-COPIA-OPCIONAL-2026-12-31-01.md) supera només l'obligació de còpia/restauració de les instruccions anteriors per a INITIAL_WEB focalitzat i INITIAL_DOCUMENTS coordinat. GESTIO de només lectura; PROD escrit només per l'executor canònic. Amb còpia, conservar backup i rebut anterior. Sense justificant, pujar únicament `htdocs/private/migration/produccio/engine.php` des de la versió coordinada actual; a `produccio/config.php` privat posar `'backup'=>'', 'cutover'=>['backup_waived'=>true,'frozen'=>true,'writers_stopped'=>true,'expires'=><Unix fix vigent i fins a 24h>]`, release real del desplegament i mateix snapshot verificat. No declarar frozen o writers_stopped si no són veritat. No crear un hash de còpia fictici. L'operació registra BACKUP_WAIVED, no una còpia o restauració provada; sense còpia, un error posterior al COMMIT no té restauració global garantida. No activar cap flag. Si el run anterior té zero aplicades, no està armat, no està en escriptura i està aturat, iniciar run nou després de canviar config/codi; preservar estat i manifests. Càlcul de volum, preview, permís i confirmació, primer lot real, conciliació, només després automatització. SIF posterior a conciliació WEB. Altres modes i totes les proves originals, pins, journal i fiscalitat continuen obligatoris.

## 31/12/2026 · INITIAL_MEMBER_SOURCE_CHANGED al primer lot PROD

El compilador PAY DEV (`sif-dev-transfer-cron.php`) fixa i verifica `@@session.time_zone='+00:00'` abans de segellar factures i membres; l'executor PROD no ho feia i els TIMESTAMP podien donar un digest diferent del mateix instant. El nou motor selecciona UTC només quan el manifest INITIAL_DOCUMENTS **verificat** conté `dev_transfer_manifest`. Aplica UTC a les connexions dedicades abans de llegir qualsevol font o calcular el baseline; una connexió reutilitzada recupera el rellotge inicial en la ruta directa original. El pla de lot incorpora DOC_CLOCK_UTC_V1 i el rebut document_clock=UTC; cap digest o manifest canvia, cap fallback per acceptar discrepàncies. Si un membre realment difereix, bloqueig idèntic i log privat MIGRATION_MEMBER_SOURCE_CHANGED amb el SHA del manifest, offset, limit i clock, sense dades personals. El control de còpia opcional, tall, autorització i journal roman igual. No tocar zona global, altra connexió o nom de factures.

FTP **només** `htdocs/private/migration/produccio/engine.php`. Si el run actual està aturat, 0 aplicades i cap escriptura incerta, conservar estat/manifests, actualitzar release de la configuració efectiva i run nou; recalcular volum i previsualitzar. Si un run ja té COMMIT, cal conciliació de versió. No regenerar manifests basant-se només en aquest canvi. Provat PHP 8.3 WASM, 27 parse, regressions, fixture PDO del protocol UTC/LEGACY i digest complet d'un valor canviat: PASS. MySQL real i causa exacta de la matrícula pendents fins revalidació; cap DML, cron, flag ni permís.

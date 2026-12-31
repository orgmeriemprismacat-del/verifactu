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

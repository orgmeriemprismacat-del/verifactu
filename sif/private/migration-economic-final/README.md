# Executor complementari de cobraments històrics i reconstrucció WEB/SIF

[DEC-MIG-ECONOMIC-EXECUTION-2027-01-01-01](../../../00-control/01-governanca/DEC-MIG-ECONOMIC-EXECUTION-2027-01-01-01.md). **Preparació en main, NO GO operatiu.** No es canvien INITIAL_DOCUMENTS, els set plans, el migrador existent, els flags, GESTIO, les dades ni l'esquema. No s'engega cap aplicació. El cron nou és autònom.

## Preparació residual paginada després del traspàs DEV
El mestre reutilitza economic-prepare i els lots PREVIEW/APPLY/VERIFY actuals. Configurar un **nou run** al prepare.local.php, conservant queue_run i queue_report_sha256 del cens existent verificat; afegir legacy_scope=RESIDUAL i dev_export_sha256 amb el SHA residual_exclusion_sha256 del VERIFY de grafs complet. No executar un cron autònom simultàniament amb el mestre.

La preparació comprova informe immutable VERIFY, run, manifest i recompte; exclou tots els originals ocupats a DEV inclosos els retinguts, els orfes amb pertinença a GESTIO o WEB i les operacions natives des del 30/10/2026. Recorre GESTIO per pàgines de 250 (fins a 2.500 per tick dins pressupost), prepara només candidats sota evidència canònica i segella els lots en ticks separats amb deduplicació global. Una discrepància de cens bloqueja la preparació. No modifica la BD.

Opcionalment, evidence_index_sha256 pot vincular proves originals revisades dels propietaris PRICE, CHANGE, BEFORE_PAYMENT, FUND_PARTITION, OPERATION_LINK i TEMPORAL_RESTORE. No admet un CHARGE/REFUND inferit ni un export bancari en aquesta ruta: continua la ruta de proves monetàries existent fora de RESIDUAL. Els casos sense prova, dependències documentals o propietaris acreditats queden HOLD. Scope_complete=false i NO_GO no permeten inferir que WEB/SIF complet estigui conciliat. Executar els lots segellats només sota els controls i autoritzacions existents, i després els crons de normalització PACK i auditoria final del mestre.

## Fase actual: QUEUE, només fitxers, DEV i PROD

Prerequisit: cron existent `private/migration-economics/cron.php` finalitzat (`report.json.status=FINISHED`). Deixa el cens com està i atura aquell cron. Crear via FTP `htdocs/private/migration-economic-final/` (0700), i pujar:
- `cron.php`
- `batch.php`
- `settlement.php`
- `owners.php`
- `executor.php`
- `private-files.php`
- `schema.php`
- `economic-final.local.example.php` **com** `economic-final.local.php` (0600).

No pujar `tests/` al servidor ni substituir les dependències del migrador actual. Config PROD de la plantilla:
```php
return [
    'operation'=>'QUEUE',
    'environment'=>'production',
    'run'=>'economic-final-prod-20270101-01',
    'census_run'=>'economics-prod-20270101-01',
    'review_batch_sha256'=>'',
    'preview_sha256'=>'',
];
```
DEV: `environment=development`, `run=economic-final-dev-20270101-01`, `census_run=economics-dev-20270101-01` (si el cens DEV té un altre nom, usar el seu run FINISHED). Conservar capçalera i guard CLI del fitxer. Cron **`htdocs/private/migration-economic-final/cron.php`**, PHP CLI habitual, sense arguments, una execució per entorn; aturar quan FINISHED. QUEUE no obre connexions MySQL, no carrega secrets ni executors canònics. Llegeix els informes privats del cens, classifica per ordre/referència original, tracta separadament les comandes compartides, negatives i documents sense cobertura, i crea pàgines privades de 250 grups. No dedueix pagaments reals a partir d'import, data o forma de pagament.

Sortida: `htdocs/private/migration-economic-final-data/<run>/report.json`. Enviar els dos informes DEV/PROD. `review_pages` i `rebuild_matrix` són noms SHA256 dels fitxers privats dins el mateix directori. No compartir originals ni dades de tercers. Es pot repetir QUEUE; pàgines idèntiques conserven el mateix nom immutable. Si es produís un error abans de publicar l'índex, pàgines orfes no són decisions ni aprovacions.

## Rutes implementades per a una futura fase revisada

- CHARGE i REFUND: el propietari de pagaments existent registra únicament moviments històrics confirmats a `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, provenance, claims de referència, auditories i journal; no factura nova, enviament AEAT, PDF, correu, Redsys, nova reserva d'ordre, ni devolució al banc. Assignacions exactes per factura/línia/inscripció, límit acumulat, comprovació de roots anteriors canònics i de la propietat de cada línia; dates/imports idèntics sobre mateixa factura es revisen. En REFUND, document rectificatiu i lot original real, beneficiari i consum exacte. Rebuts amb lots transferits/especialistes, compensacions, o pagaments no canònics van al propietari original. Els saldos acreditats continuen diferits.
- MATCH_REDSYS: un original Redsys **ja revisat i autenticitat comprovada pel responsable**, amb número d'ordre real, IDPAG, data i import, pot convertir-se en CHARGE quan un únic GESTIO.factures (incloent el padding), una única línia i un únic membre coincideixen exactament. Sense fraccions, repartiments o comandes compartides inferits. El flux CHARGE explícit admet diverses parts originals i cobraments parcials provats, inclosa capacitat acumulada.
- PRICE: emissor canònic de snapshots de promoció o afiliació USOC amb termes originals (no pressupost inventat ni finançament USOC). Famílies CURS/PACK/GRUP exactes.
- CHANGE: escriptor documental existent amb origen/target/cancel·lació verificats, prou diferent del canvi econòmic natiu. No inventa traspàs de fons ni despeses.
- BRIDGE: relació documental WEB `fact_rels` quan la prova original acredita família, tipus i mètode exactes. El writer deixa `SYNC_STATE=PENDING`, mai un ACK inventat. Només s'admeten els tipus delimitats FACTURA/RECTIFICATIVA d'aquesta ruta; altres variants són revisió del propietari.
- BEFORE_PAYMENT: revalida el flag immutable amb la família i totes les relacions exactes, absència de claims competidors; usa `InvoiceBeforePaymentCoverageRepository::claim`. Si ja existeix el conjunt exacte, no fa res; una cobertura parcial es bloqueja.

La matriu de 33 taules distingeix aquestes rutes dels propietaris natius. Els roots directes nous tenen ja línia i document, per tant no s'afegeixen links/slices paral·lels ni un resultat UC090 fictici. Per les taules nativament derivades, el codi conserva la necessitat de l'evidència real; no és un executor universal de qualsevol projecció. Identitats de Moodle: DDL `uc106_campus_enrollment_binding` obsoleta (NO APLICAR), mapping automàtic `USUARI`/username. Les altres cinc taules absents tenen els fitxers originals d'esquema amb Git blob SHA, restriccions i ordre; el cron no executa DDL, triggers ni backfill. L'esquema USOC és encara candidat. En particular no es creen quotes, consentiments, identitats, operacions, ACK, concessions documentals ni saldos sense originals. La resta de decisions manuals, exclusions, REGAL i normalització final PACK es mantenen.

## PREVIEW / APPLY / VERIFY (PROD, futura autorització separada)

**No usar ara.** QUEUE és l'única modalitat d'aquesta intervenció a executar. El programari de futur usa la configuració privada existent del motor de producció, pins GESTIO / WEB / factures, LEGACY clock, release i snapshot. Exigeix els set plans immutables i el seu informe final **estable dues passades**, exactes SHA; els índexs de fingerprint impedeixen repetir originals/refs prèviament planificats. Exigeix còpia verificable, files/config i rollback intranet, finestra congelada (writers aturats), prova de restauració i caducitat, sense excepció de backup. No toca cap dels fitxers previs. Els locks es prenen pels mateixos noms que el productor. El lot es limita a 100 proves i un únic destí (WEB o SIF); les devolucions han de ser d'arrels prèviament compromeses. Les comprovacions també vinculen empremtes de codi i release. Si una sola feina falla abans del commit, es desfà tota la transacció destí. Això no substitueix verificació del hosting/MySQL, comptabilitat, ni aprovació humana dels originals.

Al directori privat `private` de `private/migration/produccio/config.php`, guardar cada original i JSON de prova revisat amb nom SHA256 exacte (sense extensió, 0600), no exportar-los a Git. Les proves usen el contracte existent `migration-economics/README.md`. A més de CHARGE/REFUND/PRICE, admeten:
- `artifact_kind=REDSYS_SETTLEMENT`, `decision={kind:MATCH_REDSYS,method:REDSYS,ref,date,idpag,amount}`.
- `artifact_kind=COURSE_CHANGE_ORIGINAL`, `decision={kind:CHANGE,ref,origin,target,fee_hint?}`. ID dels dos membres; fee_hint només booleà documentat.
- `artifact_kind=ORIGINAL_DOCUMENT_BRIDGE`, `decision={kind:BRIDGE,invoice,family,document,method}`.
- `artifact_kind=ORIGINAL_BEFORE_PAYMENT`, `decision={kind:BEFORE_PAYMENT,invoice}`.

El segell de lot (JSON, també com a fitxer SHA256 en el mateix directori) conté exactament:
```json
{
  "format":"PRISMA_HISTORICAL_ECONOMIC_BATCH_V1",
  "environment":"production",
  "snapshot":"<SHA256 del snapshot PROD actual>",
  "prior_plans":["<SHA256 pla 1>","<pla 2>","<pla 3>","<pla 4>","<pla 5>","<pla 6>","<pla 7>"],
  "audit_report":"<SHA256 informe final estable>",
  "reviewed_proofs":["<SHA256 prova 1>"]
}
```
Els placeholders **no** són valors vàlids. El rellotge del motor conserva LEGACY perquè els orígens WEB directes tenen aquest contracte. La fase posterior requereix revalidació del rellotge real; no traslladar UUID DEV a PROD.

PREVIEW: nou run privat, `operation=PREVIEW`, hash de lot a `review_batch_sha256`, `preview_sha256=''`. Comprova totes les feines amb els escriptors canònics en mode false, tanca les tres transaccions amb rollback. Report de previsualització per hash, sense permís automàtic. APPLY: **només amb autorització específica posterior**, mateix run/lot, `preview_sha256` exacte que s'ha revisat, `operation=APPLY`; expira als 30 minuts, verifica de nou identitats, evidència i resultats abans de cridar cap writer, conserva la mateixa empremta fiscal. No es canvia cap feature flag. El comitè de migració decideix quan s'aplica; aquest commit no ho autoritza.

VERIFY: mateix run i hash de PREVIEW, `operation=VERIFY`, dins la mateixa finestra congelada i còpia verificada. Només SELECT i verificacions canòniques (rollback de totes les transaccions). Comprova el journal, cos exacte, factura, import/mètode/referència, assignacions, línies, participants i provenance. Pot informar NOT_COMMITTED/REVIEW_REQUIRED; si s'interromp el cron després del commit, no repetir APPLY a cegues. VERIFY no reintenta ni repara dades. Un job ja inscrit al journal bloqueja el nou APPLY i cal ús de VERIFY, no reescriptura.

## Validació

Proves pures de contracte PHP i lint, i processament offline del cens real tancat PROD (64.674 originals, 64.640 indicis, 64.638 grups; 34 sense indici, 2 ordres compartides). El cron de cua usa pàgines en memòria; en la prova offline el pic va quedar per sota de 128 MiB. No s'han obert bases de dades DEV/PROD ni executat PREVIEW/APPLY/VERIFY contra MySQL. La validació funcional real dels escriptors, autenticació dels extractes i els casos especialistes continuen pendents. NO GO fins aprovació explícita.


## Reconstrucció específica integrada (DEC-MIG-REBUILD-SPECIALISTS-2027-01-01-01)

Mateix executor, panell i cron mestre. No hi ha cap cron nou. No s'ha
executat cap rutina contra DEV/PROD. Les 33 taules no són 33 backfills.
La matriu de QUEUE diferencia executors i propietaris especialistes; un
recompte zero o un report FINISHED no és una autorització ni una conclusió
global. Quan hi hagi el fitxer original `private-owner-candidates.json`
del cens, QUEUE inclou pàgines privades amb els candidats BEFORE_PAYMENT
i FUND_PARTITION, hash del cens, hash de bindings i requisit explícit de
prova original; no crea decisions revisades. Fer servir un run QUEUE nou
per obtenir aquesta fotografia: no repetir un run anterior.

Les tres rutes següents comparteixen els controls PREVIEW/APPLY/VERIFY
descrits més amunt (PROD, set plans, auditoria, còpia restaurable, finestra
congelada, pins, codi i preview exacte). **Un sol original revisat per lot
especialista**, per evitar solapaments de capacitat entre decisions. Qualsevol
divergència o registre parcial bloqueja el lot sencer.

| Rutes | Decisions i abast inicial |
|---|---|
| `FUND_PARTITION` | `artifact_kind=REDSYS_SETTLEMENT` o `BANK_SETTLEMENT`; `decision={kind:FUND_PARTITION,payment,method,ref,idpag,amount,date,bindings_sha256}`. UUID i rebut existent real confirmat MIGRATION, assignacions originals íntegres, roots sense fiscalitat, reserva ni consum, IDPAG i claims exactes; partició única pel solver canònic. Escriu només link o slices append-only, amb identitat lògica nativa i identificador tècnic derivat de la prova. No toca cap moviment ni crea un cobrament. Sense les taules/vistes natives verificades, queda en revisió. No és una ruta per atribuir un pagament natiu, un root consumit, una devolució o una compensació. |
| `OPERATION_LINK` | `artifact_kind=ORIGINAL_OPERATION_LINE_LINK`; `decision={kind:OPERATION_LINK,operation,commercial_line,invoice,line,student,amount}`. UUID comercial real, UUID línia real, ID llegat factura, ordre de línia i ID matrícula. Només una línia comercial i una fiscal positiva, document històric acreditat, operació que ja apunta al mateix document, família i import exactes; usa `OperationLineInvoiceLinkRepository::link`. Sense operació original no s'inventa. |
| `TEMPORAL_RESTORE` | `artifact_kind=ORIGINAL_WEB_PROMOTION_SNAPSHOT`; `decision={kind:TEMPORAL_RESTORE,student,stacked}`. L'original ha de ser JSON privat revisat amb `format=PRISMA_ORIGINAL_WEB_PROMOTION_SNAPSHOT_V1`, `environment=production`, `temporal` i `stacked` (null si temporal sola). Els objectes contenen exactament les columnes de les taules natives inclòs CREATED_AT original (rellotge LEGACY). S'ha d'acreditar que són les fotos originals realment persistides i, per la parella, que el codi ja fou reclamat en l'alta original. No usar DEV ni regenerar el fingerprint des de tarifes actuals. Els verificadors natius validen identitat, finestra, imports i fingerprints. Només INSERT de les fotos absents; una parella parcial o diferent bloqueja. No actualitza inscripcions, catàleg ni cupons. |

Els noms anteriors de camps són el contracte, no valors reals ni exemples
d'aprovació. Les claus de les fotos són a les constants TEMPORAL/STACK del
nou fitxer. Preservar cada original real en el vault privat amb el seu hash.
No exportar comprovants, UUIDs o dades personals al panell ni a Git.

### Continuació i recuperació

- Penjar `reconstruction.php`, `batch.php`, `owners.php`, `executor.php`,
  `schema.php`, `cron.php` a `htdocs/private/migration-economic-final/`;
  `runtime.php` a `htdocs/private/migration-economics/`.
  El cron inclou els nous fitxers i el preview fixa també les dependències
  natives (repositori de links, solver, política monetària i de snapshots).
  Si alguna dependència ja existent falta, penjar-ne els blobs del mateix
  commit; no modificar fitxers/configuració durant un run.
- Els fitxers del panell són `catalog.php`, `panel.php`, `tasks.php`,
  `workflow.php` de `private/migration-master/`. No substituir
  `public/migracio.php` per aquesta addenda si ja està instal·lat l'anterior.
  Manté el cron mestre únic. No modificar manifests, checkpoints o permisos.
- Si un APPLY econòmic tingué resultat incert, **no reenviar APPLY**.
  El panell permet només el VERIFY del mateix run amb la confirmació
  `CONTRASTAR economic-verify <run>`, mantenint els hashes originals i
  configurant operation=VERIFY. Si VERIFY no acredita tots els registres,
  queda UNCERTAIN i no permet altres feines. S'ha de conciliar l'estat amb
  el propietari; no editar l'estat de la cua. El procés no renova còpia,
  permisos ni finestra congelada.
- El canvi de codi altera els hashes de PREVIEW de l'executor econòmic.
  **No desplegar damunt d'un run amb preview aprovat, APPLY pendent de
  VERIFY o resultat incert.** Conciliar amb la versió exacta abans; preservar
  la còpia i l'informe antics. No canviar hashes ni repetir cap lot.

### Pendents reals

No es crea una fila de UC090, USOC, group quote, refund, consentiment,
shared ownership, fiscal identity, native summary o ACK perquè una taula
estigui buida. La resta de propietaris natius que requereixen procés original
signat, aprovació comercial, documents originals o escriptura de negoci
incompatible amb el backfill es mantenen en revisió. No s'ha alterat el
gate de cap servei natiu ni el circuit d'emissió. Credit_balance diferit;
identitat campus obsoleta; DDL no aplicat. Una ruta d'execució implementada
no acredita la disponibilitat de l'evidència. Casos imports divergents,
multireceptor, partició no única o relació parcial bloquegen i requereixen
el propietari específic.

Proves: contracte de reconstrucció amb originals sintètics/solver,
replays parcials i hashes, contracte preexistent i regressió del panell.
PHP 8.3 WASM, adaptació de PHP_SAPI exclusivament a memòria del test;
no MySQL, cap execució d'escriptor real ni deploy. PENDENT VALIDACIÓ
FISCAL per a l'aplicació, i verificació funcional a hosting/DEV/PROD.

## Preparar els lots des de QUEUE (PROD, prioritat A)

Nou propietari de només lectura `prepare-cron.php`; no cal tornar a executar
`economics` o `economic-queue`. Només crea fitxers privats segellats, sense
escritures a BD, canvi de flags ni permís d'aplicació. No és una auditoria
global ni una autorització de tall. La prioritat és el saldo observat
d'inscripcions actives (`0`, `1`, `M`) a GESTIO/WEB; això no prova cap rebut.

1. Pujar `prepare-cron.php` i `prepare.php`; copiar la plantilla
   `prepare.local.example.php` a `prepare.local.php` privat (0600).
   Indicar run nou, `queue_run` existent i SHA256 dels **bytes** del seu
   `migration-economic-final-data/{queue_run}/report.json`. El fitxer i
   l'artefacte segellat i cens original s'han de conservar.
2. Deixar `evidence_index_sha256=''` si no hi ha cap comprovant real revisat.
   El procés prepara pàgines de peticions de prova amb prioritats, no
   les aprova ni inventa rebuts. Un cens anterior amb corpus revisat i
   configuració exacta utilitzable es reutilitza sense executar el cens.
   Si hi ha originals revisats, escriure un índex privat amb format:
   ```json
   {
     "format": "PRISMA_ECONOMIC_PREPARE_INPUT_V1",
     "environment": "production",
     "reviewed_proofs": [],
     "redsys_exports": []
   }
   ```
   Les llistes contenen hashes SHA-256 de fitxers privats del vault del
   motor; cada prova individual segueix el contracte de propietari de dalt.
   Per importar conjuntament una exportació Redsys, conservar els bytes
   originals sota el seu SHA i, només després de revisió humana, generar
   un JSON amb format `PRISMA_REVIEWED_REDSYS_EXPORT_V1`, environment
   production, reviewed=true, reviewer real, reviewed_at en format
   YYYY-MM-DD HH:MM:SS, original_artifact = SHA original i receipts amb
   ref numèrica, date (mateix format), amount decimal exacte i idpag
   opcional. **No** és una consulta automàtica al banc; el responsable
   acredita que el fitxer original correspon als rebuts confirmats.
   No construir aquest JSON des de PAGAMENT o factures. Màxim 5.000
   rebuts per exportació revisada i 20.000 entrades d'intake per run.
3. Encarregar al panell `economic-prepare`, confirmació
   `PREPARAR economic-prepare <run>`. Un sol cron mestre; no executar
   simultàniament un propietari independent. El run reprendrà els seus
   fitxers privats; una configuració o prova nova exigeix un run nou.
4. Si hi ha lots segellables, el panell mostra hash, run determinista i
   prioritat. Configurar el propietari existent per `economic-preview`
   (`operation=PREVIEW`, aquest run, `review_batch_sha256` exacte,
   `preview_sha256=''`, `census_run` existent). Mantenir les còpies,
   permisos i dependències de la ruta canònica. Els lots es componen de
   màxim 50 proves, sense combinar destins/tipus ni conflictes d'identitat.
   Els especialistes són un sol cas al lot i el PREVIEW verifica la
   cobertura material i els bloquejos. No repetir cap APPLY ni convertir
   un PREVIEW en una autorització. APPLY i VERIFY són processos separats.
5. Resultat `REVIEW_REQUIRED` sense lots: no hi ha prova executable
   acreditada. Consultar fitxers privats del run en
   `migration-economic-prepare-data/{run}/` (no publicar rebuts/IDPAGs).
   Els set manifests han d'estar segellats abans del lot de receipts,
   PRICE, CHANGE o BRIDGE. Les altres vies conserven les seves portes.
   Amb el cens PROD aportat (64.674 originals, zero proves revisades)
   no es pot prometre cap CHARGE/REFUND sense font autèntica. La preparació
   no fa aparèixer les proves ni substitueix DDL o propietaris natius
   pendents. No es creen dades a partir de l'absència d'una taula.

El nou compilador i el panell no canvien el codi del propietari PACK ni
el fingerprint de l'executor econòmic preexistent. Proves de contracte
PHP WASM i regressions, no MySQL PROD/DEV ni desplegament. NO GO.

### Traspàs incremental DEV → PROD i reconstrucció residual (01/01/2027)

Criteri explícit `DEV_FIRST_INVOICE_SIGN_V1`: no és verificació bancària.
No s'importa una BD DEV, ni els seus UUID, secrets, proves QA o registres fiscals.
Primer aprofitar els grafs històrics DEV; només després, els originals residuals
amb signe positiu (CHARGE) o negatiu (REFUND). Factura prèvia sense pagament
acreditat a DEV, duplicat/ordre compartida, part no atribuïble, saldo/credit,
documents no migrats i titularitat ambigua queden retinguts. No dividir plans.
La data del moviment DEV es conserva; en residual la data de pagament original,
o la data de factura si manca (marcada en l'artefacte). En residual s'usa MANUAL amb clau interna `LEGACY-INVOICE-ID`, mai un
DS_ORDER o referència bancària inventats. En DEV es conserva la referència
REDSYS/TRANSFERENCIA existent quan és inequívoca i verificable; altrament
MANUAL amb la forma i referència original en la prova privada.
El writer canònic crea pagament, assignació i fons, sense emissió, numeració,
bank call, QR, PDF, correu ni AEAT. No crea ORIGIN sintètic.
Es transfereix el subconjunt DEV de grafs de pagament complet atribuïble a un
original històric, amb arrels directes exactes o membre únic. Els grafs
compartits/parcials, natius/QA, transferències, crèdits i repartiments antics
continuen amb els propietaris especialistes. Els 33 objectius no equivalen a
33 files migrades. No es declara completitud global.

**DEV**: copiar `dev-export.local.example.php` a `dev-export.local.php`,
permisos 0600. En PAY DEV executar només el cron CLI
`private/migration-economic-final/dev-export-cron.php` cada minut fins
`FINISHED` (també és propietari fix del catàleg mestre; no habilitar el
formulari DEV de lectura). El report és
`private/migration-economic-dev-export-data/{run}/report.json`. Dues passades
estables, 0 escriptures. Copiar per FTP **només** el fitxer que es diu el SHA
del camp `artifact` al vault privat PROD indicat per
`private/migration/produccio/config.php['private']`, permisos 0600.
No copiar state ni directori DEV complet.

**PROD**: conservar el run/cens QUEUE finalitzat i el seu SHA real de
`report.json`. Crear un nou run a `prepare.local.php`, afegir
`'legacy_scope'=>'DEV'` i `'dev_export_sha256'=>'SHA_ARTIFACT_DEV'`, mantenir
`evidence_index_sha256` buit i la configuració/CA real. Des del mateix panell,
`PREPARAR economic-prepare RUN`. El cron mestre fa ticks de lectura i
segella lots amb prioritat actives amb pendent, actives, resta. Cada lot
disposa del hash i run en «Lots econòmics preparats». Aplicar només després
de PREVIEW, còpia real i permís existent, després VERIFY, tal com indica el
procediment anterior. No iniciar un segon propietari simultani.

Quan els lots DEV aplicables estiguin verificats, nou run de preparació amb
`legacy_scope=RESIDUAL` i el mateix SHA exportat. Les factures amb graf DEV
(incloses les retingudes) mai entren a RESIDUAL. Les assignacions PROD completes
s'ometen; les parcials/conflictives queden explicitades. Les devolucions sense
arrel prèvia es reprenen amb **un nou run de preparació** després de les
càrregues de CHARGE. No reusar run ni esborrar journal. Cal tornar a preparar
si s'aplica un pla documental addicional. El SHA dels manifests necessaris
i els propietaris d'origen són obligatoris. El criteri de signe és una
reconstrucció comptable històrica, pendent de validació fiscal; no autoritza GO.

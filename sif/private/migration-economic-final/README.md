# Executor complementari de cobraments històrics i reconstrucció WEB/SIF

[DEC-MIG-ECONOMIC-EXECUTION-2027-01-01-01](../../../00-control/01-governanca/DEC-MIG-ECONOMIC-EXECUTION-2027-01-01-01.md). **Preparació en main, NO GO operatiu.** No es canvien INITIAL_DOCUMENTS, els set plans, el migrador existent, els flags, GESTIO, les dades ni l'esquema. No s'engega cap aplicació. El cron nou és autònom.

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

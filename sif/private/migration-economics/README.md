# Migració econòmica i reconstrucció WEB/SIF (preflight independent)
 
[DEC-MIG-ECONOMIC-RECONSTRUCTION-2027-01-01-01](../../../00-control/01-governanca/DEC-MIG-ECONOMIC-RECONSTRUCTION-2027-01-01-01.md). **NO GO, cap aplicació autoritzada.** Preparació sobre els lectors i propietaris existents, sense modificar INITIAL_WEB, INITIAL_DOCUMENTS, journals, els set plans, config, flags, DDL, cobraments, factures o dades. No és un vuitè pla.

## Què programa

1. Cens de GESTIO.factures per PK fixa acotada al màxim inicial i en pàgines de 250. Contrasta claim històric, número/total/E_FACT i presència d'assignacions. Les dates, números de comanda i mètodes són **indicis**, no acreditació de pagament. GESTIO.cobraments i dates_cobraments corresponen a tutors/liquidacions, no són rebuts d'alumnes.
2. Conciliació inversa dels pagaments existents: imports confirmats, assignacions, moviments root i documents, i assignacions òrfenes. No es declara conciliació per línia ni per saldo global només perquè quadrin imports.
3. Amb evidència original revisada: prepara decisions CHARGE/REFUND i PRICE amb la forma de l'escriptor existent. Contrast exacte GESTIO/WEB i propietat WEB a PROD; relacions i línies fiscals, destinataris, capacitats acumulades del lot, referències normalitzades/reutilitzades, intents/notificacions/claims Redsys, pagaments existents, reserves i consum de fons per devolució. Per prudència, els cobraments de documents amb assignació prèvia i devolucions de lots transferits/especialistes queden per revisió del propietari; no es dedueixen capacitats ni s'imputa cap import per prorrata. USOC afiliació no equival a finançament. PRICE exigeix contracte original, imports, catàleg, promoció/afiliació i identitat del PACK/GRUP.
4. Si hi ha rebuts existents confirmats amb tots els roots físics sense atribució, absència de vincles/slices/consum/altres assignacions i document històric no rectificat, intenta el solver canònic HistoricalReceiptExactPartition. Només una solució exacta i única es proposa; cap vincle físic es modifica. La ruta especialista conserva les seves validacions i autoritzacions.
5. Prepara candidats de cobertura de factura abans del cobrament només amb flag immutable, claim original, membres exactes, relacions INSCRIPCIO/ORIGIN i absència de claims incompatibles; ni data de factura ni data de cobrament dedueixen cobertura. Les famílies parcials o ambigües no s'autoemplenen.
6. Matriu tancada 11 WEB + 22 SIF, recompte actual, ruta propietària i prova requerida. Candidats per PRICE, cobertura abans del pagament i partició fiscal dels fons quan és demostrable. Projeccions natives de resum NO aplicables a documents només HISTORICAL. Les altres reconstruccions requereixen graf i originals (quotes, consentiments, canvis, contracte USOC, decisions UC090, identitats, operacions, etc.). No es creen resultats o consentiments sintètics. El seu executor específic s'ha de validar/implementar segons l'evidència real; la matriu no és una implementació dels 33 escriptors.
7. Si es lliura evidència revisada a PROD, exigeix els set plans i l'informe final estable de dues passades identificat per SHA256. Llegeix els índexs de fingerprint canònics, verifica hashes, cadena i absència de solapament; rebutja claus/refs ja seleccionades i consulta el journal viu. La verificació no resol troballes prèvies ni autoritza l'aplicació, i no bloqueja escriptors concurrents.

No crea/recalcula/esborra credit_balance. La compensació amb saldos i qualsevol acreditació de saldo queden diferides. Es mantenen decisions de promocions/tramits/errors, REGAL i normalització final PACK.

## FTP (DEV primer; només quan hi hagi capacitat de lectura)

Crear `htdocs/private/migration-economics/` fora de public, 0700. Pujar únicament:

- `cron.php`
- `economic.php`
- `runtime.php`
- `projection.php`
- `economics.local.example.php` com `economics.local.php` (0600, no inclou secrets).

DEV:
```php
return [
    'run'=>'economics-dev-20270101-01',
    'environment'=>'development',
    'passes'=>1,
    'budget_seconds'=>10,
    'max_steps'=>24,
    'ca'=>[],
    'audit_report_sha256'=>'',
    'review_sha256'=>'',
];
```
Conservar capçalera PHP i guard CLI de la plantilla. PROD: `run='economics-prod-20270101-01'`, `environment='production'`; resta igual. Fer servir CA existent si cal. Reutilitza pins, mapes, configuracions de lectura i classes runtime de la versió ja desplegada (private/migration-coverage, private/migration/lots, config, src). No reemplaçar dependències actives ni desplegar la resta del repositori mentre s'executen lots.

Cron: **htdocs/private/migration-economics/cron.php**, PHP CLI, sense arguments, cada minut; seleccionar el mateix executable PHP CLI dels crons existents. No HTTP. Cron independent; cada tick tanca transaccions READ ONLY, manté checkpoint privat i un lock de fitxer propi. Les consultes, connexions i metadades poden consumir més que el pressupost de 10 s; no llançar massivament alhora amb la migració. No és un snapshot global. Aturar cron quan FINISHED; nou run per reobservar després de la migració. Si canvien el codi, schema, mapa o pins, no editar checkpoint, iniciar nou run.

Sortides a `htdocs/private/migration-economics-data/<run>/`:
- `report.json`: informe agregat, enviar quan FINISHED/ERROR; inclou fins a quin ID s'ha observat i els errors.
- `private-receipt-review.json`: indicis de GESTIO i incoherències de moviments/assignacions (privat).
- `private-owner-candidates.json`: candidats en embolcall deliberadament no executable i rebutjos, privat; no traslladar DEV UUID a PROD.
- `reconstruction-plan.json`: 33 taules amb recompte, propietari i evidència requerida.
- `state.json`: intern privat, no editar ni compartir.
- Si ERROR, enviar també `htdocs/private/migration-economics-data/boot-report.json`.

## Evidència revisada (segona fase, no durant els crons actius)

Crear un **nou run** separat. En el seu directori privat 0700, `reviews.json` (0600) és una llista JSON de màxim 250 SHA256 de documents de revisió; guardar cadascun com `proofs/<sha256>` i l'original real (extracte bancari/Redsys o termes originals) com `originals/<sha256>`. Tots els fitxers 0600. Sense exportar o versionar originals personals. Configurar `review_sha256` amb el SHA256 exacte dels bytes de reviews.json, i a PROD `audit_report_sha256` amb el SHA256 exacte del report final a la ruta del run de final-sif-audit.local.php (7 plans). Si encara hi ha deriva/pla incomplet, no fer aquesta fase. La revisió humana ha d'acreditar recepció/retorn, referència, data, import, mètode, família i repartiment. El codi verifica hashes i consistència, no autentica automàticament l'entitat bancària.

Cada document de revisió té `format: PRISMA_REVIEWED_HISTORIC_EVIDENCE_V1`, `reviewed: true`, `reviewer`, `reviewed_at` (YYYY-MM-DD HH:MM:SS), `original_artifact` (SHA256), `artifact_kind` (REDSYS_SETTLEMENT, BANK_SETTLEMENT o COMMERCIAL_ORIGINAL_TERMS) i `decision`:
- CHARGE: kind, method (REDSYS/TRANSFERENCIA), ref (referència real), date, idpag, amount decimal string, parts (invoice [ID GESTIO], line [ordinal fiscal], student [ID inscripció], amount decimal string). No UUID inventat, ni data/import deduïts d'una factura.
- REFUND: mateix, més origin, original, rectifier, beneficiary, funds (UUID moviment existent a aquest mateix entorn => cèntims sencers). Sense saldo acreditat.
- PRICE: kind, idpag, type (CURS/PACK/GRUP), total decimal, pack (ID si PACK), payer (ID si GRUP), members (student, base, discount; affine: affiliate ID o promoció: promotion ID, code, kind, mode, pct opcional). Original revisat, no catàleg actual com a prova històrica.

Cap fitxer de sortida és el reviewed.jsonl/review-info.json aprovat d'un pla documental. Sense export automàtic. Per passar als propietaris originals cal congelar/revalidar les fonts, donors, documents i membres, contrastar totes les troballes, tornar a validar l'event i les seves empremtes de GESTIO/WEB/SIF, resoldre els casos especialistes i obtenir una decisió específica per a la coordinació complementària. No s'ha implementat cap aplicador de reconstruccions genèriques; els escriptors econòmic i PRICE originals es reutilitzen en el futur.

## Proves i estat

Contracte pur PHP amb diners exactes, evidencia, propietat, deduplicació, límits, devolució, PRICE, cobertura abans de pagament i abast. Contracte estàtic de lectura. PHP lint. Sense connexions reals a MySQL, prova d'integració hosting, càrrega a DEV/PROD ni validació fiscal. No simular moviments ni certificar migració. **PENDENT VALIDACIÓ FISCAL**. Cap canvi funcional d'INTRANET.

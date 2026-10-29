# Migració: lliurament d'estructura per BD — 29/10/2026

**ANTECEDENT — SUPERAT com a via d'aplicació pel [procediment consolidat08](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).** La instrucció06 va prioritzar després els quatre SQL autònoms; l'auditoria n'ha descartat l'ús operatiu, especialment al SIF pels guards/ledger. Aquest document conserva el tall anterior dels paquets ZIP i els seus límits.

Aquest tall respon a la prioritat expressa de la responsable: **primer els
fitxers dels canvis d'estructura**, abans de continuar les transformacions de
dades. Reutilitza el treball de #1410. La qualificació anterior de paquet global
complet era incorrecta; aquest document no l'acredita ni la reitera.

Font de l'encàrrec i límits:
[EXEC-MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29-05](../../00-control/01-governanca/EXEC-MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29-05.md).
Implementat en candidata, sense merge ni execució al hosting. Els deltes són
respecte dels dumps aportats; el servidor pot haver canviat després del snapshot.

## Fitxers lliurats i diferències

Arrel del lliurament:
[`scripts/migration/structure-2026-10-29/`](../../scripts/migration/structure-2026-10-29/README.md).
Cada BD té SQL concrets, diagnòstic SELECT-only, manifest amb SHA/origen i guia.
Els ZIP generats conserven aquestes rutes i les dependències operatives necessàries.

| BD | Estructura inicial del dump | Delta obligatori identificat | Fase opcional o límit |
| --- | --- | --- | --- |
| [WEB](../../scripts/migration/structure-2026-10-29/web_dev/README.md) | 68 taules | 21 taules; 9 columnes noves; DNI mínim30; índexs, CHECK, 2 FK i 8 triggers. CHECK singleton IDPAG separat. Final89 taules. | Model de `subscriptors` sense DDL canònic i callbacks legacy pendents de contracte/cutover. No inventar taula. |
| [GESTIO](../../scripts/migration/structure-2026-10-29/gestio_dev/README.md) | 14 taules físiques, inclosa una antiga fora del circuit | Només `estat`: MyISAM→InnoDB; preservació de totes les dades i metadades. | Staging `legacy_facts_rels_snapshot` UC011 opcional, sense aplicació automàtica. `gestio.intranet` exclosa, sense esborrar-la. |
| [INTRA](../../scripts/migration/structure-2026-10-29/intra_dev/README.md) | 17 taules | 5 CHECK en 4 taules; una columna nullable i un índex a `notificacions`. Final17 taules. | 10 taules UC130 candidates, separades: amb elles27. Requereixen revisió owner/DBA. |
| [SIF](../../scripts/migration/structure-2026-10-29/sif_dev/README.md) | 95 taules; 58 migracions al ledger | Inventari dels 88 fitxers canònics pendents, amb tots els canvis estructurals identificats per fitxer. | 59 fonts additives; 16 fragments DDL dels29 en revisió; 13 casos sense fragment separable. **Aplicació SIF bloquejada.** |

Els nombres de taules descriuen estructura física, no nombre de taules actives
del circuit ni cobertura de dades. No es torna a generar tota l'estructura des
de zero i no es modifiquen SQL històrics.

### WEB: camps i objectes

SQL separats: `01_new_tables_SOURCE_ONLY.sql`,
`02_existing_table_columns_SOURCE_ONLY.sql`,
`03_immutable_triggers_SOURCE_ONLY.sql`, `04_uc091_index_SOURCE_ONLY.sql` i
`05_idpag_singleton_check_SOURCE_ONLY.sql`.

- `inscripcions`: `USOC_PAYMENT_MODEL`, `TIPUS_DOCUMENT`,
  `PAIS_EMISSOR_DOCUMENT`; ampliar `DNI` només si és inferior a30, preservant
  col·lació, default i comentari. Una amplada superior existent es conserva.
- `descomptes`: `USOC_PAYMENT_MODEL`, `USOC_COURSE_YEAR`, `USOC_CONTRACT_REF`,
  `USOC_APPROVAL_REF`, `USOC_APPROVED_BY` i índex de tarifa finançada.
- `web_sif_integration_outbox`: `SOURCE_SNAPSHOT_JSON` i CHECK JSON.
- `descomptes_grup`: índex de cerca de trams UC091.
- `idpag_sequence`: CHECK `ID=1`; no inicialitzar files, recalcular el comptador
  ni reservar IDPAG en aquesta fase.

Les21 taules afegides inclouen227 columnes,52 índexs,44 CHECK i2 FK. El manifest
conté les definicions físiques exactes: tipus, nul·labilitat, defaults,
col·lacions, índexs, restriccions i triggers. La font inicial de la seqüència
IDPAG ja està present; el seu INSERT de highwater queda fora del lliurament
estructural. UC106 obsoleta està classificada, no s'aplica com a taula pendent.

### GESTIO: evitar canvis ja efectuats

`01_estat_engine_SOURCE_ONLY.sql` conté només `ALTER TABLE estat ENGINE=InnoDB`.
No falten columnes de les fonts del circuit respecte del dump de destí.
Ja hi són `estat.DNI VARCHAR(20)`, `SITUACIO VARCHAR(400)`, `observacions TEXT`,
`factures.import DECIMAL(12,2)`, tres índexs de factures i les PK originals
d'`info_pack`, `reptes_enquestes` i `informe_tutor`. No duplicar-los.

El runner exigeix contracte físic exacte i compara recompte/empremta de totes
les files, índexs, comentaris i AUTO_INCREMENT abans/després. Dates històriques
amb zeros exigeixen revisió explícita de preservació; no es normalitzen.

### INTRA: restriccions i versió d'origen

`01_core_delta_SOURCE_ONLY.sql` incorpora els CHECK
`chk_intra_apartat_permission`, `chk_intra_permission`,
`chk_intra_sif_action_status`, `chk_intra_notif_severity`,
`chk_intra_notif_action`, més `notificacions.ORIGEN_UPDATED_AT DATETIME(6) NULL`
i `idx_intra_notif_source_version(ORIGEN_SISTEMA,ORIGEN_UPDATED_AT)`.
El consumidor `NotificacionsService` ja necessita el camp. Les files antigues
el mantenen NULL; no es fabriquen timestamps ni es generen notificacions.

El nou preflight SELECT-only comprova també que les dades existents compleixen
els cinc CHECK abans d'executar DDL. Els deu CREATE de UC130 queden en un altre
fitxer i fora del pla predeterminat. No es poblen rols, permisos o usuaris.

### SIF: inventari complet, aplicació encara pendent

[`STRUCTURE.md`](../../scripts/migration/structure-2026-10-29/sif_dev/STRUCTURE.md)
detalla per ordre els88 fitxers, les taules, les columnes absents al dump,
índexs, FK i CHECK. El manifest conserva també línies i SHA de les operacions
no separables, substitució de triggers i SQL dinàmic; no els dona per resolts.
Inclou el canvi de capacitat NIF/CIF mínim30 i els8 CHECK del dashboard existent.

Les59 fonts són les assajades en el tall anterior sobre una reconstrucció
d'estructura buida:161 taules finals,2.125 columnes,207 FK,119 CHECK. És evidència
DDL parcial anterior, **no una nova migració completa ni una prova del destí amb
totes les dades existents**. El cas UUID necessita el guard de col·lació canònic.

No s'inclou una ordre d'aplicació SIF: el runner general actual executa tots
els pendents i després seeds. Abans de passar a aplicació cal integrar una fase
estructural seleccionada, sense seeds, dins del mecanisme canònic de ledger,
resoldre els29 casos i assajar aquella ruta. Executar SQL per fora i escriure
després el ledger manualment continua prohibit. Aquesta part no es presenta
com acabada o executable en bloc.

## Ordre de preparació i aplicació controlada posterior

1. Guardar els ZIP fora del DocumentRoot i verificar `RELEASE_MANIFEST.json`
   amb `verify_release.py`. Conservar dumps/plans privats fora de Git.
2. En un clon descartable `migration_lab_*`, reconstruir només l'estructura
   del dump corresponent. No importar el dump a una BD real per fer l'assaig.
3. Executar el diagnòstic SELECT-only de la BD i revisar servidor/col·lació,
   estructura física i dades incompatibles. `TABLE_ROWS` és estimació, no recompte
   auditat. Un nom de taula o columna existent no prova compatibilitat.
4. Per WEB/GESTIO/INTRA generar el pla privat amb l'executor indicat al README.
   Amb qualsevol `REVIEW`, conservar l'evidència i aturar-se; no sobreescriure.
5. Assajar el pla revisat amb escriptors aturats i còpia de seguretat. El DDL
   fa commit implícit: no prometre rollback transaccional. Separar GESTIO motor,
   WEB34 operacions i CHECK IDPAG, INTRA5 operacions i opcionals.
6. Repetir diagnòstic/postflight i generar un pla nou; el replay compatible
   ha d'aplicar zero operacions. Les dades anteriors han de romandre iguals.
7. Mantenir SIF en revisió fins completar la seva ruta canònica estructural.
   No executar el migrador general o els fragments d'aquest paquet com a drecera.
8. Només després preparar una aplicació DEV separadament autoritzada. Aquest
   encàrrec continua prohibint SQL a les quatre DEV i producció. La migració de
   dades i la validació funcional al hosting són fases posteriors diferents.

## Proves executades i abast

MySQL8.4.13 aïllat amb `network=none`, únicament `migration_lab_*`. Les proves
noves reconstrueixen el DDL real dels dumps i afegeixen files **sintètiques**
per comprovar preservació incremental; no són una importació de dades privades.

- WEB:202 DDL originals,68→89 taules;34 operacions i CHECK IDPAG; replay0;
  DNI64 preservat; objecte divergent rebutjat abans del primer DDL.
- GESTIO:42 DDL,14 taules; conversió de motor, fila/empremta/comentaris/counter
  preservats; replay0.
- INTRA:52 DDL,17 taules; dades invàlides bloquejades al preflight;5 operacions
  bàsiques/replay0;10 taules opcionals/replay0; notificació existent preservada.
- Suites existents:30 tests d'esquema/extracció/handoff,10 del motor GESTIO i8
  de regressió IDPAG aprovats. La suite IDPAG verifica també la importació del
  lock compartit; el seu CLI de dades no entra al ZIP estructural.
- SIF:5 tests offline nous i comprovació reproduïble dels exports; no s'ha
  executat una nova fase completa SIF ni s'ha alterat el ledger.

Evidències agregades al costat de cada paquet i al
[manifest de verificació](../05-proves-i-evidencies/migracions-4bd-2026-10-29/estructura-per-bd.json).
Els PASS acrediten aquests casos executats. No acrediten absència de tots els
errors, cobertura de tots els consumidors, migració de dades completa o hosting.

## Dependències de dades preservades

UC011/#870 manté importació/conciliació material de factures. Els seus pendents
de rectificatives, data_pagament, aliases i proves originals no es resolen
creant taules. UC090 requereix contractes i regles aprovades; crear la seva
estructura no aprova descomptes, saldos, cobraments o devolucions.
Els [ERD Mermaid existents](MIGRACIO-MODELS-ERD-2026-10-29.md) expliquen el
repartiment de models; el delta executable es descriu en els manifests SQL.

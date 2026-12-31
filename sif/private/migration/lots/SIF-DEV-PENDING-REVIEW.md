# Diagnòstic independent dels registres SIF DEV pendents (31/12/2026)

Seguiment tècnic de [DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01](../../../../00-control/01-governanca/DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01.md). **No és un nou pla ni autorització de migració.** Meriem demana avançar en allò no cobert per l'altre xat, que executa la càrrega activa a PROD. No canviar el run actiu, els seus manifests o la configuració, no tocar PHP a PROD.

## Punt de partida

Informe real `sif-registres-20261231-01`, 31/12/2026 13:36 UTC, hash del manifest `8c733a7e9d79fdb25c5f41ef101ed9b50662924dc886af52e4125b426bd86d81`:

| Cohort de factures | Registres |
|---|---:|
| Candidates INVOICE del pla coordinat | 51.270 |
| TRANSFER_LINK_EXTRA | 12.723 |
| TRANSFER_RECTIFICATION_REVIEW | 291 |
| TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW | 43 |
| TRANSFER_ORIGINAL_DIFFERS | 22 |
| LEGACY_INVOICE | 2 |
| EXCLUDED_NATIVE_OR_TEST | 37 |
| Total factures | 64.388 |

A més, 51.270 entrades `TRANSFER_BRIDGE_REVIEW` corresponen a ponts WEB, no a noves factures. No inferir per què fallen a partir del recompte. El pla coordinat actual conté exclusivament F1 (51.270 INVOICE, zero ponts, zero rectificatives o moviments). Les 15.920 transaccions excloses i 15.012 moviments de fons en revisió són un perímetre econòmic separat, no s'aproven amb el diagnòstic de relacions.

## FTP i execució

**Únic fitxer nou, només PAY DEV**: `sif/private/migration/lots/sif-dev-pending-review-cron.php` → `htdocs/private/migration/lots/sif-dev-pending-review-cron.php`. NO pujar-lo a PAY PROD mentre la càrrega estigui activa (la versió del panell inclou els fitxers d'aquesta carpeta). No cal modificar `analysis.local.php` si `sif_transfer_run` encara és `sif-registres-20261231-01`. El diagnòstic reutilitza el manifest segellat i comprova les empremtes de pàgina i pins de connexió originals; només consulta en mode lectura en UTC els IDs marcats DEV_INVOICE o DEV_BRIDGE. No repeteix el cens GESTIO/WEB ni recompila cap entrada. Els registres natius/QA continuen exclosos.

Executar aquest cron CLI, sense arguments, repetir fins a FINISHED. Pressupost de treball de fins a 12 s per tick (suau: completa la pàgina) i cursor independent. Resultat agregat privat:
`htdocs/private/migration-data/sif-dev-pending-review/report.json`. Compartir únicament aquest fitxer. Si hi ha error, conservar el cursor i el manifest. La font no és congelada; la diagnosi observa l'estat actual de DEV/GESTIO, no altera les empremtes del pla original.

Cada cohort separa `records` (cada entrada compta una vegada), `reasons` (diverses causes poden coexistir), `combinations` (combinacions excloents que sumen la cohort). Distingeix visibilitat no zero, DS_ORDER, referència de línia i família; tipus de document o mètode buit i ponts duplicats; camp fiscal extra exacte; camps originals discrepants; predecessor, mode, motiu i detalls de rectificació. Si el motiu ja no es reprodueix, exigeix nova revisió: no és una aprovació. Una fila eliminada des de l'informe continua comptada en la cohort original, amb causa específica. El tancament reconcilia totes les exclusions amb els totals segellats. Sense DNI, imports, IDs de matrícula o factura ni secrets al report; cap DML ni canvi de flags.

## Següent fase, condicionada a l'informe

Primer recuperar relacions representables que no necessiten nova inferència fiscal. Les diferències materials o les referències de pagament no es corregeixen a cegues. Utilitzar els IDs originals GESTIO i cobertura/journal de PROD; **no** reemissió, no duplicats ni substitució del pla actiu. Els ponts són treballs independents i han d'apuntar als UUID de PROD, no als de DEV. Pendents els imports i pagaments reals, les rectificatives amb predecessor vàlid, i el traspàs incremental dels casos qualificats en un nou pla. No certificar completesa abans de la conciliació; la manca de PDF no és motiu d'exclusió.

Proves locals PHP 8.3 WASM: 27 contractes nous (desglossament, selecció, camps originals, conciliació, exclusions i absència de dades crues); 57 SIF DEV, 27 coordinació, regressions PROD PASS. Parse dels nous PHP PASS; SAPI CLI adaptada només a còpies virtuals de proves. No s'ha executat MySQL ni el cron al hosting. Cap nova decisió fiscal.

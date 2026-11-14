# DEC-SIF-FACTURA-PROJECCIONS-2026-11-14-01 — Metadades i data de cobrament de la factura

**Data:** 14/11/2026  
**Origen:** aprovació expressa de la responsable («aplica») després de dues consultes de `sif_dev` i revisió de `main`.  
**Estat decisió:** ACORDADA per al canvi tècnic de persistència.  
**Estat lliurament:** IMPLEMENTAT en branca dependent de PR #1761. Proves PHP/MySQL8/E2E i desplegament pendents; **NO-GO per fusió directa i per executació de backfill real sense verificació**.  
**Pendent validació fiscal:** casos de cobrament mixt, pagaments sense prestació determinada i tractament de dates de factures rectificatives.

## Motiu i evidències

La migració `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql` crea `EMISSOR_NIF`, `EMISSOR_NOM`, `DESCRIPCIO_OPERACIO`, `SIF_CODE`, `SIF_VERSION`, `PRODUCTOR_NIF` i `GENERATED_TIMEZONE`, però `InvoiceRepository::insertInvoice()` no els persistia. `insertFiscalRecord()` també ometia les quatre metadades redundants del registre. Les nou factures REDSYS `A2026/002925`–`A2026/002933` de PAY-DEV tenen les columnes nul·les però snapshots ALTA complets. També tenen `ESTAT_COBRAMENT=PAID`, una assignació de cobrament confirmat cadascuna i `DATA_PAGAMENT=NULL`: el total de les nou factures és 515 EUR. Les factures `MIGRACIO` són un circuit independent i no es reescriuen automàticament.

La data `DATA_OPERACIO` es tracta en PR #1761 segons `DEC-SIF-DATA-OPERACIO-2026-11-13-01`. **No és la data de pagament** i aquesta PR no substitueix ni duplica la solució de la #1761.

## Regla aprovable i límits

1. **Nova ALTA:** `FiscalSnapshotFactory` i `RecordFactory` generen el snapshot/registre fiscal oficial abans de qualsevol `INSERT`. `FiscalInvoiceMetadata::fromFrozenRecord()` compara la identitat d'emissor, productor, identificador i versió amb l'ALTA. Rebutja qualsevol contradicció; no consulta dades fiscals actualitzades en el moment d'escriure.
2. **Persistència atòmica:** amb el mateix `createInvoiceGraph()`, `factura` rep `EMISSOR_NIF`, `EMISSOR_NOM`, `DESCRIPCIO_OPERACIO` (exactament el valor `aeat.record.DescripcionOperacion`), `SIF_CODE`, `SIF_VERSION`, `PRODUCTOR_NIF`, `GENERATED_TIMEZONE`. `factura_registres` rep les quatre columnes de metadades que tenia buides. No es regenera el `PAYLOAD_JSON`, hash, registre ni cua.
3. **Fus horari:** `GENERATED_TIMEZONE` és una projecció textual `Europe/Madrid (+01:00)` o `Europe/Madrid (+02:00)`, segons el desfasament **del registre generat**. El timestamp exacte segueix sent `aeat.record.FechaHoraHusoGenRegistro`; mai s'interpreta amb el desfasament del dia de consulta.
4. **`DATA_PAGAMENT`:** es reserva per a **la primera liquidació íntegra sustentada per cobraments monetaris confirmats**, `PAID/OVERPAID` i net de `CHARGE - REFUND` igual o superior al `TOTAL > 0`. Es pren `MAX(DATA_MOVIMENT)` dels `CHARGE` confirmats, sota els mateixos bloquejos de factura i transacció de `PaymentRepository`. Una fracció parcial no l'omple. La compensació de crèdit `COMPENSATION` no es considera `CHARGE`; si la factura només es liquida amb compensació o moviment mixt insuficient en efectiu, `DATA_PAGAMENT` resta nul·la i els moviments queden al ledger. Un cop escrita, no es perd/reescriu per devolucions/reintents posteriors. El ledger continua sent la font de veritat completa.
5. **Històric i rectificacions:** no copiar la data d'operació del cobrament ni inventar dates de servei, ni deduir el pagament de `DATA_EMISSIO`, `CREATED_AT` del callback o `DATE_SENT` AEAT. Les factures `MIGRACIO` i els registres no-ALTA es mantenen intactes.
6. **Reconciliació puntual:** el CLI `sif/scripts/reconcile-invoice-projections.php` és per defecte `DRY_RUN`; obliga a indicar 1–30 números de factura. Per aplicar, només `development`, **base física `SELECT DATABASE() = 'sif_dev'`**, sense transaccions actives, flag efímer `SIF_PROJECTION_REPAIR_DEV_APPROVED=1` i `--ack-projection-only`. Abans del `UPDATE`, verifica factura, ALTA immutable, hash recalculat i absència de contradiccions. Escriu exclusivament les columnes de projecció buides, sota bloquejos i transacció per factura, verifica que `HASH_FACT`, `HASH_FACT_ANT` i `PAYLOAD_JSON` no han canviat, i reverteix si no es pot garantir. No altera AEAT, PDF, import o seqüència.
7. **No execució automàtica:** cap DDL nou per a aquestes columnes, cap reemissió, cap execució de la reconciliació ni habilitació de flags en aquest commit. Les dades del servidor són prova de diagnòstic, **no** evidència que una escriptura real haja tingut èxit.

## Proves obligatòries abans de fusió i deploy

```sh
php -l sif/src/Aeat/FiscalInvoiceMetadata.php
php -l sif/src/Repository/InvoiceRepository.php
php -l sif/src/Repository/PaymentRepository.php
php -l sif/scripts/reconcile-invoice-projections.php
php -l sif/tests/run-invoice-fiscal-metadata-projection-no-db.php
php sif/tests/run-uc023-operation-date-and-family-no-db.php
php sif/tests/run-invoice-fiscal-metadata-projection-no-db.php
```

A MySQL8 descartable: emissió amb snapshot hivern/estiu, REDSYS íntegre, fracció parcial, 2+ `CHARGE`, reintents `DS_ORDER`, compensació mixta/total, `REFUND`, `OVERPAID`, factura prèvia i rectificativa, registre ALTA amb hash immutable i relació amb PDF/AEAT. A `sif_dev`: primer SQL de lectura `2026_11_14_invoice_projection_reconciliation_readonly.sql`; després CLI dry-run exclusivament; verificar permisos/triggers/auditoria i prova de rollback abans de l'execució assistida sobre les nou factures. No fer backfill sense aquesta acceptació.

## Referències i estats

- Dependència: PR #1761 (data fiscal d'operació, DRAFT/NO-GO).
- Fitxers nous: `sif/src/Aeat/FiscalInvoiceMetadata.php`, prova no-DB, CLI de reconciliació i SQL de diagnosi.
- Fitxers modificats: `InvoiceRepository.php`, `PaymentRepository.php`, test UC-023 i CI.
- Estat: **DOCUMENTAT** en branca; **IMPLEMENTAT** en branca; **PROVAT** pendent d'execució efectiva; **VERIFICAT** en MySQL real no; **DESPLEGAT** no.

## Revisió de la fusió a main (14/11/2026)

**Petició condicionada de la responsable:** «revisa, si està tot okay integra amb el main».
La PR #1761 ja estava fusionada a main quan s'ha revisat #1766. La branca #1766 s'ha reconstruït sobre el SHA vigent de main conservant els canvis recents al registre de decisions i al test UC-023; GitHub informa `mergeable=true` i comparació `ahead=1, behind=0`. S'han revisat 10 fitxers i 40 columnes / 40 valors / 37 binds a `factura`; cap canvi en hash, XML, preus, imports, numeració, AEAT ni Redsys.

**Proves positives acotades:** PHP 8.4.24 ha passat `php -l` del blob exacte `FiscalInvoiceMetadata.php` (`21877270e5ce910449e41c0635aa9249d6cdab83`), i 7 comprovacions aïllades de metadades, valors d'emissor, versió i horaris (+01/+02); 13 comprovacions estructurals estàtiques de la primera implementació. S'ha corregit el bloqueig de l'eina de reconciliació afegint comprovació de `SELECT DATABASE() = 'sif_dev'` en qualsevol escriptura.

**Límit de verificació:** els workflows de GitHub Actions del nou commit consten com a `failure` però el job inspeccionat no presenta cap pas executat ni logs disponibles. Això **no és un PASS** de les suites i tampoc una prova de fallada del codi. No s'han executat MySQL8, el test PHP complet del repositori, Redsys/PDF/AEAT ni cap reconciliació sobre `sif_dev`. L'accés local disponible no inclou MySQL ni les fonts completes executables del repositori. Cap d'aquests resultats no s'ha inventat.

**Autorització d'abast:** en coherència amb la integració de #1761 per provar selectivament a PAY-DEV, es pot fusionar el codi a `main` exclusivament com a candidat de validació, per la sol·licitud expressa d'integració després de revisar i resoldre conflictes. **NO-GO per desplegament o backfill fins a verificació real.** Cap `--apply`, flag, cobrament de prova, enviament AEAT ni migració executats en aquest pas. L'estat final de merge és el retorn verificable de GitHub, no aquest text.

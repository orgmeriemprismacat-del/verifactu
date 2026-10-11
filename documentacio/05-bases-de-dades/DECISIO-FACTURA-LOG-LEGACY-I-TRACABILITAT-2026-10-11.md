# Decisió provisional `factura_log` / `session_log` / `reg_pagament` (11/10/2026)

**Estat: CONDICIONADA A INVENTARI D'ORIGEN. No DROP, no importació automàtica.** La documentació històrica menciona aquestes taules a una BD fiscal parcial. Els quatre dumps de desenvolupament aportats (`sif_dev`, `intra_dev`, `web_dev`, `gestio_dev`) **no les contenen**. Això només acredita absència al DDL exportat; no prova que no existeixin en una còpia anterior o en producció.

## Què podem decidir avui

1. El SIF NO necessita crear una nova `factura_log` **per defecte**: ja té `sif_audit_event` (traça transversal, autor/acció/resultat), `operational_event` (fet de negoci), `factura_registres` i `factura_registre_control` (registre fiscal), `payment_action_event` (pagaments) i `errors_verifactu` + `sif_incident_action` (incidències). **No són equivalents automàtics 1:1** de la taula antiga.
2. L'històric no pot importar-se com si fossin **nous registres VERI*FACTU** ni com a factures emeses avui. La migració de factures antigues de `HistoricalInvoiceMigrationService` utilitza l'estat `HISTORICAL`, `NO_VERIFACTU` i deixa evidència d'importació. Això no acredita migració de `factura_log`.
3. `session_log` pot contenir accessos/sessions i s'ha d'avaluar amb política de seguretat/retenció separada de facturació. `reg_pagament` pot representar intents o rebuts antics: no crear un segon `payment_transaction` si el cobrament real ja hi consta.
4. Si el log antic forma part de la prova documental, conservar-lo **en origen/custòdia llegat amb accés restringit** fins a tenir mapping validat, checksum del fitxer font i reconciliació de recomptes. Una línia de log no equival a una factura ni a un moviment bancari.

## Matriu d'equivalències (hipòtesi, no mapping de columnes)

| Tipus d'esdeveniment a identificar en el log antic | Possible destí o tractament | Condició necessària |
|---|---|---|
| Emissió de factura històrica | `sif_audit_event` amb etiqueta **IMPORT**, no simulació de l'acció original | Factura històrica reconciliada per identitat fiscal, import i número; origen i timestamp conservats en evidència |
| Canvi operatiu anterior a VeriFactu | `operational_event` o conservar llegat | Subjecte, acció, causa, actor, data i integritat documentats, sense sobreescriure dades fiscals |
| Intent / resposta tècnica AEAT anterior al SIF actual | Custòdia, no reintroduir a `factura_registres` | Confirmació de naturalesa fiscal exacta; no fabricar hash chain de documents antics |
| Login, caducitat o tancament de sessió | Arxiu de seguretat/històric | Base legal de retenció i accés; no importar a l'auditoria d'emissió |
| Rebut, callback o intent de pagament antic | Reconciliació amb `payment_transaction` i `payment_action_event` | Prova de moviment real, import, referència passarel·la/banc i anti-duplicació |
| Canvi de dades fiscals anterior a l'emissió | Històric legacy o `billing_profile_history` només si mapping fiable | Factura original immutable; no modificar snapshot emès retrospectivament |
| Event desconegut, columnes incompletes | **Custòdia històrica**, sense import semàntic | Etiqueta `UNMAPPED`, no descartar fila |

## Pas de comprovació SQL (només lectura)

La consulta [`2026_10_11_factures_multinscripcions_factura_log_readonly.sql`](diagnostics/2026_10_11_factures_multinscripcions_factura_log_readonly.sql) comença cercant els noms a `information_schema.TABLES` dins de **totes les BDs accessibles amb l'usuari SQL**. Després compara ponts i agregats de `web_dev`, `gestio_dev` i `sif_dev` sense mostrar dades personals.

Si es detecta la taula històrica, obtenir `SHOW CREATE TABLE nom_bd.factura_log;`, `SHOW INDEX FROM nom_bd.factura_log;` i **només recomptes agrupats per tipus/estat**, sense publicar dades personals o sessions; conservar prova de procedència. L'accés a una altra instància MySQL pot requerir export separat, no un JOIN entre servidors.

### Criteri per poder donar el punt 3 per tancat

- [ ] Identificar l'origen físic (servidor/BD/tall) i l'esquema real de `factura_log`/logs relacionats, o deixar **constància documentada d'absència** després de revisar els backups autoritzats.
- [ ] Construir mapping **columna a columna**, tipologia d'esdeveniments, actor, timestamps, factura UUID/legacy, referències de cobrament, retenció i privacitat.
- [ ] Provar que la importació no crea nous registres AEAT, no incrementa numèrica fiscal, no duplica factures ni moviments de diners.
- [ ] Reconciliar nombre de files origen/destí, errors, descartats justificats i checksum de la font.
- [ ] Garantir idempotència del reprocessament de la migració i rollback controlat.
- [ ] Obtenir aprovació funcional/fiscal i evidència PRE abans de marcar `MIGRAT` o `LLEGAT_CUSTODIAT`.

**Decisió provisional:** mantenir la compatibilitat històrica en custòdia, no recrear una taula sense consumidor demostrat. **Cap dada antiga s'ha migrat ni auditat fila a fila en aquesta fase.**

# Conciliació offline de quatre BD DEV

Aquests scripts SELECT de només lectura generen CSV per comparar notificacions, factures i inscripcions de sif_dev, intra_dev, web_dev i gestio_dev. No són migracions ni actualitzen cap taula.

1. Revisar els SELECT de cada fitxer `*_readonly.sql` abans d'executar-los a phpMyAdmin de l'entorn DEV corresponent.
2. Exportar les vuit consultes amb els noms esperats pel diccionari `NAMES` de `reconcile_4bd.py`, en CSV UTF-8 amb capçaleres i separador coma.
3. Executar localment `python3 -m unittest test_reconcile_4bd.py` dins d'aquest directori.
4. Executar `python3 reconcile_4bd.py /ruta/als/csv --output /ruta/fora/repositori/resultat.json`.

Els CSV poden contenir identificadors personals o econòmics: no els pugeu a GitHub ni al webroot. El resultat genera comptatges agregats i hashes. Un informe de conciliació estructural satisfactori no certifica els permisos, l'E2E, la fiscalitat ni la migració històrica.

L'inventari de relacions de #597 queda pendent de migració perquè el contingut recuperat no s'ha pogut validar com a CSV original. No inventar ni reconstruir automàticament les dades d'aquest inventari.

---
# Conciliació de les quatre BD DEV de PrisMa

Tall d'estructures: 11/10/2026. Aquest paquet no modifica cap BD ni fa connexions de xarxa.

## Obtenció de CSV des de phpMyAdmin

En aquesta carpeta hi ha quatre SQL **només SELECT**, un per a cada BD: `sif_dev_readonly.sql`, `intra_dev_readonly.sql`, `web_dev_readonly.sql`, `gestio_dev_readonly.sql`.

Executa cada SELECT al phpMyAdmin de la **BD corresponent**; cada consulta etiquetada `DESAR COM:` genera un CSV amb capçalera. Guarda els vuit fitxers amb aquests noms exactes:

- `sif_incidents.csv`, `sif_factura.csv`, `sif_fact_rels.csv`
- `intra_notificacions.csv`, `intra_notificacions_usuaris.csv`
- `web_fact_rels.csv`, `web_inscripcions.csv`
- `gestio_factures.csv`

No cal que els quatre servidors MySQL estiguin connectats. No cal exportar noms, DNI, NIF, adreces ni correus. **No pugis aquests CSV de dades a GitHub ni a repositoris públics.**

## Execució a l'ordinador local

```bash
python reconcile_4bd.py carpeta_amb_csv --output conciliacio_4bd.json
python -m unittest -v test_reconcile_4bd.py
```

El resultat JSON conté mètriques agregades i hashes dels fitxers font, no llistes individuals. Si falta un CSV o columnes esperades, la comprovació falla tancada (`INCOMPLETE_INPUT`, exit code 2). Una anomalia estructural no implica automàticament una factura fiscal errònia.

## Evidències i límits

Les proves locals amb dades sintètiques han passat: quatre casos Python (grup multi-inscripció, estat desactualitzat/orfe, absència CSV i duplicació/grup contradictori). L'estructura dels quatre dumps s'ha validat: 187 taules, 141 FK, cap columna requerida absent. El PHP del pla WEB s'ha provat localment (cinc casos principals i tipus fiscals exclosos).

**Sense verificació de les dades reals:** els dumps aportats són essencialment DDL, no CSV de dades per a la reconciliació. `factura_log` no hi consta. Les proves d'HMAC, MySQL DEV, autorització real, revocació de rol i migració històrica continuen pendents. No exposar credencials a repositoris, no fer imports ni canvis fiscals des d'aquest paquet.

## Consolidació 13/10/2026 — límit vigent

Les quatre proves offline són del contracte històric INCIDENT:<ID>. El feed candidat vigent és sync_page amb UUID com a origen: no qualificar-lo amb aquests comptatges sense adaptar el mapping (#819). Els dos inventaris rebuts contenen capçaleres de text processat i es conserven com a .source597.txt a historic/, no com a CSV operatius. Recuperació dels originals pendent.

## 16/10/2026 — Revalidació UC-053 del tipus de document (NO-GO)

**Tall:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. Contracte vigent: `sif/src/Service/WebInvoiceRelationWriter.php`, `WebInvoiceRelationProjectionPlan.php`, `WebSifInvoiceBridgePlanner.php` i `documentacio/05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md`. El pont WEB utilitza **`INVOICE`** per a F1/F2 i **`RECTIFICATIVA`** per a R1/R3/R4. L'etiqueta `RECTIFICATION` del diagnòstic anterior queda **SUPERADA PER** aquest contracte canònic només per al camp `TIPUS_DOCUMENT`; no s'alteren registres històrics ni el contracte fiscal.

- **Defecte reproduït abans del canvi:** un CSV sintètic amb SIF `TIPUS_FACTURA=R1` i WEB `TIPUS_DOCUMENT=RECTIFICATIVA` retornava `invoice.web_type_conflict=1` incorrectament.
- **Adaptació:** `reconcile_4bd.py` reconeix `RECTIFICATIVA`; `test_reconcile_4bd.py` afegeix dues regressions (R1 canònica sense conflicte i etiqueta antiga `RECTIFICATION` marcada per revisió). Les quatre proves prèvies es mantenen.
- **Abast:** comparació local de CSV amb només lectura; sense cap SQL nou, emissió, cobrament, edició fiscal, reparació de `web.fact_rels`, accés HTTP o dada real. Un `ok_for_structural_reconciliation=true` només valida la presència/formació d'entrades, **no** absència de discrepàncies: cal inspeccionar els comptadors.
- **Límit específic de rectificatives:** `invoice.web_pair_not_in_sif_rels` és una comparació de parells directa que no reconstrueix `factura_rectificacio` → document original. Per tant, aquesta mètrica no demostra per si sola que un pont d'una rectificativa sigui incorrecte; cal exportar/revalidar la cadena real abans de classificar o reparar. El resultat tampoc no comprova imports per inscripció, receptor fiscal, estats de cobrament ni autorització d'accés per alumne.
- **Dependències sense duplicació:** [#918](https://github.com/orgmeriemprismacat-del/verifactu/pull/918) (UC-053, inspector offline propi), [#926](https://github.com/orgmeriemprismacat-del/verifactu/pull/926) (UC-082, identitat de lot), [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946) (UC-047, projecció postcommit), [#916](https://github.com/orgmeriemprismacat-del/verifactu/pull/916) (UC-025a) i [#883](https://github.com/orgmeriemprismacat-del/verifactu/pull/883) (correcció de vigència: el dump del 13/10 és poblat; la sincronització de noves operacions és separada). El writer de [#838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838) **ja està fusionat a main**; flags i proves d'entorn continuen sense acreditació per aquest diagnòstic.
- **Verificació local sobre bytes exactes de main:** els blobs originals de les fonts Python són `b10c307e7e7c1f021633d5d61e77b384fbfcc6cc` i `ad05b7d300b14d56e031de5c8ae38f9f86dee242`; quatre tests originals PASS; la regressió R1 amb contracte actual FAIL abans del canvi, i sis tests PASS + `py_compile` PASS després, amb Python 3.13.5. NO EXECUTAT: MySQL, PHP/HTTP del cas complet, Redsys, permisos reals, concurrència, reconciliació de dades del 13/10, PRE/PROD i E2E.
- **Estat UC-053:** eina read-only corregida, però UC-053 **PARCIAL / NO-GO**. No és autorització per resoldre automàticament divergències ni per desplegar.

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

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

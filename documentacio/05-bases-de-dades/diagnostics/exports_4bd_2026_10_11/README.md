# Conciliació offline de quatre BD DEV

Aquests scripts SELECT de només lectura generen CSV per comparar notificacions, factures i inscripcions de sif_dev, intra_dev, web_dev i gestio_dev. No són migracions ni actualitzen cap taula.

1. Revisar els SELECT de cada fitxer `*_readonly.sql` abans d'executar-los a phpMyAdmin de l'entorn DEV corresponent.
2. Exportar les vuit consultes amb els noms esperats pel diccionari `NAMES` de `reconcile_4bd.py`, en CSV UTF-8 amb capçaleres i separador coma.
3. Executar localment `python3 -m unittest test_reconcile_4bd.py` dins d'aquest directori.
4. Executar `python3 reconcile_4bd.py /ruta/als/csv --output /ruta/fora/repositori/resultat.json`.

Els CSV poden contenir identificadors personals o econòmics: no els pugeu a GitHub ni al webroot. El resultat genera comptatges agregats i hashes. Un informe de conciliació estructural satisfactori no certifica els permisos, l'E2E, la fiscalitat ni la migració històrica.

L'inventari de relacions de #597 queda pendent de migració perquè el contingut recuperat no s'ha pogut validar com a CSV original. No inventar ni reconstruir automàticament les dades d'aquest inventari.

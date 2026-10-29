# EXEC-MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29-05

**Estat:** ACORDADA per instrucció expressa de la responsable el 29/10/2026.
**Font:** «comencem per estructura i me dones els fitxers per cada BD que falti
canviar estructura, afegir taules o camps». Aprovació de la prioritat i el
lliurament, sense autorització d'aplicació al hosting.

## Regla i abast

Primer es lliuren els deltes estructurals concrets per WEB, GESTIO, INTRA i SIF,
contrastats amb els sis dumps aportats, el DDL canònic i els consumidors. Reutilitzar
els SQL, contractes i executors de #1410; separar estructura obligatòria, extensions
opcionals i passos que requereixen revisió. Les transformacions de dades continuen
en una fase posterior independent, amb els límits vigents.

No convertir migracions SIF mixtes (DDL, dades, seeds o operacions no autoritzades)
en una importació massiva ni executar el runner general com si fos només estructura.
El ledger només pot ser gestionat pel mecanisme canònic; un SQL extret per revisió
no és una migració registrada ni una ordre d'aplicació directa. Documentar els
bloquejos i els objectes pendents sense qualificar el paquet global de complet.

**Alternatives descartades:** reconstruir totes les BD de zero, lliurar un únic
SQL sense distingir fases, afegir taules inferides només pel nom o presentar com
a executable una fase SIF que també activaria seeds. No s'aprova cap nou model
comercial/fiscal ni la invenció d'estructura sense contracte.

Es manté l'exclusió de `gestio.intranet` de l'acord 04; no esborra la taula antiga.
UC011/#870 conserva la propietat de les factures i la seva importació. Les proves
només poden usar esquemes descartables `migration_lab_*`, fora de DEV/producció,
sense DROP/TRUNCATE, dades personals versionades o circuits fiscals.

## Traçabilitat i estat

Continuació de #1410, sense merge. Paquets versionats a
`scripts/migration/structure-2026-10-29/`; procediment i informe a
`documentacio/05-bases-de-dades/`. Els lliuraments comprimits són generats fora
del repositori. DOCUMENTAT / IMPLEMENTAT / PROVAT s'acrediten separadament amb
manifestos i resultats; VERIFICAT AL HOSTING i DESPLEGAT continuen NO.

La qualificació anterior de paquet global complet queda corregida pels límits
explícits de l'acord 04 i aquest lliurament estructural. L'històric es conserva.

# Gestió administrativa i factures històriques de desenvolupament

**Decisió d'11/10/2026. L'usuària ja ha creat `gestio_dev`.** El SQL d'aquest directori **no crea la BD**, només les 14 taules escollides. No s'ha executat al servidor.

## Responsabilitat

`gestio_dev` és una base de dades **separada** de `web_dev`, amb:
- `aobservacions`
- `bestretes`
- `calendaris`
- `cobraments` (liquidacions docents, no diners d'alumnes)
- `dates_cobraments`
- `estat` (històric d'estat laboral dels col·laboradors)
- `factures` (**legacy/històrica; no emissió fiscal nova**)
- `informe_tutor`
- `intranet` (taula de l'antiga intranet)
- `mailing_centres`
- `mailing_trobades`
- `mesos`
- `revisio_tutor`
- `suspesos`

No es crea `model_calendaris` (exclosa per no ús), ni `mailing` (és a WEB), ni `fact_rels` (operativa WEB i fiscal SIF), ni la vella `facts_rels` (no necessària per a la nova BD auxiliar **a priori**). `calendari_moduls` ja estava exclosa del greenfield original.

**IMPORTANT:** la `gestio` productiva antiga pot contenir encara `facts_rels`. Aquest SQL no la modifica ni n'autoritza l'esborrat. Abans de retirar-la algun dia, inventariar i migrar els vincles històrics que no estiguin preservats a SIF o a `factures`.

## Arxius

1. [SQL de `gestio_dev` (14 taules)](gestio_dev_admin_historic_candidate_2026-10-11.sql). Només executar si `gestio_dev` **ja existeix i té 0 taules**. Seleccionar la base a phpMyAdmin i guardar còpia de l'estat abans d'importar.
2. [Comprovació només lectura](../diagnostics/2026_10_11_gestio_dev_14_tables_pre_postflight_readonly.sql). Abans de l'import: `total_tables=0`. Després: `total_tables=13`, cap taula imprevista ni absent, InnoDB/UTF8MB4.

**Dependència de codi a adaptar:** `codi-drive/intranet-collaboradors/cobraments/estat-laboral.php` fa `SELECT personal` i `INSERT INTO estat` sobre la mateixa connexió; com que `personal` es manté a WEB i `estat` serà a GESTIO DEV, el formulari requereix dues connexions restringides o una API. No copiar dades personals reals en DEV; substituir SQL interpolat per preparat.

Les definicions de `factures` procedeixen del greenfield modernitzat de WEB, amb import decimal i charset modern, **no d'una còpia byte-a-byte de la BD històrica productiva**. No hi ha cap dada en aquests arxius. Qualsevol migració d'històric requereix conciliació i ETL separat.

## Contracte de facturació

- `gestio_dev.factures`: només lectura/migració històrica; després del cutover, utilitzar un usuari de consulta amb permisos mínims.
- `web_dev.fact_rels`: projecció de la relació operativa d'inscripcions amb els UUID del SIF, amb revisió i correcció auditada.
- `sif_dev.fact_rels`: vincle fiscal canònic en el mateix SIF que `factura`.
- `sif_dev.factura_rectificacio`: connexió de rectificatives amb les factures rectificades; els diners estan en el sistema de moviments de fons SIF, no a WEB.

No activar funcionalitats INTRA de consulta d'històric fins ajustar els readers perquè separin SIF vs dades legacy de `gestio_dev`; l'endpoint `sifFactures.php` és punt de partida per factures SIF. No fer nou codi que escrigui factures fiscals a `gestio_dev`.

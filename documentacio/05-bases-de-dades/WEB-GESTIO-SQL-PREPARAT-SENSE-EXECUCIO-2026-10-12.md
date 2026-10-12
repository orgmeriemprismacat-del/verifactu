# WEB i GESTIO — SQL preparat per a phpMyAdmin després de l'FTP

Data: 12/10/2026. Preparació selectiva de la PR #558 sobre el `main` actual, sense aplicar SQL.

## Inclòs en aquesta integració
- Esquemes candidats: `web_dev` 66 taules, `web_pre` 66 taules i `gestio_dev` 14 taules.
- `gestio_dev.legacy_facts_rels_snapshot` com a staging tècnic **opcional** per a la conciliació històrica UC-011, mai com a font fiscal definitiva.
- SQL de diagnòstics **SELECT** per a WEB i GESTIO, incloent tres `JSON_TABLE` de 66 noms ja corregits.
- Script CLI `scripts/migration/copy_web_production_to_development.php`, sense execució automàtica, que rebutja motors no InnoDB, diferències de tipus/nullable/generades, destinacions amb dades i modes SQL no estrictes.
- Manifest de taules i scripts de validació estàtica.

## Important: què NO fa una fusió a main
**No crea BDs, no crea taules, no modifica configuracions del hosting, no executa ETL i no prova rutes WEB.** No introdueix el servei nou de sincronització `web.fact_rels` ni considera importades les factures històriques. Els fitxers són material de preparació i comprovació, no un desplegament.

## Seqüència posterior per FTPS + phpMyAdmin
1. Pujar WEB/PAY DEV mitjançant el paquet FTP generat des del `main` integrat. Conservar flags WEB informatius OFF, Redsys en sandbox i AEAT en TEST.
2. Seleccionar la base de dades correcta a phpMyAdmin. Executar **primer només** `scripts/migration/2026_10_12_dev_pre_split_quick_preflight_readonly.sql` i els postflights de WEB/GESTIO (si les taules existeixen); guardar resultats.
3. Només si `web_dev` i `gestio_dev` estan verificades **realment buides**, amb backup, permisos i DDL revisat: considerar la importació dels candidats estructurals. Si ja hi ha taules, **aturar-se** i fer una migració diferencial; no repetir un greenfield.
4. No reinicialitzar `sif_dev`, que ja té estructura. Les migracions SIF tenen un circuit propi, diferent dels scripts WEB/GESTIO.
5. Per a dades de prova, preferir fixtures sintètics. **No executar** la còpia de dades reals de producció a DEV sense autorització explícita, privadesa i aïllament de notificacions/pagaments.
6. Amb codi i esquema preparats, executar les proves de navegador, fitxers estàtics, PHP i MySQL, guardant les evidències per decidir el GO de cada pantalla.

## Bloquejos no resolts
- Adaptació efectiva de tots els readers/writers WEB i intranet que consulten `gestio`.
- Emissió fiscal només a SIF, pont `web.fact_rels` amb atribució granular SIF i consistència d'IDPAG i `mailing`.
- UC-011 històrica reconciliada amb emissor, estat, data, import i document original.
- Cinc destinacions transaccionals WEB legacy encara 404 fins al seu adaptador canònic PAY/SIF.

**Estat: CÒDIGO PREPARAT / SQL NO EXECUTAT / PENDENT DE VALIDACIÓ POST-FTP.** No activar PRE/PROD ni fluxos fiscals per aquesta fusió.

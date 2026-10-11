# Instal·lació de desenvolupament — dues BDs WEB / GESTIO

Data: 11/10/2026. Destins: **`web_dev` i `gestio_dev` ja creades** segons la responsable. L'esquema INTRA `intra_dev` i PAY `sif_dev` són independents.

**Estat: SQL estructural candidat, pendent validació de les rutes PHP i MySQL 8.0.40 real. Cap script s'ha executat al hosting.** Els scripts no creen ni esborren BDs ni importen dades.

## Abans de l'importació

1. Obrir phpMyAdmin, seleccionar `web_dev` i confirmar literalment `SELECT DATABASE(), COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='web_dev' AND TABLE_TYPE='BASE TABLE';` amb resultat **0**.
2. Fer el mateix a `gestio_dev` amb `TABLE_SCHEMA='gestio_dev'`: ha de retornar **0**.
3. Si una de les BDs conté taules, **aturar-se** i elaborar una migració específica per l'estat físic (el CREATE original no fa IF NOT EXISTS i pot fallar parcialment).
4. Guardar l'estat/backup i registrar la versió del SQL. **No aplicar** el greenfield anterior de 81 taules a `web_dev`; aquell és un artefacte de compatibilitat i no l'esquema nou.

## Fitxers SQL (noms fixats)

| BD | Fitxer SQL únic | Postflight |
| --- | --- | --- |
| `web_dev` | [66 taules WEB](../../web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql) | [SELECT: 66 taules, mailing, fact_rels i 2 bridges](../../web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql) |
| `gestio_dev` | [13 administratives + factures històriques = 14 taules](../../gestio/database/schema-candidates/gestio_dev_admin_historic_candidate_2026-10-11.sql) | [SELECT: 14 taules, factures, cap fact_rels](../../gestio/database/diagnostics/2026_10_11_gestio_dev_14_tables_pre_postflight_readonly.sql) |

Els dos fitxers duen `USE` fix i **no s'han de concatenar**. Si es fa un import parcial amb error, no tornar a executar la importació completa sobre les taules creades; inventariar noms i DDL.

## Perquè no s'han d'activar encara les aplicacions PHP apuntant a les BDs noves

1. INTRA encara té lectors/escriptors de `factures` antiga. El query SIF UC-007 ja existeix (`sifFactures.php`, `SifInternalApiClient.php`) però pot estar desactivat per `SIF_UC007_QUERY_ENABLED`. Cal revisar i redirigir les lectures i evitar escriptures a l'antiga emissió després del cutover.
2. `web_dev.fact_rels` **només aporta l'estructura** per unir `inscripcions.FACTURA_RELACIONADA` amb UUID d'una **factura emesa SIF**. No té `SOURCE_ID` ni imports. `sif_dev.fact_rels` manté la correspondència **exacta per inscripció/línia** i la dada fiscal canònica. Per una factura abans de pagar que el SIF ha emès sense `FACTURA_RELACIONADA`, aquest pont WEB no és suficient: cal crear el grup de manera idempotent o cercar-la per inscripció al SIF. El servei de sincronització, verificació i reparació és pendent. Vegeu [contracte del pont](CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md).
3. `mailing` és a WEB: migrar els consentiments, baixes i estat històric de `gestio.mailing` durant el cutover per evitar doble font de veritat. El SQL d'instal·lació no copia cap dada.
4. `web-actual/ConnexioBBDD_PreparedStatment.php` usa `utf8` i `MAX(IDPAG)+1` des d'`inscripcions`; validar charset, no reiniciar IDPAG i comparar referències de SIF/històric.
5. Si una funció administrativa requereix dades de les 14 taules auxiliars, el seu codi haurà d'usar un DSN `gestio_dev` restringit o un servei dedicat; no intentar trobar aquestes taules dins de `web_dev`.
6. `gestio_dev.factures` no emet factures ni conté encara cap fila històrica; una ETL selectiva i reconciliada serà necessària per provar dades històriques en un entorn adequat (sense copiar dades personals reals directament a DEV).

## Comptatge esperat i històric

- S'exclou `model_calendaris` perquè no s'utilitza, i es trasllada `estat` a `gestio_dev`. El formulari de col·laboradors `estat-laboral.php` avui fa `SELECT personal` i `INSERT estat` amb una sola connexió; adaptar-lo abans de provar-lo amb les BDs separades.
- WEB original de compatibilitat: **81 taules**.
- WEB depurada candidata: **66**.
- Gestió administrativa històrica DEV: **14**.
- L'absència de `facts_rels` (nom antic) als dos esquemes **NO autoritza l'eliminació** de `gestio.facts_rels` de producció. Abans cal recuperar la traça de tota factura antiga, enllaços amb ID d'inscripció i sèries si és necessari.
- `gestio.factures` producció històrica no es modifica en aquest procés.
- `web_pre` candidata amb 66 taules es provarà després; de `web_pre` a `web` final **només DDL validat**, les dades productives vindran de `gestio` separadament.

**Gates per GO d'aplicació:** postflights, proves reals d'inscripcions i mailing, consulta històrica vs SIF, correccions `fact_rels`, pagaments, seqüència IDPAG, permisos i errors/recuperació.

## Tasca separada — històric NO VERI*FACTU

**PENDENT, fora d'aquesta instal·lació:** preparar l'ETL de dades de `gestio.factures` i les relacions històriques `gestio.facts_rels` / `inscripcions.FACTURA_RELACIONADA`, conciliar-les amb el pont `web.fact_rels` i el model històric SIF encara per dissenyar. La càrrega ha de conservar l'origen `LEGACY_NO_VERIFACTU` i no crear cap registre AEAT, cua fiscal ni nova emissió. Consultar [pla pendent](PENDENT-MIGRACIO-FACTURES-HISTORIQUES-NO-VERIFACTU-2026-10-11.md). No executar cap ETL sobre DEV/PRE/PROD fins a la seva validació específica.

# UC-002 · Consultes de diagnòstic SIF/WEB, només lectura

**Data:** 24/10/2026. **Abast:** deixar versionats a `main` els dos diagnòstics de només lectura que ja constaven a la candidata #1218. El resultat no és una prova superada ni una aprovació de cutover.

## Fitxers promocionats amb procedència exacta

| Canal | Script | Blob Git |
| --- | --- | --- |
| SIF/PAY | `sif/database/diagnostics/UC002_SIF_PROJECTION_PREFLIGHT_READ_ONLY.sql` | `a4bff78efad4166b93761c3e9b5037e45fa7e779` |
| WEB | `web/database/diagnostics/UC002_WEB_PROJECTION_PREFLIGHT_READ_ONLY.sql` | `dfa3407267b17dc71dc8eeb3939f1182f05ed74b` |

Ambdós scripts contenen únicament **5 sentències SELECT** cadascun; consulten `DATABASE()`, `VERSION()`, metadades d'InnoDB, columnes, índexs i constraints d'`information_schema`. No llegeixen dades personals, ni emeten pagaments, ni contenen `INSERT`, `UPDATE`, `DELETE`, `TRUNCATE`, `ALTER`, `CREATE`, `DROP` o `GRANT`.

## Límit d'execució

**No s'han executat.** En fase de validació conjunta [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239), l'operador ha de seleccionar explícitament els esquemes adequats `sif_dev` i `web_dev` o fixtures de TEST aïllats, comprovar l'esquema retornat per `DATABASE()`, els motors, les escales DECIMAL i els índexs reals i consignar-ne les evidències. No executar ni interpretar-los com a acceptació sobre dades productives.

Aquest lliurable no inclou el diagnòstic de notes ni la política SMTP de `SAVE_SEND`, responsabilitat de la pantalla Intranet #1237. No integra UC-023 o UC-058. 503/410, flags OFF i absència d'autorització de release es mantenen intactes.

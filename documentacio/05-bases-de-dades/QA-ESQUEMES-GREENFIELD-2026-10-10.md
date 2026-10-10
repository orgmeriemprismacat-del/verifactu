# QA estàtic dels esquemes greenfield — 10/10/2026

**ACTUALITZACIÓ 11/10/2026:** les comprovacions anteriors amb 16 taules INTRANET són un estat històric. La nova baseline confirmada té **15 taules (11 legacy + 4 noves)**; s'ha eliminat `model_calendaris` i afegit a `motiu_canvi` el vincle SIF. [Auditoria actual](AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md). Cap importació MySQL comprovada; si un DEV antic ja en té 16, inventariar sense DROP.


**Revisió d'abast (10/10/2026):** la baseline 15 INTRA evoluciona a **16** per afegir permisos normalitzats d'apartat i 10 índexs de consulta. L'auditoria estàtica nova es documenta a [AUDITORIA INTRA DEV](AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md). Els PASS anteriors per 15 taules NO acrediten la nova migració física.


**Actualització després del defecte #1253:** l'afirmació antiga de «cap `COLLATE latin1_`» era incompleta perquè no s'havia comprovat la forma `COLLATE=latin1_spanish_ci` a nivell de taula. S'han corregit les quatre importacions i eliminat taules no utilitzades. Els PASS antics de 82/17 han quedat **invalidats**; les comprovacions estàtiques noves exigeixen 81/16, i l'execució MySQL encara és pendent.


**Abast i honestedat de l'evidència:** comparació estàtica contra els exports de només estructura de producció, versionats a `web/database/bootstrap/` i `intranet/database/bootstrap/`. No s'ha executat un motor MySQL ni aplicat DDL a cap servidor.

## PASS de l'anàlisi estàtica

| Destí | Taules de partida | Taules greenfield | Motors InnoDB | Taules noves previstes | Comprovacions |
| --- | ---: | ---: | ---: | --- | --- |
| `web_dev` | 80 | 81 | 81 | outbox + resource link | PASS |
| `web_pre` | 80 | 81 | 81 | outbox + resource link | PASS |
| `intra_dev` | 14 | 15 | 15 | user role + role permission + journal + apartat permission | PASS |
| `intra_pre` | 14 | 15 | 15 | user role + role permission + journal + apartat permission | PASS |

Criteris comprovats en contingut GitHub dels **quatre SQL finals**:

1. Conservats **79 de 80** noms de taules WEB (exclosa `calendari_moduls`) i **11 de 14** noms INTRANET (excloses `apartats_`, `calendari_moduls`, `model_calendaris`), segons confirmació de no ús. Les úniques taules afegides són 2 WEB i 4 INTRA, sense duplicats.
2. Els 81+81+15+15 `ENGINE` dels `CREATE TABLE` són **InnoDB**; no hi ha `ENGINE=MyISAM` ni `COLLATE latin1_`, **ni `COLLATE=latin1_`**, ni defaults `latin1`; totes les definicions de taula amb `DEFAULT CHARSET=utf8mb4` tenen una col·lació `utf8mb4_...`.
3. Cada fitxer té un únic `USE`, fixat al nom correcte, i cap `USE gestio`/`intranet_prisma`/`factures`.
4. No hi ha sentències SQL d'inserció/esborrat de dades, creació de BDs productives o concessió de permisos.
5. Normalitzant el nom de BD, `web_dev` i `web_pre` tenen **el mateix contingut**; també `intra_dev` i `intra_pre`.
6. S'han verificat en text `gestio.factures.import DECIMAL(12,2)`, taules de bridge i claus/índexs nous. Les columnes de legacy no s'han reanomenat indiscriminadament.

## PENDENT / NO-GO

- Import MySQL 8.0.40 / 8.4 sobre BD local realment buida, comprovació de sintaxi, integritat de FK noves, collations i `CHECK`.
- Postflight `information_schema` per a 81/15 taules, PK, FK, índexs i tipus, confirmat a cada host.
- Tests de PHP i JS contra els nous `DECIMAL`, `VARCHAR`, `utf8mb4` i `NULL` per la compatibilitat amb l'aplicació legacy.
- Fixtures no personals, permisos, rols, catàlegs i funcionalitat E2E; els dumps de només estructura no porten dades.
- Pla d'importació/migració productiva per lots amb còpia/restauració, preflight de duplicats i sincronització, sense sobreescriure `gestio` o `intranet_prisma`.

**No considerar PASS estàtic com a comprovació d'execució SQL.** Fins que un MySQL aïllat retorni PASS i es verifiquin els writers, aquesta branca és preparació executable, no desplegament aprovat.

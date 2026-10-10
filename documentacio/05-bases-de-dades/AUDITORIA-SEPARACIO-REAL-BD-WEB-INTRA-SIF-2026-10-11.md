# Auditoria de l'acord de separació: WEB / INTRANET / PAY-SIF

Data: 2026-10-11. **Revisió de GitHub; sense canvis físics de base de dades ni cutover.**
Estat de l'acord: **DOCUMENTAT, PARCIALMENT MODELAT, NO EXECUTAT E2E**.

## Decisió acordada (10/10/2026)

- `gestio` és WEB PROD antiga; queda intacta fins un cutover autoritzat.
- `web_dev` i `web_pre` són WEB separades de `intra_dev` / `intra_pre` i del SIF.
- La futura WEB PROD es dirà exactament `web`.
- La promoció `web_pre` -> `web` és **només DDL validat, sense cap fila de PRE**. Les dades de producció necessàries arriben després, seleccionades de `gestio`, mitjançant ETL i conciliació.
- El PAY/SIF conserva BD fiscal pròpia (`sif_dev`, `sif_test`, `sif_pre`, `factures` a PROD). La WEB no pot generar una segona autoritat fiscal ni registrar en paral·lel el llibre de moviments de diners.
- Els sistemes es relacionen per API/contractes, claus idempotents, enllaços a UUID del SIF i traça; no per FK física entre hosts.
- Vegeu `TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md` i `ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md`.

## Diferència entre acord i SQL actual

`web/database/schema-next/web_dev_greenfield_2026-10-10.sql` conté **81 taules**: 79 procedents de `gestio` i `web_sif_integration_outbox` + `web_sif_resource_link`. És una **baseline de compatibilitat legacy modernitzada**, no prova de separació definitiva de domini ni d'eliminació dels writers fiscals/monetaris. `web_dev` és **buida**, segons declaració actual de la responsable. Per tant **no hi ha cap obligació de copiar ara totes les 81 taules** abans d'aprovar l'abast final.

### Matriu provisional d'assignació funcional (NO autorització per DROP)

| Taules i camps | Contracte previst | Observació / verificació pendent |
|---|---|---|
| `inscripcions`, `curs`, `cursos`, `aula`, `packs`, `info_pack`, `regal`, `descomptes`, `promocions` | **WEB**: matrícula, catàleg, preu ofertat, descomptes, dret comercial, dades acadèmiques. | `inscripcions` manté `IDPAG`, `PAGAMENT`, `A_PAGAR`, `FACTURA_RELACIONADA` pel llegat; separar el saldo/cobrament *autoritatiu* del resum i de la referència. |
| `factures`, `facts_rels` a `gestio` | **Legacy/compatibilitat-històrica WEB** només mentre n'hi hagi readers/writers antics; **SIF** per a factures noves, rectificatives, numeració, registres AEAT, PDFs i fiscalitat. | Auditar operació per operació els scripts que consulten i editen `factures` i `facts_rels`; no suprimir taules sense preservar històric/referències i sense tallar escriptures antigues. |
| `cobraments`, `bestretes`, `honoraris`, `dates_cobraments` | **PENDENT CLASSIFICACIÓ FUNCIONAL**: poden referir-se a pagaments a col·laboradors/docents, diferents dels cobraments d'alumnes. | No moure indiscriminadament aquestes taules al llibre de cobraments SIF: confirmar operacions, actors, nòmines/retencions i dependències. |
| `web_sif_integration_outbox`, `web_sif_resource_link` | **WEB**: enviament idempotent d'intencions, correlació, estat de lliurament i punters al SIF. | Encara no equivalen a un processador actiu ni a prova de conciliació econòmica. |
| `intranet`, `model_calendaris`, altres taules auxiliars al dump WEB | **PENDENT D'AUDITORIA DE CONSUMIDORS**; `model_calendaris` està exclosa a INTRA però continua en WEB. | No mantenir ni eliminar sense comparar SELECT/INSERT/UPDATE/DELETE de tots els PHP; confirmar explícitament si `model_calendaris` també és innecessària a WEB. |
| `motiu_canvi`, `intra_user_role`, `intra_role_permission`, `intra_apartat_permission`, `intra_sif_action_journal` | **INTRANET**; no traslladar a WEB. | `motiu_canvi.DETAILS` projecta motiu canònic UC-071, sense obligar `TYPE_CANVI`/`TYPE_CANVI2` encara sense ús acreditat. |

### Evidència de codi real inspeccionada (no és un grep exhaustiu)

- `codi-drive/web-actual/ConnexioBBDD_PreparedStatment.php`: `set_charset("utf8")` (linia ~46), mentre la BD prevista és `utf8mb4`. Necessita prova de compatibilitat de caràcters.
- Mateixa classe, línia ~169: assigna `IDPAG` amb `SELECT COALESCE(MAX(IDPAG), 0)+1 FROM inscripcions` sota bloqueig. Identificador legacy WEB; cal mantenir unicitat i correspondència sense fer-lo servir com a identitat fiscal SIF.
- `codi-drive/web-actual/ajax/enviarInscripcio.php` línia ~706: `INSERT INTO inscripcions`; la WEB segueix escrivint negoci directament.
- `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php`: guarda/edita per mètode legacy sota `SifLegacyInvoiceMutationGuard`; llegeix `factures` i cal provar permisos/immutabilitat real.
- `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php`: llegeix i actualitza `inscripcions` de WEB i coordina amb SIF; la separació física exigeix provar aquest flux entre DBs reals.

No s'han auditat **tots** els productors i consumidors de les 81 taules. Cal completar inventari per taula i operació abans de declarar definitiva l'exclusió d'alguna.

## Dues fites que NO s'han de confondre

1. **Separació física d'entorns i de producció**: `gestio` actual vs `web_dev` / `web_pre` / futura `web`, i fiscal SIF a part. **Acord i runbook existents**, encara sense desplegament.
2. **Separació lògica de propietat de dades**: decidir quines taules seguiran a WEB, quines aniran a una altra propietat, quines es conservaran només com a històric, quins camps són snapshots no autoritatius i eliminar/escurçar writers duplicats. **NO ACABADA** en el greenfield de 81 taules.

## Gates abans d'importar `web_dev` buit

1. Establir l'inventari de taules per propietari (WEB, INTRA, SIF, HISTÒRIC READ-ONLY, PENDENT) i identificar tots els writers/readers crítics.
2. Distingir **bootstrap transitori de compatibilitat** (81 taules existents) de **model WEB objectiu** després de separar dominis; confirmar el contracte de cada taula i dependències de la WEB i INTRA.
3. Preparar i versionar, si es decideix, un `schema-next` WEB depurat amb tests de 0 taules, índexs, FKs i restriccions; no afirmar que 81 és el recompte final.
4. Importar en una BD **buida** l'esquema aprovat, executar postflight SQL i E2E reals WEB→SIF i INTRA→WEB/SIF; conservar `gestio` intacta.
5. Fer la mateixa validació a `web_pre`. **Només després** promoure **DDL-only** a una BD `web` buida i migrar per separat les dades necessàries de `gestio`.

**Recomanació immediata:** com que `web_dev` és buida, NO executar automàticament l'esquema de 81 taules com si fos la separació final; és un candidat de compatibilitat. Primer tancar el mapa de propietat i els casos d'ús crítics. No modificar ara `gestio`, `web_pre` o PAY/SIF PROD.

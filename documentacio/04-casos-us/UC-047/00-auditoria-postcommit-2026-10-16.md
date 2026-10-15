# UC-047 — Auditoria delimitada de sincronització postcommit SIF → llegat (16/10/2026)

**Estat:** PARCIAL / NO-GO funcional. **Tall main:** `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Cap merge, activació, migració, FTP ni desplegament.

## Regla i procedència
Segons `AGENTS.md` i `DEC-GOV-2026-10-11-01`, el SIF és la font fiscal/econòmica. La projecció llegada s'executa després del commit i el seu fracàs no reemet factura ni recrea càrrec. La fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md` (blob `03e21c634ee22eee9507ef582a3ea92280d308f9`) és `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`, no evidència d'E2E. L'UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-047-sincronitzar-estat-cap-llegat.md` (blob `54b9eb4aed781abcf0b4342f3289a69e1cbf9dbd`) és anterior a canvis de codi i **queda SUPERAT PARCIALMENT per aquesta relectura**: el repositori actual ja inclou `LOCATE(UUID_FACTURA,OBSERVACIONS)`, que evita repetir exactament el marcador del mateix UUID. No implica idempotència per versió/estat ni detecció de conflictes.

## Recorregut observat (revisió estàtica)
- `sif/src/Service/RedsysLegacySyncingProcessor.php` (blob `9465957d4b90405398ce73223e9e507bd584b639`) invoca primer `inner->process()`, i després despatxa projeccions diferenciades: deute de curs retirat, rebut compartit, CURS, PACK, GRUP i el resum `syncAfterSifSuccess` si hi ha `legacy_sync`. L'èxit del procés fiscal i la confirmació de commit són responsabilitat de l'adaptador intern; no estan demostrats pel nom d'aquest wrapper.
- `sif/src/Service/LegacySyncService.php` (blob `3e01a8825cdf8a112e970a2f8e08b65e86dfcd07`): `syncAfterSifSuccess(legacyDb,relations,uuidFactura,numVisible,estatCobrament)` accepta relacions `REGAL` i `INSCRIPCIO`; ignora altres tipus i relacions sense `source_id`. No retorna recompte per fila, checkpoint, incidència ni confirmació del commit previ. PACK/GRUP utilitzen mètodes addicionals de projecció de pagament amb locks i guardes SIF, no equivalents a aquest resum.
- `sif/src/Repository/LegacySyncRepository.php` (blob `050ebcdca74bce47325087e8c79c947176bea3ed`): per INSCRIPCIO fa `UPDATE inscripcions`, conserva `FACTURA_RELACIONADA` prèvia mitjançant `COALESCE` i afegeix marcador SIF a `OBSERVACIONS` només si el UUID no hi apareix; per REGAL escriu marcador idempotent per UUID a `regal.OBSERVACIONS`. Els dos `execute()` no validen `rowCount` ni fan relectura de postcondició. Una fila absent o un enllaç antic divergent poden donar èxit aparent. La mateixa UUID amb un estat de cobrament nou no canvia la nota anterior.
- Error SQL en el bucle: propaga excepció; sense transacció llegada propietària del resum complet, pot quedar un subconjunt actualitzat. El commit SIF anterior no es desfà. Reintent no pot comportar cap nova factura, moviment fiscal ni `CHARGE`. La sortida `legacy_sync_executed=true` no acredita per si sola consistència de totes les files llegades.

## Inventari i promoció
| Element | Classificació al tall | Acció |
| --- | --- | --- |
| `LegacySyncService.php` | Ja consolidat parcialment al canònic; defectes pendents | No sobreescriure amb còpia antiga |
| `LegacySyncRepository.php` | Ja consolidat parcialment al canònic; verifica idempotència només per UUID textual | Cal guard/relectura i conflicte explícit amb proves; no promogut aquí |
| `RedsysLegacySyncingProcessor.php` | Canònic amb múltiples circuits especialitzats | No duplicar adaptador |
| `ClaimPaymentLegacySyncService.php`, `CourseLegacyPaymentSyncService.php` i projectors especialitzats | Codi canònic existent, abast per canal pendent de validar | Contrastar proves i E2E per variant |
| `codi-drive/` i `original/` | Referències d'origen, no autoritat postcommit | No s'ha identificat fitxer necessari a promocionar sense riscos |
| Fitxa i UML antics UC-047 | Històric disponible, part de descripció desactualitzada | Conservar; aquest dossier en rectifica límits |
| Aquest dossier | Adaptat/canònic documental en aquesta branca | No equival a UC completada |

## Dependències i col·lisions
- PR **#838** oberta (HEAD `2294b6a53b8c63a63d15b04d63a4830c9ca9afa6`): writer/outbox `web.fact_rels`; NO integrada, no replicar. Té contracte grup-document WEB versus origen/línia SIF.
- PR **#918** oberta (HEAD `cc978ddd4b160e174550ae29a6935f50f4d6ab03`): inspector offline de divergència UC-053; no és reparació productiva ni checkpoint UC-047.
- PR **#883** oberta (HEAD `6a109a837d86187440950c818f682768c66928a6`): clarificació de migració històrica poblada 13/10 versus sincronització nova encara separada.
- PR #234 és **closed / no merged** al consultar-la; no inferir que el seu contingut sigui main.
- UC-053 (divergència), fact_rels, Redsys/UC-003, curs/pack/grup/regal i conciliació de cobrament només en la mesura que consumeixen la projecció; les correccions fiscals i econòmiques corresponen als seus fronts.

## Proves i recuperació exigides
**Revisió estàtica:** PASS per identificar les rutes i els riscos anteriors, no és test executable.
**Proves executades en aquesta auditoria:** NO EXECUTAT (PHP, SQL, CI i integració). No atribuir PASS dels tests existents sense executar-los.
**Entorn:** NO EXECUTAT (MySQL WEB/SIF, sandbox Redsys, SMTP, PRE i PROD).

Casos pendents: sync nominal INSCRIPCIO/REGAL, reintent amb mateix UUID i mateix/diferent estat, fila inexistent, `FACTURA_RELACIONADA` contradictòria, falla a N-èsima inscripció, caiguda postcommit, ordre de locks i concurrència, rollback WEB sense rollback fiscal, worker replay idempotent i traça/incident recuperable. Per cada cas acreditar UUID factura/pagament, ID inscripció, versió i postcondició consultada al WEB. Quan hi ha `NOT_FOUND` o `CONFLICT`, bloquejar èxit funcional i obrir incidència; **aquests codis són contracte a decidir/implementar, no sortides actuals**.

**Pendent de codi/decisió:** resultat tipificat per relació, política de conflictes de factura llegada, versió d'estat i checkpoint, transacció/resumibilitat de projecció i registre durable d'incidències. Qualsevol canvi compartit amb els fronts anteriors exigeix coordinar fitxer/prova/PR abans d'implementar-lo. Validar esquema real, credencials separades per entorn, dades i permisos abans de proves d'integració.

**Conclusió:** documentació reconciliada parcialment; funcionalitat UC-047 **NO-GO** fins a completar i executar les proves i les correccions de recuperació.

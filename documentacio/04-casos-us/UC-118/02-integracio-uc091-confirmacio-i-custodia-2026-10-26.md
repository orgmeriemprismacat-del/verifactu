# UC-118 / UC-091 — connexió WEB de l'oferta presentada al journal comercial

**Tall:** 26/10/2026. **Estat:** IMPLEMENTAT EN BRANCA D'INTEGRACIÓ, SENSE MERGE, SENSE DDL/FTP/DEPLOY. **NO-GO FUNCIONAL** fins a proves de DB/HTTP/PAY/SIF.

## Procedència i límits

- Branca aïllada: `integration/uc118-uc091-web-handoff-20261026`.
- Fonts preservades: UC-118 PR #1287, HEAD `3a9d8c625165f2f71d19b20efe42631ad4c7165f`; UC-091 PR #1291, HEAD de la base `c5eda30a1214a14c7e0107cfc457067aa9b75194`.
- Els 24 fitxers modificats per UC-118 s'han promocionat mitjançant blobs exactes de #1287 sobre l'arbre de #1291. Les dues PR originals i `main` continuen intactes.
- UC-130 administra canvis i recàlculs d'un grup comercial d'empresa, fora d'aquest flux WEB d'un sol curs. UC-016/088 governen el pagament i la facturació, no s'han alterat.

## Circuit executable candidat

1. **GET del resum:** `DescompteGrup::mostraResumDades` rellegeix l'edició i tarifa seleccionades, exigeix almenys 3 membres, registra `groupQuotedSnapshotHash` i mostra el total. El controlador invalida proves anteriors, obté de l'objecte un context comercial sense dades personals i torna a llegir `curs/preu/descomptes_grup` amb `Uc091GroupTierQuoteReader`.
2. `Uc118Uc091GroupHandoff::assertCommercialIdentity` compara **curs, edició, ID_PREU, nombre de membres, preu base/unitari, descompte i total en cèntims exactes** amb el resum UC-118. Cap tarifa es reescriu silenciosament. Amb concordança, `Uc091GroupQuotePresentationGate::present` signa amb HMAC una oferta en el GET. El navegador rep els tokens separats `uc118_quote_token` i `uc091_quote_token` i la casella de confirmació desmarcada.
3. **POST posterior:** l'endpoint valida mètode/CSRF, tipus de grup, token i casella UC-118. Després rellegeix els preus a WEB i valida el token HMAC de UC-091 **presentat al GET anterior**, comprovant hash comercial, `REQUEST_KEY`, sessió i caducitat (màxim 900 s). Són errors 409 segurs només abans d'`IDPAG`/SMTP.
4. **Alta existent:** `DescompteGrup::enviarDades` ara exigeix totes dues proves per a altes noves. Les reserves `IDPAG`, la recuperació idempotent de `group_enrollment_attempts`, el preflight de tarifa, l'SMTP legacy i l'alta de membres continuen sent del seu propietari. El nou preflight comprova també motor InnoDB de `uc091_group_quote_snapshot` i configura l'aïllament REPEATABLE READ a la connexió WEB.
5. **Un únic COMMIT comercial:** dins la transacció que insereix el `group_enrollment_attempts`, el responsable i totes les inscripcions, es guarden els IDs reals dels membres. Abans de `commitTransaction`, `Uc118Uc091GroupHandoff::stageBeforeCommit` afegeix **només ara** `group_payload_sha256` (pot incloure comentaris i mailing) a la quota presentada i crida `Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary`. El journal rellegeix tarifa i membres amb locks i verifica `REQUEST_KEY/IDPAG/PAYLOAD_SHA256/A_PAGAR` contra les taules reals. Una fallada provoca ROLLBACK; com ja pot haver-hi SMTP intern anterior, es registra una incidència de resultat incert i es torna HTTP 503, **mai un 409 de reintent automàtic**.
6. El snapshot comercial és independent de `IDPAG` i del cobrament. No s'ha integrat cap nou intent bancari, factura ni connexió PAY/SIF en aquest tall.

## Dues empremtes diferents, mai intercanviables

- **A** = `group_quoted_snapshot_sha256`: hash de la composició comercial de la UC-118, vinculat amb la casella/tipus per la prova UC-118 i signat per UC-091 al GET.
- **B** = `group_payload_sha256`: hash d'idempotència final de `group_enrollment_attempts`, creat al POST amb comentaris/mailing i ID_PREU. Només es compara dins la transacció; no es fabrica durant el GET.
- Un hash SHA-256 no és per si sol una prova d'acceptació; la signatura HMAC i la prova de presentació són addicionals. Tampoc acrediten el receptor fiscal o el pagament.

## Dependències de deploy — NO executar automàticament

- `UC091_GROUP_QUOTE_HMAC_SECRET` s'ha de configurar **per entorn**, amb almenys 32 bytes aleatoris, fora del repositori. L'absència o configuració feble produeix 503 abans d'emetre una prova.
- La migració **només preparada** `web/database/migrations/2026_10_24_uc091_group_quote_snapshot.sql` ha d'estar revisada/aplicada explícitament, amb `InnoDB` i permisos d'escriptura inicial però no UPDATE/DELETE per a l'usuari aplicatiu. Cal revisar `performance_schema` per poder acreditar RR activa.
- Afegir tots els nous PHP, controller i JS i llurs dependències al manifest canònic de desplegament WEB quan el propietari faci la integració. No preparar un ZIP genèric des de `main`: la branca és una candidata parcial i encara té dependències d'altres PR.
- No modificar `main`, ni fer merge, DDL, FTP, activar flags, Redsys real o emetre factura.

## Proves preparades i pendents

Runner nou: `php web/tests/uc118_uc091_handoff_pure.php`, amb escenaris d'edició, preu en cèntims, ID_PREU, recompte, falta de HMAC, GET/POST, caducitat, canvi de sessió i rebuig del stage no autoritzat. És prova pura sense DB, **encara no acreditada amb execució nativa del HEAD complet**.

Executar `php -l` als cinc PHP nous/modificats, `php web/tests/uc118_group_presented_quote_gate_pure.php`, `php web/tests/uc091_group_quote_presentation_gate_pure.php`, `php web/tests/uc118_uc091_handoff_pure.php`, `node web/tests/uc118_group_locked_price_wiring_test.cjs` i `node web/tests/uc118_group_html_rendering_wiring_test.cjs` sobre el mateix checkout Git. Després a WEB-DEV: GET i POST amb sessions reals, dues edicions amb ID_PREU diferent, canvi de membres, timeout després d'afegir alumne, doble POST, SMTP pre-INSERT, 2 connexions MySQL8, dates/trams superposats, permisos/schema, rollback i recuperació; finalment WEB-DEV→PAY-DEV→SIF sense pagament de producció.

**No hi ha GO fins que els editors de tarifes també respectin el protocol de concurrència i la UC-091/016 superin el preflight fiscal abans de DS_ORDER.**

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


## Continuació 27/10/2026 — enduriment de l'entrada i límit de participants

**Integració en curs:** la branca #1328 ha incorporat dins la seva pròpia història la base UC-091 `11a84148e7d592b583220c54c43ad310252af510` (inclosa compatibilitat `MES` acadèmic alfanumèric); el codi no està a `main`, i les PR originals #1287/#1291 continuen obertes. Aquesta reconciliació no autoritza cap despliegament.

- `Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects` es crida des de `DescompteGrup::enviarDades` abans d'obrir BD, reservar IDPAG o fer SMTP. Una crida directa que aporti només `$uc118PresentedQuoteVerified=true` no supera la verificació: es torna a validar `REQUEST_KEY`, la composició, tarifa, HMAC, sessió i moment real d'acceptació. Es rebutja un hash B avançat indegudament durant aquest preflight.
- El traspàs local ja **no conté el secret HMAC**. El servei el recupera del secret d'entorn en les verificacions; `verified_at` fixa l'instant de POST verificat, de manera que el journal no caduca una acceptació correcta pel sol fet que un lock transaccional hagi estat lent. La lectura actualitzada de la tarifa encara s'ha de fer amb locks abans de COMMIT.
- L'etapa de registre exigeix `STAGED_UNCOMMITTED`, mai accepta silenciosament un estat de reutilització inesperat en una alta nova. El lock UC-107 es comprova de nou just abans de COMMIT. Errors de registre després d'SMTP continuen retornant 503 per revisió manual.
- **Màxim comercial 2.000 membres:** l'afegit 2001 es rebutja abans de mutar sessió. Resum i alta POST ho revaliden abans de qualsevol efecte, amb HTTP 422 i missatge específic al navegador. El límit coincideix amb el lector UC-091 i el contracte de snapshot.
- L'ID de tarifa `ID_PREU` es valida canònicament: no es permet que un text malformat, amb zeros inicials o fora del rang enter de PHP es transformi per conversió en un altre identificador fiscal/comercial. Nous casos al lector fake WEB.
- **Pendent de negoci:** `descomptes_grup.CURS/MES` admet valors generals i específics al model original. No hi ha precedència acordada ni prova de dades reals, i el lector UC-118/091 només filtra per `ID_PREU`. Hem publicat el diagnòstic de només lectura `web/database/diagnostics/uc118_uc091_group_scope_preflight_readonly.sql`; fins analitzar-lo, no declarar la tarifa per àmbit funcionalment validada ni seleccionar un fallback inventat.

**Prova executada en aquest tall:** `web/tests/uc118_group_locked_price_wiring_test.cjs` sobre blobs GitHub actuals amb adaptadors V8 de fitxer i d'asserccions: **152/152 comprovacions de contracte estructural PASS**. Prova de renderitzat HTML: **14/14 PASS** sobre fonts del mateix treball. **NO són proves de Node CLI natiu ni de PHP.** S'han ampliat els runners PHP (prova HMAC d'entrada interna, signatura no retinguda, límit 2.000 i overflow d'ID_PREU), però encara **NO s'han executat amb PHP** en un checkout complet. Per fer-ho de forma reproduïble s'ha afegit `node scripts/uc118-uc091-native-gate.cjs`, que executa lint, tests PHP purs i contractes Node quan el repositori complet és al runtime. Aquest script tampoc no s'ha executat aquí; no es declara cap PASS natiu.

**Continua NO-GO:** migració quote/índex i permisos, configuració real `UC091_GROUP_QUOTE_HMAC_SECRET`, PHP CLI/Node natius, WEB-DEV/MySQL8 concurrent amb phantoms i editors de tarifa, HTTP amb sessió/CSRF, SMTP ambigu, custòdia i saldos SIF, receptor fiscal i `DS_ORDER` amb els fronts #1099/#976. Sense merge a main, sense DDL, FTP, flags, cobraments o desplegament.


## Enduriment addicional — 27/10/2026 (UC-118/091, #1328)

S'ha reforçat el traspàs de les inscripcions efectivament inserides cap al journal UC-091: `Uc118Uc091GroupHandoff::stageBeforeCommit` rebutja **identificadors de matrícula repetits** abans d'invocar cap consulta o escriptor del journal. La seqüència continua exigint IDs en forma de llista i recompte entre 3 i 2.000; el guard intern de UC-091 comprova després els IDs contra les files bloquejades, la tarifa, `IDPAG` i `PAYLOAD_SHA256`. S'ha afegit un cas de regressió al runner PHP `web/tests/uc118_uc091_handoff_pure.php`.

**Evidència del torn:** 5/5 comprovacions estructurals sobre blobs GitHub (unicitat pre-DB, cas de test, ordre abans del COMMIT, verificació POST abans de l'alta i absència de secret HMAC serialitzat). **No és execució del runner PHP ni prova MySQL.** Es conserva el NO-GO de la migració, concurrència, proves natives i decisió de precedència `descomptes_grup.CURS/MES`. Sense merge, DDL, FTP ni desplegament.

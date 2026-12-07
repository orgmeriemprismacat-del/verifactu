# UC-002/023/047/058 · Comanda terminal d'Intranet cap a la F1 manual canònica

**24/10/2026.** Connexió funcional preparada del recorregut de Secretaria fins a l'emissor SIF de primera fracció **sense obrir cap canal monetari**.

## Integració

- `intranet/alumnes-pagaments.php` continua **hard-503 abans de qualsevol include**. El formulari UC-023 disposa ara d'una acció separada *«Emetre F1 i registrar el cobrament verificat»*, amb botó inicialment **desactivat** i text explícit d'efecte fiscal.
- `uc023-human-bank-review.js` emet un event local després de rebre ACK tipat amb `UUID_REVIEW` persistent; `uc023-fiscal-approval.js` emet el fingerprint i `UUID_OPERATION` després d'un ACK fiscal de SIF. Aquests esdeveniments són només **indicadors d'estat per a la UI**, no representen una autorització de cobrament ni són font de veritat per al servidor.
- `uc023-first-manual-settlement.js` només habilita el botó si les dues confirmacions existeixen i pertanyen a la **mateixa matrícula i import**, i si els camps actuals de transferència/receptor continuen coincidint amb els que es van revisar. TPV no pot utilitzar aquesta via, sinó UC-025. La comanda és d'**un sol intent**; una resposta incerta desactiva qualsevol nova submissió.
- `intranet/ajax/alumnes/uc023FirstManualSettlement.php` conserva **HTTP 503 incondicional abans de sessió**. El codi posterior només accepta POST JSON `action=ISSUE_FIRST_MANUAL_F1` i `uuid_review`. Revalida rol d'edició/CSRF/origen, crea una reserva de sessió `DISPATCH_UNCONFIRMED` abans d'enviar cap HTTP i invoca `SifInternalApiClient::settleUc023FirstManual` al path SIF HMAC dedicat. No rep NIF fiscal, import, receptor, actor, `IDPAG` ni `UUID_OPERATION` del navegador.
- `SifInternalApiClient::settleUc023FirstManual` envia al SIF només el `UUID_REVIEW`, amb actor/rol/sol·licitud HMAC autèntics. L'endpoint PAY `uc023-first-manual-settlement.php` continua hard-503 i el seu dispatcher només obté la identitat comercial, revisió humana i aprovació fiscal del **SIF immutable**.
- L'ACK final d'Intranet només afirma `F1_CHARGE_COMMITTED` si rep identitats tipades `UUID_FACTURA` i `UUID_PAYMENT` amb comprovació fiscal, `retry_payment=false` i estats explícits de projecció UC-047 i avís UC-058. Si falta l'ACK, no afirma fracàs monetari: indica **COMMIT_OUTCOME_UNCERTAIN**, reclama conciliació i no repeteix el `CHARGE` ni emet una F1 substitutiva.

## Regressions versionades

`uc023-first-manual-settlement-session-pure.php` prova la reserva original i el rebuig de duplicats; `uc023-first-manual-settlement-no-browser.test.cjs` prepara un bus d'events simulat, exigeix els dos ACK i bloqueja canvis/replays; `uc023-terminal-dispatch-composition-no-db.php` descriu les barreres 503/ACL/CSRF/HMAC. S'ha actualitzat el fake fiscal per exigir `UUID_OPERATION` tipat.

**No s'han executat en aquest tall**: el protocol acordat ajorna les proves PHP/Node de checkout complet, MySQL8/InnoDB amb dues sessions, HMAC/HTTP real i navegador a #1239. Cap DDL aplicada, FTP, flags ON, AEAT real, CHARGE/F1, PDF o SMTP.

## Límits per declarar les quatre UC completament implementades

Amb l'emissor canònic (#1274), el postcommit WEB/outbox (#1275) i aquest consumidor d'Intranet, **les connexions de codi principals tenen una ruta**. Tot i així, el motor només accepta explícitament `CURS_PAYMENT` de primera fracció amb **una única matrícula/receptor i dades fiscals+descomptes+timing congelats al SIF**. Si les operacions existents no tenen `TAX_SNAPSHOT_JSON.fiscal_timing/fiscal_classification` i components aprovats, cal corregir el productor comercial propietari o obrir revisió fiscal; no s'emplenen valors inventats. La migració de custòdia fiscal #1272 no està aplicada i els endpoints continuen bloquejats. La validació conjunta i els casos especials d'UC-002/023/047/058 segueixen sense acreditar-se.

`SAVE_SEND` de notes i acord de fraccionament d'UC-002 (dos destinataris alumne/Secretaria) continua al front d'Intranet #1237 i no equival al rebut de cobrament UC-058.

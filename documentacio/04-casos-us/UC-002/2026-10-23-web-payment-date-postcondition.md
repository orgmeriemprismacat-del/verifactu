# UC-002 · Postcondició DATA PAG després de projectar el cobrament WEB

**Revisió:** 23/10/2026. **Propietari:** PR #903. **Candidata de composició:** PR #1218. Abast: únicament `OrdinaryEnrollmentPaymentProjection` per cobrament ordinari sobre factura SIF F1/A emesa. **Estat: IMPLEMENTAT EN BRANCA, NO-GO.** No s'ha fusionat a `main`, ni s'han activat HTTP, flags, SQL, FTP, SMTP o cobraments.

## Defecte i correcció

La transacció WEB actualitzava `inscripcions.PAGAMENT`, `DATA PAG` i, quan corresponia, `INSC CURS`. Després rellegia i verificava només l'import, l'`IDPAG` i l'estat acadèmic, de manera que una data ignorada/alterada per la BD, un trigger o una incompatibilitat de columna podia produir `PROJECTED` encara que la data de pagament no hagués quedat registrada.

Ara `sync()` llegeix `DATA PAG` sota el mateix `SELECT ... FOR UPDATE` de la matrícula i torna a llegir aquesta columna a la verificació post-`UPDATE`, **abans del COMMIT WEB**. Aplica `Uc002WebPaymentDatePostcondition::assert()`:
- Si la matrícula passa a totalment pagada i no tenia data, exigeix que el dia del moviment SIF confirmat consti al WEB. Admet DATE i DATETIME perquè la representació física WEB s'ha de validar a l'entorn.
- Si existia data prèvia, el SQL la preserva: el guard exigeix que no canviï, inclosos replays i devolucions que fan baixar el saldo.
- Si la matrícula continua parcial o impagada, no pot aparèixer una data nova sense autorització. Una matrícula de net fiscal zero, sense moviment atribuït, no crea una data fictícia.
- Tipus no textuals, dates inesperades o una data no persistida fallen amb conflicte abans del COMMIT; el projector desfà els UPDATE WEB i **mai repeteix el CHARGE SIF**. No afegeix factures ni moviments.

## Traçabilitat, tests i límits

| Font | Blob Git idèntic #903 / #1218 |
|---|---|
| `sif/src/Service/Uc002WebPaymentDatePostcondition.php` | `e94e005ed3345dba3ba2fce121d9f6cb2c0b9792` |
| `sif/tests/run-uc002-payment-date-postcondition-offline.php` | `c137af1834a1ed6c763657a23e4ddf307686a134` |
| `sif/src/Service/OrdinaryEnrollmentPaymentProjection.php` | `e371a5eac16691748f13edafdf916d4883115683` |
| `sif/tests/run-uc002-web-projection-offline.php` | `6029e1a8842f0779b60b150f6483f3eae21fdf2c` |
| `sif/src/Service/Uc002PayRuntimeInventory.php` | `384c318cb37987ab53ce039ad64bec06f45aa4e6` |
| `sif/tests/run-uc002-release-contract-no-db.php` | `dc3c614ae08c49f718d587b15535ad717d4c223d` |

La suite de projecció simulada s'ha ampliat amb tres casos: pèrdua silenciosa de `DATA PAG`, alteració del dia mentre es desa l'import i conservació de data antiga. Aquestes regressions estan **escrites però no executades sobre el checkout complet**. No s'ha acreditat cap MySQL8 real ni el flux SIF → WEB E2E.

**Proves natives realment executades (PHP 8.4.24, entorn aïllat):** `php -l` del guard i el test nous PASS; **17/17** casos purs de data PASS. Després de canviar l'inventari, la suite aïllada del candidat PAY torna a passar **18/18**, i la CLI amb manifest sintètic **10/10**. Els cinc fitxers que es van executar tenen SHA Git confirmat contra GitHub. Són **45 assercions aïllades**, no una única prova d'integració.

L'inventari PAY privat exigeix ara **19 fonts**, incloent el nou guard, però el manifest oficial compartit encara no les incorpora. No s'ha modificat el manifest. Consultar la prova: `documentacio/05-proves-i-evidencies/UC-002/2026-10-23-web-payment-date-native.log`.

**Pendents:** executar PHP complet del projector, validar el tipus real de `DATA PAG` en WEB-DEV, provar dues sessions MySQL8, errors de COMMIT i reread, signatures HTTP/ACL/CSRF i empaquetat PAY del front propietari. Les rutes 503/410 i flags OFF continuen obligatòries.

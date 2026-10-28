# UC-090 — Protecció del preu familiar quan el flag és OFF

**28/10/2026 · PR #1295 · correcció publicada a la branca, no a main.**

## Fallada concreta

La ruta `LateDiscountOriginalQuoteAuthority::inspect()` tornava directament al lector d'una sola F1 en desactivar `SIF_UC090_FAMILY_SCOPE_DEV_ENABLED`, fins i tot si l'expedient ja havia congelat una família N:M a `uc090_family_contract_scope`. El contracte documentat no permet reinterpretar un preu original parcial per un canvi de flag posterior. La consulta de metadades no substitueix la verificació de l'expedient; només diferencia una instal·lació anterior sense DDL d'un expedient ja capturat.

## Canvi executable

S'ha afegit la consulta de `information_schema.TABLES` a la ruta flag-off, abans del fallback. Si no existeix la taula additiva, es conserva la lectura anterior d'una F1. Si existeix, sota la transacció del caller, es comprova `REQUEST_ID` amb `FOR UPDATE`: **una captura existent bloqueja el downgrade**. Fallada o ambigüitat de metadades, consulta o dades = error, no permís. La ruta de família activada conserva el seu contracte.

Fitxers: `sif/src/Service/LateDiscountOriginalQuoteAuthority.php`, `sif/tests/Unit/LateDiscountOriginalQuoteDisabledFenceFakePdoTest.php`.

## Evidència i límits

Reproducció local PHP 8.4: **13 assertions PASS / 0 FAIL** amb PDO simulat i lints de classe i runner sense errors, abans de la publicació. El runner versionat cobreix migració absent/present, captura antiga, flag OFF en DEV/producció, error en metadades, no ús del legacy, ruta activa i absència de transacció. La reproducció local usa una versió equivalent del helper de consulta; **no** és prova executada amb MySQL 8 ni suite global del commit final.

Pendent de validació després de publicació: consulta real d'`information_schema` amb permisos de PAY-DEV/PRE i DDL real (sense activar-los per aquest canvi).

### Estat global

**UC-090 continua DESENVOLUPAMENT PENDENT**: el repartiment fiscal familiar i els lots revisats no són consentiment del pagador. Falten el canal per titular, executor de saldo/devolució per lots verificats i reconciliació de confirmacions externes/SMTP incert. No marcar DESENVOLUPAMENT COMPLET per aquest fix; sense merge, DDL executat, flags, desplegament o diners.

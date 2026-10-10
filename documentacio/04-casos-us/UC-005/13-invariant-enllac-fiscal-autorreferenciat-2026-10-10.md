# UC-005 — Invariant fiscal: rectificativa no pot rectificar-se a si mateixa

**Data:** 10/10/2026  
**Base de la branca:** `main@d41b9c4d0f69c718de6d45c09cde78f869fa9090`  
**Lot:** únicament el guard fiscal pre-AEAT i dues proves unitàries independents de MySQL. **Cap activació ni desplegament.**

## Troballa real

A `sif/src/Service/RectificationSourceAeatSendGuard.php`, després de consultar `factura_rectificacio` i normalitzar `UUID_FACTURA_RECTIFICADA`, es validava l'estat AEAT i l'evidència de confirmació, però no s'impedia explícitament un vincle `UUID_FACTURA_RECTIFICATIVA = UUID_FACTURA_RECTIFICADA`. Una relació així és fiscalment impossible i no s'ha d'autoritzar encara que l'estat i l'auditoria semblin acceptables.

**Correcció petita:** comparació constant-time dels UUID normalitzats amb `hash_equals`; llança `SifException::conflict` (409) immediatament després de validar que hi ha UUID original, **abans** de cercar factura, registre fiscal, confirmació o treballar amb el transport. No canvia el bypass d'elements ordinaris F1–F3 sense vincle fiscal; tampoc cap contracte de configuració.

## Traçabilitat

| Acció | Codi | Dades | Prova nova | Esperat |
| --- | --- | --- | --- | --- |
| A005-P03, preflight AEAT de R vinculada a ella mateixa | `RectificationSourceAeatSendGuard::assertSendable` | `factura_rectificacio.UUID_FACTURA_RECTIFICADA` | `testSelfReferentialRectificationSourceIsBlockedBeforeAeat` | 409, una sola consulta SQL |
| A005-P03, UUID en majúscules al vincle | Mateix guard | UUID normalitzat | `testCaseVariantSelfReferenceIsBlocked` | 409, una sola consulta SQL |

Les proves són al mateix `RectificationSourceAeatSendGuardFakePdoTest.php` ja present a `main` (#378/#389). El runner existent `sif/tests/run-uc005-aeat-guard-fakepdo-unit.php` executa automàticament qualsevol mètode públic de nom `test*`; **no cal copiar-lo ni modificar-lo**.

## Evidència i gates

- Comparació estàtica de la branca: comprovar 3 fitxers de diff, cap canvi a `original/`, `codi-drive/`, worker ni migracions; comprovació de l'ordre guard→dades/AEAT.
- **Executar obligatòriament** `php -l` als dos PHP i `php sif/tests/run-uc005-aeat-guard-fakepdo-unit.php` amb PHP 8.4. La suite havia documentat 19 casos a `main`; aquest lot incorpora 2 nous (21 esperats si no hi ha canvis concurrents). No declarar PASS sense resultat observat.
- Regressions MySQL amb relacions corruptes/constraints en BD aïllada i worker #381 **encara pendents**. El nou guard només serà invocat pel worker quan se'n validi la integració. No és una prova de transport, ni d'acceptació AEAT ni una autorització de producció.
- Consultar les DRAFT #366 i #381 abans de fusionar el lot; si la revisió comprova que un gate equivalent ja existeix a main, evitar duplicacions.

# UC-005 — Invariant fiscal: rectificativa no pot rectificar-se a si mateixa

**Data:** 10/10/2026  
**Origen:** PR #439; lot reconstruït a partir del `main` vigent el 10/10/2026  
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

## Evidència local executada (10/10/2026)

**Versió exacta del PHP comprovat**: `sif/src/Service/RectificationSourceAeatSendGuard.php` de la branca, Git blob SHA **`cbd41ceae104acd7646465577ea0216c41b9a902`**. Còpia temporal reconstruïda i comparada amb `git hash-object` (coincidència exacta). Runtime: **PHP 8.4.24 CLI**, sense `pdo_mysql` ni `mbstring` (les proves no requereixen cap dels dos).

**Comprovacions executades:**
- `php -l RectificationSourceAeatSendGuard.php` → `No syntax errors detected`.
- Probe aïllat que carrega la classe **real** des d'aquest blob, amb `PDO`/`PDOStatement` falsos i dobles de les dependències sense accés a dades reals:
  - `R → R` mateix UUID → `409`, exactament **1 consulta SQL** i zero lectures de factura original: **PASS**.
  - `R → strtoupper(R)` → mateix resultat: **PASS**.
  - `R → '  STRTOUPPER(R) '` → mateix resultat: **PASS**.
  - `R → F` diferent, amb prova AEAT ACCEPTED/fingerprint retornada per dobles controlats → travessa el control i arriba a evidència de confirmació: **PASS**.
- **4/4 PASS** en aquesta *prova focalitzada*, **no** són els resultats del runner oficial `run-uc005-aeat-guard-fakepdo-unit.php`.
- La unitària versionada incorpora **dues proves noves**, però el fitxer complet i el runner de 21 casos **no** s'han executat localment en aquesta sessió.
- GitHub Actions PR #439: `UC-005 rectification checks` run **38020704270**, `failure`, job `uc005` sense passos informats (`steps=[]`). Aquesta evidència no permet atribuir cap fallada al PHP del PR ni acreditar CI.

**Decisió:** guard defensiu verificat aïlladament a la PR d'origen #439, encara **NO-MERGE** mentre no s'executi el runner oficial complet i no s'aclareixi el gate de CI (o s'aprovi explícitament una excepció de qualitat). Tampoc autoritza merge del worker #381 ni cap desplegament.

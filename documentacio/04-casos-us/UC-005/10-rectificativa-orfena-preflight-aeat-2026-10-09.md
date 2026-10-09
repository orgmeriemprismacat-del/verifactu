# UC-005 · Preflight AEAT — rectificativa òrfena sense relació fiscal

**Data:** 2026-10-09. **Motivació:** durant la revisió de #381 s'ha detectat que `RectificationSourceAeatSendGuard::assertSendable` feia `return` quan no trobava `factura_rectificacio`, sense comprovar si l'element de cua era una factura rectificativa `R1`–`R5`. Això deixava passar un registre R sense justificar-ne la font original i sense contrastar `RECTIFICATION_CONFIRM` ni `source_fingerprint`.

## Canvi proposat

- Si hi ha relació a `factura_rectificacio`, **el flux existent continua idèntic**: factura original ALTA acceptada per AEAT, auditoria de confirmació i fingerprint de font.
- Si **no** hi ha relació, el guard consulta la factura que el worker vol enviar i només deixa passar tipus `F1`, `F2`, `F3` reconeguts, incloent normalització de majúscules/espais. Es nega amb `SifException::conflict(409)` si el tipus és `R1`–`R5`, desconegut o la factura no existeix.
- Continua exigint UUID no buit (422). Cap canvi al worker, al classificador UC-074, als transports, als flags, ni a les taules.
- Això genera una consulta addicional `factura` per als enviaments **sense relació**. Cal mesurar l'impacte amb MySQL i comprovar les rutes legítimes de rectificació d'altres UC; el bloqueig és conservador per evitar enviar una R òrfena.

## Proves executades

**PHP 8.4.24, 2026-10-09:** `php -l` sobre la classe PHP corregida PASS; `git hash-object` de la còpia local de **la classe real** = `eb5d4cf808965e01f2acec6a223623290750c26e`, igual al blob de GitHub. Harness de desenvolupament temporal amb `PDO` i repositori simulats (només es prova la branca sense relació): **13 PASS / 0 FAIL**:

```text
Permesos: F1, F2, F3, " f1 ".
Rebutjats 409: r1, R2, R3, R4, R5, UNKNOWN, tipus buit, factura inexistent.
Rebutjat 422: UUID buit.
```

**Tests afegits/actualitzats a GitHub:** `RectificationSourceAeatSendGuardFakePdoTest.php` conserva els 13 tests anteriors i afegeix 6 casos per rectificatives òrfenes i normals sense relació (total **19 casos definits**); ajusta el recompte de consultes en el bypass ordinari de 1 a 2. **Aquests 19 tests no s'han executat conjuntament en una còpia completa del repositori**, i la CI GitHub encara no acredita cap execució satisfactòria. El test local de 13 casos és específic de la nova branca fail-closed.

## Gates i estat

**Component inactiu a main fins a integrar el worker candidat #381.** És un guard d'ús restringit a enviaments AEAT; no amplia cap permís ni activa endpoints. La fusió d'aquest lot no autoritza enviaments. Abans de fusionar #381: proves MySQL8, casos R amb i sense `factura_rectificacio`, idempotència/retry, transport fake amb zero intents i zero HTTP quan HOLD/REVIEW, regressió UC-009 i CI real. Les aprovacions UC-074 del productor #366 segueixen DRAFT i NO-GO.

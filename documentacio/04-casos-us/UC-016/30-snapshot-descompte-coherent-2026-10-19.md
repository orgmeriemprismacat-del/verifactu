# UC-016 — Reconciliació del brut/descompte/net congelat al payload fiscal (19/10/2026)

**Autoritats:** `DEC-SIF-2026-10-12` (imports en cèntims, sense `float`), `DEC-FRAC-2026-10-11-01..06`, `DEC-INT-PACK-GRUP-2026-10-12-01` (cobertura fiscal real; regla general factura única per `IDPAG` **SUPERADA PER**), fitxa UC-016 vigent i `AGENTS.md`. No s'introdueix cap decisió sobre com calcular o atribuir descomptes d'un WEB històric sense informació congelada.

## Defecte reproduïble en la frontera fiscal del payload

L'antic `LegacyGroupInvoicePayloadBuilder::lineAmounts()` acceptava `IMPORT_BASE=12.00`, `DESC_IMPORT=1.00`, `A_PAGAR=10.00` i generava la línia sense advertir que `brut - descompte != net`. També ignorava un `DESC_IMPORT` explícit si faltava `IMPORT_BASE` i establia descompte zero sense deixar traça. Un import de descompte malformat podia quedar ignorat en aquella via. No s'ha demostrat que aquestes combinacions existeixin a les dades productives: és una defensa de codi, no una conclusió de corrupció.

**Codi adaptat** a la PR propietària #976, prevista per a consum selectiu des de la integradora #1099: `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php@5d71dce7a5642fc2e9925b9a11d741cc73103e9d`.

- Quan el brut i el descompte són explícits, comprovar exactament `brut - descompte = A_PAGAR` en cèntims. També es rebutgen imports negatius o amb precisió invàlida.
- Si existeix el brut però falta el descompte, derivar únicament la diferència aritmètica exacta del brut i del net ja congelats, com feia la ruta vigent.
- Si falta brut, un descompte explícit **no zero** causa 422 en comptes de desaparèixer. Un descompte zero és compatible amb `brut=net` i no inventa un descompte.
- `positiveId()` preserva la identitat literal de l'`IDPAG`, any acadèmic i `inscripcions.ID`: valors desbordats, amb zeros inicials, floats i booleans no es converteixen a un identificador diferent.
- Els pagaments continus, l'assignació per ID numèric, la informació de receptor, la custòdia i la via de factures rectificades no es reescriuen.

## Proves i límits

S'amplia el runner preexistent `sif/tests/run-uc016-group-payload-money-no-db.php` amb **7 regressions d'import brut/descompte** i **25 vectors d'identitat**. La via nominal conserva el net i el descompte 0.01 € sense round-off. Aquest runner no fa SQL, HMAC, HTTP, SMTP, Redsys o AEAT.

`original/` i `codi-drive/` no es modifiquen; no es rescata cap escriptor fiscal V1. La propagació a #1099 requereix comparar blobs abans de moure la branca integradora. **Cap prova declarada PASS sense executar-la**. La integració real PHP/CI, MySQL, callback, E2E i habilitació de flags segueixen **NO EXECUTAT**. UC-016 global **PARCIAL / NO-GO**.

## Revalidació de procedència i identitats (19/10/2026)

**SUPERADA PARCIALMENT** la fotografia de blobs i proves anterior: la font corregida és `@b12ae758759c2b6a62f83261536c1a0b39cf423c` i el runner ampliat `@e157617e15bc0e3977e6a0e05590533097f28947`. La reconstrucció fiscal del grup també verifica que no hi ha dos participants amb el mateix `inscripcions.ID` ni membres amb un `IDPAG` contradictori respecte del pagament. Un `payment.idpag` explícitament nul no pot heretar en silenci el valor de la primera inscripció; el fallback històric només resta disponible si el camp és absent. La verificació s'aplica abans de generar les relacions `fact_rels`.

El runner del builder inclou **7 casos nous de brut/descompte, 25 vectors d'identificadors i 5 casos de consistència d'abast**, a més dels 181 casos preexistents. Total previst: **218**. Les proves de classe completa continuen **NO EXECUTADES** en aquest ambient. Prova PHP 8.4.24 executada localment contra reproduccions fidels de `lineAmounts()`, `positiveId()` i la semàntica de `DecimalAmount`: **32/32 PASS** amb `php` i `php -n`, lint PASS. Aquests 32 no són els 218 casos del runner ni cobreixen una BD real. Errors de grup contradictori: 409 o 422 abans de cap cobrament, segons el tipus d'error.

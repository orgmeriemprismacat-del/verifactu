# UC-020a / UC-019 — Writer USOC de Secretaria: PDO i transaccions fail-closed

**Tall del 20/10/2026.** Repositori `orgmeriemprismacat-del/verifactu`. **Main comprovat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **PR de treball propietària:** [#1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052), HEAD previ `195431c7c433442b6708bc9390d4bc23d2a57830`; segueix DRAFT i **NO FUSIONADA**.

## Defecte i recorregut que cobreix

`UsocSecretaryValidationService` comprova els efectes financers SIF abans d'una decisió USOC i delega al `UsocSecretaryLegacyWriter` el canvi de `VALID_DESC`/tarifa a WEB. El writer és qui posseeix la transacció WEB, l'oferta immutable substitutiva ordinària/Alumne PrisMa i el **CAS** sobre la fila d'inscripció. Aquest pas és necessari per al recorregut UC-020a després de denegar afiliació USOC; no és una implementació del dret documental UC-020b.

Al codi anterior, els `prepare/execute/fetchAll` de `pending()` i de `sourceRow()` podien retornar `false` en `PDO::ERRMODE_SILENT`, sense distingir un error d'una cua buida o una matrícula absent. `PDO::query()/fetchColumn()` per comprovar el motor InnoDB del WEB o de la taula d'oferta podia retornar un valor indeterminat. **Especialment greu**, `beginTransaction()`, els dos camins de `commit()`, els dos UPDATE condicionats i el `rollBack()` no comprovaven `false`: una validació podia retornar-se com a acceptada quan la transacció no havia estat confirmada. `rowCount()` negatiu o una `PDOException` del recompte tampoc classificava correctament la indisponibilitat.

## Implementació mínima sobre fitxer canònic

| Peça | Blob SHA |
| --- | --- |
| `sif/src/Service/UsocSecretaryLegacyWriter.php` de main/#1052 abans | `67194b5ee63187416bc172cad8b4fd7e90a2aa0c` |
| `sif/src/Service/UsocSecretaryLegacyWriter.php` corregit en #1052 | `0aa9425ef9620ea679d814adf886f943f18aab47` |
| `sif/tests/run-uc020-usoc-writer-pdo-offline.php` (nou) | `73579bdce75b289fc12db0a7f99fd57f00a6acdf` |
| `sif/src/Exception/SifException.php` reutilitzat | `666b776e462322f5112b52908a178e9a026cc979` |

- `pending` i `sourceRow` exigeixen `prepare`, `execute`, `fetchAll` correctes, retornant `SifException::unavailable(503)` en errors silenciosos o `PDOException`; **una lectura correcta i sense files continua sent absent**.
- `assertTransactionalWeb` i la comprovació d'InnoDB de la taula d'oferta requereixen `query` i `fetchColumn` fiables. Una taula absent després de consulta vàlida conserva el conflicte, sense autoritzar mutacions sobre motor no transaccional.
- `apply` exigeix `beginTransaction() === true`, `commit() === true` i `rollBack() === true`. Un commit de resultat indeterminat **no confirma la decisió**: exigeix conciliació abans de reintentar o notificar. Si la transacció continua oberta es manté el rollback del `catch`; el seu error es tracta com a 503.
- Les dues actualitzacions `UPDATE inscripcions ... WHERE ... VALID_DESC = 0` mantenen els mateixos camps/condicions/parametres i ara exigeixen execució real. `rowCount=1` és èxit; 0 o més d'una fila continuen sent **409** de concurrència; recompte negatiu o error PDO és **503**.
- S'han conservat `TIPUS_DESC`, `VALID_DESC`, `USOC_PAYMENT_MODEL`, `A_PAGAR`, les signatures públiques, el cursor paginat a 25, els SQL/locks, els imports congelats, la verificació oferta USOC i el comportament de replay existent. **Cap canvi de política funcional o fiscal**.

## Evidència executada, amb límits clars

**Classe sencera** `UsocSecretaryLegacyWriter.php` carregada sota **PHP 8.4.24** des dels bytes exactes `0aa9425...`; excepcions SIF reals amb blob `666b776...`. Test amb dobles `PDO/PDOStatement` que no connecten a cap BD: **47 PASS / 0 FAIL**, exit 0; sintaxi del writer, de `SifException` i del runner **3/3 PASS**; hashes `git hash-object` byte-idèntics a GitHub.

El test usa un **doble controlat d'`UsocSecretaryDenialOffer`** per aïllar l'orquestració i el rollback del writer. **No** declara haver executat una altra vegada l'oferta real: la classe real ja disposa d'una regressió separada de **64/64 PASS** a [#1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052). Les 47 comprovacions cobreixen cua, 26 registres→25 visibles, inspecció, motor InnoDB, BEGIN, COMMIT amb i sense transacció oberta després del retorn fals, ROLLBACK, SQLSTATE nul/error, UPDATE, rowCount i les vies aprovació i denegació amb mock d'oferta.

**Primer resultat dels fixtures:** 44 PASS/3 FAIL a causa de l'error del doble `errorCode() ?? '00000'` (ignorava `null`) i dos índexs de preparacions erronis. Corregits **només els fixtures**, el mateix codi productiu passa **47/47 PASS**. [Evidència de resultats i limitacions](../../05-proves-i-evidencies/UC-020/2026-10-20-secretaria-writer-pdo-47-pass.md).

## Dependències i classificació de merge

- **#1052 és el front propietari** de l'oferta USOC corregida i del POST/PriceGuard. **#976 també inclou el fitxer antic d'aquest writer**, però no s'ha publicat cap implementació duplicada en aquella branca. Cal avisar del delta, conservar els dos commits i reconciliar selectivament.
- #1060 (checkout AP), #1162 (AP/SIF i saldo), #1143 (factura prepagament) i #963/#1156 (WEB/preview) continuen independents en DRAFT. La comprovació documental sensible #973 continua **PARCIAL** i pendent de decisions de tipus 5–8, rols, privadesa, retenció i fiscalitat.
- **NO EXECUTAT:** MySQL/InnoDB real, dues sessions, callbacks Redsys/SMTP, AEAT/PDF/QR, HTTP/HMAC, entorns DEV/PRE/PROD, permisos, migracions, flags, FTP o desplegament.

**Estat:** codi i regressió OFFLINE preparats per revisió en la PR propietària. **UC-020 global PARCIAL / NO-GO.** No fusionar ni donar per verificat sense gates conjunts.

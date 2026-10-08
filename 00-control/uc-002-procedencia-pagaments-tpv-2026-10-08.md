# UC-002 — procedència i separació dels mòduls (2026-10-08)

Estat: pla de desenvolupament, **no és certificació de producció**.

## Fonts de codi

| Categoria | Referència | Interpretació |
| --- | --- | --- |
| ORIGINAL importat | `codi-drive/intranet-actual/` a commit `e71958b3026549bde09fb4b25f2ec3ba370937ec` (22/09/2026) | Snapshot recuperable; no certifica exactament el desplegament productiu |
| LLEGAT MODIFICAT | `codi-drive/intranet-actual/` a `main` | Nom de carpeta històric: ja conté canvis SIF |
| DESENVOLUPAT | `main` + SHA auditat o branca feature | Codi executable del repositori; no implica desplegament |
| TEST | SHA + resultat CI/MySQL | Entorn i evidències, no duplicació de carpeta |
| PREPROD | SHA desplegat + migracions + prova | L'entorn de validació exigeix registre de release |
| PROD | SHA/release i comprovació operativa | No inferir de `main` |

El `Intranet.php` del snapshot inicial no acredita el cos dels mètodes. Cal recuperar l'original operatiu d'una font fiable abans de dibuixar-ne lògica interna.

## Dues superfícies independents

**Passar pagaments** — `/alumnes/pagaments/`: cercar factura/alumne, veure saldo i estat SIF, cobrar transferència/manual, tractar fraccions, saldo i derivar UC-104/105. Comandes POST autenticades i idempotents, lectura posterior del SIF, sense mutacions econòmiques a BD legacy. UC-002, UC-004, UC-022, UC-023, UC-024 i derivacions.

**Analitzador TPV** — superfície pròpia a definir: importar/normalitzar CSV, SHA256, comparar `redsys_notifications`, `payment_transaction`, `payment_allocation`, desar `reconciliation_run` i `reconciliation_item`, classificar `MATCHED/PENDING/CONFLICT/MISSING_SOURCE`. Importar CSV no genera automàticament cap `CHARGE`. UC-025/025a, amb UC-003/063 relacionats.

## Regles dels diagrames

- ORIGINAL: codi del commit d'importació; assenyalar parts absents.
- ACTUAL PROD: únicament el desplegament observat i datat.
- DESENVOLUPAT: codi GitHub amb SHA.
- FINAL: especificació objectiu, distingint explícitament pendent i implementat.
- Els diagrames UC-002 de 2026-10-03 són una fotografia històrica, no una representació fiable del `main` posterior.
- Regenerar classes i seqüències incorporant `registerPaymentInTransaction`, autenticació, rols, `PaymentActionGateway`, `findByExternalReceipt` i `payment_external_receipt_claim`.

## Inventari i treball pendent

1. Mapar tota la pàgina `alumnes-pagaments.php`, JS i AJAX per secció, control i acció, amb consulta i mutació BD.
2. Separar les pantalles, les rutes i els permisos de Passar pagaments i Analitzador TPV.
3. Contrastar les BD legacy i SIF i establir propietari de cada taula i sincronització.
4. Provar idempotència, rebut extern, concurrència, auditoria, cobrament parcial, família rectificada i atribució per inscripció.
5. Reconciliar fitxa UC-002 1.2, inventari, matrius i UML amb SHA vigent.
6. Evidenciar CI, MySQL, preproducció i release productiva per separat.

No s'ha canviat codi executable, BD, desplegaments ni la branca `main`.

# Lot 3 — context d’inscripcions i moviments assignats

**Data:** 25/10/2026, hora de referència Europe/Madrid. **Branca:** `feat/intranet-invoice-treatment-review-20261024`; base del lot `2538a2735140006137fc3d6d4e062088af10097b`. Continuació sol·licitada expressament per la responsable («continua»), dins l’auditoria i reconstrucció de negoci inicial. Es mantenen les decisions de 18/06/2026 i l’aprovació humana fiscal de #1296; cap regla fiscal nova.

## Comportament implementat

La revisió de factura mostra dues seccions de només lectura, a partir de la resposta UC-007 **ja autoritzada**:

- **Relacions amb els orígens:** tipus i referència d’origen, tipus de relació, factura propietària, procedència directa o heretada, relació històrica i IDPAG. No es compten alumnes a partir del nombre de files ni es dedueix l’estat acadèmic d’una inscripció. Els identificadors grans continuen com a text exacte.
- **Moviments econòmics assignats:** UUID de moviment, data, tipus, mètode, import total de la transacció, import assignat a la factura, tipus d’assignació i estat registrat. Cada fila correspon a una assignació; un UUID de pagament pot repetir-se. No se sumen, dedupliquen, neguen ni transformen imports, i no es calcula saldo retornable ni s’acredita una devolució per mostrar una fila.

Aquesta és una ampliació explícita de la projecció mínima del lot 1: abans s’ometia el bloc complet de pagaments; ara s’exposa únicament una allowlist contextual. **El payload brut de pagaments continua exclòs**, incloses referències bancàries, banc, `PROVIDER_REF`, `DS_ORDER` i altres camps no necessaris. No es consulten taules addicionals, participants o dades personals fora de la projecció SIF.

Els fets de l’esborrany continuen locals i no s’envien. Cap relació, tipus de moviment, estat de ledger o import activa la classificació fiscal ni una operació econòmica. Els controls fiscals segueixen bloquejats fins al contracte UC-074.

## Contracte canònic i comprovacions

`InvoiceReadRepository::findResolvedRelations` retorna el graf efectiu per a la factura consultada. `RESOLVED_FOR_UUID` és aquesta factura; `UUID_FACTURA` és la propietària de la relació, que pot ser l’original rectificada. `findPayments` retorna el JOIN d’assignacions amb transaccions: `IMPORT` és el total de transacció i `IMPORT_ASSIGNAT` és l’assignació de la fila. Les files de pagament no inclouen UUID de factura: el vincle prové de la consulta SIF autoritzada, no d’un camp inventat pel consumidor.

El nou projector pur `InvoiceTreatmentContextProjection`:

1. Utilitza exclusivament `resolved_relations`, sense fallback a les relacions brutes o dades WEB.
2. Valida l’UUID de resolució contra la factura consultada. `DIRECT` exigeix propietària igual; `RECTIFIED_ORIGIN` admet propietària original diferent i conserva aquesta procedència. Una relació vinculada a una altra consulta o un graf incoherent produeix 502 **abans de retornar cap detall**.
3. Exigeix col·leccions llista, files objecte i UUIDs vàlids. Files malformades no s’ometen silenciosament. Manté ordre i duplicats.
4. Conserva imports `DECIMAL` canònics com a strings exactes de dos decimals, inclosos zero i negatius. Imports absents, floats o formats no canònics queden desconeguts (`null`), sense arrodoniment ni càlcul.
5. Projecta només els camps indicats, sense autoritat per registrar/refundir/reassignar diners. `InvoiceTreatmentReview` el crida després de validar la factura i la rerelectura per número; la resposta incorrecta no pot filtrar files parcials.

## Dades buides i privacitat

La política SIF `ResolvedInvoiceVisibilityPolicy` retorna explícitament arrays buits amb projecció **MINIMAL**. Per tant, un array buit no prova que no existeixin inscripcions, cobraments o devolucions:

| Estat del DTO | Significat de presentació |
| --- | --- |
| `NOT_EXPOSED` | Col·lecció absent/null a la resposta: dades no disponibles en aquesta resposta. |
| `EMPTY_PROJECTION` | La resposta exposa zero files; no distingeix buit real de dades ocultes per visibilitat. |
| `ROWS_EXPOSED` | Es mostren les files autoritzades retornades, amb els seus valors desconeguts si escau. |

El render usa `textContent`, taules amb capçaleres i caption, i contenidor adaptable. Errors, canvi de factura/criteri, neteja i respostes antigues eliminen també aquest context. Rebutjar el descart d’un esborrany conserva el mateix context de la factura actual. No es creen nous links d’edició, tokens, storage ni requests de dades.

## Fitxers i dependències

- Nou `intranet/InvoiceTreatmentContextProjection.php` i test pur dedicat.
- `InvoiceTreatmentReview.php` afegeix les dues col·leccions a la resposta; `InvoiceTreatmentReviewRuntime.php` comprova la nova dependència abans de carregar el consumidor.
- JS/CSS propis renderitzen el context; assets de pàgina `v=3` per evitar una còpia anterior en cache.
- Proves PHP i HTTP existents s’amplien amb fixtures canòniques, sense retirar els casos previs.

Les refs reconsultades de #1296, #1313 i #880 conserven els SHA documentats als lots previs; `main` segueix `175bb506144a2b13223f310a83e5a79e8eb4536f`. Els diffs d’aquestes PR i de la candidata de consulta Intranet no se solapen amb els camins afectats. L’inventari global de PR OPEN continua sense poder-se verificar per la denegació API documentada, i no s’ha assumit que una ref equivalgui a una PR oberta.

SIF, monòlit, `original/`, `codi-drive/`, JS fixat per SHA, gates/pins compartits, `sifRectificarFactura.php` i tombstones fiscals romanen intactes. Cap migració, flag, pin o credencial operativa configurada.

## Validació executada

Ordres des de l’arrel, amb PHP 8.4, Node i Chromium locals:

```sh
php intranet/tests/test-invoice-treatment-review.php
php intranet/tests/test-invoice-treatment-context.php
node intranet/tests/invoice-treatment-review.test.cjs
python3 intranet/tests/test-invoice-treatment-review-http.py
```

Amb el wrapper preparat: `source /workspace/cloud-setup/test-env.sh`; per al servidor Python `PHP_BINARY=/workspace/cloud-setup/bin/php`. Els permisos i serveis dels fixtures són temporals i sintètics, no una activació dels entorns PrisMa.

| Prova | Resultat | Abast real |
| --- | --- | --- |
| Consumidor backend preexistent | **90 PASS / 0 FAIL** | Cerca, autorització simulada, identitat i projecció; conserva els casos previs. |
| Projector de context | **58 PASS / 0 FAIL** | Graf, UUID, imports exactes, identificadors grans, duplicats, dades malformades i política MINIMAL canònica real, sense BD. |
| Chromium real | **33 grups PASS / 0 FAIL** | 25 previs + context directe/heretat, repeticions, XSS, redacció i neteja. Transport simulat. |
| HTTP real | **38 PASS / 0 FAIL** | Proxy/gate reals, dades autoritzades de fixture, graf aliè, col·lecció malformada, MINIMAL i dades no exposades. |
| Composició Chromium→PHP | **PASS** | Navegació, cerca, assets `v=3` i les dues seccions amb orígens/assignacions de fixture. |
| Lint PHP afectat | **6/6 PASS** | Inclou projector i proves dedicades; no substitueix validació funcional. |

[Evidència local del lot](implementacio-lot3-proves.log). **FAIL final executat:** cap entre aquestes proves; això no acredita els àmbits ajornats.

**NO EXECUTAT / AJORNAT:** dades i rols reals de PrisMa, BD i HMAC contra PAY-DEV, verificació financera de devolucions, concurrència d’entorn, integració UC-074/005, Moodle/SMTP/Redsys/AEAT/hosting. No s’executa cap moviment o baixa per provar aquest render.

**DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT:** sí, amb els límits anteriors. **ACTIVAT / DESPLEGAT:** no. Circuit fiscal complet pendent d’UC-074 i permisos/proves reals. La branca es publica per Git; la PR draft continua pendent de l’accés API, sense presentar-la com a creada.

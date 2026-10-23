# UC-002 — Certificació acotada de desenvolupament: cobrament sobre factura existent

**Data de revisió:** 23/10/2026  
**Decisió d'estat:** **DESENVOLUPAMENT COMPLET EN BRANCA** només per al cobrament ordinari manual/transferència sobre **factura SIF F1/A ja emesa**. **UC-002 global continua PARCIAL**; **release NO-GO**, sense integració a `main`, E2E, dades reals, SMTP o desplegament.

## Fonts i SHA d'aquesta certificació

- `main` contrastat: `cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. Des del punt de partida de #903 hi ha 41 commits a main i 38 paths additius/modificats d'UC-087/UC-088, sense solapament de paths amb els serveis UC-002 revisats. **La divergència Git encara exigeix reconciliació abans d'un eventual merge**.
- Propietari: [PR #903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903), branca `fix/uc002-confirmed-workspace-projection-20261015`.
- Mirall de composició: [PR #1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), branca `integration/uc002-903-1167-1214-snapshot-20261021`. No és una branca funcional competidora ni un GO a main.
- Guard fiscal bloquejant abans del cobrament: `Uc002ManualInvoiceScopeGuard.php` blob `f19f36d49b6e402d3cb234d8ce1a4fd024076d43`.
- Proves del guard ampliades: `run-uc002-manual-fiscal-scope-no-db.php` blob `3e6517fb2f31da5f79c6395cad8159bedd52ee23`.
- Writer d'assignació i replay: `PaymentEnrollmentFundAllocationService.php` blob `7090dbd90bf57f359885ed5e839f491ee905812e`.
- Proves de lot/replay: `run-uc002-net-capacity-offline.php` blob `df046504100f2002d14e26e290d427ef09d51e63`.
- Els quatre blobs anteriors s'han rellegit a **#903 i #1218** i són byte-idèntics per SHA GitHub.

## Revisió final del codi i correccions

**Defecte de codi trobat i corregit en aquesta revisió:** el guard d'origen SIF validava `SOURCE_TYPE` però **no llegia sota lock l'estat fiscal vigent de la factura**. Ara el mateix PDO transaccional bloqueja `factura` amb `SELECT ESTAT_FACTURA, TIPUS_FACTURA, TIPUS_SERIE ... FOR UPDATE` i només permet `ISSUED / F1 / A`, abans de l'autorització ordinària de cobrament. Una factura absent, DRAFT, RECTIFIED, F2 o de sèrie R dona conflicte abans d'insertar diners. Regressions negatives afegides al runner propietari.

**Cobertura funcional del subflux revisada:**

1. **Origen i identitat:** workspace llegeix i revalida la factura, rols, CSRF i actor; API signada revalida família i factura emesa sota bloqueig. Ni URL/GET antic ni dades d'atribució del navegador són autoritat fiscal.
2. **Cobrament i factura:** `PaymentService` + `PaymentRepository` guarden `CHARGE CONFIRMED`, assignació `payment_allocation` i estat de cobrament; la mateixa transacció del `PaymentActionGateway` incorpora el lot per inscripció i auditoria terminal. Sense crear una segona factura ni desbordar el pendent.
3. **Distribució:** `OrderedEnrollmentPaymentPlan` calcula repartiment estable per matrícula a partir del ledger sota locks, amb cèntims exactes; descomptes explícits, topologies ambigües, familiars especials i cobertura absent fallen tancats.
4. **Idempotència:** claus de comanda i rebut extern conservades, `UUID_PAYMENT` original, mai redistribució en replay. Si un CHARGE confirmat no conserva lot, 409 i sense backfill. Factura, línia, matrícula, import, ordre i moneda del lot han de coincidir.
5. **ACK i errors:** només ACK SIF coherent confirma; resposta contradictòria, timeout o error després del dispatch manté comanda en reconciliació. Fallar la relectura del workspace no esborra un rebut prèviament confirmat.
6. **Postcommit i recuperació:** projector WEB llegeix els lots SIF confirmats després del COMMIT SIF, publica un resum revalidat sota locks i no torna a registrar CHARGE. Error WEB/COMMIT ambigu -> PENDING/REVIEW i eina CLI privada de consulta/recuperació per factura.
7. **Release:** `503` predispatch deliberats al workspace/POST/modal/notes, `410` als mutadors GET legacy; opt-in de projector OFF. No eliminar aquests gates abans de l'acceptació conjunta.

## Evidència real d'aquesta revisió

- **PASS estàtic 21/21** de presència/ordre de contractes de cobrament, locks, guard d'origen, assignació, replay, ACK, postcommit, 503/410 i proves existents.
- **PASS estàtic 12/12** de nou lock fiscal F1/A, regressions d'estat negatiu, integritat de miralls i protecció de replay.
- Aquests comptatges són comprovacions de **lectura i assercions sobre text de fonts GitHub**, **NO proves executades de PHP o de BD**. Les regressions afegides ara són codi test escrit, no acreditades com a PASS natiu.
- **NO EXECUTAT en aquesta certificació:** `php -l`, suites PHP/Node completes, PHPUnit, PDO real, MySQL8/dues sessions, HMAC/ACL/CSRF HTTP darrere 503, navegador, concurrència, POST/ACK i fallada WEB real, recuperació CLI amb dades, AEAT/PRE/PROD.

## Separació obligatòria d'estats

| Element | Estat |
|---|---|
| Contracte i recorregut de cobrament sobre factura existent | DOCUMENTAT |
| Desenvolupament d'aquest subflux acotat (en branques #903/#1218) | **COMPLET EN BRANCA** al SHA revisat, subjecte a regressions |
| Regressions de les correccions recents | ESCRITES; NO EXECUTADES |
| Verificació estàtica de fonts i guards | REALITZADA, abast delimitat |
| Verificació funcional MySQL8/HTTP/DOM i acceptació conjunta | PENDENT |
| Integrat en `main` | NO |
| Desplegat / flags activats / 503 retirats | NO |

**No es declara completa tota UC-002.** No inclou: emissió de primera F1 manual (UC-023/#929), SAVE_SEND del modal (notes/outbox HOLD_POLICY, #1167), activació del modal (#1130), notificacions UC-058 (#969/#1221), altres actualitzacions de journal UC-047 (#946), claims, PACK/GRUP/USOC, reversals o reassignacions UC-105. Són fronts propis i **no són precondició per certificar el desenvolupament del cobrament ordinari aquí acotat**; sí poden formar part de l'acceptació conjunta per a release.

## Governança

Aplica `AGENTS.md`, `DEC-FRAC-2026-10-11-01/03/05`, idempotència i el protocol DEC-GOV. La comprovació de factura ja emesa implementa la regla funcional existent, no introdueix una nova política fiscal. **La certificació d'un desenvolupament en branca NO és una aprovació fiscal ni un GO de posada en marxa.** No merge, DDL, FTP, flags, correus ni cobrament real.

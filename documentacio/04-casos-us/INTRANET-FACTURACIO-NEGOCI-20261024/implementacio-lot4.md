# Lot 4 — navegació entre factures originals i rectificatives

**Data:** 25/10/2026 (Europe/Madrid). **Base:** `0650f830a5e0fff1924ede4be2d1a895dd6daf16`, branca `feat/intranet-invoice-treatment-review-20261024`. Continuació expressament demanada per la responsable («continua»), dins el mateix front de reconstrucció de la pantalla antiga. No es modifica el classificador UC-074 ni cap executor fiscal/econòmic.

## Comportament implementat

La revisió mostra les relacions registrades entre **original i rectificativa** i permet obrir qualsevol factura vinculada mitjançant una nova consulta UUID. Cada fila mostra els dos extrems explícits; no s’assumeix que una relació sempre toqui directament la factura actual. La factura oberta queda marcada com a «Factura actual», sense botó redundant.

Cada botó de navegació passa pel mateix endpoint de lectura amb una petició `{uuid_factura}` nova. Sessió, origen i política SIF de la factura destí es tornen a validar; pertànyer a la família **no concedeix** permís per consultar-la, rectificar-la o retornar diners. No es fa cap consulta de detall del destí fins al clic.

Si hi ha fets a l’esborrany, navegar demana confirmació **una sola vegada**. Rebutjar-la conserva factura, criteri, camp i esborrany. Acceptar-la canvia a UUID, descarta els fets i inicia la lectura independent. Errors 401/403/409/5xx eliminen les dades anteriors; les respostes tardanes no poden substituir la consulta nova. La URL no rep UUID, fets o permisos nous.

## Contracte de família canònica

`InvoiceReadRepository::findRectifications` expandeix la **família completa** de factures. Una resposta pot contenir germans, diversos nivells i files on cap extrem sigui la factura consultada. No es copia l’heurística antiga que escollia un extrem segons una comparació local amb la factura actual.

`InvoiceTreatmentContextProjection` afegeix `fiscal_family` a partir de `rectifications`, amb estats neutrals `NOT_EXPOSED`, `EMPTY_PROJECTION` i `ROWS_EXPOSED`. No recorre relacions brutes, moviments o l’esdeveniment UC-074 per inventar una família absent. La política MINIMAL continua retornant projecció buida, que no acredita inexistència de rectificatives.

La projecció conserva ordre i files duplicades, i només exposa UUID/número dels dos extrems, motiu, mode i data registrats. Exclou `DETAILS`, ID intern i camps no aprovats. Valida UUIDs, llista/files, autoreferències i que **tot el graf estigui connectat** amb la factura consultada, mitjançant recorregut no dirigit. Components injectats o desconnectats → 502 abans de retornar detall.

Aquest control comprova coherència de la resposta de consulta; **no és un validador de legalitat fiscal ni una autorització d’emissió**. Relacions històriques multinivell, duplicades o cícliques connectades es poden llegir sense aprovar que siguin executables. Cap política R→R, R2/R5/F3, anul·lació registral o devolució es relaxa per mostrar-les.

## Fitxers i límits

- `InvoiceTreatmentContextProjection.php`: projecció i graf; nou `tests/test-invoice-treatment-family.php`.
- JS/CSS propis: taula accessible, dos extrems explícits, botons només de consulta i reutilització del mateix camí de peticions amb abort/generació.
- Pàgina amb assets `v=4`; proves de navegador/HTTP ampliades.

S’han reconsultat les refs #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c`, #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2` i #880 `ce3f64160f71cb7ff30f89475e36744d76fcb600`, sense canvi ni solapament als camins afectats. `main` continua `175bb506144a2b13223f310a83e5a79e8eb4536f`. La consulta global d’OPEN segueix limitada per l’accés API documentat; no s’assumeix estat obert per existir una ref.

No es modifiquen SIF, client intern, endpoints, rols, pins/gates compartits, monòlit, JS fixat per SHA, `original/` o `codi-drive/`. Els endpoints fiscals antics continuen retirats. Proposta/aprovació continuen pendents del contracte UC-074 i dels permisos reals; llegir metadades no habilita cap acció fiscal.

## Proves executades

```sh
php intranet/tests/test-invoice-treatment-review.php
php intranet/tests/test-invoice-treatment-context.php
php intranet/tests/test-invoice-treatment-family.php
node intranet/tests/invoice-treatment-review.test.cjs
python3 intranet/tests/test-invoice-treatment-review-http.py
```

Amb les eines de l’entorn preparat: wrapper PHP de `/workspace/cloud-setup/bin/php` o PHP 8.4 al PATH; `PHP_BINARY` per al servidor que inicia Python. [Evidència local del lot](implementacio-lot4-proves.log).

| Prova | Resultat | Abast real |
| --- | --- | --- |
| Regressió backend/context | **90 + 58 PASS / 0 FAIL** | Cerca, identitat, dades de context i política MINIMAL, sense BD. |
| Projecció de família | **41 PASS / 0 FAIL** | Original/rectificativa, consulta des d’un extrem intermedi o fulla, germans/multisalts, duplicats, dades malformades, desconnexió i redacció. |
| Chromium real | **40 grups PASS / 0 FAIL** | 33 previs + navegació als dos extrems, UUID correcte, descart únic, denegació, dades no exposades i resposta antiga de navegació. Transport simulat. |
| HTTP real | **41 PASS / 0 FAIL** | Proxy/gate reals i família de fixture; graf desconnectat/autoreferència rebutjats, permís de destí denegat. |
| Composició Chromium→PHP | **PASS** | Consulta per número, clic rectificativa→original i denegació posterior, sense dades antigues ni efectes. Sessió i SIF simulats. |
| Lint PHP afectat | **3/3 PASS** | Projector, pàgina i test nou. |

**FAIL final executat:** cap entre les proves indicades. **NO EXECUTAT / AJORNAT:** sessió/rols reals de PrisMa, HMAC/BD contra PAY-DEV, concurrència distribuïda, execució UC-074/005, Moodle/SMTP/Redsys/AEAT/hosting. Les proves locals no validen aquests entorns ni l’emissió de cap document.

**DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT:** sí, amb els límits anteriors. **ACTIVAT / DESPLEGAT:** no. Cap merge, migració, FTP, flag o pin operatiu. Branca publicada per Git; la PR draft continua pendent de l’accés API, sense número de PR confirmat.

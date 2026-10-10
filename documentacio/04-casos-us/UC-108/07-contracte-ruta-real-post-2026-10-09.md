# UC-108 — Correcció crítica del contracte de ruta JS ↔ POST

Data: 09/10/2026. Branca: `fix/uc-108-route-contract-2026-10-09`.

## 1. Evidència comparada amb les fonts reals

- `web/js1619773569/mostrarInscripcionsTastets.min.js` (blob `5f8206670714c9fab633bf9debcfcbd092e13177`) parteix d'una ruta com `/inscripcions/tastets/tastet-neuro` i executa literalment `vectUrlPagina = urlPagina.split('/')`, després `urlPagina = "/" + vectUrlPagina[2] + "/" + vectUrlPagina[3]`. El POST envia **`url: urlPagina` = `/tastets/tastet-neuro`**.
- `codi-drive/web-actual/ajax/mostrar_inscripcio_tastets.php`, blob `acbd5af3bcd798771e4543aa0995d3e7f67a9c4b`, cerca primer `amigable.URL` de la pàgina d'inscripció i després `/tastets/{slug}` per verificar el tastet actiu. El handler `enviarInscripcioTastet.php` també resol `buscarPagina('/tastets/'.$slugTastet)`.
- `web/Uc108SubmissionBoundary.php`, promocionat a PR #319, blob anterior `e0bf4d1b186233d053764cafd531662031be7437`, acceptava erròniament només **`/inscripcions/tastets/{slug}`**. Per tant, **rebutjava els POST correctes del client candidat**, malgrat les proves anteriors de 21/21 (que repetien la mateixa hipòtesi equivocada).
- `original/`, `codi-drive/`, `sif/` intactes. No s'ha verificat el desplegament real dels assets, ni el catàleg complet de slugs en MySQL.

## 2. Canvi implementat (codi, no cutover)

El parser pur `Uc108SubmissionBoundary::parse()` ara exigeix **`/tastets/{slug}`** (amb barra final opcional). Manté les restriccions sobre GET/PUT, tipus de camps, NIF/NIE, confirmació email, longitud del slug i protecció contra URL absoluta, query, path traversal i separadors codificats.

**No** accepta la ruta de pàgina sencera al body: el navegador ja l'ha reduïda; exigir totes dues formes sense necessitat faria més ambigu el contracte. El resultat segueix retornant `tastetRoute='/tastets/{slug}'` i `claimedCourseCode` no autoritatiu. El handler futur ha de revalidar contra `amigable` + `reptes`.

## 3. Proves executades i identitat de contingut

| Element | SHA verificat | Evidència |
|---|---|---|
| `web/Uc108Validation.php` preexistent | `bc2498fedd8b64c8707b3333ac4c285fb61e7487` | Reproduït sense canvis |
| `web/Uc108SubmissionBoundary.php` corregit | `ff77d26e87efeefc0ff18970228afb01a2897677` | PHP 8.4 `php -l` sense errors |
| `web/tests/uc108_submission_boundary_test.php` | `880449351c8a7fdb8453ea7c9099fd743713ba39` | PHP 8.4 `php -l`; **24/24 comprovacions correctes** |
| `web/tests/uc108_frontend_contract_test.js` | `20bf45cdd99011cf5ac196030c7cdf26e88a3805` | V8 amb els assets de GitHub: **11/11 comprovacions** |

S'han confrontat els hashes `git hash-object` locals dels tres PHP amb els SHA GitHub **byte a byte**. El test de JavaScript utilitza els blobs remots de la mateixa branca i comprova la transformació concreta `vectUrlPagina[2]/[3]`.

**Límit:** no s'han executat HTTP, MySQL, SMTP, Moodle ni proves de navegador amb xarxa. Les 24/24 són unitàries del parser; les 11/11 són comprovacions del codi client (no E2E). Cap prova acredita producció ni resol B01/B03/B04/B05.

## 4. UML de la correcció

```mermaid
sequenceDiagram
  actor U as Participant
  participant P as Pàgina /inscripcions/tastets/slug
  participant J as JS mostrarInscripcionsTastets
  participant V as Uc108SubmissionBoundary
  participant H as Handler futur pendent
  U->>P: Obrir formulari
  P->>J: URL pathname
  J->>J: extreure /tastets/slug
  J->>H: POST url=/tastets/slug
  H->>V: parse('POST', post)
  V-->>H: tastetRoute=/tastets/slug
  Note over H,V: La integració d'aquest parser al handler NO existeix encara
```

## 5. Gates que continuen oberts

- Validar els slugs reals que poden contenir caràcters fora de `[a-z0-9-]`; la regex és explícitament provisional i fail-closed.
- Implementar el PHP mutador a `web/ajax/` després de corregir B01/B03 i comprovar DDL `inscripcions_reptes`.
- Integrar `Uc108AtomicEnrollment` amb consulta de duplicats, transacció MySQL real, índex o control de writers, outbox i SMTP.
- Integrar confirmació v2/POST i respectar baixes UC-125; provar Moodle i operació manual de secretaria.
- Coordinar CI general amb PR #308, sense atribuir-li PASS fins que hi hagi evidència per SHA.

**Semàfor:** contracte de ruta entre JS candidat i parser pur **CORREGIT i PROVAT aïlladament**; **UC-108 NO-GO** per a producció.

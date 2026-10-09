# UC-006 · Auditoria de la pantalla «A TORNAR» i de l'anul·lació llegades

**09/10/2026, auditoria estàtica sobre `main@d0bb549aa1d7229ffcc230beca2d1e1fbc651431`.** El contingut de les còpies `codi-drive/intranet-actual/` existeix al repositori, però **no s'ha verificat que coincideixi amb producció**. No s'ha executat cap petició ni mutació real. **Fitxer destinat a documentació vigent parcial**, no habilita el flux legacy.

## P03 · Pàgina, modal, acció, endpoint i classe

| Pas | Ruta (còpia de contrast) | Entrada/sortida | Font i SHA de blob |
|---|---|---|---|
| Carregar pantalla | `alumnes-factura.php` | HTML «Consulta de factures SIF», JS `/js/alumnes-factura.js?ver=1.5`, flag UI `SIF_UC005_RECTIFICATION_UI_ENABLED` | L11–17, L25–62; `46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc` |
| Cercar/mostrar factures | `js/alumnes-factura.js` | `uc007SifSearch` a `sifFactures.php` POST, consulta SIF read-only amb fallback legacy de lectura | L244–328, L398–610; `967395873d063b2b6564c331878c4b9e6a7a02bf` |
| Obrir modal anul·lació legacy | `js/alumnes-factura.js::mostrarModalAnulaFactura()` | GET a `mostrarModalAnulaFactura_Factures.php` | L1029–1042, mateix blob |
| Modal (backend) | `ajax/alumnes/mostrarModalAnulaFactura_Factures.php` | ID legacy, `SifLegacyInvoiceMutationGuard::assertLegacyMutationAllowed`; retorna modal `Intranet::modalAnularFactura_Factures` | L17–27; `b4e57599e88a35bd8734a3466e98b55d6967fa27` |
| Botó modal «A TORNAR» | `js/alumnes-factura.js` | L1043–1103: importa `tornar`, `dataAnulacio`, `obs`, valida frontend i envia AJAX POST | `967395873d063b2b6564c331878c4b9e6a7a02bf` |
| Endpoint de mutació | `ajax/alumnes/anularFactura_Factures.php` | POST, sessió, `assertSameOrigin`, `assertCanEdit`, `assertLegacyMutationAllowed`, crida `Intranet::anularFactura(id,tornar,dataAnulacio,obs)` | L10–70; `3b9828ad37771a1b465dd14e0188f2107472ddeb` |
| Guard compartit | `SifLegacyInvoiceMutationGuard.php` | Consulta UC-007 i bloqueig de factura amb identitat SIF **només quan** `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1`; sense consulta o resposta vàlida → fail-closed en mode protegit | L10–57, L95–143, L199–239; `15cd5532ce058a68938c2e80593d5c9a61d9b99d` |

## P03 · Comportament que es pot demostrar, i el que NO

- La cerca actual elimina botons `.anula-factura` dels resultats llegats a `js/alumnes-factura.js` L919–922, i la consulta informativa treu controls d'edició L969–973. **Això només afecta la UI**: el mètode de modal i l'endpoint de mutació encara existeixen al codi de la còpia.
- L'endpoint `anularFactura_Factures.php` **manté un writer legacy real**. `Intranet::anularFactura()` insereix una factura negativa a la BD web i modifica pagaments/observacions de les inscripcions. No hi ha evidència que aquestes escriptures siguin un `REFUND` SIF confirmat, un `REFUND_EXIT` de ledger ni una rectificativa UC-005; són **operacions llegades independents**.
- En el guard `SifLegacyInvoiceMutationGuard::enabled()`, l'activació depèn de `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` amb valor per defecte `0`. Si el flag no és actiu, `assertLegacyMutationAllowed()` retorna sense consultar SIF. **Aquesta configuració real d'entorn és NO VERIFICADA**; si estigués inactiva, el writer no quedaria protegit per aquesta comprovació SIF.
- `LegacyInvoiceMutationAuthorization::assertSameOrigin()`, blob `ecaa201f0c55ee776ac048afac13f330ea6d3799`, exigeix `X-Requested-With: XMLHttpRequest` i revisa Origin/Referer quan hi són. L'endpoint examinat no valida un token CSRF de sessió explícit, a diferència dels endpoints canònics baixa/canvi. Això és un gap de defensa en profunditat a contrastar amb els controls reals del navegador i del servidor. No interpretar automàticament absència de token com una vulnerabilitat explotable sense prova.
- La funció JS `mostrarModalAnulaFactura` pot ser codi llegat sense consumidor de botó en el flux UI ordinari; cal inventariar tots els consumidors/entrada directa abans de retirar-la.
- El procediment original/actiu a producció, la presència exacta de `Intranet::anularFactura` i els seus writes SQL, l'estat de la factura afectada i la política fiscal de «A TORNAR» **requereixen contrast addicional**.

## P03 · Traçat SQL del writer `Intranet::anularFactura` (font contrastada)

S'ha consultat complet el fitxer `codi-drive/intranet-actual/Intranet.php`, blob `daf685915414f923cec6becf07a20b127d52ee2f` a main (39.513 línies), i localitzat:

| Línies | Acció/executora | Taules o efecte deduïble |
|---|---|---|
| 15050–15131 | `modalAnularFactura_Factures()`, `__mostrarInput` | Presenta import «A TORNAR» inicial igual a l'import original; entrada editable i data |
| 15144–15178 | `anularFactura()`, `buscarInfoFacturaId`, `buscarInfoFactInsc2` | Llegeix factura i inscripcions llegades; determina nombres d'inscripcions relacionades |
| 15182–15216 | `buscarLastOrdreFact` i `R + anyFiscal + nouOrdre` | Calcula manualment la numeració fiscal de factura negativa, sense lock/seqüència central visible al mètode |
| 15219–15235 | `insertFacturaAut`, `$importDev = 0 - floatval($tornar)` | **INSERT de factura negativa** a la BD web |
| 15238–15286 | `updPayInscrByIdPag2`, `updPagObsByIdPag`, `updInscDataPagAnulFact` | **UPDATE** de pagament, observacions i data de pagament en inscripció individual |
| 15289–15376 | `searchMembresGrup2`, `updPayInscr2`, `updDateInscr`, `updInscFraccAnulFact` | Reparteeix import entre membres packs/grups amb **segona connexió** `ConnexioWeb` |
| 15379–15405 | `updObsFact` | Marca observacions de factura original com «Retornada» i retorna missatge d'èxit |

**Integritat transaccional:** al cos `anularFactura()` no hi ha `begin_transaction` / `commit` / `rollback`, i `ConnexioWeb::connectarBD()` (blob `052103d697b65c2836695a35acfb3344ad756d9f`) obre una connexió `mysqli` sense desactivar explícitament autocommit. La ruta usa fins i tot dues connexions en packs/grups. Sense una transacció distribuïda comprovada, una excepció després de crear la factura negativa podria deixar pagaments només parcialment ajustats. **P1 de consistència potencial contrastat al codi**, no fallada reproduïda en base de dades.

**Concurrència/numeració:** la consulta `buscarLastOrdreFact` seguida de `nouOrdre = lastOrdre + 1` no mostra lock fiscal; cal verificar constraints i triggers abans de concloure que es poden duplicar números. Tot i així, **no equival a la numeració immutable central SIF**.

**Abast de dades:** `buscarInfoFactInsc2` consulta `numInscripcionsRelacionades` i només entra al repartiment de cobrament quan és una única relació (L15238). Cal revisar el comportament exacte per factures compartides; no declarar correcta la distribució de fons.

Per tant, es confirma que «A TORNAR» és un **flux de mutació econòmica i fiscal llegat independent del SIF**, i no simplement una representació visual d'un refund existent. No es pot incorporar a `intranet/` sense reformular la frontera UC-005 + UC-006 + UC-028.

## Troballes i decisions

| ID | Severitat | Problema | Decisió |
|---|---|---|---|
| U006-P1-06 | P1 condicional de configuració | `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` és opt-in; en mode OFF l'endpoint no bloqueja factures ja governades per SIF | **NO-GO si es pretén tall SIF** fins evidència del flag per entorn i cobertura de factures; preparar preflight/config fail-closed verificable amb les UC-005/007 |
| U006-P2-03 | P2 | Modal `A TORNAR` i writer encara presents encara que UI ordinària retiri `.anula-factura` | Inventariar accessos alternatius i read/write `Intranet::anularFactura`, decidir desactivació/bridge fiscal UC-005 i refund UC-028 |
| U006-P2-04 | P2 | Writer amb `POST`, same-origin i permís però sense token CSRF explícit | Coordinar amb UC-005/007, afegir token i proves abans de qualsevol reactivació; evitar editar fitxers compartits simultàniament |
| U006-P2-05 | P2 | `tornar` i `dataAnulacio` no són evidència autoritativa de devolució bancària ni moviment SIF | No projectar refund/cobrament/fiscal a SIF només per camps legacy; derivar a flux canònic i conciliació |

**Troballa U006-P1-07:** absència de transacció econòmica unitària observable a `Intranet::anularFactura()` amb múltiples escrits sobre factura + inscripcions, agreujada pel repartiment amb segona connexió. **NO-GO d'ús amb factures SIF** fins a provar tall del writer, procedència i absència de doble operació. Registrar escenari T006-30 d'error injectat entre INSERT factura negativa i UPDATE pagaments, sense comprometre dades reals.\n\n**Cap correcció PHP/JS s'ha aplicat en aquest apartat**: les dades d'entorn i consumidors encara no justifiquen moure o alterar el writer compartit, i hi ha PR paral·leles UC-005/007. L'estratègia segura és proves de config + inventari + tall de mutadors amb feature flags i control fiscal coordinats.

## P03 · UML de seqüència de **codi main** (no producció)

```mermaid
sequenceDiagram
  actor Operador
  participant UI as alumnes-factura.js
  participant Modal as mostrarModalAnulaFactura_Factures.php
  participant Endpoint as anularFactura_Factures.php
  participant Guard as SifLegacyInvoiceMutationGuard
  participant Legacy as Intranet::anularFactura
  Operador->>UI: Modal d'anul·lació (si accessible)
  UI->>Modal: GET id
  Modal->>Guard: assertLegacyMutationAllowed
  alt SIF bloquejat per flag i coincidència
    Guard-->>Modal: 409 / no modal
  else Sense coincidència / flag inactiu
    Modal-->>UI: Camps A TORNAR, data, observacions
    Operador->>UI: Confirma
    UI->>Endpoint: POST id, tornar, dataAnulacio, obs
    Endpoint->>Guard: assertLegacyMutationAllowed
    alt Flag ON i factura governada SIF
      Guard-->>Endpoint: 409
    else No bloquejada
      Endpoint->>Legacy: anularFactura(...)
      Legacy-->>UI: Resultat legacy
    end
  end
```

Aquest diagrama recull les condicions observables, no afirma que el botó sigui accessible a l'entorn desplegat ni certifica què fa exactament el mètode legacy intern a MySQL.

## Gates de verificació nous

- **T006-25**: inspecció de `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` i `SIF_UC007_QUERY_ENABLED` a `test`/`pre`, sense exposar secrets, i prova que factura SIF no passa per writer legacy.
- **T006-26**: prova d'accés directe a `anularFactura_Factures.php` sense token/Origin/Referer, amb rol contrari i amb factures SIF/no SIF; cap mutació per petició no autoritzada.
- **T006-27**: contrastar `Intranet::anularFactura` i triggers/BD: `tornar` és només dada històrica o genera moviment econòmic? cap afirmació sense codi/execució.
- **T006-28**: validar tall de botons UI i de tots els accessos alternatius en navegador PRE abans de tancar el bypass.
- **T006-29**: concordança amb UC-005 rectificativa, UC-007 consulta i UC-028 refund real, sense duplicació del saldo/devolució.

# UC-001 · Lot 5 — anàlisi profunda dels writers llegats i gate G-003

**Data:** 09/10/2026. **Font de contrast:** `main` de la branca creada des de `d0bb549aa1d7229ffcc230beca2d1e1fbc651431`; referències de blob Git que identifiquen el codi, independentment dels avenços posteriors de `main`. **NO equival a desplegament.** Vegeu [lot 3 de consumidors](06-consumidors-ajax-i-gate-cutover-2026-10-09.md), [lot 4 de CSRF](07-csrf-preparacio-i-integracio-2026-10-09.md) i [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).

## 1. Fonts i diferències ORIGINAL / ACTUAL PRODUCCIÓ / DESENVOLUPAT / FINAL

| Perspectiva | Evidència i limitació |
|---|---|
| ORIGINAL | `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` (blob `bf502220098c3f5151bc28c80b36c27ec0dc77b2`, línies 17–30), `anularFactura_Factures.php` (blob `3b619093356a8de0f20f68bd71b4d93fb5ae20f9`, línies 17–22): mutacions per `$_GET`. **Correcció posterior del 09/10:** ja existeix `original/intranet/Intranet.php` (blob `1d7ffcab5eaf13231f262520d7f75ad6979cbf13`) i s'ha inspeccionat: `guardarDadesFactura_Factures` línia 14811, `anularFactura` línia 14931. També `original/intranet/ConnexioWeb.php` (`62b53e6c00cef453daacee36ad28129ca2bc0eb9`). La manca anterior reflectia l'arbre d'una fotografia prèvia, no absència actual. [Lot 8](11-tall-endpoints-legacy-http410-2026-10-09.md). |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: no hi ha manifest de deploy ni SHA PHP en execució de la intranet. |
| DESENVOLUPAT | `codi-drive/intranet-actual/Intranet.php` blob `daf685915414f923cec6becf07a20b127d52ee2f` (1.484.356 bytes), `ConnexioWeb.php` blob `052103d697b65c2836695a35acfb3344ad756d9f`, dos AJAX `9c460c5f50cc575f85dbb93b0a492a7ce01bf812` i `3b9828ad37771a1b465dd14e0188f2107472ddeb`. A `intranet/` hi ha helpers promoguts per #281/#283/#292, **però no hi ha els dos endpoints**. |
| FINAL | Retirar writers fiscals mutables o aïllar un workflow llegat autoritzat i transaccional, amb identitat/idempotència, seqüència fiscal atòmica, no doble devolució, cobertura SIF segura i evidències E2E; subjecte a decisions UC-005/007 i criteri fiscal. |

**Prohibicions vigents:** no modificar `original/` ni `codi-drive/`, no traslladar `Intranet.php` sencer (classes i mètodes compartits), no reconstruir ni duplicar `sif/`, no promoure els AJAX sense garanties; **NO desplegar**.

## 2. Codi PHP, SQL i side effects examinats

| Element / línies | Evidència |
|---|---|
| `Intranet::guardarDadesFactura_Factures` :15024–15044 | `new ConnexioWeb` (:15027), `prepare(updDadesFact)` (:15030), `execute()` (:15033) i desconnexió (:15041), **sense begin/commit/rollback explícit** al mètode. |
| `updDadesFact` :1068–1070 | `UPDATE factures SET factura_relacionada=?, rao=?, cif=?, adreca=?, cp=?, poblacio=?, concepte1=?, concepte2=?, observacions=? WHERE id=?`. El controlador desenvolupat rebutja un `factura_relacionada` enviat divergent, però el **mètode profund encara escriu aquest camp**. |
| `anularFactura` :15144–15406 | Crea connexió :15145–15146; consulta factura :15150–15159; inscripcions :15165–15178; genera import negatiu :15184; reserva seqüència per lectura :15197–15216; `INSERT` a `factures` :15219–15235; actualitza pagaments :15244–15268, dates :15272–15285, grups :15288–15356; fraccionament :15359–15376; observacions factura original :15379–15395. **Diverses escriptures sense transacció comuna acreditada.** |
| Seqüència `buscarLastOrdreFact` :358–359 | `SELECT ordre FROM factures WHERE ANY=? AND TIPUS = ? ORDER BY any DESC, ordre DESC LIMIT 1`; després suma 1 en :15203–15208. Dues peticions simultànies poden seleccionar la mateixa seqüència; no hi ha un lock fiscal a aquest fragment. |
| Doble connexió `anularFactura` :15289–15343 | `$conWeb2 = new ConnexioWeb(); connectarBD()`; executa `updPayInscr2` i `updDateInscr` sobre `$conWeb2`, mentre altres operacions queden a `$conWeb`. Un `rollback` només d'una connexió no revertiria les dues. |
| `ConnexioWeb::connectarBD` :37–48 | Crea `new mysqli` i canvia charset; **no inicialitza transacció**. `desconectarBD` :173–177 tanca la connexió. |
| AJAX editar, blob `9c460c...` :42–86, :101–123 | POST, mateixa procedència, rol, `SifLegacyInvoiceMutationGuard`; consulta `SELECT factura_relacionada FROM factures WHERE ID = ? LIMIT 1` i posterior crida al writer profund, sense control CSRF de sessió ni transacció entre consulta i escriptura. |
| AJAX anul·lar, blob `3b9828...` :42–68 | POST, mateixa procedència, rol i guard; després `Intranet::anularFactura`. **Sense `IntranetMutationCsrf::assertValid`** ni deduplicació durable. |

**G-003 confirmat al desenvolupament, no a producció:** TOCTOU al límit intranet→SIF i entre comprovació de factura/relació i writer; risc d'estat parcial per falta d'atomicitat local i múltiple connexió. **G-010 derivat:** número rectificatiu duplicable sota cursa. **G-011 derivat:** repetició de la mateixa anul·lació pot crear una altra factura negativa i tornar a modificar pagaments, si no hi ha invariant extern no observat. Els dos últims són riscos derivats del codi, **no incidents verificats en dades reals**.

## 3. Execució segura: gate estàtic NO-GO

Fitxers nous (no actius a cap endpoint):
- `intranet/tests/Uc001LegacyWriterStaticAudit.php`: lector de codi en memòria; nou escaneig de nou comprovacions (set bloquejos i dos guards SIF presents); calcula SHA Git de les fonts. És **heurístic**: detectar un nom de transacció o idempotència no prova la seva correcció.
- `intranet/tests/check-uc001-legacy-writer-gate.php`: llegeix fonts del checkout, publica JSON sense dades personals, retorna **2** amb bloquejos; **3** si l'escaneig no troba bloquejos o faltin fonts (encara NO-GO perquè falta E2E). No pot retornar 0 i **no s'afegeix al runner de tests amb expectativa d'èxit**.
- `intranet/tests/test-uc001-legacy-writer-static-audit.php`: 15 assercions de fixtures d'edició/anul·lació; 15 PASS / 0 FAIL en PHP CLI 8.4.24, mateix SHA blob Git validat. Inclou la prova que **un codi aparentment net estàticament continua en estat NO_GO_PENDING_RUNTIME_VALIDATION**.

Ús en un checkout complet:

```bash
php intranet/tests/test-uc001-legacy-writer-static-audit.php
php intranet/tests/check-uc001-legacy-writer-gate.php
# exit 2 = bloquejos, exit 3 = sense bloquejos estàtics o fonts inaccessibles: tots dos NO-GO
```

**Evidència executada localment:** sintaxi de les tres peces PHP PASS; test de classe **15/15** sobre fixtures. Invocació CLI en fixtures: `NO_GO_STATIC_BLOCKERS` amb set bloquejos (exit 2), i `NO_GO_PENDING_RUNTIME_VALIDATION` amb zero bloquejos estàtics (exit 3). El còdi productiu **no s'ha executat en local**. Les quatre fonts **reals** sí han estat inspeccionades remotament amb els seus blob SHA: set riscos G-001/G-003 i dos guards G-004 presents. CI/HTTP/MySQL concurrència **NO EXECUTATS**.

## 4. Traçabilitat i UML

```mermaid
sequenceDiagram
  autonumber
  participant B as Navegador (DESENVOLUPAT)
  participant A as AJAX editar factura
  participant G as Guard consulta SIF
  participant L as SELECT factura_relacionada
  participant W as Intranet guardarDadesFactura_Factures
  participant DB as ConnexioWeb (autocommit)
  B->>A: POST id i dades (sense token sessio)
  A->>G: Consulta cobertura SIF
  G-->>A: sense cobertura detectada
  A->>L: SELECT relacio sense lock comu
  L-->>A: relacio
  Note over G,W: Finestra de cursa: canvi d'estat possible
  A->>W: update camps
  W->>DB: Nova connexio; UPDATE factures
  DB-->>W: resposta
  W-->>B: OK
```

```mermaid
sequenceDiagram
  autonumber
  participant B as Navegador (DESENVOLUPAT)
  participant A as AJAX anular
  participant G as Guard consulta SIF
  participant I as Intranet anularFactura
  participant DB1 as ConnexioWeb primera
  participant DB2 as ConnexioWeb segona
  B->>A: POST (sense token sessio)
  A->>G: Consulta cobertura SIF
  G-->>A: no trobat
  A->>I: anularFactura
  I->>DB1: SELECT factura i inscripcions
  I->>DB1: SELECT ultim ORDRE; +1
  I->>DB1: INSERT factura negativa
  I->>DB1: UPDATE pagament/observacions
  opt inscripcio PACK/GRUP
    I->>DB2: UPDATE pagaments participants i dates
  end
  I->>DB1: UPDATE observacions original
  Note over DB1,DB2: Sense commit/rollback atomic verificat
```

**FINAL encara no implementat:** qualsevol autorització de mutació llegada ha de ser una decisió serialitzable respecte de la cobertura SIF, amb identificador idempotent i fingerprint del payload, origen immutable, revalidació després dels bloquejos, control de permisos i CSRF i atomicitat/compensació d'efectes. **Un lock MySQL local no pot, per si mateix, serialitzar una operació SIF en una BD o servei diferent.** Per a factures governades fiscalment pel SIF, derivar a UC-005/UC-074 o impedir mutació llegada. No crear un altre emisor ni seqüenciador fiscal.

## 5. Gates d'acceptació encara pendents

| Gate | Criteri |
|---|---|
| P-01..P-04 | GET no mutador, sessió, rol, origen, CSRF; 401/403/405 sense SQL |
| P-05..P-06 | SIF amb cobertura bloqueja 409; errors/multipàgina/contracte ambigu 503 |
| P-07 | Llegat no cobert conserva lectura; mutació només si política fiscal ho autoritza |
| P-08 | Dos processos MySQL concurrents: exactament un efecte fiscal autoritzat; rollback sense parcials |
| P-08B | Dues anul·lacions idèntiques o payload diferent: reutilització/409, cap doble retorn ni nova numeració |
| P-08C | Fallada després de la inserció i abans d'actualitzar inscripcions/grup: zero commits parcials |
| P-09 | Modals de consulta, fitxa alumne, UC-005 i UC-007 no pateixen regressions |
| P-10 | Manifests de preproducció, document AEAT/QR, auditoria, registres, signatura i evidència real |

**Decisió:** NO-GO de la UC-001 per cutover de mutacions llegades. S'ha millorat l'evidència i incorporat un gate automàtic només de diagnòstic, però **no** s'han modificat factures ni cap codi funcional dels canals. Les qüestions G-003/G-010/G-011 requereixen redisseny coordinat del límit entre sistemes; no justificar un merge funcional sense evidències d'integritat, MySQL i E2E.


**Actualització posterior (lot 8):** l'existència dels writers profunds a `original/intranet/Intranet.php` permet contrast semàntic de procedència. Els nous fitxers `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` i `anularFactura_Factures.php` són **tombstones 410 només preparats**, no escriptures corregides ni codeploy. Els riscos G-003/G-010/G-011 continuen oberts al cutover real. Vegeu [lot 8](11-tall-endpoints-legacy-http410-2026-10-09.md).

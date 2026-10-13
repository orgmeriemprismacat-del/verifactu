# UC-004 / P06 — Diagrames ACTUAL → FINAL: cerca, emissió i PDF

**Estat de control:** 10/10/2026. Les rutes FINAL són **implementades en PR #343/#317, no integrades ni desplegades**; els punts HTTP SIF, MySQL real, PDF fiscal i cobrament encara no estan homologats.

## 1. ACTUAL històric: cerca d'inscripcions

Font auditada: `codi-drive/intranet-actual/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php` (SHA `ff4d82f0af7068f92ce420c324c2c70b8c021541`) i mètode `Intranet::mostrarInformacioInscripcio_generaFactura_Alumnes()` del blob `daf685915414f923cec6becf07a20b127d52ee2f`.

```mermaid
sequenceDiagram
    actor Staff
    participant JS as JS P06 històric
    participant GET as AJAX consulta PHP
    participant Sess as Sessió serialitzada
    participant Intra as Intranet::mostrarInformacio...
    participant WebDB as MySQL Web
    Staff->>JS: Introdueix DNI i prem Cerca
    JS->>GET: GET ?dni=...
    GET->>Sess: session_start / unserialize
    GET->>Intra: mostrarInformacioInscripcio_generaFactura_Alumnes(dni)
    Intra->>WebDB: SELECT preparada per DNI
    WebDB-->>Intra: Dades d'inscripcions i curs
    Note over Intra: Concatena NOM, COGNOMS, TITOL, etc. sense escapament HTML
    Intra-->>GET: Fragment HTML
    GET-->>JS: HTML de resposta
    JS-->>Staff: resultatats-cerca.html(res) — risc XSS
```

**No verificat:** aquesta còpia històrica no demostra quin commit concret es desplega actualment a producció. El GET antic no inclou control explícit equivalent a `SifInvoiceBeforePaymentAccess::resolve`; no implica que no existeixin altres proteccions d'infraestructura.

## 2. FINAL proposat i implementat en PR #343: consulta read-only segura

```mermaid
sequenceDiagram
    actor Staff
    participant UI as JS P06
    participant Q as AJAX mostrarInformacioInscripcio_generaFactura.php
    participant Auth as SifInvoiceBeforePaymentAccess
    participant Input as SifUc004InscriptionSearchInput
    participant DB as ConnexioWeb / MySQL Web
    participant Html as SifUc004InscriptionSearchHtml
    Staff->>UI: Cerca per NIF/NIE
    UI->>Q: GET dni
    Q->>Q: comprovarSessio + carregar Date / Intranet
    Q->>Auth: resolve(user, intranet)
    alt Sense sessió / rol
        Auth-->>Q: 401 / 403
        Q-->>UI: Error sense consultar MySQL
    else Autoritzat
        Q->>Input: normalize(dni)
        alt Invàlid
            Input-->>Q: 422
            Q-->>UI: Error sense consultar MySQL
        else Vàlid
            Q->>DB: SELECT ... WHERE i.DNI = ? (bind)
            DB-->>Q: Inscripcions no facturades + curs
            Q->>Html: render(rows) amb htmlspecialchars
            Html-->>Q: HTML escapada amb IDs/classes per JS
            Q-->>UI: 200 HTML / no-store
            UI-->>Staff: Cerca i selecció d'inscripcions
        end
    end
```

### Classes responsables

```mermaid
classDiagram
    class SifInvoiceBeforePaymentAccess {
        +resolve(user, intranet) array
        +csrfToken() string
        +assertCsrf(server) void
    }
    class SifUc004InscriptionSearchInput {
        +normalize(raw) string
    }
    class SifUc004InscriptionSearchHtml {
        +render(rows) string
        -cell(row, field, id, hidden) string
        -escape(value) string
    }
    class ConnexioWeb {
        +connectarBD()
        +prepare(query)
    }
    class P06InscriptionGET {
        <<endpoint>>
        +GET dni
    }
    P06InscriptionGET --> SifInvoiceBeforePaymentAccess
    P06InscriptionGET --> SifUc004InscriptionSearchInput
    P06InscriptionGET --> ConnexioWeb
    P06InscriptionGET --> SifUc004InscriptionSearchHtml
```

## 3. FINAL: de les inscripcions seleccionades al PDF fiscal

```mermaid
sequenceDiagram
    actor Staff
    participant UI as JS P06
    participant Proxy as Intr. sifFacturaAbansPagar.php
    participant Auth as Sessió + edit role + CSRF
    participant Validate as IssueRequestValidator
    participant SIF as SIF before-payment.php
    participant Doc as SIF before-payment-document.php
    participant Guard as Intranet ResponseGuard
    Staff->>UI: Selecciona inscripcions i entitat
    UI->>Proxy: POST preview + CSRF
    Proxy->>Auth: Autoritza actor i permisos
    Proxy->>Validate: Normalitza IDs, entitat i observacions
    Validate-->>Proxy: Tipus canònics o 422
    Proxy->>SIF: POST signat preview
    SIF-->>Proxy: fingerprint, import, elegibilitat
    Proxy-->>UI: Resum per confirmar
    Staff->>UI: Confirma
    UI->>Proxy: POST confirm + expected_fingerprint
    Proxy->>Validate: Valida fingerprint i torna a verificar IDs
    Proxy->>SIF: POST signat confirm / idempotència
    SIF-->>Proxy: UUID factura + generació PDF en cua
    Proxy-->>UI: Resultat confirmat i UUID per seguiment
    loop Polling limitat, no reemet factura
        UI->>Doc: POST status via proxy intranet signat
        Doc-->>Guard: JSON amb UUID, estat i ID de PDF actual
        Guard-->>UI: Estat validat i disponible
    end
    Staff->>UI: Descarregar si READY
    UI->>Doc: POST download via proxy intranet
    Doc-->>Guard: Bytes privats amb UUID/MIME/PDF
    Guard-->>UI: Només la representació PDF vigent
    UI-->>Staff: Descàrrega
```

**La ruta seqüencial resumeix dues fronteres:** el navegador mai signa HMAC contra SIF; les peticions a `Doc` passen primer per `intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php` (sessió, rol i CSRF), després per l'endpoint documental signat del SIF (actor HMAC, UUID, PDF vigent i custòdia privada). Els endpoints/facturació nous són de les PR #343 i #317 i cap de les dues PR està desplegada.

## 4. Matriu mínima d'evidència

| Control | Fitxer FINAL | Provat | Pendent de QA real |
|---|---|---|---|
| Normalització d'IDs fiscals preview/confirm | `intranet/SifUc004IssueRequestValidator.php` | 44/44 casos PHP amb SHA exacte | Proxy HTTP real i MySQL SIF |
| Autorització cerca | `intranet/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php` | 6/6 simulacions PHP, controlador SHA exacte | Sessió real i perfils |
| Entrada NIF/NIE | `intranet/SifUc004InscriptionSearchInput.php` | 19/19 comprovacions PHP SHA exacte | Formats reals de dades |
| HTML sense XSS | `intranet/SifUc004InscriptionSearchHtml.php` | 17/17 comprovacions PHP SHA exacte | HTML amb DB i navegadors |
| SQL preparada i filtre de facturades | endpoint consulta + `ConnexioWeb` | Query i mock revisats | SQL/MySQL real, rendiment, `LIMIT 500` |
| Emissió fiscal abans del cobrament | PR #317 / client compartit | Proves anteriors aïllades | AEAT, MySQL, idempotència E2E |
| PDF fiscal per UUID vigent | PR #317+#343 | Guard/Polling/unitats anteriors | PDF real, HMAC HTTP i cua |
| Cobrament posterior sense doble factura | SIF + aplicacions | Cap prova completa acreditada | Conciliació i traçabilitat |

**GO/NO-GO:** mantenir **NO-GO**; cap merge per mera absència de conflictes i cap declaració de desplegament en base a diagrames o mocks.

# UC-001 · Concurrència resolta, formulari restringit i precisió reconciliada

**12/10/2026. PARCIAL LOCAL, UC-001 NO TANCADA.** Base de treball `332de31c752bc2f469f6beeac1041774a977c7b8`, branca `local/uc001-pantalla-autenticacio`. Main final contrastat `adeaf71e7d91850fe3ce7671333eb19ac12c6949`. Nous canvis locals sense commit/push/PR ni activació. La responsable manté la publicació manual (DEC-UC001-PUBLICACIO-MANUAL-2026-10-12-01).

## Resolució del bloqueig anterior

La resposta «No ho sé» **no s'ha tractat com absència de concurrència ni com aprovació**. Després, la lectura directa del xat horari `01a13182-35e3-77f0-8073-6908e25daf0d` i `wait_threads(timeoutMs=0)` confirmen el seu torn completed. El llistat global finalment retorna: tots els pinned i 30 recents accessibles, sense hosts/fonts indisponibles, només el xat `01a12f16-ceef-7302-b851-fd62e1e4164c` active. El peer havia desistit de canviar codi perquè aquest xat ja treballava UC-001.

La reserva UC-001 es pren **abans de modificar codi**, al registre compartit i amb lock local exclusiu. [Evidència de concurrència i proves](31-manifest-formulari-precisio-2026-10-12.json). Els dossiers 28/29 i el registre del peer es conserven com a fotografies del bloqueig; aquesta addenda supera aquell bloqueig amb fets verificats, sense reescriure l'històric.

## Traspàs selectiu del formulari

| Fitxer | Font/justificació i canvi | Contracte/límit |
|---|---|---|
| `intranet/Uc001InvoicePageView.php` | Formulari derivat selectivament de `Intranet::__mostrarPage_Alumnes_ConsultaFactura` i els seus inputs. Conserva contenidors/IDs del JS staged, afegeix labels vinculats i breadcrumb estàtic | Cap SQL, objecte serialitzat o writer; no substitueix tot el menú o la pantalla |
| `intranet/ajax/mostrarMain.php` | Adaptador nou del contracte que ja consumeix `alumnes-factura.js`; només ruta `/alumnes/factura/`, GET, origen AJAX validat i context modern | Flags UC-001/UC-007 exactes, entorn DEV/TEST i pins; revalida sessió/rol. No generalitza el dispatch legacy ni carrega `Intranet`/`Date` |
| `intranet/inc/missatgesError.php` | Helper d'error amb el contracte echo legacy; elimina assets/links productius i limita el codi mostrable | Errors genèrics sense dades backend, HTML reflectit, SQL ni credencials |
| `intranet/Uc001InvoicePageCutoverGate.php` | Afegeix el renderer real que consumeix el nou adaptador | 39 requisits només lectura / 41 amb UC-005; default segueix 503 i `safe_to_deploy=false` |
| Tests de cutover/assets | Recompte actualitzat, sense relaxar flags/pins ni omplir prerequisits amb la referència | 349 assertions i 9 camins CLI continuen PASS |
| Test del canal MySQL/HTTP | 15 comprovacions més sobre formulari/autorització/errors, reutilitzant fixture de sessió real | 63/63 PASS. No és login visual ni navegador complet |

El GET de `mostrarMain.php` produeix només l'estructura inicial per al lector autoritzat. La consulta/detail/download continuen en els proxies POST revisats. La pàgina principal `alumnes-factura.php` **encara està bloquejada** pels prerequisits absents. No s'ha promogut `general.js`, els set AJAX transversals ni cap monòlit `Intranet`.

## Precisió monetària de main reconciliada

El main final integra #783 i la [decisió aprovada DEC-SIF-2026-10-12, precisió monetària fiscal exacta](https://github.com/orgmeriemprismacat-del/verifactu/blob/adeaf71e7d91850fe3ce7671333eb19ac12c6949/documentacio/06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md). S'ha llegit abans del diferencial i s'ha aplicat **només el delta del validador**, mantenint la classificació explícita d'exempció del lot anterior.

- `InvoicePayloadValidator.php`: imports validats amb `DecimalAmount::cents`, sense round/float, també camps opcionals i `unit_price`. Es rebutgen floats PHP, subcèntims i formats no canònics. `quantity` i `iva_pct` mantenen el seu contracte no monetari. EXEMPT continua exigint causa E1–E8 i tributació zero explícites.
- `InvoicePayloadValidatorTest.php`: cinc regressions de main recuperades, conservant els tests/fixture d'exempció explícita locals. **66/66** unit/contracte PASS.
- `IssueInvoiceTest.php`: ampliació de l'invariant abans de writes: quatre classificacions invàlides i tres entrades monetàries invàlides. Set casos sobre vuit taules sense factura/ALTA/seqüència/cua/PDF/audit/esdeveniment; execució específica PASS.

**60/60** tests SIF MySQL/HTTP PASS sobre aquesta branca + diferencial. El test ampliat de set casos s'ha executat separadament després de la suite. No s'ha copiat el validador sencer de main ni reemplaçat `InvoiceService`. La regla estructural no acredita elegibilitat fiscal, tots els callers, PDF/QR real, AEAT remot ni release. **PENDENT VALIDACIÓ FISCAL** on pertoqui.

Main també incorpora #747, #774 i #776: cal preservar les quatre operacions administratives noves del client SIF i el callback/outbox PACK transaccional quan s'integri manualment aquesta branca. Aquests canvis **no estan fusionats localment** ni s'atribueixen els nostres PASS a tot main. El main final aporta TALLER legacy, que resta fora del lot i conserva el seu NO-GO.

## Quatre perspectives

| Element | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT local | FINAL acordat / pendent |
|---|---|---|---|---|
| Formulari/main | Dispatch `Intranet`, ruta aportada pel client, breadcrumb dinàmic i unserialize de graph | PENDENT, sense sessió/versió observada en servidor | Ruta UC-001 fixa, render estàtic, sessió/rol revalidats i errors genèrics | Completar pantalla/menú/handlers amb permisos i prova navegador |
| Fiscal | Fonts legacy no certifiquen la política SIF actual | PENDENT | Exempció explícita + precisió exacta de la decisió de main, sense arrodoniment d'entrada | Compatibilitat de tots els callers i qualificació jurídica específica |
| Entorn/custòdia | Referències amb URLs productives i generació legacy amb writer opcional | PENDENT | Canal DEV/TEST gated, cap deploy ni URL fixa nova | Renderer PDF/QR, custòdia, AEAT i manifest/traça real |

## UML desenvolupat d'aquest increment

```mermaid
sequenceDiagram
    participant N as Client HTTP fixture
    participant M as mostrarMain GET UC-001
    participant G as Flags / pins / origen
    participant C as Context de lectura
    participant D as BD identitat fixture
    participant V as Renderer del formulari
    N->>M: url=/alumnes/factura/
    M->>G: DEV/TEST, UC-001+UC-007, pins, mètode i origen
    alt Entrada/entorn no admesos
        G-->>N: Error genèric, sense formulari
    else Frontera preparada
        M->>C: Revalidar sessió actual
        C->>D: Credencial/rol vigents i permís de lectura
        D-->>C: Identitat i permís actuals
        C-->>M: Actor autoritzat
        M->>V: Render estàtic sense Intranet/SQL
        V-->>N: IDs de cerca i contenidors del JS existent
    end
```

ACTUAL PRODUCCIÓ encara no té diagrama acreditat. El FINAL conserva el flux complet dels dossiers anteriors: pantalla completa → permisos → fronteres SIF → validació → transacció → document/cues/auditoria → evidència d'entorn, abans de tancar.

## Resultats, estats i pendents

PHP 8.4.26 i MySQL 8.4.10 localhost, tres BDs estrictament sintètiques. Flags/pins de prova temporals, no aprovacions operatives. **66 unit + 60 integració SIF, 63 canal, 349 assertions intranet i 9 camins CLI PASS**, més els set casos fiscals ampliats. Lint dels deu PHP del delta i integritat per fitxer al manifest. Cap nova suite de hosting/navegador ni cap dada real. Instàncies de prova pròpies aturades al final.

| Estat | Aquest increment |
|---|---|
| DOCUMENTAT | Dossier/manifest i sortides datades locals |
| IMPLEMENTAT | Tres peces noves de pantalla i delta fiscal selectiu, sense commit nou |
| PROVAT | Suites locals i errors/rols/origen/ruta/fiscalitat estructural |
| VERIFICAT | Perímetre local seleccionat, hashes i procedència; cap release completa |
| DESPLEGAT | No; cap configuració/flag/servidor modificat |
| PENDENT | 8/39 prerequisits directes, dependències transitives candidates, reconcilació main, navegador/hosting, callers/fiscalitat, PDF/QR/AEAT i producció real |

Els vuit prerequisits directes absents són `Intranet.php`, `general.js` i els sis handlers de cerca/llista/modal/preview/PDF legacy. Les dependències transitives identificades a 28/29 no s'omplen copiant-les en bloc: cal revisar les que necessiti el nou adaptador restringit. La reserva s'allibera com a **PARCIAL_LOCAL_FORMULARI_NO_TANCADA**.

# UC-001 · Lot 13 — flags independents UC-007 consulta / UC-005 rectificació

**Data:** 10/10/2026. **Branca:** `fix/uc-001-separate-uc005-uc007-flags-2026-10-10`; continuació dels lots #415 (pàgina) i #423 (lector vs editor). **Estat:** desenvolupament preparat, sense desplegament ni activació de flags.

## Problema identificat al codi real

`intranet/Uc001InvoicePageCutoverGate.php` al `main` previ (blob `1028d748570546c18d96a06186d7dbfae0301973`) exigia per mostrar **qualsevol factura** tres flags amb valor `1`: `SIF_UC001_INVOICE_PAGE_ENABLED`, `SIF_UC007_QUERY_ENABLED` i `SIF_UC005_RECTIFICATION_UI_ENABLED`. A més, requeria `SifRectificationAccess.php` i `ajax/alumnes/sifRectificarFactura.php` encara que només es volgués consultar. Per tant, el mode lector afegit a la PR #423 no resolia la dependència del desplegament global UC-005.

La pàgina anterior `intranet/alumnes-factura.php` (blob `d7af318a797680b39297c0d540463d885069195b`) executava la comprovació UC-005 en tots els GET autenticats un cop passat el preflight.

## Canvi funcional del lot 13

**Consulta:** per passar la porta d'una pàgina UC-007 (sense certificar-ne l'E2E) només s'exigeixen `SIF_UC001_INVOICE_PAGE_ENABLED='1'` i `SIF_UC007_QUERY_ENABLED='1'`. El pin SHA del JS preparat `38787edc91fa63657fc6f551d97f86b452448188`, els dos tombstones 410 i la resta de dependències de consulta continuen sent obligatoris. No s'ha activat cap flag.

**Rectificació:** `SIF_UC005_RECTIFICATION_UI_ENABLED` és opcional; absència, cadena buida o `'0'` signifiquen **desactivada**. Únicament `'1'` l'habilita; valors ambigus (`true`, `yes`, `TRUE`, `1 `, `ON`, etc.) provoquen **NO-GO** de tota la pàgina. Aquesta decisió evita discrepàncies amb el `filter_var(..., FILTER_VALIDATE_BOOLEAN)` del controlador UC-005 històric.

**Prerequisits estàtics:** per a la consulta sense UC-005 són **25 fitxers requerits**, i quan UC-005 està explícitament habilitada se n'exigeixen **27** (afegeix `SifRectificationAccess.php` i `ajax/alumnes/sifRectificarFactura.php`). Tots els pinning de SHA continuen validant-se. En l'arbre contrastat, aquests dos fitxers UC-005 encara no hi són: el nombre de dependències absents baixa **de 18 a 16** per a consulta, però la pàgina **segueix retornant 503**.

**Pàgina:** `intranet/alumnes-factura.php` comença amb `enabled=false, csrf=''`, obre context/autorització de lectura UC-007 i **només quan el preflight informa `rectification_enabled=true`** carrega `SifRectificationAccess.php` i `Uc001InvoicePageActorMode.php`, comprova el permís secundari d'edició i genera el CSRF. Amb flag UC-005 apagat cap token s'emet encara que l'usuari fos editor. Es manté la revalidació final de lectura UC-007, el bloqueig GET-only i les respostes d'error genèriques.

`Uc001InvoicePageCutoverGate::inspect` segueix exposant `safe_to_deploy=false` **sempre**. Que `ready_for_authenticated_runtime=true` amb 25 fitxers no autoritza producció, només permetria que la pàgina intentés validar la sessió i els permisos reals.

## Contracte per estats

| UC-001 | UC-007 | UC-005 | Config vàlida | Requisits | Resultat candidat |
|---|---|---|---|---|---|
| 0 / absent | qualsevol | qualsevol | Sí | — | 503, sense sessió/HTML/token |
| 1 | 0 / absent | qualsevol | Sí | — | 503 |
| 1 | 1 | absent, buit o 0 | Sí | **25** fitxers, pins JS/410 | GET autenticat UC-007; HTML només lector, sense UC-005 ni CSRF, pendent E2E |
| 1 | 1 | 1 | Sí | **27** fitxers, pins JS/410 | GET lector / editor segons UC-005 i UC-007, CSRF només editor, pendent E2E |
| 1 | 1 | true / yes / altre ambigu | **No** | — | 503 fail-closed |
| 1 | 1 | 0 o 1 | Sí | Falten fitxers / SHA incorrectes | 503 fail-closed |
| 1 | 1 | 0 o 1 | Sí | Prerequisits satisfets + verb no GET | 405, cap HTML/token |

## Proves i evidències

- `intranet/tests/test-uc001-invoice-page-cutover.php`: ampliat perquè UC-001/007 siguin flags requerits, però UC-005=0/absent/buit permeti un **preflight només lectura** en fixtures completes. Valida 25 vs 27, valors ambigus, absència física dels dos fitxers de rectificació, retorn de l'estat NO-GO quan UC-005 està habilitada i falta algun dels dos, i invariants previs (pins, flags, zero-byte, etc.).
- `intranet/tests/test-uc001-invoice-page-mock-runtime.php`: ampliat amb simulació del flag `UC005_ENABLED`. Prova un editor/lector/actor amb error UC-005 mentre el flag és OFF: continua en consulta sense CSRF; prova també eliminar del directori temporal el fitxer de servei UC-005 i comprovar que la consulta segueix operativa, mentre que el camí editor falla. Els stubs són exclusius de la prova i no s'instal·len.
- El runner `intranet/tests/run-uc001-boundary.sh` ja invoca aquests dos scripts: no cal duplicar-ne cap entrada.
- **PHP 8.4.24 local sobre còpies exactes:** el gate `Uc001InvoicePageCutoverGate.php` té SHA Git `35132e514809626fbabb0b953a3e27d15c7e398f` (idèntic a la branca), `php -l` PASS i un smoke de **25/25 PASS** que cobreix 25/27 fitxers, dependències UC-005 condicionals, flags vàlids/ambigus, absència del flag i NO-GO permanent. La pàgina `alumnes-factura.php` SHA `97ce48992fe4a09a783cab3248e2b7ba24ef2ab2` i el helper `Uc001InvoicePageActorMode.php` SHA `588a5a4df7c3758ba3aaf293330009992963f04e` també s'han contrastat byte a byte i amb `php -l`. Una execució local de la pàgina real amb stubs de context/gate per procés PHP separat: **33/33 PASS** (503 default, 405 verbs prohibits, lectura amb UC-005 off, editor ON, absència física de classe UC-005, rols revocats, CSRF invàlid). **La porta estàtica estava simulada en aquests 33 tests; no és un E2E amb dependències reals.**
- Els scripts formals del checkout `test-uc001-invoice-page-cutover.php` i `test-uc001-invoice-page-mock-runtime.php` estan actualitzats però encara **no han estat executats íntegrament sobre un checkout complet**; cal repetir-los per recollir evidència de release.
- **Verificació estàtica dels blobs GitHub del lot:** el gate ara té **25** membres obligatoris i **2** condicionals; la pàgina només executa `SifRectificationAccess` quan `rectification_enabled===true`, i inicialitza `csrf=''`. Aquest contrast no substitueix el runtime.
- **No afirmar execució E2E ni CI** mentre no hi hagi evidència: PHP CLI de fixtures, HTTP server, sessió real, MySQL 8, SIF, JS/navegador, PREPROD i AEAT continuen requerint acceptació. Repositori `main` no equival a instal·lació de producció.

## UML de seqüència final candidat

```mermaid
sequenceDiagram
    autonumber
    actor O as Operador
    participant P as Pàgina UC-001
    participant G as Preflight 25 / 27 deps
    participant R as Consulta UC-007
    participant E as UC-005 opcional
    O->>P: GET factures
    P->>G: Flags UC-001 i UC-007; UC-005 opcional; SHA JS/410
    alt Falta prerequisit o flag ambigu
        G-->>P: NO-GO
        P-->>O: 503, sense sessió ni token
    else UC-005 OFF i deps de consulta presents
        P->>R: Sessió + rol lectura
        R-->>P: Autoritzat
        P->>R: Revalidar permís
        P-->>O: HTML només consulta, csrf=""
    else UC-005 ON i tots els serveis presents
        P->>R: Sessió + rol lectura
        P->>E: Comprovar actor editor i CSRF
        alt Sense permís d'editar
            E-->>P: 403 secundari
            P->>R: Revalidar consulta
            P-->>O: HTML lectura sense token
        else Editor autoritzat
            E-->>P: Token CSRF vàlid
            P->>R: Revalidar consulta
            P-->>O: HTML amb config UC-005 activa
        end
    end
```

## Pendents i límits de desplegament

**NO-GO:** segueixen faltant **16** fitxers per al camí només lector, com `LegacyInvoiceReadContext.php`, `Intranet.php`, `inc/comprovarSessio.php`, connexions i endpoints de consulta UC-007, més altres components compartits; els dos serveis UC-005 afegeixen mancances quan el flag és ON. No copiar-los ni fusionar a cegues la PR oberta #417 d'UC-007; contrastar-la amb `main` i validar-ne tot el flux abans d'integrar. És necessari provar consulta amb rol revalidat i documents, errors/timeout, factures històriques, rectificacions amb fingerprint/CSRF, devolucions econòmiques UC-006, formularis i navegadors, HTTP real, SIF/MySQL/concurrència, manifest de release, AEAT i rollback que no restauri mai mutadors GET.

El lot no modifica `original/`, `codi-drive/`, `sif/`, els endpoints d'altres UC ni els JS de consulta.

Seguiment: [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).

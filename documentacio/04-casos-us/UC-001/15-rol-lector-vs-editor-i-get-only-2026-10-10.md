# UC-001 · Lot 12 — consulta UC-007 amb rol només lector, UC-005 separada i pàgina GET-only

**Data:** 10/10/2026. **Branca:** `fix/uc-001-readonly-viewer-and-get-only-2026-10-10`. **Tipus:** correcció d'autorització/UX del candidat de pàgina, sense promoció dels endpoints compartits, sense SIF o BD canviats i sense deploy.

## 1. Problema verificat al lot 11

La nova `intranet/alumnes-factura.php` de [PR #415](https://github.com/orgmeriemprismacat-del/verifactu/pull/415), integrada a main, feia:

```php
[$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/factura/');
SifRectificationAccess::resolve($user, $intranet);
$csrfToken = SifRectificationAccess::csrfToken();
```

Si un operador podia **consultar** (UC-007) però no **editar/rectificar** (UC-005), `LegacyInvoiceMutationAuthorization::assertCanEdit` llançava `RuntimeException` HTTP 403 i la pàgina s'aturava; no mostrava ni les consultes read-only. Aquesta denegació d'edició no ha d'eliminar el dret de consulta ja autoritzat.

**Fonts contrastades:**
- `intranet/alumnes-factura.php` abans del lot: blob `90e82d3609f753ad437b7e8384710051f9433faa`.
- `codi-drive/intranet-actual/SifRectificationAccess.php` blob `cf6b4c0f5849d7009f7935a0b345680249dd8ce9`, `resolve` refresca rols i exigeix editar; només després es crea CSRF.
- `intranet/LegacyInvoiceReadAuthorization.php` blob `3ca78423c89e1f9f102aafa42264dc72f2b1ed97`, consulta la política de lectura de `apartats.ROL[S]_VISUALITZAR`.
- `codi-drive/intranet-actual/LegacyInvoiceReadContext.php` `9aa7ac23ae848ec992e417392b457e4f33f58067`, obre i valida sessió i consulta.
- `intranet/js/alumnes-factura.js` `38787edc91fa63657fc6f551d97f86b452448188`: `uc005RectificationRequest` **rebutja** peticions quan `window.sifUc005RectificationConfig.enabled !== true`; no rep token en mode lector.

## 2. Nou comportament i frontera de seguretat

La pàgina continua **503** per defecte amb les 18 dependències absents. Quan la porta estàtica del lot 11 passi, exigeix **GET** (els altres verbs reben **405** i `Allow: GET`, sense autenticació ni CSRF).

Després d'obrir el context de lectura autoritzat:

1. `Uc001InvoicePageActorMode::forAuthorizedReader` (helper pur nou) prova `SifRectificationAccess::resolve`. Si s'ha validat el dret de lectura i es rep **403 per la comprovació d'edició**, retorna `['enabled'=>false, 'csrf'=>'']` sense cridar mai `csrfToken()`.
2. En cas de resolució UC-005 positiva, emet el token només si és una cadena exacta de **64 caràcters hexadecimals minúsculs**, altrament llança 503. El JS actual exigeix el mateix format.
3. Errors de context o de resolució **diferents de 403** (401, 422, 500, excepcions imprevistes) no són convertits en consulta: segueixen el camí fail-closed (401 o 503 segons política de la pàgina).
4. **Revalidació addicional UC-007**: després del `resolve` —que pot refrescar els rols de l'actor— s'executa `LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/factura/')`. Així no es manté una consulta sobre rols de sessió antics sense contrastar-los novament.
5. La configuració per navegador és explícita en els dos casos. Una denegació d'edició es tradueix en `enabled=false`/cadena buida; un actor sense dret de consulta o amb rols revocats rep 403, **sense HTML ni token**.

La regla de passar a read-only amb 403 és **exclusiva** de la comprovació secundària d'edició, quan `LegacyInvoiceReadContext::open` ja ha concedit permís de consulta. No s'utilitza per suavitzar errors d'autenticació ni per autoritzar endpoints d'escriptura. El servidor UC-005 continua exigint rol, token i actor independentment d'aquesta configuració de vista.

## 3. Proves i traçabilitat

- `intranet/Uc001InvoicePageActorMode.php` i `intranet/tests/test-uc001-invoice-page-actor-mode.php`: **21/21 PASS en PHP 8.4.24 local**, lint PHP correcte, byte-idèntics als blobs GitHub revisats. Proves d'editor/token, lector 403 sense token, set errors no-403, set tokens incorrectes i excepcions genèriques.
- `intranet/tests/test-uc001-invoice-page-mock-runtime.php`: test d'integració **escrit**, que executa còpia temporal de la pàgina real amb stubs només locals per exercir HTML de lector/editor, GET/POST/PUT/HEAD, errors 401/403/503, revocació de lectura i CSRF incorrecte. Els stubs **no es despleguen** i la prova no reemplaça MySQL ni SIF. L'execució completa del nou test contra un checkout encara està pendent, i no s'afirma PASS remot.
- `intranet/tests/run-uc001-boundary.sh`: incorpora lint i execució de les dues proves; les suites de tots els altres canals i la CI de GitHub no s'han verificat.
- `intranet/Uc001InvoicePageCutoverGate.php`: ara exigeix **27 fitxers**, incloent-hi el nou helper de mode lector. Com abans, `ready_for_authenticated_runtime` depèn de flags/SHA/dependències i `safe_to_deploy=false` sempre; no autoritza E2E o producció.

### Resultat previst de l'HTTP

| Precondició | Resposta de la pàgina |
|---|---|
| Preflight no satisfet | **503** JSON, sense HTML ni CSRF (qualsevol mètode) |
| Preflight satisfet però POST/PUT/HEAD | **405** JSON, `Allow: GET`, sense sessió ni CSRF |
| GET amb sessió sense dret de consulta UC-007 | **403** JSON, sense HTML ni CSRF |
| GET, dret de consulta, però UC-005 denega edició 403 | **200** HTML de consulta, `enabled=false, csrf=""` |
| GET, permís de consulta + UC-005 positiu | **200** HTML, `enabled=true`, CSRF vàlid |
| Dret de consulta revocat després de refrescar rols | **403** JSON, no exposa HTML/CSRF |
| Error de context/rol no-403 o token incorrecte | **401/503** segons error, sense HTML/CSRF |

**Nota important:** la taula descriu el contracte del candidat i dels tests amb fixtures, **no** resultats HTTP sobre una instal·lació funcional. Els AJAX i dependències reals continuen pendents.

## 4. UML de seqüència — final candidat

```mermaid
sequenceDiagram
    autonumber
    actor O as Operador
    participant P as Pàgina UC-001
    participant G as Gate fitxers/flags
    participant R as Context + autorització UC-007
    participant E as Permís d'edició UC-005
    participant V as Revalidació lectura
    O->>P: GET /alumnes-factura.php
    P->>G: 27 dependències, flags, hash assets
    alt No preparat
        G-->>P: NO-GO
        P-->>O: 503 sense HTML ni token
    else Preparat i GET
        P->>R: Obrir sessió i validar consulta
        R-->>P: Operador lector autenticat
        P->>E: Comprovar rectificació
        alt Edició denegada (403)
            E-->>P: No editor
            P->>V: Revalidar permisos actuals de consulta
            V-->>P: Lector encara autoritzat
            P-->>O: HTML consulta, enabled=false, csrf=""
        else Edició autoritzada
            E-->>P: Actor autoritzat
            P->>E: Crear token CSRF validat
            P->>V: Revalidar lectura
            V-->>P: Consulta autoritzada
            P-->>O: HTML consulta + UC-005 habilitat
        end
    end
```

## 5. Acceptació i límits

**Encara NO-GO.** Ni aquest lot ni els anteriors despleguen l'app, promouen els 9 AJAX UC-005/007, verifiquen els controls de rol MySQL, proven el JS al navegador, l'AEAT, documents, retorns UC-006 o pagaments. Cal la prova d'integració amb sessions reals i credencials/rols correctes en entorn controlat, la prova del gate estàtic sobre un checkout complet, i evidències de preproducció abans de qualsevol activació. Els 18 fitxers que faltaven al lot 11 continuen pendents; la nova peça del lot 12 incrementa el total de requerits a 27.

No s'ha modificat `original/`, `codi-drive/`, `sif/`, `web/`, `intranet/js/` ni els AJAX. La revisió pendent de PR #417 d'UC-007 sobre el context de sessió s'ha de reconciliar abans del cutover real.

Seguiment: [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).

# UC-001 — Lot 4: helper CSRF de sessió preparatori (09/10/2026)

**Branca:** `fix/uc-001-session-csrf-preparation-2026-10-09` (base `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`). **Abast:** preparació segura d'un component de defensa; **NO** promoció d'endpoints, **NO** cutover i **NO** deploy.

## Contrast amb l'auditoria precedent

- [Lot 3](06-consumidors-ajax-i-gate-cutover-2026-10-09.md), G-001/G-002: els mutadors `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php` (`9c460c5f50cc575f85dbb93b0a492a7ce01bf812`) i `anularFactura_Factures.php` (`3b9828ad37771a1b465dd14e0188f2107472ddeb`) imposen POST/origen/rol/guard SIF però no CSRF de sessió; el JS d'anul·lació no envia el header. **No s'han incorporat aquests fitxers a `intranet/`.**
- Referència històrica immutable: `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` (`bf502220098c3f5151bc28c80b36c27ec0dc77b2`) i `anularFactura_Factures.php` (`3b619093356a8de0f20f68bd71b4d93fb5ae20f9`) permetien mutacions amb GET. Ni l'original ni la còpia desenvolupada són evidència del binari desplegat.
- La UC-005 disposa del seu token particular en `codi-drive/intranet-actual/SifRectificationAccess.php` (`cf6b4c0f5849d7009f7935a0b345680249dd8ce9`). **No s'ha tocat ni substituït**: cal acordar reutilització transversal amb UC-005/007 abans de canviar endpoints compartits.

## Fitxers i SHA verificables

| Fitxer | SHA blob Git | Funció / estat |
|---|---|---|
| `intranet/IntranetMutationCsrf.php` | `6eba1e1ae2e6ae0bdea1494b77a8b69b0a7fb76c` | **IMPLEMENTAT, no connectat**. `token($scope)` i `assertValid($scope, $server)` exigeixen sessió activa, tokens random de 32 bytes per àmbit, TTL 7200 s, POST i comparació `hash_equals`. |
| `intranet/tests/test-uc001-intranet-mutation-csrf.php` | `61646c926354c746e41964d798e413b45487f395` | **PROVAT localment**: 17/17 asserts CLI PHP 8.4.24; no HTTP, BD ni navegador. |
| `intranet/tests/run-uc001-boundary.sh` | Consultar SHA del head final de la branca | Runner UC-001 existent ampliat amb lint de la classe i test i execució del nou test. Runner complet en un checkout del repositori **NO EXECUTAT** en aquest lot. |

El SHA és de **blob Git** (mateixos bytes al fitxer local verificat i a la branca). Cap fitxer històric, `original/`, `codi-drive/`, `sif/`, `web/` o endpoint AJAX no ha canviat en aquest lot.

## Contracte FINAL necessari, sense donar-lo per implementat

1. Després d'autenticar la sessió, la **pàgina real** hauria d'emetre `IntranetMutationCsrf::token('legacy_invoice')` al JS del mateix origen, amb escaping/context segur i sense URL/GET ni logs.
2. Per editar o anul·lar, el **JS real** hauria d'enviar POST i `X-CSRF-Token` juntament amb els camps estrictament necessaris.
3. Els **dos endpoints reals** haurien de validar sessió/actor/rol, origen i `IntranetMutationCsrf::assertValid('legacy_invoice', $_SERVER)` **abans** de consultar SIF o executar cap writer. El token no substitueix same-origin, autorització ni protecció antifrau.
4. Cal bloqueig **atòmic** de factura/relació amb MySQL, classificació de cobertura SIF sota un contracte coherent i reversió efectiva davant error. G-003 continua obert; la verificació CSRF sola no resol TOCTOU.
5. En desplegar, comprovar que la sessió de login es regenera, la pàgina no exposa tokens a caches/analítica i la integració amb UC-005 i UC-007 manté els permisos i els modals. Distingir GET de consulta dels POST mutadors.
6. Executar P-01..P-10 del lot 3, proves de regressió creuades i emissió real en PREPROD; obtenir manifest i hash de la versió desplegada.

## UML — helper DESENVOLUPAT (sense consumidor) vs ús FINAL

```mermaid
sequenceDiagram
    autonumber
    participant Sess as Sessió PHP
    participant CSRF as IntranetMutationCsrf
    participant Test as Test CLI
    Test->>Sess: session_start i token per scope
    Test->>CSRF: token(legacy_invoice)
    CSRF->>Sess: llegeix/crea 32 bytes, TTL
    CSRF-->>Test: token 64 hex
    Test->>CSRF: assertValid(scope, POST + header)
    CSRF->>Sess: valida token, time i scope
    CSRF-->>Test: accepta o 401/403/405/422
    Note over CSRF,Test: Sense endpoint ni navegador connectat
```

```mermaid
sequenceDiagram
    autonumber
    actor U as Usuari autenticat
    participant P as Pàgina factura (pendent)
    participant JS as JS factura (pendent)
    participant E as AJAX mutador (pendent)
    participant C as IntranetMutationCsrf (implementat)
    participant G as Guard SIF (implementat)
    participant DB as MySQL / Intranet writer
    U->>P: obre pàgina
    P->>C: token(legacy_invoice)
    C-->>P: token de sessió
    P-->>JS: configuració segura amb token
    U->>JS: edita o anul·la
    JS->>E: POST + X-CSRF-Token
    E->>E: sessió + rol + same-origin
    E->>C: assertValid(legacy_invoice, server)
    C-->>E: autoritzat CSRF
    Note over E,DB: PENDENT: garantia transaccional contra TOCTOU
    E->>G: verifica cobertura fiscal SIF
    G-->>E: 409/503 si bloquejat o consulta insegura
    E->>DB: mutació llegada només si permesa
    DB-->>E: resultat auditable
    E-->>JS: resposta controlada
```

## Proves i estat

- **DOCUMENTAT**: aquesta fitxa i enllaços amb el lot 3.
- **IMPLEMENTAT**: helper no consumit, test i runner actualitzat.
- **PROVAT**: `php -l` dels dos PHP i `php intranet/tests/test-uc001-intranet-mutation-csrf.php`: **17 PASS / 0 FAIL** en PHP CLI 8.4.24 local, continguts contrastats per SHA Git.
- **VERIFICAT**: només el contracte pur local esmentat; cap invocació real pel navegador.
- **NO VERIFICAT**: runner global, client HMAC real, MySQL concurrent, HTTP, CI, PREPROD, PROD.
- **PENDENT/NO-GO**: activació dels AJAX, G-001/G-002 d'extrem a extrem, G-003 TOCTOU, UC-005/007 i manifests desplegats.

**GitHub Actions:** el run sobre `main@eda2f15` (UC-111 integration verification, run `37875757277`) falla amb job `uc111-tests` `steps=[]`, `runner_name=""`, finalitzat en aproximadament un segon. Això **no demostra cap regressió UC-001 ni una suite executada**; motiu de la fallada del runner/servei encara **NO DIAGNOSTICAT**. Mantindre el gate CI obert.

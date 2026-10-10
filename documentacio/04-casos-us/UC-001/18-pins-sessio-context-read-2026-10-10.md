# UC-001 · Lot 15 — aprovar explícitament el SHA del bootstrap i del context de lectura

**Data:** 10/10/2026 · **Base:** `main@4062a67f5fae106209a6d260a11e60f546e18e4a`.
**Tipus:** hardening del preflight de la pantalla staged de factures. **NO-GO de PREPROD/PROD.** Cap endpoint, servei de sessió ni flag real s'ha activat.

## 1. Dictamen del contrast amb el treball UC-007

El lot 14 verificava que els 33/35 fitxers requerits existissin i fossin no buits. Però **`inc/comprovarSessio.php` i `LegacyInvoiceReadContext.php` no tenien cap control de versió ni aprovació**: una còpia qualsevol dels esborranys, un placeholder o una altra versió podria satisfer l'inventari si les flags s'habilitaven. Això és inadequat per a la frontera d'autenticació.

He contrastat amb GitHub (no només amb un resum):

- [PR #409 — bootstrap de sessió](https://github.com/orgmeriemprismacat-del/verifactu/pull/409): **draft / NO MERGE / NO DEPLOY**, candidat `intranet/inc/comprovarSessio.php` blob `eb46b40b68933e7075e4faa90396fb220721f916`. Valida sessions/HMAC de l'esquema històric, però reconeix que el **vector IV no està autenticat pel HMAC llegat**. El candidat i els seus tests encara necessiten execució amb les classes, sessió, MySQL i infraestructura reals.
- [PR #417 — context SIF de consulta](https://github.com/orgmeriemprismacat-del/verifactu/pull/417): **draft / NO MERGE / NO DEPLOY**, `intranet/SifInvoiceReadContext.php` blob `6598bf6093dac65652117597b7228df0fd4982e8`. Depèn de #409 i retorna actor+rols per a endpoints SIF; **no substitueix directament** el context de consulta dels modals històrics que usa la pàgina UC-001.
- La pàgina staged `intranet/alumnes-factura.php` continua cridant `LegacyInvoiceReadContext::open('/alumnes/factura/')`; aquest context és **absent de `intranet/`** i la versió `codi-drive/intranet-actual/LegacyInvoiceReadContext.php` (blob `9aa7ac23ae848ec992e417392b457e4f33f58067`) conserva `chdir()`, `unserialize()` sense allowlist i dependència de `Intranet.php`. No promoure-la cegament.

## 2. Correcció concreta al preflight

`intranet/Uc001InvoicePageCutoverGate.php` continua exigint 33 prerequisits per consulta i 35 quan UC-005 és ON, però incorpora **dues aprovacions de release addicionals**, obligatòries en ambdós modes:

| Fitxer que cal revisar/instal·lar | Configuració obligatòria |
|---|---|
| `inc/comprovarSessio.php` | `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` |
| `LegacyInvoiceReadContext.php` | `SIF_UC001_APPROVED_READ_CONTEXT_BLOB` |

Cada valor ha de ser un **Git blob SHA-1 exacte en hexadecimal minúscul de 40 caràcters**. El preflight llegeix el contingut de cada fitxer local, calcula `sha1("blob " . strlen($bytes) . "\0" . $bytes)` i el compara amb `hash_equals`. Si no s'ha configurat l'aprovació, retorna el camí a `unapproved_security_files`; si hi ha discrepància, retorna el camí a `mismatched_blobs`; sempre deixa `safe_to_deploy=false`. La simple presència d'un PHP no és suficient.

**Aquesta aprovació és una decisió humana de release.** No s'han deduït valors de `original/`, `codi-drive/` ni de les dues PR draft, i no s'han afegit defaults que acceptin codis desconeguts. Els hashes no són secrets, però **un SHA que coincideix no prova que el codi sigui segur**. No copiar el SHA de #409 a les variables d'aprovació fins a completar l'auditoria criptogràfica, els tests de sessió reals i la decisió documentada.

El requeriment és **additiu sense augmentar el nombre de fitxers** (33 / 35). Els **24 fitxers absents** del lot 14 continuen bloquejant la consulta mentre no s'integrin; dos d'ells són precisament el bootstrap i el context.

## 3. Codi i proves

- `intranet/Uc001InvoicePageCutoverGate.php` — entrada `SECURITY_FILE_APPROVAL_ENV`, pins dinàmics aprovats, lectura byte a byte, report de mancances / mismatch, claus ambientals incloses a `environment()` i NO-GO obligatori. **Blob Git `98a6e8d6e3940b11dd68a00456aac4e217fb49f6`.**
- `intranet/tests/test-uc001-session-approval-pins.php` — test pur, sense cap classe real de sessió. Crea dos PHP **ficticis** al directori temporal, comprova flags absents, pins malformats, SHA incorrecte, modificació de contingut després d'aprovar-lo, restauració i `safe_to_deploy=false`. **Blob `c29f7a7f02102d45a97e26d4320fc142283c48e1`.**
- `intranet/tests/test-uc001-invoice-page-cutover.php` — test de fixture existent ampliat amb aprovac ions fictícies dins la prova, 5 blobs observats, 2 × valors incorrectes/absència/tamper/restauració. **No inclou cap SHA candidat d'una PR draft com a valor operatiu**.
- `intranet/tests/run-uc001-boundary.sh` — lint i execució del nou test sense incloure cap gate de release que retorni sempre error.

**Evidència executada localment:** PHP 8.4.24, `php -l` **PASS** del gate i del test standalone; `php intranet/tests/test-uc001-session-approval-pins.php` **28/28 PASS** sobre còpies del codi PHP **byte-idèntiques als blobs Git de la branca**, verificades amb `git hash-object`: `98a6e8d6...` i `c29f7a7...`. No s'ha executat el test ampliat `test-uc001-invoice-page-cutover.php` sobre un checkout amb tots els fonts reals ni el runner canònic complet. La CI GitHub històrica segueix sense runner executat; no usar-la com a evidència de PASS o FAIL funcional.

## 4. UML seqüència del gate i responsabilitats

```mermaid
sequenceDiagram
    autonumber
    actor Operador
    participant Page as UC-001 pàgina staged
    participant Gate as Uc001InvoicePageCutoverGate
    participant Files as Context i bootstrap locals
    participant Session as UC-007 sessió real pendent
    Operador->>Page: GET factures
    Page->>Gate: 33/35 paths, flags, 3 SHA fixats
    Gate->>Gate: Exigir 2 aprovacions SHA explícites
    Gate->>Files: Llegir bytes i calcular Git blob SHA
    alt Pins absents, incompatibles o falta un fitxer
        Gate-->>Page: NO_GO_INCOMPLETE_PAGE
        Page-->>Operador: 503 sense HTML ni token
    else Pins coincideixen i altres prerequisits presents
        Gate-->>Page: ready_for_authenticated_runtime
        Page->>Session: Obrir + autoritzar consulta UC-007
        Session-->>Page: Resultat (no verificat E2E)
    end
```

## 5. Gates de lliurament i coordinació

**No tancar UC-001.** Per a #409, revisar primer l'autenticació de l'IV, la rotació de contrasenya, l'HMAC i la compatibilitat del blob llegat; executar tests amb `Usuari.php`, connexions i MySQL 8 reals. Per a #417, validar el context actor/rol contra política UC-007 i endpoint de lectura/document, i no confondre'l amb el modal `Intranet.php` que encara es necessita. Seguidament, inventariar els assets/serveis pendents, provar navegador/HTTP/CSRF/rols i excepcions, conciliació històrica, UC-005/074, retorn econòmic UC-006, preproducció, manifest final i rollback segur que no reactivi mai els mutadors GET.

**Ni els pins ni els tests de fixtures autoritzen el deploy.** `original/`, `codi-drive/`, `sif/`, `intranet/ajax/`, `intranet/js/` i els dos drafts #409/#417 han quedat intactes.

Seguiment: [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).

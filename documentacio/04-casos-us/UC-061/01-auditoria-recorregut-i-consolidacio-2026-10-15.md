# UC-061 — Consultar import pendent i obtenir enllaç de pagament

**Auditoria nova i consolidació parcial (15/10/2026).** Tall contrastat: `main@6f72def5b5b638e0582733a174190da7717bd9c6`. **NO-GO funcional del portal, PAY/TPV i PRE/PROD.** Aquesta auditoria no certifica desplegament, ni marca UC-061 com a completa. Cap merge, desplegament, FTP, flag, migració de BD ni escriptura de dades.

**Abast**: el botó «pagar» i la visualització del pendent des del portal alumnat, l'eventual lectura SIF, les condicions de creació/resolució d'URL segura i les dependències estrictes de cobrament i revocació. No s'ha auditat ni alterat la resta de canals comercials.

## 1. Regles i fonts

- Norma transversal `AGENTS.md`, protocol `00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md` i decisions a `00-control/01-governanca/registre-decisions.md` (blobs de `main`: `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`, `d422f4451899f2fd87490119f0c938936082a723` i `088fe59cccbf3d1bdc1db92927956c9ff2f41dad`).
- Fitxa històrica v1.1 `documentacio-pendent-validacio/06-fitxes-funcionals/uc-061.md` (blob `afd0f822aeb8490abde8f5b8cc1a1dcaf209c497`), i UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-061-consultar-pendent-obtenir-enllac.md` (blob `17fcda153bd74464f344dfbda738f4eb45556654`).
- **SUPERADA PER aquesta revalidació del seu estat tècnic a 15/10**: la qualificació històrica «PaymentLinkService no acreditat» i «ledger individual proposat» no descriu ja l'existència de classes a `main`. La fitxa antiga es preserva, però tampoc les classes existents acrediten el circuit complet.
- La decisió de privacitat registrada a `registre-decisions.md` (02/06): factures de grup/empresa visibles sols per receptor o responsable autoritzat, no pel simple alumne; documents fiscals a custòdia privada. Les decisions posteriors sobre baixa/deute prohibeixen inferir l'obligació econòmica d'`A_PAGAR - PAGAMENT` o reactivar URLs revocades.
- `UC-050` defineix el cicle de token; `UC-033` la revocació; `UC-003` el callback i ingrés real; `UC-063` la intenció bancària; `UC-002` la persistència del cobrament; `UC-007` la lectura restringida de factura. La fiscalitat d'una factura prèviament emesa és independent de l'URL.

## 2. Quatre perspectives i traça ACTUAL de portal

**ORIGINAL** (`original/intranet-alumne/`) i **codi-drive** (`codi-drive/intranet-alumne-actual/`) són fonts històriques, no versió física de producció verificada. **DESENVOLUPAT main**: `intranet-alumne/` només conté un fitxer de text buit; el recorregut executiu de portal NO està promocionat. **ACTUAL PRODUCCIÓ: NO VERIFICAT** (cap hash de servidor/versió desplegada comprovats). **FINAL**: autorització de persona i pagador, pendent derivat de SIF, token temporal validat pel servidor abans de la intenció Redsys, retorn sense doble cobrament.

Traça observable a **original/codi-drive**, no a un portal canònic desplegat:

1. `meus-cursos.php` carrega `js/meus-cursos.js`; `aplicarFuncioPay()` (línies 62–94) pren `idPag` i `tipusInsc` de l'atribut `id` DOM de `.payInsc`.
2. Fa `GET ajax/cursos/obtenirUrlPagament.php?tipusInsc=...&idPag=...`. Aquest controller (blob `7978b6f12bfe112e2d2c9a30cce97f368e5ae609`, igual en origen i còpia) obre sessió, agafa els paràmetres de GET, deserialitza `objIntranetAlumne` i crida el mètode sense comprovació pròpia visible de titularitat de l'IDPAG aportat.
3. `IntranetAlumne::obtenirUrlPagament()` (línia 2947) llegeix `keyEncriptar` de la BD WEB, xifra `IDPAG` amb AES-128-CBC i crea `/pagament/<base64>` o `/pagaments/<base64>`. L'HMAC cobreix el ciphertext però no l'IV; no apareixen caducitat, `payment_link` de SIF, ni rellegida del deute vigent en aquesta funció.
4. El navegador concatena `https://www.prisma.cat` i obre URL. Això no és una intenció Redsys SIF acreditada; el destí llegat ulterior no s'ha verificat per E2E en aquest lot. L'ús del domini fix és inadequat per DEV/PRE i per al tall WWW→PAY.
5. A la consulta històrica d'inscripcions hi apareix `A_PAGAR-PAGAMENT AS pendent` (`IntranetAlumne.php` línies 82–83). És un indicador llegat, no una autorització per cobrar ni el saldo després de rectificatives, compensacions, fraccions i cobertura d'entitat.

**Errors/recuperació observats**: el JS mostra missatge genèric si AJAX falla o el text conté «error». El PHP captura una excepció i retorna HTML de missatge d'error. No consta en aquest tram una gestió fiable de reintents equivalents, correlació, conflictes de deute ni callback tardà. **No copiar aquest controlador GET, les claus WEB o el xifrat antic a `intranet-alumne/`.**

## 3. Peces reals de SIF i discontinuïtats

- `sif/public/api/students/economics.php` (blob `584307bb0de727e96bf87140ea10f48bd758cb49`): **POST intern signat** amb `InternalApiAuthenticator` i resolució de rols configurats. No és autenticació del portal d'alumne ni autoritza automàticament un enllaç.
- `StudentEconomicReadService` (blob `c259d13227820a5a1c84155697a92080cca059ca`) i `StudentEconomicReadRepository` (blob `eeeb1e676c927bd972ed909f58b436c7d3df3ffc`) llegeixen inscripcions WEB, relacions fiscals, rectificacions, moviments, transaccions, assignacions, crèdits, pendents de revisió; el servei registra `sif_audit_event` i `payment_action_event` per lectures. La projecció `FULL` inclou el pendent **per factura**, no és per si sola un enllaç públic per `ID_INSC`. `InternalStudentEconomicScopeResolver` dona abast **intern** segons rol.
- `EnrollmentFundMovementRepository` (blob `d8a271cca931229f8274e8d251668bd3b5029f27`) conté ledger real per inscripció, reversos i atribució, però no hi ha prova que aquest ledger decideixi l'import pagable que retorna el portal UC-061. `CreditBalanceRepository::invoiceOutstandingAmount` (blob `c00046ead25765fb852b3494485550d7b13f140e`) calcula per factura; hi ha conversions `float` en el seu càlcul auxiliar, de manera que **no s'ha d'utilitzar com a import autoritatiu exacte per una nova URL sense revalidar-lo**; la seva eventual correcció és del component de crèdit compartit, no d'aquest lot.
- `PaymentLinkService` (blob base `61c396c38c18c0f403def49e7aa81fb3e3b1ce5c`) i `PaymentLinkRepository` (blob `7dc05f94c22e1d7ac6b4e7f2ea679a11ef0095b2`) estan **integrats** per PR #59; el càlcul estricte en cèntims de l'enllaç va entrar per PR #807. `issue()` bloqueja `commercial_operation`, valida classificació BILLABLE, estat, divisa i `EXPECTED_AMOUNT <= NET_AMOUNT`, persisteix només `TOKEN_HASH` i retorna bearer opac una vegada; `resolve()` bloqueja enllaç/operació, valida estat i venciment, registra `LAST_ACCESSED_AT`; `revoke()` guarda revocació. **No acrediten** permís del titular de la matrícula, saldo de factura amb pagaments parcials, idempotència de nova URL per operació ni interbloqueig amb una nova intenció. `PAYER_PARTY_KEY` es desa, però el `resolve()` revisat no exigeix autenticació addicional de la persona.
- `sif/public/api/redsys/payment-link/status.php` és **únicament un guard intern de bloqueig d'origen** (`payment_link_source_block`) gated DEV/TEST i signat; no equival a un endpoint UC-061 per crear/consumir token.
- `intranet/SifPaymentLinkAdminService.php` i `intranet/ajax/facturacio/sifBloquejarEnllacPagament.php` són administració autenticada/limitada, principalment UC-033 i deute per baixa; **no** són porta d'accés de l'alumnat.

**Persistència prevista versus connectada**: WEB `inscripcions` (lectura històrica); SIF `factura`, `factura_linia`, `fact_rels`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `credit_balance` (lectura econòmica); `commercial_operation` i `payment_link` (creació/consulta token canònica per servei); `redsys_payment_intent` i cua/callback UC-003 (dependència separada); `sif_audit_event` / `payment_action_event` (traça de consulta interna). No s'ha acreditat cap ruta UC-061 que **uneixi** tots aquests passos ni un outbox de correu específic del portal en el tall. Ni generar URL ni obrir-la escriuen un nou CHARGE o registre AEAT.

### Seqüència: estat contrastat vs contracte final

```mermaid
sequenceDiagram
  actor A as Alumne
  participant UI as Portal a codi-drive
  participant G as GET obtenirUrlPagament
  participant L as IntranetAlumne legacy
  participant S as SIF consulta interna
  participant P as PaymentLinkService (integrat)
  A->>UI: Clica pagar
  UI->>G: GET tipusInsc, idPag
  G->>L: obtenirUrlPagament()
  L-->>G: Token llegat AES-CBC /pagament(s)
  G-->>UI: URL fragment
  UI-->>A: Obre URL a www.prisma.cat
  Note over UI,S: Sense connexió UC-061 demostrada a SIF
  Note over S,P: Services existents, sense adaptador portal/pagador acreditat
```

```mermaid
sequenceDiagram
  actor A as Alumne / pagador autoritzat
  participant Portal as Portal amb sessió i CSRF [PENDENT]
  participant Auth as Bridge de titularitat [PENDENT]
  participant SIF as SIF economic + ledger
  participant Link as PaymentLinkService [EXISTENT, cal orquestrar]
  participant I as UC-063 intenció Redsys
  participant W as UC-003 callback/worker
  A->>Portal: Consultar matrícula i import
  Portal->>Auth: Context verificat, no IDPAG del client
  Auth->>SIF: Abast real, factures, cobertura i càrrecs
  alt Sense titularitat, estat contradictori o cobertura empresarial
    SIF-->>Portal: Denegació / estat de pagador / revisió
  else Deute individual validat
    SIF-->>Portal: Pendent i vigència
    A->>Portal: Demana enllaç
    Portal->>Link: issue/reuse amb lock, idempotència i import verificat [PENDENT]
    Link-->>Portal: Bearer temporal una sola vegada
    A->>Link: Consulta URL
    Link->>SIF: Revalidar saldo/pagador [PENDENT]
    alt Token o import caducat, revocat o cobert
      Link-->>A: Bloqueig sense nova captura
    else Confirmació coherent
      Link->>I: Nova intenció signada [PENDENT]
      W-->>SIF: Ingrés real, assignació i recuperació
    end
  end
```

## 4. Classificació de fitxers

| Fitxer | Blob base contrastat | Estat/decisió |
| --- | --- | --- |
| `sif/src/Service/PaymentLinkService.php` | `61c396c38c18c0f403def49e7aa81fb3e3b1ce5c` | **Adaptat en aquesta branca**: caducitat inclusiva de token i operació; no exposar-lo al portal sense guards pendents |
| `sif/tests/Integration/PaymentLinkServiceTest.php` | `d9d99db911cb23c6c02fd68be961be367582ef4b` | **Adaptat**: prova del venciment exacte de token i d'operació |
| `sif/src/Repository/PaymentLinkRepository.php` | `7dc05f94c22e1d7ac6b4e7f2ea679a11ef0095b2` | **Ja consolidat**; no modificar |
| `sif/public/api/students/economics.php` | `584307bb0de727e96bf87140ea10f48bd758cb49` | **Ja consolidat**, només intern; no autoritza pagament d'alumnes |
| `sif/src/Service/StudentEconomicReadService.php` | `c259d13227820a5a1c84155697a92080cca059ca` | **Ja consolidat** com a model de lectura; no és bridge extern |
| `sif/src/Repository/EnrollmentFundMovementRepository.php` | `d8a271cca931229f8274e8d251668bd3b5029f27` | **Ja consolidat** com a ledger; ús UC-061 per determinar dret de cobrament **pendent** |
| `sif/src/Repository/CreditBalanceRepository.php` | `c00046ead25765fb852b3494485550d7b13f140e` | **Ja consolidat** per crèdit, però no apte com a única política d'import individual; revalidació numèrica fora del lot |
| `intranet-alumne/meus-cursos.php` i `js/meus-cursos.js` | No existeixen al canònic | **Pendent de promoció/adaptació** després de crear un bridge segur; còpia legacy sense garantia |
| `codi-drive/intranet-alumne-actual/js/meus-cursos.js` | `3e836b1d944dac34d5dc949d11177c941973c704` | **Substituir comportament insegur**, no copiar el GET; arxiu font immutable |
| `codi-drive/intranet-alumne-actual/ajax/cursos/obtenirUrlPagament.php` | `7978b6f12bfe112e2d2c9a30cce97f368e5ae609` | **Substituït arquitectònicament** per nou bridge POST + servei SIF, encara no construït; no promocionar |
| `original/intranet-alumne/ajax/cursos/obtenirUrlPagament.php` | `7978b6f12bfe112e2d2c9a30cce97f368e5ae609` | **Original immutable**, idèntic a codi-drive; no acredita PROD |
| `original/intranet-alumne/IntranetAlumne.php` / `codi-drive/intranet-alumne-actual/IntranetAlumne.php` | `cd54ba1ef2b36a1b320e71c11ca82ba1ad9c2ac4` / `34627ef82f2502aeb47eaad95314cb43f5fe1e77` | **Pendent de promoció; no copiar**: el mètode UC-061 és idèntic, les diferències de fitxer concerneixen principalment destinataris/correus SMTP i un helper de configuració de correu; «diferent» no és automàticament «incorrecte» |
| `sif/public/api/redsys/payment-link/status.php` | `06a2f1ea37ff45849df31438fb72069dda0f001c` | **Ja consolidat** per bloqueig de font UC-033, no cobreix resolució de link de l'alumnat |

La resta del portal, scripts i dependències no s'han promocionat en bloc: no hi ha encara contracte complet d'autorització/gestió i existeixen altres fronts WEB/PAY/SIF que no s'han de duplicar.

## 5. Defecte corregit en aquesta branca (UC-061/UC-050)

`PaymentLinkService::resolve()` comparava `strtotime(EXPIRES_AT) < strtotime(accessedAt)` i igualment `commercial_operation.EXPIRES_AT < accessedAt`. Això admetia la consulta al **segon exacte de caducitat**. El contracte adoptat a la correcció és `now >= expiresAt ⇒ denegat`, tant per l'enllaç com per l'operació (canvi mínim de `<` a `<=`). No canvia la política de durada ni cap flag, endpoint, esquema, import o mutació fiscal.

A `sif/tests/Integration/PaymentLinkServiceTest.php` s'amplia el test d'enllaç caducat amb l'instant exacte, i s'afegeix el d'una operació comercial que passa a caducar abans que el token. **Proves MySQL i PHP del commit pendent d'executar en un checkout adequat; no reclamar PASS sense haver-les executat.**

Aquest defecte no és un justificatiu per fer disponible el `resolve()` directament a navegadors: encara falta autenticar abast, bloquejar el saldo real i connectar intencions.

## 6. Errors i recuperació que no poden quedar implícits

| Escenari | Resposta segura requerida / estat d'evidència |
| --- | --- |
| Alumne d'una empresa o grup amb factura de 300 € i tres inscrits | Mostrar només cobertura pròpia; **no** exposar factura d'empresa ni dividir 300/3 automàticament; política i bridge pendents |
| Factura de 100 € amb 60 € cobrats | Pendent de 40 € només si es reconcilia SIF i la persona pot pagar-lo; `NET_AMOUNT` de l'operació no és prova del deute actual |
| Redsys `PENDING`, segona petició de pagament | Evitar segon `DS_ORDER`/càrrec independent, amb idempotència i lock; no acreditat per UC-061 |
| Token inventat/revocat/caducat | `resolve()` retorna error; límit exacte corregit; no generar nou cobrament ni mostrar dades alienes |
| URL revocada amb intenció ja iniciada | El nou inici es bloqueja; un callback tardà validat s'ha de conciliar, **no** s'elimina un ingrés real; dependència UC-033/003 |
| Error WEB/SIF, identitat inconsistent, factura sense cobertura, traça absent | Fallar tancat; no recórrer al GET antic, ni reescriure factura o suposar saldo |
| Consulta sense cobrament | No CHARGE, no factura nova, no AEAT. Notificació per correu només amb outbox, plantilla i destinatari verificats; no acreditada com a part d'aquesta UC |

## 7. Proves i estat

- **PASS, revisió estàtica del tall**: existència i implementació de fitxers identificats pels blobs; PR #59 (merged 30/09) i #807 (merged 12/10); inventari de superfície HTTP SIF; contrast de la funció original/codi-drive, i comparació de la condició de caducitat de la branca.
- **FAIL (GitHub Actions, estat remot; causa no determinada)**: al head inicial de PR #925 (`291f3b1e4feeca888a7969ff82925e13ddb4e95d`) les 9 execucions consultades, incloent `SIF PHP MySQL tests`, `SIF checks` i `PAY domain boundary`, reporten `conclusion=failure`. Els tres jobs revisats exposen **zero passos** i el log del job SIF retorna `BlobNotFound/404`; per tant **no hi ha una asserció PHP/MySQL fallida reproduïda** ni un test PASS, i no es pot identificar la causa sense rehabilitar l'evidència de CI. Aquest bloc és independent dels tests PHP locals no executats.
- **NO EXECUTAT**: `php -l` sobre el checkout GitHub de la branca, test d'integració `PaymentLinkServiceTest`, suite `sif/tests/run-tests.php`, MySQL, HTTP, tests portal, callbacks Redsys i E2E. No hi ha checkout complet ni DB de prova accessible per aquesta execució; les suites històriques i les PR fusionades no proven el nou SHA.
- **NO VERIFICAT**: actual PRODUCCIÓ, permisos físics del portal, dades de `fact_rels` i `enrollment_fund_movement`, conciliació en entorn, correus, documentació fiscal/PDF i disponibilitat REAL del token.
- **Sense proves expressament ajornades executades**: FTP/desplegament, import o migració de dades, credencials privades, transport Redsys/AEAT real i activació de flags.

## 8. Decisions i dependències pendents (NO-GO)

1. **Identitat i elegibilitat**: com vincular sessió del portal a `ID_INSC` i al pagador real amb autorització pròpia, separat de l'abast global intern; política d'empresa/grup/regal/USOC/baixa.
2. **Quantitat pagable**: lector autoritatiu de cobertura per factura i tram individual, imports exactes, pagaments `CONFIRMED` vs `PENDING`, assignació parcial, revisió de `fact_rels` històric/actual i conflictes amb rectificatives/crèdits.
3. **Enllaços/TPV**: autoria, correlació, idempotència i únic enllaç/intenció compatible per pendent i versió; revisió conjunta de saldo al clic, venciment, revocació i callback tardà; no ampliar `PaymentLinkService` compartit sense contracte i proves d'UC-050/033/063.
4. **Canal de sortida**: reconstruir selectivament el portal `intranet-alumne/` amb POST, sessió, CSRF, API backend amb rol limitat, no secrets en URL pública/logs; no restaurar vies AES-CBC antigues.
5. **Comunicacions/evidències**: confirmar si el cas envia URL per email; si és així, outbox postcommit, versió de plantilla, destinatari i reintents. Contractar proves MySQL/HTTP/Redsys TEST, permisos de grup/empresa, doble clic, expirat a límit, pagament parcial i preproducció, abans de GO.

**Lliurament d'aquest lot:** correcció segura de frontera temporal, regressions versionades i dossier revalidat. **UC-061 = PARCIAL / NO-GO**; ni «codi integrat a main» ni «portal executable» ni «desplegat».

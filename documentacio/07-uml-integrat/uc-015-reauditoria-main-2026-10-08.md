# UC-015 · Reauditoria exhaustiva amb main — 2026-10-08

**Cas:** UC-015 · Comprar pack  
**Abast:** fitxa funcional, PHP/JS executable, classes, seqüències, activitats ACTUAL/FINAL, traçabilitat, CI i mancances d'entrega.  
**Branca de correcció:** `audit/uc015-sec-015-02-2026-10-08`  
**PR:** #216 · SEC-015-02

> Aquest document substitueix com a estat vigent la reconciliació del 04/10. Els documents 02/10 i 04/10 es conserven com a talls històrics.

## 1. Veredicte

El nucli funcional, fiscal i econòmic de PACK està implementat: alta N atòmica, idempotència `REQUEST_ID`, snapshot comercial, `PACK_ORDINAL`, checkout autoritatiu, intenció SIF, callback/cua/worker, factura única, cobrament únic, N atribucions monetàries, outbox i sincronització legacy post-SIF.

No obstant això, UC-015 no s'ha de declarar completament tancat encara:

1. SEC-015-01 de confirmació immediata està corregit i verificat al PR #171.
2. La reauditoria detecta SEC-015-02 al canal persistent `/pagaments/...`.
3. PR #216 implementa la correcció per als nous PACK, però necessita CI pròpia i cutover del format legacy.
4. L'acceptació Redsys real/preproducció continua pendent.
5. El lliurament SMTP real de l'outbox continua sent dependència UC-58.

## 2. Estat resumit

| Bloc | Documentat | Implementat | Verificat | Pendent |
|---|---|---|---|---|
| Alta pública POST/guard | sí | sí | tests | E2E navegador |
| REQUEST_ID / replay / 409 | sí | sí | tests | E2E xarxa incerta |
| PACK N / atomicitat | sí | sí | tests | runtime |
| Ordre `DATAI, ID_CURS` / `PACK_ORDINAL` | sí | sí | tests | cap gap intern |
| Confirmació immediata | sí | sí | PR171 121/0 + global 1305/0 | E2E |
| Accés persistent al pagament | reauditat 08/10 | PR216 | proves escrites | CI executable + cutover d'enllaços legacy ja emesos + E2E |
| Intenció SIF | sí | sí | tests | Redsys real |
| Callback/cua/worker | sí | sí | tests/simulat | acceptació dirigida |
| Factura/payment | sí | sí | tests | evidència real |
| Ledger N inscripcions | sí | sí | tests | evidència real |
| Outbox enqueue | sí | sí | tests | transport UC-58 |
| Sync legacy | sí | sí | tests/inspecció | evidència real |

## 3. SEC-015-01 · Confirmació immediata

El format històric de confirmació deixava l'IV fora de la MAC, desxifrava abans d'autenticar i exposava el bearer al path.

PR #171 implementa:

- `PackConfirmationToken v2`;
- AES-256-CBC;
- clau d'encriptació i clau MAC derivades separadament;
- HMAC sobre domini + IV + ciphertext;
- MAC abans de decrypt;
- `ID_INSC|issued_at` i TTL 24 h;
- POST del token a `/packs/confirmacio/`;
- cookie `Secure/HttpOnly/SameSite=Strict` de path restringit;
- 303 a URL neta;
- `send_page_view=false`, no-store/no-referrer/noindex;
- tokens legacy no versionats fail-closed.

### Evidència

- `UC-015 SIF pack checks`: **121 passed / 0 failed**.
- `SIF PHP MySQL tests`: **1305 passed / 0 failed** al HEAD final del PR #171.

Per tant SEC-015-01 és **IMPLEMENTAT + VERIFICAT AUTOMÀTICAMENT**, tot i que encara requereix acceptació navegador/preproducció.

## 4. SEC-015-02 · Accés persistent al pagament

### 4.1. ACTUAL auditat abans del fix

`enviarInscripcioPack.php` generava l'enllaç persistent amb:

```
AES-128-CBC(IDPAG)
HMAC(ciphertext)
base64(IV + HMAC + ciphertext)
https://www.prisma.cat/pagaments/<token>
```

El consumidor:

- recuperava el bearer del path;
- el JS el reenviava a `?keyEncr=`;
- el PHP feia decrypt abans de validar la MAC;
- la MAC no autenticava l'IV;
- el token podia aparèixer a path, access logs, historial i page-location.

### 4.2. FINAL implementat en branca PR #216

`GroupedPaymentAccessToken`:

- prefix `gp2.`;
- AES-256-CBC;
- HMAC SHA-256 sobre domini + IV + ciphertext;
- claus derivades separades;
- Base64URL;
- MAC abans del decrypt;
- IDPAG enter positiu.

Flux (mateixa frontera per PACK i GRUP):

```
alta PACK/GRUP
 -> GroupedPaymentAccessToken::encode(IDPAG)
 -> correu /pagaments/#gp2...
 -> fragment local
 -> POST paymentToken
 -> cookie Secure + HttpOnly + SameSite=Strict
 -> 303 /pagaments/
 -> AJAX sense bearer a query
 -> GroupedPaymentAccessToken::decode(cookie)
 -> PagamentGrupAutomatic
 -> si TIPUS_INSC=P: PackPaymentGate
 -> SifPaymentIntentClient
```

La pàgina de pagament incorpora `no-store`, `no-referrer`, `noindex` i `send_page_view=false`.

### 4.3. Compatibilitat legacy

La branca legacy queda darrere:

`GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=1`

més una data límit obligatòria:

`GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL=YYYY-MM-DD`

i una allowlist exacta:

`GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST=<sha256-token-1>,<sha256-token-2>,...`

Per defecte és **fail-closed**. Un token legacy només entra si flag + data + SHA-256 exacte coincideixen. L'allowlist autentica el token complet i, per tant, també l'IV que el format històric no protegia. `/pagaments/<legacy-token>` es captura abans d'analytics/scripts, es converteix en `grouped_payment_legacy_access` HttpOnly restringida i respon 303 a URL neta; l'AJAX revalida el hash, valida la MAC històrica abans del decrypt i, després del primer ús correcte, emet `gp2` i elimina la cookie legacy. El JS ja no parseja path ni envia `keyEncr`; `gp2` i legacy netegen mútuament la cookie alternativa.

La reauditoria ha identificat el segon productor actiu de la ruta compartida: `DescompteGrup.php`. PR #216 el migra al mateix `GroupedPaymentAccessToken gp2` i adapta també la confirmació de grup perquè faci POST→cookie→303 abans del JS/AJAX compartit. Les còpies `ajax/enviarInscripcioPack_*` detectades són variants històriques/no canòniques i no s'han modificat com si fossin rutes productives. Resta establir una finestra explícita per als **enllaços legacy ja emesos** i retirar després `GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT`.

## 4.4. SEC-015-03 · Autorització del POST token→cookie

La mateixa reauditoria detecta que els POST de confirmació/pagament intercanviaven el bearer per cookie sense validar origen. PR #216 afegeix `BrowserTokenExchangeAuthorization` i l'executa abans de llegir el token als tres endpoints.

Contracte:
- mètode obligatori `POST`;
- `WEB_ALLOWED_ORIGINS` HTTPS;
- `Origin` autoritzat quan existeix;
- fallback a `Referer` autoritzat;
- només si falten tots dos, `Sec-Fetch-Site=same-origin`; `same-site` tot sol no és suficient;
- `cross-site`, origen HTTP/malformat o absència total d'evidència fallen tancat.

Això impedeix la fixació cross-site del context de confirmació/pagament.

## 4.5. SEC-015-04 · Identitat del pagador i PII PACK

La reauditoria de la pàgina persistent ha detectat que el JS comparava el document introduït amb el mateix camp, de manera que la validació «coincideix amb la inscripció» era tautològica. A més, el formulari PACK publicava DNI i correu autoritatius en hidden inputs tot i que el checkout els torna a obtenir de BD.

PR #216 corregeix la frontera:

- `PackPaymentGate` compara al servidor `post['dni']` amb el document de les files PACK, després de normalitzar case/punts/guions/espais;
- document absent o divergent → `PACK_PAYMENT_IDENTITY_MISMATCH`;
- `PagamentGrupAutomatic` només emet `dniInscrit`/`email` hidden quan `TIPUS_INSC=G`; PACK no rep aquests PII;
- el JS deixa de logar DNI i només compara amb `#dniInscrit` quan existeix;
- les dues còpies de `PackPaymentGate` mantenen la mateixa política;
- cache-buster del JS compartit: `6.3`.

Això converteix el document introduït en una validació server-side real abans de crear la intenció Redsys PACK i redueix la PII exposada al DOM.

## 4.6. SEC-015-05 · Scope de cookies de capacitat

La primera versió de SEC-015-02 reutilitzava `grouped_payment_access` amb `Path=/ajax/` per més d'un context. La reauditoria ho redueix al mínim privilegi:

- pagament persistent: `grouped_payment_access`, path exacte `/ajax/mostrar_pagina_pagament_grup_automatic.php`;
- confirmació GRUP: `grouped_confirmation_access`, path exacte `/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php`;
- confirmació PACK: `uc015_pack_confirmation`, mateix endpoint de confirmació;
- legacy temporal: `grouped_payment_legacy_access`, endpoint exacte de pagament.

El consumidor compartit de confirmació ja no veu la cookie de pagament persistent. Això redueix la propagació del bearer a endpoints AJAX no relacionats.

## 4.7. SEC-015-06 · Contracte ID_INSC → IDPAG de confirmació

`PackConfirmationToken` conté `ID_INSC`, mentre `PagamentGrupAutomatic` opera per `IDPAG`. El consumidor antic passava l'ID d'inscripció directament al constructor i intentava corregir-ho després mitjançant una excepció 2409.

PR #216 resol la identitat abans de crear el model: decode `ID_INSC` → lookup únic `IDPAG` amb `TIPUS_INSC='P'` → `PagamentGrupAutomatic(IDPAG)`. També substitueix els placeholders `xx/xxx` pels codis documentats 1509/1514/1515.

**Estat:** implementat + prova de frontera; CI #235 i E2E PK-A04b pendents.

## 4.8. SEC-015-07 · Contracte de resposta de la intenció SIF

Abans del fix, el checkout només revalidava `DS_ORDER` després de crear la intenció. PR #216 amplia la resposta normalitzada i exigeix també UUID, IDPAG, source type/id, import, moneda, terminal i `PENDING` abans de construir Redsys.

**Estat:** implementat + proves; CI #235 i Redsys real pendents.

## 5. Fitxa funcional

La fitxa queda actualitzada per:

- retirar `PR171_CI_PENDING`;
- registrar 121/0 selectiu i 1305/0 global;
- retirar l'afirmació «no queda cap gap intern»;
- registrar SEC-015-02, SEC-015-03, SEC-015-04 i PR #216;
- separar nucli PACK tancat de frontera persistent en cutover;
- mantenir acceptació Redsys i UC-58 com a pendents separats.

## 6. Classes ACTUAL / FINAL

La família de classes principal continua correcta per al nucli.

S'afegeix explícitament:

- `GroupedPaymentAccessToken`;
- pàgina de pagament persistent;
- consumidor AJAX segur;
- relació amb `PagamentGrupAutomatic`, `PackPaymentGate` i `SifPaymentIntentClient`;
- `PackPaymentGate` valida el document introduït contra BD i `PagamentGrupAutomatic` no exposa DNI/correu ocults per PACK.

La confirmació immediata també es corregeix documentalment: el flux principal és POST → cookie HttpOnly → 303, no fragment → GET `keyEncr`.

## 7. Seqüències ACTUAL / FINAL

Queden diferenciades tres fronteres:

1. alta PACK POST + REQUEST_ID;
2. confirmació immediata v2;
3. **PK-A04c** accés persistent al pagament.

PK-A04c fa visible SEC-015-02 i el seu FINAL `gp2`.

La seqüència fiscal/econòmica continua:

`PackPaymentGate → SifPaymentIntentClient → Redsys → callback → queue → worker → RedsysLegacySyncingProcessor → RedsysPackInvoiceService → InvoiceService → ledger/outbox → LegacySyncService`.

## 8. Activitats per pàgina/apartat

Inventari vigent:

- PK-A01 llistat;
- PK-A02 fitxa;
- PK-A03 formulari;
- PK-A04 alta N;
- PK-A04b confirmació immediata;
- **PK-A04c accés persistent des del correu**;
- PK-A05 intenció;
- PK-A06 callback;
- PK-A07 factura;
- PK-A08 ledger;
- PK-A09 notificacions;
- PK-A10 fraccionament.

PK-A04c era la superfície executable que faltava a RM-037 per UC-015.

## 9. PHP/JS real afectat per SEC-015-02

### Nou
- `codi-drive/web-actual/inc/GroupedPaymentAccessToken.php`;
- `sif/tests/Unit/GroupedPaymentAccessTokenTest.php`;
- `sif/tests/Unit/GroupedPaymentLegacyCompatibilityTest.php`;
- `sif/tests/Integration/GroupedPaymentAccessTokenBoundaryTest.php`.

### Modificat
- `codi-drive/web-actual/ajax/enviarInscripcioPack.php`;
- `codi-drive/web-actual/DescompteGrup.php`;
- `codi-drive/web-actual/pagina_confirmacio_descompte_grup.php`;
- `codi-drive/web-actual/js1619773569/mostrarDescompteGrup.min.js`;
- `codi-drive/web-actual/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php`;
- `codi-drive/web-actual/pagina_pagament_grup_automatic.php`;
- `codi-drive/web-actual/ajax/mostrar_pagina_pagament_grup_automatic.php`;
- `codi-drive/web-actual/js1619773569/mostrarPagamentGrupAutomatic.min.js`;
- `codi-drive/web-actual/.htaccess`;
- `sif/tests/run-uc015-tests.php`;
- `.github/workflows/uc015-sif-checks.yml`;
- `.github/workflows/sif-tests.yml`;
- `.github/workflows/sif-checks.yml`.

## 10. Proves

### PR #171 — acreditades

- selectiva UC-015: **121/0**;
- global MySQL: **1305/0**.

### PR #216 — afegides

`GroupedPaymentAccessTokenTest`:
- round-trip;
- token URL-safe/versionat;
- IV manipulat;
- ciphertext manipulat;
- clau incorrecta;
- legacy no versionat rebutjat.

`GroupedPaymentLegacyCompatibilityTest`:
- fallback desactivat per defecte;
- data límit obligatòria i estricta;
- vigent fins al dia indicat en Europe/Madrid i fail-closed l'endemà.

`GroupedPaymentAccessTokenBoundaryTest`:
- productors PACK i GRUP usen el mateix helper i fragment;
- confirmació GRUP converteix el token en cookie segura abans de l'AJAX compartit;
- pàgina converteix fragment en POST/cookie;
- cookie Secure/HttpOnly/Strict i path restringit;
- analytics sense pageview;
- consumidor prioritza cookie;
- legacy és opt-in, time-boxed i exigeix SHA-256 exacta allowlisted;
- no parsing `REQUEST_URI`;
- hash exacte del token legacy abans del decrypt, MAC històrica abans del decrypt i upgrade one-way a `gp2`;
- ruta neta;
- helper verifica MAC abans del decrypt.

**Estat PR #216:** la CI no arriba a executar cap step: els jobs finalitzen amb `steps=null`/`logs_url=null` abans d'assignar runner. Seguiment d'infraestructura: **issue #235**. No es considera el HEAD verificat fins obtenir runs reals verds.

## 11. Pendents bloquejants abans de marcar UC-015 entregable

1. Resoldre l'issue **#235** i obtenir CI verda real del PR #216; els runs actuals no executen codi.
2. Confirmar en desplegament que només els enllaços **ja emesos** necessiten compatibilitat legacy; els productors actius PACK i GRUP ja estan migrats a `gp2`.
3. Inventariar/reemetre els enllaços legacy; si s'activa migració temporal, carregar `GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST` només amb hashes exactes i retirar flag/allowlist en acabar.
4. Nova passada verda del gate UC-015 sobre el HEAD resultant, inclosos SEC-015-02 i `runOneForDsOrder`.
5. E2E navegador de PK-A04b/PK-A04c, incloent SEC-015-04: document correcte continua, document incorrecte bloqueja abans de Redsys i PACK no exposa DNI/correu hidden.
6. Acceptació Redsys/preproducció PK-01..PK-11 amb DS_ORDER real.
7. Acreditar transport/cutover de notificacions sota UC-58 o deixar-lo inequívocament com a dependència externa al tancament de codi UC-015.
8. **Implementat al PR #216:** acceptació dirigida del worker per `DS_ORDER` (`claimByDsOrder`, `recoverStaleLockByDsOrder`, `runOneForDsOrder`, CLI `--ds-order` i `--execute` canònic). Resta CI executada i prova real de preproducció.

## 12. Criteri de tancament

UC-015 podrà passar a **ENTREGABLE** quan:

- SEC-015-02/03/04/05/06/07 estiguin integrats amb CI verda;
- el format legacy compartit tingui un pla/cutover tancat i no sigui la via per defecte;
- els UML/fitxa/matrius coincideixin amb el HEAD;
- PK-A04b/PK-A04c i PK-01..PK-11 disposin d'evidència de preproducció;
- la dependència UC-58 estigui acreditada o explícitament segregada del criteri de codi.

**Estat 08/10:** AUDITORIA REOBERTA PARCIALMENT / NUCLI IMPLEMENTAT / SEC-015-01 VERIFICAT / SEC-015-02+03+04+05+06+07 IMPLEMENTATS EN PR #216 / CI BLOQUEJADA PER #235 / CUTOVER LEGACY I E2E PENDENTS / WORKER DIRIGIT DS_ORDER IMPLEMENTAT / EXECUCIÓ RUNTIME REAL PENDENT.

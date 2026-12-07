# UC-020b — composició del preview POST i matrícula pendent sense checkout (24/10/2026)

**Propietària:** [PR #973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973), branca `audit/uc020b-sensitive-invoice-projection-20261016`. **Origen del preview segur:** [PR Draft #1306](https://github.com/orgmeriemprismacat-del/verifactu/pull/1306), peces ja reconciliades des de #963 sobre `main@175bb506144a2b13223f310a83e5a79e8eb4536f`.

## Defecte d'integració evitat

La branca #973 havia ampliat `mostrarInscripcions.min.js` amb la resposta documental provisional `PENDING_SIF/SIF_OPERATION_STAGED`, però encara conservava **dues peticions GET amb `doc`** a `ajax/calcularPreu.php` i el backend antic de main no entenia la via POST. Portar només el JavaScript de #1306 a #973 hauria substituït l'UI documental; portar només GET→POST sense el backend hauria deixat el preview trencat. S'ha fet una composició **selectiva dins de la mateixa PR propietària**, mantenint l'especificitat UC-020b.

## Codi publicat en branca, encara no a main

- `web/ajax/calcularPreu.php@9c080f0fe5b6978325c619675084b36f8676c890`: blob **idèntic** a #1306. Accepta POST, manté GET llegat temporal i no invoca el gestor HTML/SMTP/log en errors no classificats, sinó que retorna 503 neutre.
- `web/js1619773569/mostrarInscripcions.min.js@23deddfafd199161b62018614762a916256c99ff`: actualització mínima del JS de #973; únicament els dos `method: GET` dels previews amb `doc` passen a `POST`. Preservats els controls UC-107, les promocions ACUM1/0 i el circuit de UI documental pendent **sense enllaç de pagament**, la pujada privada d'UC-116 i el retorn abans del token normal.
- `web/tests/uc020_preview_error_http_503_offline.php@be87e94863d638724665be3fa4db46fc361a1396`: 66 escenaris PHP preparats (33 × 2 transports), **no executats nativament**.
- `web/tests/uc020_preview_post_privacy_contract_test.cjs@3aa5bb310890d64c4b2280151d585416a65184a0`: el mateix test estructural que a #1306.
- `web/tests/uc020b_pending_ui_static.php@001fc9f1162863da1e0c8d35e1b42e2a1159019c`: afegides comprovacions dels dos POST i del preview sense gestor SMTP, sense retirar cap contracte previ de la resposta pendent.

## Proves i estat

**Verificat V8 contra fonts GitHub exactes:** `uc020_preview_post_privacy_contract_test.cjs` **22/22 PASS**, imports `node:fs/path/assert` simulats; contrast complementari de **18/18 PASS** per compatibilitat amb `PENDING_SIF`, `SIF_OPERATION_STAGED`, drets/pagaments/places negats i la connexió WEB→SIF. Aquest segon contrast ha estat una comprovació d'invariants en V8, no una execució PHP.

**No verificat encara:** `php -l` i els 66 casos de preview al checkout complet de #973, runner PHP `uc020b_pending_ui_static.php` natiu, navegador, sessions/CSRF/HMAC, MySQL8 real, locks i reversions, SOAP Carnet Jove, PAY/Redsys, factura/PDF/QR/AEAT i entorns DEV/PRE.

**Compatibilitat entre PR:** ara el backend de preview i el contracte dels dos POST coincideixen entre #1306 i #973. Però el JavaScript complet no és byte-idèntic: #973 té la resposta documental pendent addicional que s'ha de preservar quan es resolgui la integració final. **No fusionar un JS sobre l'altre en bloc.**

**Resta UC-020b:** política de tipus 5–8, retenció/custòdia, rols/grants, proveïdor privat de consentiment i payment fence de tots els canals — [issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304). No s'ha fet cap merge, migració/DDL, activació de flags, FTP ni desplegament.

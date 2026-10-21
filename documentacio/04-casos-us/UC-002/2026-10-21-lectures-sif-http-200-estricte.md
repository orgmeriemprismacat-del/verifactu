# UC-002 — Cerca, modal i vista econòmica SIF: només HTTP 200 definitiu

**Data:** 21/10/2026. **Front propietari:** PR #903, branca `fix/uc002-confirmed-workspace-projection-20261015`. No s'ha creat una PR competidora. `main` verificat inicialment a `43afb7d4974dcf11d2625587c1404d163ba361f4`. Baseline de #903: `08ca6cfed7ad6a0c0dff2bf7979ed8b293416ef9`. AGENTS.md@`8ece6077`, registre@`334080c6`, protocol@`cbaed7b4`, decisions de fracció@`1138901b` i DEC-UC088@`3c8cfc30` revisats; la correcció no adopta cap decisió de fiscalitat nova.

## Defecte i frontera

El camí preparat de cerca `Uc002PaymentSearch::merge`, la lectura de modal `Uc002LegacyPaymentModalReadModel::assertResponse`, la lectura de detall `mostrarModalInfoPag.php` i les dues lectures del controlador `efectuarPagament.php` acceptaven qualsevol codi HTTP enter dins de `[200,299]` com a resposta SIF amb èxit si tenia `ok=true`. Un `202 Accepted` no acredita que s'hagi completat la consulta; `204 No Content`, `206 Partial Content` i `299` són incompatibles amb el contracte de JSON econòmic complet. Aquestes rutes són consumidores de l'API de lectura SIF; no tenen competència per inventar un estat final a partir d'una resposta provisional.

## Codi adaptat en aquesta PR

- `intranet/Uc002PaymentSearch.php@95a679737af19dcb7732bdce2d50be17b15e16c8`: `merge()` exigeix exactament `_http_status === 200`, manté validació tipada de files, cardinalitat, truncament i coherència de UUID duplicats.
- `intranet/Uc002LegacyPaymentModalReadModel.php@b0b1c742d146989636bf28a596e83f3edf8740c9`: `assertResponse()` valida 200 tant per la cerca com per cada detall de factura, sense modificar el model de permisos o el redactat del modal.
- `intranet/ajax/alumnes/mostrarModalInfoPag.php@316632fc55c05ac82bb048852020965520786405`: resposta de detall estrictament 200 i **sense conversió** de `'200'` a enter 200. Conserva el 503 incondicional previ al handler preparat.
- `intranet/ajax/alumnes/efectuarPagament.php@23aabb7f8101583c3597d875936626831f274b5a`: estrictament 200 a la rellegida abans d'un CHARGE i a la lectura posterior a l'ACK. No relaxa el contracte de confirmació de cobrament ni consumeix esborranys si l'ACK és ambigu. Conserva el 503 pre-dispatch i el 410 dels mutadors GET antics.
- Nou test `intranet/tests/uc002-sif-read-http-status-test.php@f8e108b696cd6f32ae6c9605b1673efc444ac3de`, registrat al runner existent `intranet/tests/run-uc002-tombstones.sh@e445debf633dd0e571c34e8674ff5556c964bbba`. Inclou 9 estats no definitius × 3 fronteres (cerca, cerca modal, detall modal), dues proves positives de cerca buida 200 i dos guards estàtics dels endpoints: **31 escenaris definits**, pendents d'execució del PHP canònic.

## Proves i límits acreditats

S'ha fet un **control estàtic sobre els blobs reals retornats per GitHub**: **11/11 comprovacions PASS** (cerca, modal, detall, predispatch i refresh 200, talls 503, presència dels tests 202/200 i del runner). Aquestes 11 comprovacions NO equivalen a 31 proves PHP executades.

**Executat addicionalment:** `php -l` amb PHP CLI 8.4.24 sobre el fitxer nou **byte-idèntic** al blob `f8e108b696cd6f32ae6c9605b1673efc444ac3de`, **1 PASS**. No s'han carregat les classes del checkout ni executat les assercions.\n\n**NO EXECUTAT:** nou test PHP de 31 escenaris al checkout, runner complet, MySQL8/PDO/mysqli real, HTTP amb HMAC/CSRF/sessió/rols, navegador/DOM, simultaneïtat, SMTP/AEAT i DEV/PRE/PROD. Un error de lectura resta tancat al contracte, però no se certifica una consulta operativa. [Registre de comprovacions estàtiques](../../05-proves-i-evidencies/UC-002/2026-10-21-read-status-static-check.log).

**SUPERADA PARCIALMENT:** lectura provisional acceptada com a resultat SIF; no se supera el NO-GO general de la UC-002. Altres fronts no tocats: #929 (font independent bancària i emissor F1 manual atòmic), #1167/#1130 (modal/notes), #969/#946 (notificacions/journal), #1016/#1180/#1185 (proves complementàries). DEC-UC088 exigeix un receptor fiscal per CHARGE, pendent de guard canònic i integració dels fronts receptors. Cap merge, SQL/DDL, flags, FTP, SMTP ni cobrament real.

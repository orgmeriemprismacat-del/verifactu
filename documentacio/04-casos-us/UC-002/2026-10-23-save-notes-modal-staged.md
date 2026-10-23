# UC-002 — consumidor separat SAVE de notes del modal, desactivat fins a acceptació

**23/10/2026 · Propietat:** #1167 implementa l'editor textual i el gate d'autorització; #1218 únicament els compon amb el modal read-only de #903/#1231. No s'edita original ni codi-drive. **Aquesta implementació no autoritza activar flags, retirar 503/410, aplicar DDL o enviar correus.**

## Contracte implementat

1. El modal de Consulta alumne continua oferint lectura SIF i enllaç al workspace. El nou `Uc002LegacyNotePageTag` només afegeix un consumidor de dues notes si AMBDUES flags `SIF_UC002_LEGACY_MODAL_READ_ENABLED=1` i `SIF_UC002_NOTE_MODAL_EDITOR_ENABLED=1` són presents; cap s'ha activat. Si manca sessió o permís efectiu d'edició sobre `/alumnes/pagaments/`, `Uc002PaymentAccess::open(true)` no concedeix token i l'editor no es mostra.
2. El token és `IntranetMutationCsrf::token(Uc002PaymentAccess::CSRF_SCOPE)` (scope `uc002_payments`), separat del token `uc002_legacy_modal` del lector. La cerca UC116 o una sessió només de lectura **no** atorguen SAVE. El backend de notes revalida independenment sessió, rol editor, origen i CSRF després del 503, i encara no és públic.
3. `uc002-legacy-note-editor.js` es munta en un bloc propi dins de la fitxa del modal, **mai** damunt de l'antic formulari monetari. Té dos textos (`pagobs`, `comfraccio`) i dos botons `Carregar observacions` / `Desar observacions`. No ofereix `SAVE_SEND`, destinatari, import, ni cap acció de cobrament.
4. `PREVIEW` envia `{action:'PREVIEW', id_insc}` via POST same-origin amb CSRF, valida que la resposta sigui de la mateixa matrícula, estrictament sense mutació, amb dos textos i SHA-256 de versió. Sense previsualització coherent, el botó SAVE roman desactivat.
5. `SAVE` congela els textos i `expected_notes_sha256` originals, exigeix `crypto.randomUUID` v4 segur, envia un únic POST a `uc002ObservacionsPagament.php` i valida que `persisted=true`, `command_id` i `id_insc` coincideixin, `notification_queued=false`, `mail_sent=false`, `economic_mutation_performed=false`. No indica desament confirmat davant una resposta parcial.
6. Un error de xarxa, 503, ACK ambigu o JSON contradictori **bloqueja el reintent automàtic** d'aquesta instància del formulari: la petició ja podria haver-se persistit. L'editor no inventa una nova ordre ni dedueix que s'ha fet rollback. Una previsualització posterior a un SAVE *confirmat* permet una nova edició amb versió actual; una matrícula/modal obsolets no poden emetre la comanda.
7. `SAVE_SEND` manté únicament `HOLD_POLICY` dins el repositori preparat de #1167 i la política de destinataris/plantilla de #1237 segueix pendent; el consumidor visual no exposa aquesta acció. L'outbox no és SMTP. Els dos GET monetaris antics continuen HTTP 410; la pantalla de pagaments, el POST monetari, el lector SIF i el POST de notes segueixen 503 predispatch.

## Fitxers i procedència

| Peça | Propietari | Estat |
| --- | --- | --- |
| `intranet/js/uc002-legacy-note-editor.js` | #1167 | Nou consumidor SAVE de notes; copiat byte-idèntic a #1218 |
| `intranet/Uc002LegacyNotePageTag.php` | #1167 | Nou gate de permisos + CSRF diferenciat; copiat a #1218 |
| `intranet/tests/uc002-note-editor-modal-offline.test.cjs` | #1167 | Test sintètic amb DOM/fetch simulats; copiat a #1218 |
| `intranet/Uc002LegacyModalPageTag.php` | #1218 | Composició opt-in amb el nou gate, sense nova implementació del lector |
| `intranet/js/uc002-legacy-modal-consumer.js` | #1218 | Hook opcional de l'editor després de muntar el panell #1231; no s'ha copiat el front sencer a #1167 |
| `intranet/tests/uc002-note-editor-composition.test.cjs` | #1218 | Porta estàtica de flags, rutes i barreres |

## Evidència i límits

- **PASS real V8 aïllat sobre codi JS GitHub exacte:** 10 assercions positives de PREVIEW/SAVE/versió i matrícula + 6 negatives de 503/replay/ACK/identitat = 16/16. Fitxer JS blob `b0a1a56f63450ca33b909d05f2b0339c08f0a613`.
- **PASS d'execució del test versionat en V8 amb mòduls Node i DOM simulats:** `uc002-note-editor-modal-offline.test.cjs` 15/15, blob `84674505c054eaa3b0c02fe8b2d04ad5e5bdd737`. No és un procés Node real, ni browser.
- **PASS de prova de composició versionada en V8 amb lectura de blobs exactes i adaptadors Node simulats:** 13/13, fitxer `uc002-note-editor-composition.test.cjs` blob `f1e273c870585cd9025409a181d770ef375c09c7`. El test comprova les flags i gates per lectura de codi, no els rols de BD.
- **PASS PHP 8.4.24 natiu de la classe de gate nova:** fitxer `Uc002LegacyNotePageTag.php` còpia exacta per `git hash-object` = `bd42b74165c9fc3938acfa1cf968657208e55552`; `php -l` PASS; `render()` amb flags OFF retorna buit PASS; dues flags ON en PHP CLI sense harness explícit continua retornant buit PASS, sense include ni token. Això només comprova el gate precoç i la sintaxi, **no** permís de sessió real.
- **NO EXECUTAT:** PHP natiu de la composició `Uc002LegacyModalPageTag.php`, suite completa Node/checkout, ACL/CSRF/HMAC reals, MySQL8/dues sessions, HTTP/browser, PRE/PROD, SMTP i concurrència entre pestanyes. La selecció d'actors i el fitxer `apartats` s'han de verificar a l'entorn de destí.
- **Acceptació futura separada:** donar GO al `SAVE` només amb el writer WEB/DDL/grants comprovats, la lectura i edició del modal completes, el guard de gestió de comanda amb resposta perduda i la verificació E2E; no és un desbloqueig global de cobrament.

**Estats:** DOCUMENTAT + CODI EN BRANCA; regressions V8 aïllades PASS; integració `main` NO; entorn NO; desplegament NO. **SUPERADA PARCIALMENT** la nota del 18/10 que afirmava que no existia cap consumidor visual de notes; continua pendent de cutover real i de SAVE_SEND final. Conservar històric.

## Continuació 23/10 · entrada SAVE congelada mentre ACK és pendent

**Correcció de codi real, sense cutover:** després de reproduir un cas en què `pagobs` es podia editar mentre el POST `SAVE` estava pendent i el text visible acabava sent diferent del confirmat, #1167 bloqueja els dos `textarea` fins a un `PREVIEW` coherent; durant `SAVE`, després d'ACK positiu i davant d'un ACK ambigu o 503, els manté bloquejats. Només un `PREVIEW` nou confirmat permet una altra edició. No altera el contracte WEB ni les claus de comanda.

**Prova versionada:** `intranet/tests/uc002-note-editor-modal-offline.test.cjs`, ampliada amb inici tancat, relectura, blocatge en vol, ACK positiu i incert, **21/21 PASS en V8 amb adaptadors Node/DOM/HTTP simulats**. És prova dinàmica de JS exactament recuperat de GitHub, **no execució nativa de Node**, navegador, PHP ni MySQL. Blobs actuals: editor `3723773c30150b61924ed2966d2c490b00cfd7a0`, test `1d555013219dbf6aaaac0d95d6aeb02cb793eaec`, copiats byte-idèntics de #1167 a #1218.

**Barreres comprovades estàticament a #1218:** endpoint `uc002ObservacionsPagament.php` 503 abans de dependències privades; ambdós GET econòmics 410; editor sense `SAVE_SEND`; flag `SIF_UC002_NOTE_MODAL_EDITOR_ENABLED` sense activar. Continua **DRAFT / NO-GO**: no E2E, SMTP, DDL, FTP ni merge. El test no prova permisos de sessió, compatibilitat de DB real ni recuperació d'ACK entre pestanyes.


## Segona correcció 23/10 · límit exacte de bytes UTF-8

El contracte backend `Uc002LegacyPaymentNoteCommand::prepare()` limita cadascun dels textos a **4.000 bytes UTF-8** (`strlen`), però l'editor inicial comparava **4.000 unitats UTF-16** (`.length`). Per exemple, 2.500 accents `à` tenen 2.500 unitats però 5.000 bytes: abans disparaven un `SAVE` que PHP rebutjaria. La frontera JS ara comprova el mateix límit en bytes sobre `PREVIEW` i `SAVE`, mitjançant recompte de la codificació URI, rebutja substituts Unicode solts i els controls prohibits pel PHP. Sense suport de codificació vàlida, no fa POST. Una nota vàlida de 1.800 `à` (3.600 bytes) continua admesa.

**Regressió executada:** test versionat de #1167, copiat byte-idèntic a #1218: **27/27 PASS en V8 amb adaptadors Node/DOM/HTTP simulats** (no Node natiu). Blobs definitius: editor `249a0e7fc9fa881d1293dbaa4227eaad014ad99b`, test `8a30fcbf5bc7f7d10d91139b0d006622e78977e6`. Els blobs indicats al tall anterior (21/21) són antecedents **SUPERATS PER aquesta revisió** quant als dos fitxers, no pas un canvi de la política de notificació.

**NO-GO inalterat:** no s'ha retirat el 503 del POST de notes ni del cobrament, els GET antics segueixen 410 i `SAVE_SEND` no s'exposa. Sense fusió amb `main`, DDL, FTP, flags, SMTP, proves MySQL/HTTP/browser ni validació fiscal.


## Tercer increment 23/10 · recuperació de SAVE ambigu per lectura

La modalitat `SAVE_SEND` existeix només en la capa pura de preparació/retenció; **el nou `Uc002LegacyNoteHttpActionPolicy` la rebutja explícitament al controlador HTTP amb 403**, abans d'obrir WEB. Les úniques accions exposables en un futur cutover específic són `PREVIEW`, `SAVE`, `INSPECT_HOLD` i `INSPECT_SAVE`; l'última és només de consulta, no de reenviament ni de cobrament. El POST `uc002ObservacionsPagament.php` continua amb `503` incondicional al principi, abans de carregar dependències; els GET econòmics antics continuen `410`.

Per resoldre la incertesa de l'ACK del text sense repetir un `SAVE`:
- `Uc002LegacyNoteSaveInspector` fa una lectura transaccional **sense cap SQL writer**, amb bloqueig en ordre matrícula → comanda i comprovació de `command_id` UUIDv4, mateix `actor_id` (hash), `ID_INSC`, acció exacta `SAVE`, integritat de hashes i comparació de notes WEB actuals.
- Torna `PERSISTED_CURRENT` si la comanda està registrada i les notes encara coincideixen; `PERSISTED_SUPERSEDED` si el mateix `SAVE` va persistir però després se n'han modificat les notes; `UNCONFIRMED` si no es pot acreditar aquella comanda. `UNCONFIRMED` **no acredita rollback ni permet reenviar**. Qualsevol error/duplicat/corruptela/actor aliè falla tancat.
- L'editor conserva en memòria l'UUID original de l'intent i, quan el resultat de `SAVE` és ambigu, habilita només «Comprovar desament». La consulta `INSPECT_SAVE` no canvia cap import ni envia correus. Només una resposta coherent de persistència permet reprendre `PREVIEW`; una previsualització nova continua sent obligatòria abans d'una nova edició. Sense resposta coherent, el formulari roman bloquejat.
- Un tancament de pestanya o sessió perd l'UUID de la instància: no s'afirma que la recuperació entre sessions estigui resolta; la reconciliació humana és necessària quan no es disposa del mateix identificador. No hi ha auto-replay ni nou `SAVE`.

**Evidència real i reproduïble** (sources amb blobs Git idèntics als dos fronts):
- PHP 8.4.24 CLI, política HTTP: **15/15 PASS** (`2344713f5f67750af0313278a47cafae61aa982b`); servei `Uc002LegacyNoteHttpActionPolicy.php` blob `6e3af45fe8fe02c008ebe24275c64fb2c4197544`.
- PHP 8.4.24 CLI, inspector amb PDO simulat: **15/15 PASS** (`7c4ff2cadf4478d09d9d5cf283ffccb9c3354aca`); inspector `52a1ea00db0a2f573bb97cf3b5908b2899395c6b`; dependència d'identitat `6b41a24e6cec4ad2a2b15fd61889328d8315f643`.
- V8 JS de prova versionada en entorn DOM/HTTP i mòduls Node simulats: **38/38 PASS**, editor `962dcb108a918d6b85c5fca584c10d59befb4d0d` i runner `b410d52eba03e76310dc64bf11983564a30ff5d5`. No és execució Node/browser real.
- `php -l` dels fitxers PHP nous, del controlador i dels tests PASS; controlador Git blob `d8ac6c1bddcd793188deb3faaa28c813c05f5308`.

**Límits i NO-GO:** el codi és **IMPLEMENTAT EN BRANCA**, no `main`; no s'han executat MySQL8/InnoDB, HTTP real, navegador, ACL/CSRF reals, cap enviament SMTP, ni desplegament FTP. No retirar `503`, no activar flags, no executar migracions ni fusionar com a cutover sense acceptació conjunta. La via monetària i UC-023 tenen propietaris i proves pròpies; aquest increment és exclusivament **notes de la modalitat UC-002**.


## Quart increment 23/10 · diari local predispatch de SAVE

**Implementació de protecció (cap canvi de regla fiscal ni activació):** l'editor de notes de #1167 ara reserva en `window.sessionStorage` un registre versionat `{v:1,id_insc,command_id}` **abans** de cridar el `fetch` del `SAVE`. La clau de pestanya és `uc002-notes-save-v1:<id_insc>`. Només desa un selector de matrícula i UUIDv4 (mai `pagobs`, `comfraccio`, imports, correus, CSRF ni credencials). Aquesta reserva és **un bloqueig local contra el replay**, no una font de veritat del servidor ni un permís d'edició.

En reconstruir el modal o recarregar la pàgina dins de **la mateixa pestanya**, si es conserva una reserva pendent, el formulari no emet cap `PREVIEW` ni `SAVE`, i exposa només `INSPECT_SAVE` amb l'UUID original. L'actor i els permisos es tornen a verificar al PHP; una inspecció que acredita `PERSISTED_CURRENT` o `PERSISTED_SUPERSEDED` pot alliberar la reserva i requereix una `PREVIEW` posterior abans de cap nova edició. `UNCONFIRMED` no prova rollback ni permet repetir el `SAVE`.

El registre es confirma mitjançant relectura després d'escriure; si `sessionStorage` és inexistent, inaccessible, corrupte, amb camps aliens, o falla `setItem`, `getItem` o `removeItem`, s'atura l'operació **sense crear una ordre nova**. Un ACK positiu també exigeix l'eliminació comprovada de la reserva abans de tornar a habilitar `PREVIEW`. Les notes queden congelades durant l'operació. El codi no reobre mai els GET monetaris ni exposa `SAVE_SEND`.

**Validació d'aquest increment:** el test versionat `intranet/tests/uc002-note-editor-modal-offline.test.cjs` ha superat **51/51 en V8 amb DOM/HTTP i mòduls Node simulats**, incloent 13 comprovacions noves de recàrrega, resposta incerta, reserva en vol, corrupció, absència i errors de storage. Blobs byte-idèntics a #1167 i #1218: editor `333612beaf0633af9515c06922ec8708450ee5e1`; test `6188e620985bd95804b5ad0a6992dad515fff1c7`. Aquesta execució **no és navegador ni Node natiu**. La política HTTP i l'inspector PHP es mantenen sense canvis: **15/15 + 15/15 PHP 8.4.24 natius**, amb blobs contrastats; és prova PDO simulada, no MySQL real.

**Límit explícit:** `sessionStorage` és per pestanya; no soluciona el replay entre pestanyes independents, després de tancar la pestanya ni davant de pèrdua del storage. La consistència real entre sessions/pestanyes depèn de la transacció WEB, la versió exacta i l'idempotència del backend, i continua pendent de MySQL8/HTTP/navegador. El primer bloqueig HTTP `503` del POST de notes i els `410` legacy persisteixen. **NO-GO / DRAFT:** sense migracions, flags, SMTP, FTP, merge a main o cobrament.

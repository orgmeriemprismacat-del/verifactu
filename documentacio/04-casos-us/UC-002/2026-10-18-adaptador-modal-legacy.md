# UC-002 / UC-023 — Consumidor transitori segur del modal econòmic llegat

**Data:** 18/10/2026 · **main de partida:** `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc` · **branca pròpia derivada de main**, per no incorporar ni sobreescriure les versions antigues de `intranet/alumnes-mostrar-alumne.php` a #903.

## Camí antic verificat

`codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` (blob `e2c11a4db8b19b3783ac859a46fabe1ea91dec95`) defineix `guardarPagamentInfo('save'|'save-send')`. Tots dos casos llegeixen el mateix modal `#modalConsultaInformacio #dades-pagament` i fan **GET** sobre `guardarDadesPagament_ConsultaInformacio.php` o `guardarEnviarDadesPagament_ConsultaInformacio.php`, enviant `idInsc,apagar,pagament,datapag,idpag,pagobs,fraccio,comfraccio,factura,datarec,rec,recPag`.

La segona ruta llegat, blob `627575a766158d3d26013ffb82c041131c2ad5d2`, enllaça dues operacions diferents, `guardarDadesPagament_modalsresultatCerca` i `enviarNotificacioObsPagament_modalsresultatCerca`; no és una notificació de rebut monetari i **NO** es pot reutilitzar `MANUAL_COURSE_RECEIPT`. Les dues rutes canòniques a `intranet/ajax/alumnes/` continuen responent 410 sense mutacions.

## Codi efectivament implementat

- `intranet/js/uc002-legacy-modal-guard.js`: listener natiu en fase **capture**, anterior al handler jQuery antic `#dades-pagament`. Intercepta `editar-apartat`, `save-result` i `send-result`; aplica `preventDefault`, `stopPropagation` i `stopImmediatePropagation`. Renderitza avisos amb `textContent` i un enllaç mateix origen a `/alumnes/pagaments/`. No fa GET, POST, fetch, cap actualització, cap reenviament ni generació de factura.
- `intranet/alumnes-mostrar-alumne.php`: carrega la barrera al costat del JS legacy, sense condicionar el bloqueig de seguretat a un flag. Les altres funcionalitats de consulta alumne conserven el seu codi.
- `intranet/tests/uc002-legacy-modal-guard.test.cjs`: escenaris Node de fase capture, clics no relacionats, bloqueig de save/save-send/edició econòmica, avís sense injectar HTML, repetits i absència de xarxa.

## Abast del que es pot declarar tancat

**Implementat en branca:** substitució de les crides legacy GET per una denegació explícita amb instrucció operativa; bloqueig abans dels handlers, de manera que el 410 no depèn només de la ruta del servidor.

**Encara no implementat:** desament de notes/observacions en un servei separat de només metadades i `save-send` amb outbox propi i receptor verificat. No tractar un pagament manual, una fracció, una reclamació o una notificació històrica com si fossin simples notes. Tampoc modificar els camps `A_PAGAR`, `PAGAMENT`, `IDPAG`, `FRACCIO`, `FACTURA_RELACIONADA`, dates de reclamació o `REC` des d'aquest camí. Els consumers antics deixen d'escriure; **no s'ha implementat encara la substitució funcional completa de les notes**.

La primera F1 manual sense factura, d'altra banda, té preflight a #929 però **NO** emissor fiscal verificat. `CommercialCourseInvoiceCoverageRepository::lockAndAssertCanIssue` a main restringeix la via parcial a `REDSYS` amb signatura i `DS_ORDER`; una referència de banc introduïda al navegador no ho substitueix. El programa nou no altera el servei fiscal ni duplica #929.

**Estat UC-002:** parcial/no-go. **Proves obligatòries després de la integració:** Node canònic, navegador click/capture, PHP HTTP 410, sessió/ACL de consulta alumne, ambdós canals, no-writes en WEB/SIF; emissor UC-023 exigeix aprovació fiscal específica i evidència bancària real. Cap merge, DDL, FTP, canvi de flag o correu d'aquest lot.


## Execució local sobre fonts exactes de #1167

Els dos fitxers de codi/test s'han recreat temporalment en un directori aïllat i s'ha comprovat byte a byte la seva identitat com a blobs Git. **No** s'ha clonat cap repositori privat ni s'ha executat cap codi de servidor.

- JS `intranet/js/uc002-legacy-modal-guard.js`: Git blob GitHub i `git hash-object` local **`0f24dc73fa4b462b64b7623d687f02429778f0cd`**.
- Test `intranet/tests/uc002-legacy-modal-guard.test.cjs`: Git blob GitHub i `git hash-object` local **`f873a9fadf716f36f125a12fad86bc888c2b49b0`**.
- `node --check intranet/js/uc002-legacy-modal-guard.js` → **PASS**.
- `node intranet/tests/uc002-legacy-modal-guard.test.cjs` → **5 PASS / 0 FAIL**: captura, altres botons, bloqueig de save/send/edició econòmica, reentrades sense duplicar avís i absència de crides a xarxa/HTML insegur.
- Simulació sintètica addicional de captura contra DOM fingit: **4/4 PASS**, separada dels 5 tests exactes.

No és una prova de navegador amb DOM/jQuery real, base de dades, permisos ni servidor. L'adaptador **només bloqueja** l'antiga mutació fins al consumidor de notes, i no s'ha enviat cap correu o cobrament.

## Contracte estricte d'observacions afegit a la mateixa PR

El consumidor antic barrejava camps econòmics amb dues notes `pagobs` i `comfraccio`. En aquesta branca s'ha implementat també el contracte **pur** `intranet/Uc002LegacyPaymentNoteCommand.php` (blob `9a6eb142471b325c928fa259c2564905d71d3cdb`). Accepta només `action=SAVE|SAVE_SEND`, `id_insc` positiu exacte, `command_id` UUIDv4 i una o dues notes de text UTF-8 limitades a 4.000 bytes. Qualsevol camp econòmic aliè —incloent `apagar`, `pagament`, `datapag`, `idpag`, `fraccio`, `factura`, `rec`, `recPag`, `amount`, `uuid_factura`, `ds_order`, destinataris o referències— retorna error 422. Ometre un camp de nota **no implica esborrar-lo**.

`SAVE_SEND` retorna exclusivament la intenció `request_notification_after_commit=true`, amb `persisted=false` i `notification_queued=false`. Cal encara comprovar en el servidor la matrícula, actor, rols, versió, origen i credencials d'escriptura, i un repositori que guardi **únicament** les notes abans d'encuar una notificació amb destinatari autoritatiu. El contracte no s'ha connectat a un endpoint públic ni al JS del modal: la barrera visual i els 410 continuen vigents. No presenta una preparació com a desament real.

**Proves natives del parser:** `intranet/tests/uc002-legacy-note-command-test.php` (blob `6d59072b78648e6483f2f717bfcf22569453dccc`), `php -l` dels dos fitxers **PASS** i `php intranet/tests/uc002-legacy-note-command-test.php` **28/28 PASS** amb PHP 8.4.24. `git hash-object` dels dos fitxers temporals coincideix exactament amb GitHub. Casos: SAVE, SAVE_SEND, idempotència, notes omeses, quinze noms de camps prohibits, ID/UUID invàlids, UTF-8, controls, longitud, avisos buits i correu del navegador. **No** són proves de BD, sessió, servei notificador ni HTTP.

**SUPERADA PARCIALMENT:** manca de distinció estructural entre notes i pagaments a nivell de contracte pur. **NO SUPERADA:** persistència autenticada de les notes, destinatari per a `save-send`, transacció/outbox i integració funcional. Aquests continuen NO-GO.


## Increment independent de UC-023 — protecció keyboard/submit, 23/10/2026

**IMPLEMENTAT al mateix front #1167:** no s'activa cap servei ni s'edita la UI d'altres UC. El guard canònic de captura intercepta ara tant el click dels controls econòmics com l'esdeveniment submit de formulari (Enter i requestSubmit) quan el mateix formulari, el submitter o el focus pertanyen a la secció #modalConsultaInformacio #dades-pagament. Els formularis aliens no queden bloquejats. També intercepta l'antic #recordatoriPagament-insc, que només modifica un indicador visual sense guardar-lo, per evitar falses confirmacions.

L'efecte és estrictament preventiu: preventDefault + stopPropagation + stopImmediatePropagation en fase capture, missatge segur via textContent i un únic enllaç al workspace; **cap fetch, AJAX, GET de pagament, SMTP, INSERT, actualització de nota o efecte fiscal**. No es pot impedir un form.submit() programàtic que no dispara l'esdeveniment submit; els dos endpoints antics continuen HTTP 410, i els nous es mantenen 503. No s'afirma que el modal històric de #1130 sigui integrable aïlladament.

**Commits i SHA:**
- JS guard commit 88e091c4f59e27edfd671a49f890951464624a8a; blob Git 03cb55cc08bfd801f48d03d7adc952cfb283a16e, comparat exactament amb el fitxer executat localment.
- Regressió Node afegida al test existent commit 20cd90a10632bed9a5adfc76dc3d26cfc54980b6; blob e4732719dd45767c14ef783baf10a1beeab32371.

**Evidència executada amb Node 22 local sobre el JS de bytes exactes:** node --check del guard, node --check d'un runner sintètic local i **9/9 escenaris PASS**: instal·lació click/submit, click aliè, click econòmic, reutilització d'avís, submit directe, submitter econòmic d'un formulari extern, Enter amb focus econòmic, submit aliè, i absència de transport/HTML insegur. El test versionat de GitHub cobreix els quatre casos nous, però **no s'ha executat en aquest tall com a fitxer exacte**, i això no és una prova DOM+jQuery real.

**Estat:** protecció independent de UC-023 **IMPLEMENTADA I PROVADA LOCALMENT**. Fins que #1130 i #1218 es verifiquin en conjunt, no retirar 410/503, no habilitar flags, no fer merge ni desplegar.

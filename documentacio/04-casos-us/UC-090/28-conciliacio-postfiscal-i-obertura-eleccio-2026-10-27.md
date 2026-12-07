# UC-090 — Conciliació postfiscal i obertura transaccional de l'elecció

**27/10/2026 · Publicació del desenvolupament anterior a la branca de PR #1295.** Base `654123aa8f71995f88fbaf8c88c881ca43a1dfe1`. La instrucció expressa és continuar al GitHub, no traslladar la publicació del pegat a la responsable. Aquest lot conserva les fonts del pegat anterior i les seves proves; no altera regles de negoci ni activa cap entorn.

## Regla i recorregut connectat

S'aplica `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`: la concessió i la rectificativa no són una devolució. Només un superàvit verificat permet obrir una petició al pagador legítim; Secretaria no pot escollir en nom seu.

Pantalla `intranet/uc090-correccio-fiscal.php` → JS/AJAX amb sessió, CSRF i previsualització vinculada → client HMAC → `/api/late-discount/fiscal.php` → `LateDiscountPostFiscalChoiceApplication` → `LateDiscountPostFiscalReconciliation` → lectura fiscal canònica, journal de tria i outbox.

`settlement-preview` consulta i desfà la transacció. `open-choice` exigeix la petjada mostrada, revalida les fonts i desa journal + `CHOICE_REQUESTED` en una sola transacció. No obre tria quan només queda deute. Una fallada d'outbox desfà l'obertura; un commit incert no retorna èxit; el reintent reutilitza cas/origen/petjada.

## Fonts i límits

El nou lector reutilitza l'adjunt immutable de cobertura; no substitueix la fotografia anterior per una posterior a la correcció. La lectura fiscal conserva el mutex de matrícula i els bloquejos d'ACL, intake, concessió, auditoria, factura original i correctora fins al commit del coordinador.

Àmbit d'aquest increment: una F1 d'una línia que cobreix el contracte complet del curs, amb un o diversos CHARGE directes intactes. Per al superàvit, tots requereixen el mateix propietari DIRECT acreditat per `SharedReceiptVerifiedOwnerResolver`, no el pagador declarat ni el destinatari fiscal. El lector contrasta també consum de lots, crèdits, reversions i la totalitat de les assignacions. Un cas no representable s'atura per revisió, no estima un repartiment.

100 € pagats i preu final 80 €: 20 € a oferir. 50 € pagats i preu final 80 €: 30 € de deute, zero devolució i cap petició. Sense superàvit no es demana un mandat bancari irrellevant. Els imports utilitzen cèntims enters; la pantalla utilitza BigInt.

El flag separat `SIF_UC090_CHOICE_OPEN_DEV_ENABLED=0` continua OFF. No es crea cap consentiment, efecte econòmic, missatge enviat, DDL nou ni desplegament. Cal el mateix entorn DEV i els esquemes UC090 anteriors, aplicables només amb autorització independent.

## Proves reproduïdes abans de publicar

PHP 8.4.24 / Node 22: **4 runners, 251 comprovacions, 0 errors**: 150 obertura, 24 retenció transaccional, 51 contracte HTTP/HMAC/sessió i 26 UI. No sumar-les a les del mateix pegat anterior: són una reexecució. Els 150 asserts inclouen comprovacions repetides de prohibició d'escriptures monetàries.

Classes noves reals + journal/outbox reals; fonts upstream fiscals, propietat i ledger amb dobles PDO/serveis. El runner de retenció executa les classes fiscals modificades amb repositoris simulats. UI amb DOM/transport simulat. No MySQL8, concurrència física, HTTP autenticat interhost, banc, SMTP, AEAT, CI global o regressió íntegra. Evidència: `../../05-proves-i-evidencies/UC-090/2026-10-27-postfiscal-opening-local.json`.

## Estat del cas complet en aquest tall

Aquest lot publica el subrecorregut, no certifica UC090 completa. Continuen separats el canal de resposta del pagador/representant, consentiment privat, executors econòmics i recuperació terminal, dispatcher operatiu, multifactura/multipagador, historial no acumulable i consolidació WEB/PAY. La implementació posterior ha d'actualitzar l'estat explícitament; no donar per provat o desplegat allò que només existeix en branca.

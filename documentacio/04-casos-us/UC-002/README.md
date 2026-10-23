# UC-002 — Cobrament manual

**Estat global: PARCIAL / NO-GO.**

**Ampliació aprovada — correus de SAVE_SEND (23/10):** [dues adreces obligatòries; Secretaria via BD d'intranet amb `getauthSecretaria()`](../../../00-control/01-governanca/DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02.md). Integració i comprovació del mètode diferides a la **pantalla d'intranet** [#1120](https://github.com/orgmeriemprismacat-del/verifactu/issues/1120); no desenvolupar aquí un segon lector ni desbloquejar l'outbox.

**Decisió aprovada SAVE_SEND (23/10):** [destinataris obligatoris: alumne i Secretaria, sense aprovar encara correus ni política d'enviament](../../../00-control/01-governanca/DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01.md) · [issue de treball #1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237). El `SAVE_SEND` continua **403**, el POST de notes **503** i l'outbox **HOLD_POLICY**; no existeix worker SMTP d'acord autoritzat.

**Revisió de dependències i SAVE_SEND (23/10):** [UC-004, UC-023, UC-047, UC-058, Consulta alumne i límits de SAVE_SEND](2026-10-23-auditoria-dependencies-save-send-i-validacions-ajornades.md). **Les proves de les 24 suites vigents (13 PHP + 11 Node després de #1231), MySQL8 SIF/WEB i HTTP/funcional s'han ajornat expressament** a la fase de validació dels casos, amb [checklist de seguiment #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). El correu d'acord continua **PENDENT DE DECISIÓ #1237** i no s'envia. Aquesta instrucció no equival a GO ni a rollback dels guards de 503/410.

**Porta d'acceptació UC-002 (tall 23/10, ampliada postmerge #1231):** [runner únic de 13 suites PHP + 11 Node i mode MySQL test autoritzat](2026-10-23-acceptance-gate-offline-mysql.md). L'autoprova real 6/6 del catàleg **anterior de 18** continua com a evidència històrica, **no acredita el runner nou**; les 24 suites **no s'han executat conjuntament sobre checkout complet**, i segueix pendent MySQL/HTTP. La prova no retira els 503/410.

**Control dels àlies de rebut (23/10):** [no permetre una segona referència bancària diferent sobre un rebut PSP confirmat](2026-10-23-segon-alies-rebut-bloquejat.md). **24/24 PHP natius amb PDO simulat**, i ampliació de la prova d'integració MySQL pendent d'executar. Els bloquejos 503/410 continuen actius.

**TALL DEL 23/10 — replay ordinari verificat en branca:** [identitat original de mètode, banc i rebut extern](2026-10-23-manual-receipt-replay-origin.md). El codi de `PaymentService` evita replays contradictoris i preserva `provider_ref` manual, amb **26/26 proves PHP pures**; 2 nous casos MySQL escrits però no executats. La candidata #1218 inclou ara **1.006** rutes SIF úniques, amb **21 dependències UC-002** declarades, sense cap activació del cobrament ni canvi a `main`.

**Fotografia anterior de composició #1218 (23/10, superada per 1.006 rutes):** [candidata PAY amb 1.004 rutes i preflights de BD read-only](2026-10-23-composicio-candidata-pay-1004-rutes.md). Les 19 dependències UC-002 ja figuren al manifest de **#1218**, no al `main`; això resol només el llistat de dependències, no PHP/MySQL/HTTP/E2E, ni retira els 503/410 ni les flags OFF. Candidata activa: [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). No equival a codi integrat ni a autorització d'activació.

**Subflux cobrament ordinari sobre factura SIF F1/A ja emesa: DESENVOLUPAMENT COMPLET EN BRANCA al tall del 23/10/2026; proves de regressió i acceptació conjunta pendents.** [Certificació acotada i traça dels SHA](2026-10-23-certificacio-desenvolupament-factura-existent.md). Es conserven els 503/410, els flags OFF i el NO-GO de release.

- [23/10 — Replay de cobrament sobre factura existent: lot original, moneda, ordre i recuperació](2026-10-23-cobrament-factura-existent-replay-lot.md): codi en #903 amb mirall exacte #1218; regressions escrites, execució conjunta pendent, 503/410 intactes.

- [Implementació actual del canal ordinari, cerca i repartiment transaccional](2026-10-16-canal-ordinari-i-repartiment.md): components, regles, proves i bloquejos.
- [Projecció monetària WEB postcommit i recuperació](2026-10-16-projeccio-web-postcommit.md): projector per lots, handoff CURS, configuració i dependències actuals.
- [Projecció WEB especialitzada UC-023 per família de F1](2026-10-18-projeccio-familia-f1-uc023.md): contracte congelat SIF contrastat amb WEB, 74 PASS locals (polítiques i PDO simulat), mutex CURS i recuperació CLI inspect-only, NO-GO d'entorn.
- [UC-023: registre genèric només replay de fraccions ja confirmades](2026-10-18-uc023-replay-nomes-endpoint-generic.md): noves altes exclusivament per la ruta signada dedicada; 25 PASS amb PDO simulat, sense GO.
- [Reauditoria main, procedència i recuperació del resultat](2026-10-16-main-resultat-i-recuperacio.md).
- [Confirmació opt-in de rebut manual, outbox, rol/CSRF/HMAC i recuperació](2026-10-17-rebut-manual-confirmat-outbox.md): implementat en branca; 503 als endpoints; cap SMTP activat.
- [Notificació tipificada de fraccions manuals UC-023](2026-10-17-notificacio-tipificada-uc023.md): mateix outbox i worker, nou template/opt-ins independents, sense confondre el modal save/send legacy.
- [Frontera primera fracció sense F1 a #929](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc023-id-insc-exact-20261015/documentacio/04-casos-us/UC-023/2026-10-18-primera-fraccio-manual-sense-factura.md): #903 bloqueja ISSUE_AND_PAY genèric fins a emissor fiscal manual atòmic verificat; 503 mantingut.
- [Lector WEB dels rebuts amb compte SQL separat i read-only](2026-10-18-lector-web-notificacio-compte-separat.md): correcció del bloqueig per DSN igual; 10 proves PHP natives executades.
- [Consumidor del modal antic, muntatge condicional a Consulta alumne i límits de save/send](2026-10-18-modal-antic-consumidor-sense-get.md): lectura SIF de branca, nous guards de clic/submit i dependència #1114/#1130; el correu d'acord de fraccionament continua separat i pendent.
- [Guarda autoritativa de família fiscal i rutes especials](2026-10-18-guarda-familia-fiscal-general.md): API SIF i workspace fail-closed; 22 proves PHP SIF i 11 comprovacions V8.
- [Inventari actualitzat a 14 paths PAY i preflight de manifest de només lectura](2026-10-17-release-inventory-preflight.md): manteniment del manifest a #976; cap paquet publicable fins a reconciliació.
- [Conciliació de 70 paths #903/main sense merge](2026-10-17-conciliacio-blobs-main-70.md): 59 nous i 11 adaptats, cap blob base modificat a main.
- [Històric de la candidata: projecció, atribució i integritat](2026-10-15-reauditoria-confirmed-workspace.md).

- [Operacions del workspace en llista tancada i regressió negativa](2026-10-20-operacions-workspace-fail-closed.md): `PAY`/UC-105 únicament; REFUND, CLAIM i operacions desconegudes no poden passar com a CHARGE. Prova sense BD; 503/410 intactes.

- [Validació de l'acció de cobrament abans del client SIF](2026-10-20-action-allowlist.md): dues comandes admeses, 422 fail-closed per a la resta; prova PHP de la política i guard de ruta, sense activació del 503.

- [Metadades de rebut estrictament textuals](2026-10-20-rebut-camps-textuals.md): evita convertir arrays JSON en referències «Array»; extracció tipificada als dos builders i proves negatives sense BD.

- [Recerca SIF amb factures repetides: coherència tipificada](2026-10-20-search-duplicate-consistency.md): detecció 409 d'import o estructura econòmica divergent; 15 tests PHP CLI, sense DB.

- [Acusament ISSUE_AND_PAY complet (UUID de factura + UUID de pagament)](2026-10-20-issue-and-pay-ack-contract.md): la resposta incompleta exigeix reconciliació i no consumeix l'esborrany; prova offline.

- [Acusament SIF amb veredictes contradictoris: resultat incert](2026-10-20-ack-contradictori-recuperacio.md): confirmació, recuperació i `mutation_performed` opcionals estrictament coherents o bé conciliació; 31/31 proves PHP natives amb blobs idèntics.

- [ACK de cobrament i compensació vinculat a la factura esperada](2026-10-21-invoice-target-ack.md): `uuid_factura` retornat ha de coincidir amb el destí; `APPLY_CREDIT` el requereix; RED 8/8 fallades detectades, GREEN 16/16 PHP natives; suite canònica completa pendent.

- [Paritat fiscal del guard d'ACK al navegador](2026-10-21-browser-invoice-ack-parity.md): rebut SIF d'una altra factura conserva UNKNOWN i el `command_id` original; **182/182 comprovacions V8** de 10 suites canòniques i 16/16 proves PHP focals, Node/runner integral i E2E pendents.

- [Excepció posterior a dispatch: resultat incert sense falsa prova de rollback](2026-10-21-postdispatch-controller-failure.md): 2 punts de dispatch marcats; el catch conserva comanda original i retorna `mutation_performed=null` després de la sortida al SIF; 20/20 proves PHP pures i 10/10 estàtiques, NO-GO intacte.

- [Acusament del rebut vinculat a la factura esperada — 27 PHP natives](2026-10-21-rebut-factura-esperada-27-native.md): evita confirmar una factura aliena; preserva replay idempotent i resultat incert; dos blobs SHA exactes, 503/410 sense alteracions.

- [Reconciliació de #903 amb main: 171 + 157 blobs preservats sense solapaments](2026-10-21-reconciliacio-main-preservacio-arbre.md): merge de main **a la branca** (`ad93b68e`), verificació dels arbres SHA, 0 commits darrere al tall revisat, 503/410 preservats i E2E/GO encara pendents.

- [Paritat d'ACK navegador/SIF: `mutation_performed` estrictament coherent](2026-10-21-browser-mutation-verdict.md): el navegador no desbloqueja la comanda amb resultat absent o contradictori; funció Node real RED 2/6, GREEN 8/8; suite JS completa no executada.

- [Consolidació de 10 suites UI canòniques (171 comprovacions V8)](2026-10-21-js-fixture-and-runner-consolidation.md): correcció de dobles, ACK tipat, fences, famílies especials i modal read-only; executades 10/10 suites V8, però Node CLI/runner complet encara NO EXECUTATS.

- [Validació Unicode i longitud de metadades manuals abans del dispatch](2026-10-21-metadata-predispatch-validation.md): `reference/bank/correlation_id` 120, notes 500; 18/18 proves enfocades PHP GREEN amb blobs exactes, suite completa encara NO EXECUTADA.

- [Compensació UC-006: matrícula canònica i notes validades abans d'enviar](2026-10-21-credit-compensation-predispatch.md): elimina el cast `(int)` permissiu, 36/36 proves PHP nadiues enfocades i test canònic preparat al runner; sense escriure saldo ni relaxar 503/410.

- [HTTP 2xx provisional no acredita cobrament](2026-10-21-http-provisional-ack.md): no confirmar 202/204/206/299, admetre només 200/201 amb ACK tipat; 36/36 PHP natives, RED/GREEN amb SHA verificats.

- [Lectures de cerca, modal i detall SIF: HTTP 200 obligatori](2026-10-21-lectures-sif-http-200-estricte.md): 5 punts de validació HTTP endurits, 31 escenaris PHP preparats (**NO EXECUTATS**) i 11/11 comprovacions estàtiques sobre blobs reals; 503/410 intactes.

- [Recuperació de resultat ambigu sense reintentar diners a la UI](2026-10-20-ambiguous-payment-ui-recovery.md): bloqueig de formulari i preservació del command_id, regressions Node sense navegador.

- [ACK tipificat al navegador abans de marcar cobrament confirmat](2026-10-20-browser-typed-ack.md): confirmació estricta, conservació de command_id i prova Node sense servidor.

- [Bloqueig en reobrir el workspace amb un cobrament pendent](2026-10-20-bloqueig-reobertura-comanda.md): guarda efímera per factura del mateix `command_id`, evita segon POST durant l'espera/ambigüitat; tests Node i límits d'entorn.

- [503 sense confondre barrera predispatch amb resultat ambigu](2026-10-20-503-predispatch-contracte.md): només un marcador servidor explícit `UC002_PRE_DISPATCH_503` i dos booleans estrictes permeten alliberar la reserva UI; 503 genèric obliga a recuperar el rebut.

- [Revalidació de proves ACK i resposta ambigua](2026-10-20-evidencia-ack-ambiguitat-tests.md): correcció de dues fixtures obsoletes, 23/23 i 18/18 comprovacions aïllades del JS actual, sense HTTP ni DB.

- [Recuperació: només no-mutació tipificada desbloqueja la comanda](2026-10-20-recovery-typed-no-mutation.md): els HTTP 403/422 no tipificats no acrediten rollback; es conserva el command_id i el 503 predispatch.

- [Cerca incompleta: resultats només de lectura fins a afinar el criteri](2026-10-20-incomplete-search-readonly.md): la UI no mostra el botó de cobrament amb has_more/count absent o inconsistent; proves Node sense xarxa.

- [Snapshot SIF: col·leccions amb format de llista obligatori](2026-10-20-sif-row-list-integrity.md): pagaments, línies i relacions no poden presentar-se com a mapes/arrays dispersos; regressions negatives, sense BD ni activació.

- [Estats PENDING i integritat econòmica de les files](2026-10-20-pending-payment-snapshot-integrity.md): un estat desconegut o una fila PENDING sense tipus/import no pot autoritzar un CHARGE; suite negativa ampliada, sense E2E.

- [Imports monetaris exactes a la vista](2026-10-20-imports-exactes-a-la-vista.md): sense float ni arrodoniment; 19 casos de regressió Node, sense BD ni pagaments.

- [Data de cobrament per zona horària de negoci](2026-10-20-data-negoci-formulari.md): valor inicial coherent amb SIF_BUSINESS_TIMEZONE i regressions d'horari d'estiu/hivern, sense registrar diners.

- [CSRF absent sense ordre reservada ni POST](2026-10-20-csrf-predispatch-sense-reserva.md): el navegador rebutja localment abans de marcar un CHARGE IN_FLIGHT i respecta l'estat UNKNOWN preexistent.

- [Lectura WEB sense falsos buits si falla `store_result()`](2026-10-20-web-store-result-fail-closed.md): noves comprovacions 502 per matrícula i regal, amb proves de buffer fallit i alliberament de connexió.

- [Lectura WEB sense falsos positius quan falla el binding mysqli](2026-10-20-web-binding-fail-closed.md): 502 si `bind_param/bind_result` retorna `false` per DNI o regal; regressió offline 8/8, 503/410 intactes.

- [Lectura WEB: error de `fetch()` no és final de resultat](2026-10-21-mysqli-fetch-false-termination.md): distingir `false` (502) de `null` (EOF), 8/8 RED/GREEN PHP offline i connexió tancada.

- [ACL de pagaments: fallada tancada si falla binding o buffer SQL](2026-10-20-acl-permission-buffer-fail-closed.md): lectura completa i única de la política `apartats`, 9/9 regressions PHP offline, sense sessions o SQL reals.



- [Segona reconciliació de main i verificació de l'ACK de factura](2026-10-21-main-rebase-ack-contract.md): merge de main cap a #903 amb 181/181 blobs de branca i 26/26 de main preservats; 27/27 proves PHP natives del contracte d'UUID de factura; 503/410 i NO-GO E2E intactes.

**Revalidació dels tests de binding:** el test WEB anterior tenia un `require_once` amb ruta incorrecta quan s'executava a `intranet/tests/`; reparat, executat de nou 8/8 i documentat amb evidència. Els fakes `mysqli_stmt` preexistents de cerca i ACL ara retornen `bool` coherent amb l'API real. La suite completa del runner continua NO EXECUTADA al HEAD.

La pàgina i els quatre AJAX de cerca, detall, cobrament i avís de rebut mantenen 503 incondicional. El nou endpoint PAY/SIF de notificació també conserva 503. Els dos mutadors GET retirats mantenen 410. Cap flag els activa. No reprendre escriptures fiscals d'original/codi-drive.

Ordres de prova local (PHP amb mbstring):

```bash
bash intranet/tests/run-uc002-tombstones.sh
node intranet/tests/uc002-read-integrity-ui.test.cjs
python3 intranet/tests/uc002-http-boundaries.py
php sif/tests/run-uc002-net-capacity-offline.php
php sif/tests/run-uc002-ordered-enrollment-offline.php
php sif/tests/run-uc002-web-projection-offline.php
php sif/tests/run-uc002-web-projection-cli-offline.php
bash sif/tests/run-uc002-manual-notice-offline.sh
php sif/tests/run-uc023-frozen-contract-pure.php
php sif/tests/run-uc023-generic-installment-replay-no-db.php
php sif/tests/run-uc023-family-projection-pure.php
php sif/tests/run-uc023-family-projection-pdo.php
php sif/tests/run-uc023-family-projection-runtime.php
bash sif/tests/run-uc023-family-recovery-args.sh
php sif/tests/run-uc002-web-reader-isolation-no-db.php
php sif/tests/run-uc002-manual-fiscal-scope-no-db.php
php intranet/tests/uc002-special-family-routing-test.php
node intranet/tests/uc002-special-family-ui.test.cjs
```

Les proves amb PDO simulat i HTTP a loopback no substitueixen MySQL 8, HMAC/sessió reals, SMTP, navegador ni PRE/PROD. La projecció WEB ordinària ja està implementada en candidata, desactivada i pendent d'entorn; no cobreix totes les variants ni dades històriques inconsistents. El rebut manual ordinari ja té productor, cua, compositor i consumidor preparats en #903 (amb ruta HTTP expressament inactiva); la notificació d'observacions/fraccions del modal antic continua pendent i no s'ha assimilat al rebut. Continuen pendents l'origen sense factura, els circuits específics i la integració. El probe separat de notificació retorna exit 3 KNOWN GAP. Els documents anteriors es conserven amb SUPERADA PER acotada i els seus límits.

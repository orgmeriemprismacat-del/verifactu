> **Continuació:** [implementació de plantilles, accés compartit i panell preparat](2026-10-16-continuacio-implementacio.md). **SUPERADA PER aquesta continuació** la dimensió del lot limitada a sis fitxers i set mètodes offline. Es preserven els resultats i SHA d'aquesta primera passada; no es dona per integrada cap PR ni s'activa el panell.

# UC-009 · Reauditoria i correcció de metadades del release gate (16/10/2026)

**Tall funcional immutable:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
**UC PARCIAL / NO TANCADA.** Correcció de codi, regressió i evidència en la mateixa candidata; no autoritza merge, desplegament, FTP, BD, flags o enviament AEAT.

## Abast i regles aplicades

Revisió nova de l'entrada del worker, serialització, processador, transport, custòdia, ledger, API d'operacions, dues reconciliacions i frontera del panell. Fonts obtingudes de GitHub amb ref fixada; snapshot local **parcial**, no checkout complet. Els hashes i els resultats són a [l'evidència JSON](../../05-proves-i-evidencies/UC-009/2026-10-16-release-metadata.json). No és una auditoria transitiva exhaustiva de tots els productors, repositoris, mapper/XML, emissor, autenticador o sincronitzador.

Llegits AGENTS arrel (sense AGENTS addicional als directoris modificats consultats), README arrel/documentació/SIF/intranet, protocol i seccions pertinents del registre, configuració d'entorns, dossiers i PR relacionades. S'aplica **DEC-GOV-2026-10-11-01**. El canvi fa complir la condició privada **ja existent** del release gate i la revalidació a `SoapTransport::send()`; no afegeix una política fiscal o d'activació. No s'assumeix integrada una decisió que només s'esmenta en una branca.

## Integració i fronts oberts

| Peça / PR | SHA revisat | Estat al tall de consulta |
| --- | --- | --- |
| #774, HOLD persistent | `f0e9b709755663664a31832fc34153a03d2ac049` | MERGED; merge `c71bf635cb541924741f9a912099692a89e1c92c` |
| #825, panell/notificacions | `ff45b5ab59628eb632cc4d7572e51c9fd49b21fa` | MERGED; merge `8680b6e9076117ca7f89568e5208657442c6087b`; dues entrades 503 |
| #877, diagnòstic de menú | `54c9980f68500bd334650874fa40d980b0b80212` | OPEN; diagnòstic i README UC encara no integrats |
| #922, visibilitat d'integritat | `c0b0b9353e3ea1a88b2dc05b97514030f313ab56` | OPEN; read repository/prova/README UC-077 |
| #924, alerta REVIEW | `ac5f3ba685a47081821c51cee3a9b8189545ce20` | OPEN; preflight, política d'alertes i proves |
| #975, SENT vs acceptació | `c0cf62d943df924ec617ea917560b1a4672a5a43` | OPEN; JS/prova estàtica/dossier |
| #979, convocatòria release test | `b62827796b52bde9549fcab215c57fbcb08f2526` | OPEN; runner MySQL, workflow i dossier |

Llistes de fitxers de les cinc PR obertes contrastades: **cap path modificat d'aquesta candidata coincideix**. No es toca el README que porta #877, ni el runner/workflow que porta #979. El nou runner offline complementa #979: no substitueix la recuperació de cobertura al runner principal. Les cerques de fronts release/gate/AEAT no han identificat una correcció competidora d'AeatReleaseGate; no s'afirma lectura de tots els hunks de totes les PR del repositori.

**SUPERADA PER aquest tall** únicament l'afirmació del dossier de consolidació #331/#820 que #825 és només candidata: el codi ja és a main. Els PASS històrics resten lligats als seus SHA; no s'hereten. #723 i #732 continuen OPEN; l'arxiu administratiu de #180/#213 no en resol els deltes.

## Recorregut real, errors i recuperació

1. **Entrada operativa**: `sif/scripts/run-aeat-worker.php` carrega runtime, exigeix CLI, selector únic TEST/PROD, entorn i endpoint coherents, preflight, release productiu, esquema i absència F3 abans de `runOnce()`. La revisió és estàtica; no s'executa aquest script amb configuració real.
2. **Ordre i exclusió**: `SerialWorker` contrasta el context ledger del SOAP directe, pren lock MySQL per BD i manté l'ordre del capçal no SENT. REVIEW/DEAD_LETTER bloquegen; DUE i NEXT_SEND_AT imposen espera. La sentinella HOLD exigeix recuperació explícita.
3. **Processament**: `FiscalQueueProcessor` reclama, comprova payload immutable i font rectificativa abans de crear intent. `aeat_submission_attempt` preassigna UUID/evidència, entorn i release. `FlowControlledTransport` persisteix HOLD abans del transport.
4. **Xarxa/evidència**: `SoapTransport` revalida release abans de payload, certificat o cURL, reconstrueix XML del snapshot, persisteix petició privada amb ID preassignat i usa HTTPS/mTLS sense redirecció. Desa resposta/hash/HTTP; els errors després de la petició es classifiquen incerts. Construir el transport no envia res.
5. **Resultat**: el processador separa resultat remot i commit local. Resultat incert o fallada de persistència posterior exigeix REVIEW; stale PROCESSING també va a REVIEW, no a reintent SOAP cec. Una fallada prèvia segueix backoff/budget segons tipus d'error. El HOLD posterior fallit preserva el terminal remot; no alliberar-lo manualment sense respectar el termini AEAT i reconciliar evidències.
6. **Persistència**: `fiscal_queue`, `aeat_submission_attempt`, **`aeat_worker_state`** (control de flux real), `factura_registres`, `factura`, `errors_verifactu` i journal operacional; bundle privat de request/response. SENT és resultat remot processat, no equival a ACCEPTED. No s'ha executat SQL.
7. **Operador**: pàgina `intranet/sif-registres-aeat.php` i bridge `intranet/ajax/sif/sifAeat.php` **aturen incondicionalment amb 503 abans de sessió**. El recorregut preservat darrere la barrera és JS same-origin → POST bridge (CSRF per mutació) → client signat → `/api/aeat/operations.php`. L'API exigeix HMAC+READ i READ+RECONCILE per reconciliar; ni sessió ni permisos reals estan qualificats aquí.
8. **Reconciliació**: `AeatReviewReconciliationService` exigeix últim intent terminal, ledger coherent, resposta ancorada i hash de request conforme al snapshot. `AeatEvidenceReconciliationService` tracta UNCERTAIN amb bundle verificat i àncora independent DB SHA-256/HTTP 200. Les dues concilien estat i actor transaccionalment **sense reenviar SOAP**. Revisió estàtica, no prova de BD/bundle.
9. **Notificacions/documents**: incidències amb journal poden alimentar la projecció SIF→INTRA. Llegits CLI i `SifIncidentSyncApplication`: exigeix flag, intra_dev, origen DEV, HTTPS/path i actor/audiència; delega a client/runner. No s'ha reauditat tota la projecció ni enviat SMTP. PDF/QR i emissió són dependències anteriors/posteriors segons productor; el worker AEAT no els genera ni el bundle els substitueix.

## Defecte reproduït i consolidació

Amb els bytes de main, `run-uc009-release-gate-pure.php` retorna **13 PASS / 1 FAIL**: canviar de 0600 a 0644 deixa `release_gate_file_private=true` en el mateix procés. Una instància ja usada consulta metadades de permisos cachejades per PHP.

La nova regressió construeix un transport autoritzat sobre un fitxer sintètic privat; canvia a **0640 i 0644**, exigeix gate tancat i error de release abans d'interpretar el payload buit, torna a 0600 i comprova recuperació de la mateixa instància. Sobre main falla `Expected false, got true`. No hi ha certificat real, BD ni cURL: la prova comprova el tall anterior a xarxa i l'absència d'evidències noves.

**Correcció:** `AeatReleaseGate::checks()` fa `clearstatcache(true)` abans de consultar fitxer, symlink, realpath i permisos. Es preserven esquema, aprovació, release, endpoint, entorn i política privada del desplegament pla/imbricat. No es restaura la política històrica menys adequada al layout actual. El canvi refresca metadades entre comprovacions; no acredita atomicitat davant una substitució concurrent durant una mateixa lectura ni tota la seguretat del filesystem.

Fitxers consolidats:
- `sif/src/Aeat/AeatReleaseGate.php`: correcció del guard existent.
- `sif/tests/Unit/AeatReleaseGateTest.php`: regressió sobre transport ja construït.
- `sif/tests/run-uc009-release-controls-no-db.php`: execució de les quatre proves release i les tres proves existents de flow amb dobles, sense `TestDatabase::fresh()`.
- Aquest dossier, nota de vigència al dossier #331/#820 i evidència datada.

## Procedència i classificació per fitxer

| Peça necessària | Contrast i classificació | Tractament |
| --- | --- | --- |
| AeatReleaseGate | ADAPTAT respecte #213 `049e30389adb61d62c91fedfbe55a46bfcbe8358`; baseline `9a8f416e502a9defe708315d2c53f2f5ce58057e` | Preservar PrivateRuntimePathPolicy actual; afegir refresc |
| Unit AeatReleaseGateTest | JA CONSOLIDAT, baseline `9cfda12addfcc1196eab48bbb3d3b3dd4c34f40b` | Afegir regressió; convocatòria principal pendent #979 |
| Worker, processador, ledger, transport, dues reconciliacions | JA CONSOLIDATS per als punts llegits; blobs al manifest | No reimportar #213 ni modificar-los |
| Pàgina intranet | ADAPTADA: codi-drive `30608ac6…` → main `7d8650c8…` | Barrera 503 preservada |
| Bridge intranet | ADAPTAT: `402c67bf…` → `a8f1ad5e…` | Barrera i client actuals preservats |
| JS intranet | ADAPTAT: `7c3cfbab…` → `444a8b52…` | #975 tracta presentació; no duplicar |
| CSS intranet | JA CONSOLIDAT, blob idèntic `49bd28c1f952c21e2d2c273d503c10a6fbd4368a` | Sense canvi |
| SifInternalAeatClient | ADAPTAT: `c35d8094…` → `f2f4923f…` | Preservar host/entorn/path/TLS actuals |
| Diagnòstic menú | PENDENT DE PROMOCIÓ a main; font `8582d4dc05a6ec33b17ec71374003ea950709375` | Propietat de #877, no copiar |
| Sessió, menú, permisos transitivament complets | PENDENT DE DETERMINAR / qualificar | No donar per executable el cos rere 503 |
| Via antiga que autoritzava només per ubicació fora sif | SUBSTITUÏDA per política privada actual | No restaurar-la |
| Runner offline/evidència | NOUS, sense equivalent a promocionar | Només proves/documentació |

Les sis fonts intranet s'han llegit directament sota `codi-drive/intranet-actual/`; hashes complets al JSON. Diferent de l'origen no vol dir incorrecte. No ha calgut restaurar `original/`: és immutable i no és l'origen d'aquest guard SIF. No es promociona cap fitxa/UML històric sense revalidació.

## Proves executades i reproducció

PHP **8.3.6 CLI, Linux**, còpies contrastades per SHA Git blob. 46 fitxers locals contrastats: els dos modificats difereixen deliberadament; la resta coincideixen amb les fonts recuperades.

| Prova | Main amb les mateixes proves | Candidata |
| --- | --- | --- |
| Runner pur release ja existent, sense canvis | 13 PASS / 1 FAIL, exit 1 | **14 PASS / 0 FAIL**, exit 0 |
| Nou runner offline amb regressió | 6 PASS / 1 FAIL, exit 1 | **7 PASS / 0 FAIL**, exit 0 |
| Barreres panell/bridge en CLI | — | **8 PASS**, sense HTTP/sessió/SQL |
| Contracte estàtic panell existent | — | **41 assertions PASS**, no runtime de panell |
| Sintaxi JS existent | — | **PASS** Node --check |
| Lint PHP del lot/dependències de prova | — | **14/14 PASS** |

```sh
php sif/tests/run-uc009-release-gate-pure.php
php sif/tests/run-uc009-release-controls-no-db.php
php intranet/tests/run-uc009-panel-disabled.php
php intranet/tests/test-uc009-panel-static.php
node --check intranet/js/sif-registres-aeat.js
```

No sumar les proves de permisos als mètodes del runner com si fossin suites independents addicionals. A Windows el mètode POSIX no s'executa; la passada acreditada és Linux. El runner principal continua requerint PDO MySQL/mbstring i una BD exclusiva; no s'ha invocat ni carregat configuració real. Manquen també mysqli/cURL/DOM locals. Els PASS locals **no acrediten CI**.

## Pendents de codi, decisions i entorn

- **Codi/altres fronts:** integrar eventualment #877/#922/#924/#975/#979 després de revisió i regressió coordinada. Aquesta candidata no els absorbeix. El nou runner no s'afegeix als workflows compartits que porten altres fronts; executar-lo explícitament i coordinar-ne CI.
- **#732:** mapar els deltes residuals de #213 en configuració/templates, preflight, SerialWorker, proves i runner; no queda tancat per aquest fix.
- **#723:** equivalència dels requisits de mapper, subsanació/anul·lació, actor i documents amb serveis actuals, més fiscalitat/validació externa quan correspongui. No afirmar absència funcional només perquè falti una classe antiga; rectificativa no substitueix subsanació/anul·lació.
- **Panell:** tancar dependències de sessió/RBAC/menú/assets i tall coordinat. No retirar 503 en aquest lot. Notificacions i custòdia PDF/QR continuen amb els seus fronts.
- **Configuració/dades posteriors:** verificar esquema real, usuaris/connexions separades, ordre de cua i estats, path privat, ACL/permisos, certificat i release/endpoints per entorn, HMAC i rols. No s'ha comprovat el contingut físic de cap BD ni s'ha executat migració.
- **NO EXECUTAT:** suite MySQL completa, dues connexions/locks/commit incert/reconciliació, HTTP/sessió/RBAC/CSRF/HMAC, AEAT TEST, representació/certificat real, notificacions/SMTP, PDF/QR, hosting i E2E. Respectar les verificacions expressament ajornades; el crash PDF de #696 no s'ha executat ni reobert.

**Estats separats:** DOCUMENTAT en aquest dossier; IMPLEMENTAT a la candidata; PROVAT LOCALMENT només segons taula/JSON; VERIFICACIÓ D'ENTORN i DESPLEGAMENT no executats. PRE/PROD NO-GO. La UC no queda acabada ni passa a «només pendent d'entorn».

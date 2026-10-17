# UC-117 — Reconciliació de contingut amb main 5e201 i comprovació de GIFT (17/10/2026)

**Estat vigent d'aquest lot: IMPLEMENTACIÓ ESPECIALITZADA GIFT EN BRANCA / UC020c-d INTEGRAT A MAIN / UC117 GLOBAL PARCIAL / NO-GO OPERATIU.** Aquest dossier actualitza el [22](22-reauditoria-postmerge-1097-2026-10-17.md), sense suprimir antecedents ni reclassificar la fitxa històrica. **Cap merge Git, rebase, force-push, desplegament, FTP, DDL, execució de migracions, modificació de flags, dades reals o secrets.**

## 1. SHA exactes i abast

| Element | SHA o referència | Estat |
| --- | --- | --- |
| `main` comprovat | `5e201bf307a53944bf8139250bd1d4f06792aa26` | font canònica; inclou #1097 i el merge #1117 d'UC116 |
| `main` anterior | `0fe8a34a516c545f144fc0d2263bf378d7dc6a1d` | foto històrica del dossier 22 |
| #1097 / UC020c-d | merge `951ab95ad370c952e0da47983b0f9afeaa68876b` | **JA INTEGRADA A MAIN**; no reimportar els seus fitxers vells |
| #1092 / UC117 GIFT | `16bf31e96df7a24b9257b1f0948898784f842b73` | font de procedència, OPEN/DRAFT |
| #1113 / UC117 candidata | `0f50b0efa1604233adec383a38a0c089f40cf399` | commit de sincronització de contingut, sense merge |
| #1113 / correcció de dependències #1097 | `dd7df9a421fba96ce7fd4351230fa47df984bb8e` | cinc blobs recuperats de main |
| Evidència estructurada del tall | [JSON](../../05-proves-i-evidencies/UC-117/2026-10-17-main-5e201-forward-sync-evidencia.json) | arbres Git, fitxers i proves |

La #1113 **continua amb un ancestre antic**, perquè no s'ha fet el merge/rebase prohibit. S'ha sincronitzat el **contingut** amb el main actual dins de la mateixa candidata, mantenint la procedència de cada blob i la possibilitat de revisar tota la diferència. Per fusionar eventualment caldrà una revisió final de la PR amb main del moment i autorització específica; la sincronització no és un merge ocult.

## 2. Promoció selectiva i regressions evitades

El delta de main `0fe8a34...→5e201bf...` contenia 138 rutes; el commit `0f50b0...` ha incorporat **137 blobs exactes** de main (129 rutes noves i 8 ja existents modificades) i **un manifest adaptat**. Són bytes del codi canònic, **no** una nova implementació UC116 ni una segona ruta d'alta. Es preserven específicament el JavaScript `mostrarInscripcions.min.js` de main, els seus controls UC107/UC116/UC020, els clients SIF/WEB documentals i el registre de decisions, sense recuperar la versió de #1115 o de #1097 premerge.

L'auditoria recursiva posterior ha descobert i recuperat cinc dependències UC020cd no incloses al delta de main recent:

1. `web/tests/uc020cd_legacy_price_precedence_contract_test.cjs` — prova diferencial original/codi-drive sobre `ACUM` i `TIPUS=15`.
2. `documentacio/04-casos-us/UC-020/2026-10-17-uc020c-contrast-original-acum-type15.md` — antecedent històric revalidat de l'elegibilitat.
3. `.github/workflows/uc020cd-stacked-offline.yml` — versió ja integrada que invoca la prova diferencial.
4. `documentacio/04-casos-us/UC-020/2026-10-17-uc020cd-integracio-atomica-main-pr1097.md` — estat vigent del merge, no la fotografia anterior que deia DRAFT.
5. `documentacio/04-casos-us/UC-020/README.md` — índex actual que marca #1097 integrada.

**Revisió estàtica final:** arbre Git remot sense truncament; **0 fitxers de main absents**, **11 paths compartits diferents** (1 manifest adaptat + 10 fitxers GIFT/preview/tests), **48 fitxers addicionals** en el candidat revisat, entre documentació, GIFT i tests. Cap diferència en l'escriptor WEB, `CourseRegistrationPromotionGuard.php`, `mostrarInscripcions.min.js`, guards uc020cd, tests ACUM0/TIPUS15, documentació UC020, UC116, UC107, ni decisions vigents de main. **Això acredita paritat de contingut**, no ancestria Git ni comportament en entorn.

### Manifest PAY d'una sola font

El JSON es parteix literalment de `sif/config/pay-domain-deployment.json` del main `5e201bf...`, conservant l'ordre, els tres arrays i els camps `environment`, `kind` i `webScope`. Sobre les **956/124/673** rutes de main s'afegeixen només quatre SIF de GIFT (auditor CLI, prova immutable de replay, guard de transicions i auditor read-only), segons `sif/config/uc117-pay-manifest-overlay.json`.

| Llista | main | candidata #1113 |
| --- | ---: | ---: |
| `sifFiles` | 956 | **960** |
| `webFiles` | 124 | **124** |
| `webRuntimeFiles` | 673 | **673** |
| **Total** | **1.753** | **1.757** |

**PASS contrast remot:** 1.757/1.757 rutes amb blob Git, zero duplicats/pèrdues, cap ruta de desplegament oculta sota `original/` o `codi-drive/`. El manifest continua sent font versionada, no configuració efectiva del hosting.

## 3. Recorregut real i recuperació

**Promo UNIQUE/MEETING/temporal (UC020c/d ja main):** modal WEB consulta curs/edició/titular i presenta codi, però el servidor revalida la fila, tarifa, vigència i `ACUM`. `ACUM=1` afegeix la reducció al net precedent amb dos snapshots; `ACUM=0` substitueix el descompte anterior sobre `preu.IMPORT` i exigeix reconfirmació del preu que augmenta. `TIPUS=15` segueix la selecció documental del codi original; l'escriptor WEB fa claim `USED=1` i congela snapshots en transacció UC107 (locks, IDPAG, `inscripcions`, journal, commit). Error de validació/lock/snapshot ⇒ rollback; els efectes d'IDPAG/correu anteriors tenen recuperació UC106/107, no un `USED=0` automàtic. El SIF llegeix preu original, components i fraccions des de les proves congelades, sense confiar en imports del navegador. No s'ha verificat encara el funcionament real d'aquest lot sobre dades MySQL ni Redsys/AEAT.

**GIFT especialitzat (UC017/018 i UC117 en branca):** compra original cobrada/facturada → emissor idempotent amb event `ISSUE/SUCCESS` original → preview neutre sense mutation i amb prova de l'event `ISSUE` → comprovació de titular, codi i vigència UTC → `CLAIM` transaccional → `RESERVE` contra la causa original → `CONSUME` per matrícula i destinació concreta, amb prova `RESERVE/CONSUME`, compensació de fons i notificacions/outbox. Un replay equivalent exigeix esdeveniment original i mateixa operació; es deneguen causes canviades o events duplicats. `RELEASE` és una transició explícita, amb raó validada i event append-only; **mai** després d'un KO/abandó Redsys sense decisió. L'auditor privat només executa `SELECT COUNT` i no fabrica events per a històrics.

**Frontera de privadesa i altres fronts:** `web/ajax/obtenirDadesPromo.php` és POST, amb DNI buit al camp legacy, però `web/ajax/calcularPreu.php` a main encara llegeix `$_GET['doc']`. Incidència concreta traslladada a la PR propietària [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963): fer canvi coherent de PHP+JS, sense escriptura competidora aquí. La defensa contra retorn de quatre endpoints retirats pertany a [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106), encara DRAFT. No s'han modificat els seus fitxers. Les noves millores UC116 de main es mantenen byte per byte, inclòs el document privat per tipus 5–8.

## 4. Proves d'aquest tall — no confondre assertions amb entorn

**PASS PHP 8.4.24 natívolocal, fonts exactes copiades de GitHub amb `git hash-object` idèntic als blobs publicats:**

- `php sif/tests/run-uc117-gift-transition-guard-no-db.php`: **22/22 PASS**, amb `GiftEntitlementTransitionGuard.php` `8651eab1e05899b82a0d493e1b5fa251c1b1a53a` i script `98debaf0734bb3e1f85139b8f02a2627dd0135d2`. Inclou transacció obligatòria, dates UTC, frontera exacta de caducitat, leap years, valors malformats i paritat preview/mutació.
- `php sif/tests/run-uc117-gift-issue-pure-no-db.php`: **25/25 PASS**, amb `CommercialEntitlementReplayEvidence.php` `31794d45862d7d6f6cc5ad5e10ddd37f86387f8c` i script `39ad651b17e10d3fa65253eba8a0b85091b46bd8`. Rebutja drets, causa, titularitat de compra, timestamps, estat i event `ISSUE` falsificats o incompatibles.
- `php -l` en **6/6** fitxers PHP d'aquests tests i les dependències `SifException.php`/`autoload.php`: **PASS**.

**PASS revisió estàtica GitHub:** arbres de `main` i candidat, manifests, dependències GIFT, talls recents UC116/020/107 i restauració d'altres 5 paths. El test de manifest del repositori continua disponible: `node sif/tests/uc117_uc020cd_manifest_union_gate.cjs --baseline=<fitxer_main>`; **no consta executat ara sobre un checkout complet**.

**NO EXECUTAT:** suite PHP/Node integral conjunta en un checkout natiu; MySQL dues connexions, configuració/grants i fixtures autoritzades, HTTP/CSRF, navegador i logs, SMTP, Redsys/KO/replay, factura PDF/QR, fraccions amb ledger físic, AEAT, versions PHP i dependències reals del hosting, migracions o DEV/PRE/PROD. GitHub Actions amb jobs sense passos no són un PASS/FAIL de funcionalitat. Cap prova d'entorn avançada contra l'ajornament expressament acordat.

## 5. Codi que no podem declarar complet sense decisions aprovades

- **Tipus de dret no GIFT:** contracte per cada família sobre caducitat, reserva, consum parcial o total, transferibilitat, cancel·lació, restitució i reús. La fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` continua `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`; no se'n promociona el contingut antic en bloc.
- **Privadesa GET `calcularPreu.php`:** propietària #963, amb prova pendent d'eliminar dades sensibles de query string i garantir que la UI i el guard servidor mantenen el preu autoritatiu.
- **Defensa release contra endpoints retirats:** propietària #1106, no copiar a cegues el seu guard antic sense revisió amb manifest 1.757.
- **Fiscalitat/documentació de drets, cancel·lacions i restitucions:** PENDENT VALIDACIÓ FISCAL si afecta una factura nova/rectificativa, per autoritat separada.
- **Estat Git abans d'integrar:** #1113 segueix DRAFT i l'ancestria és antiga malgrat la paritat; la integració a main demana autorització explícita i revisió de l'estat de les altres PR.

**Resultat del lot:** codi GIFT especialitzat + preview personal `ACUM=1` present en candidata #1113 i compatibles en contingut amb tot el `main@5e201bf...`; 47 comprovacions PHP natives PASS, 1.757 rutes del manifest comprovades estàticament, cap regressió de codi principal coneguda. **UC117 GENERAL: PARCIAL / NO-GO; només es pot dir «implementada pendent de verificació» quan hagin quedat resoltes les decisions/camins genèrics exigibles i el codi autoritzat estigui realment integrat.**

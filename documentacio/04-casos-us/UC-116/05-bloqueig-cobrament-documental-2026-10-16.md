# UC-116 · Bloqueig de cobrament documental pendent a WEB i SIF

**Auditoria nova, 16/10/2026. Baseline immutable main: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.**
**IMPLEMENTAT EN AQUESTA BRANCA; no integrat ni desplegat. UC-116 PARCIAL.**

## Problema reproduït i correcció

`JasomNovicePaymentGate::authorizeEnrollment` permetia preparar imports dels tipus documentals 5/6/7/8 amb VALID_DESC=0. El creador SIF CURS tenia comprovacions explícites per AP/USOC (1/4), però cap per a 5–8. La barrera UI de #950, encara no integrada, no protegia una crida directa a aquestes fronteres. Aquesta auditoria **no ha efectuat cap cobrament**.

Ara:
- WEB comprova l'estat autoritatiu de BD abans de retornar autorització de pagament; conserva el valor original de VALID_DESC sense convertir desconeguts a 1.
- SIF comprova el mateix estat als dos punts públics `create` i `createForPayCheckout`: immediatament després de rellegir la matrícula i abans de locks SIF, transaccions, ordres, intencions o staging. El camí intern amb context ja rellegit també executa el guard.
- Per a tipus 5–8, només 1 enter o cadena "1" és aprovació explícita; pendent, denegat amb categoria documental encara activa, absent, NULL o desconegut dona error (WEB PAYMENT_NOT_AVAILABLE; SIF HTTP/domain 409).
- El POST no pot aprovar-se amb VALID_DESC/TIPUS_DESC falsificats. Cap descompte, import, matrícula, factura, callback o dret es reescriu.
- Un VALID_DESC=1 **només supera aquest control addicional**: no acredita procedència de l'aprovació, custòdia segura ni circuit complet. Continuen totes les altres barreres comercials/fiscals.

La denegació resolta ha de passar pel servei de preu: conserva matrícula, revalida AP/ordinari i canvia l'oferta aplicable. No es permet cobrar mantenint una categoria documental denegada. No es calcula aquell fallback aquí.

## Regles, SHA i procedència

Llegits AGENTS, README arrel/documentació/WEB/SIF/INTRANET, registre, protocol DEC-GOV-2026-10-11-01, DEC-FRAC, plantilla PR i fitxa UC-116 v2.2.
La fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md`, blob `e4eb68a90be247b28f7b685fa12cc44a227b6c1d`, registra DEC116-01…05 com a acordades; **DEC116-04 exigeix no cobrar pendent**, DEC116-05 conserva matrícula i oferta AP/ordinari. Aquesta és una correcció de compliment d'aquella regla, no una exclusió comercial nova. Cal reconciliar la font històrica al registre canònic; el registre té fronts oberts #963/#987 i no se sobreescriu des d'aquesta PR.

| Font revisada | SHA blob / classificació |
| --- | --- |
| `web/inc/JasomNovicePaymentGate.php` | `dc32241a09fa1151f700bf829ce205d3066af662`: **adaptat**, es preserven identitat IDPAG, fraccions, AP i JASOM. Contrast directe amb codi-drive `d7daf9db7b6adaa4821fda660bf5367c1ae03c35`: main afegeix unicitat IDPAG, exclusió TALLER, títol i fraccions AP; tot es preserva. No es restaura la versió anterior. |
| `sif/src/Service/RedsysCoursePaymentIntentService.php` | `feb885e16323a0910437b066a2b7553d997af254`: **ja consolidat al SIF**, s'afegeix el guard sense substituir servei ni lectures USOC/coverage. No és una promoció del fiscal llegat. |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | `faaace012a7b89fd6a694b4f941f38a01ba13a09`: **ja consolidat**, immutable en aquest lot. Preserva unicitat IDPAG, exclusió TALLER, DecimalAmount i USOC de #938. |
| `PaymentLinkSourceBlockGuard.php` | `0c99aec4412f3cce8b142cf5bd53af9c12cc2c0b`: **ja consolidat**, no es canvia ni activa el seu flag. |
| Shell/dispatcher de Secretaria | **pendent de promoció reconciliada / substituït**: main mostrarMain només admet UC-001; #987 porta shell per USOC, no implementar-ne una altra per a UC-116. |
| Custòdia/revisió/retenció | **pendent d'integració** de #958/#972; endpoints, decisió i purga efectiva continuen absents en aquest recorregut. |

La [reauditoria completa del mateix tall](https://github.com/orgmeriemprismacat-del/verifactu/blob/b75a44579111ea669ce3c7466a9ca40c4b1107d6/documentacio/04-casos-us/UC-116/04-reauditoria-lifecycle-main-2026-10-16.md), publicada a la PR propietària #958, conté el contrast nou main/codi-drive/original dels handlers, JS i els dos mètodes complets de l'Intranet. No es promocionen en bloc les fitxes/UML històriques.

## Recorregut, errors i recuperació

1. WEB guarda matrícula i estat de revisió; **encara falta vincle autoritatiu amb UUID_VALIDATION/evidència**. #950 conté la retirada de l'upload públic, encara en branca.
2. Petició de pagament rellegeix matrícula/IDPAG al guard WEB. Pendent/desconegut documental: denegació sense preparar Redsys.
3. Petició autenticada al SIF rellegeix context comercial des de WEB. El guard addicional corre abans de qualsevol acció SIF, inclòs reintent sobre ordre pendent; el navegador no aporta l'aprovació.
4. Cas explícitament aprovat pot arribar als controls existents de saldo, cobertura fiscal i intenció. Les proves s'aturen deliberadament a la primera acció SIF: **no proven la creació d'intenció ni settlement**.
5. Resolució manual posterior ha de tornar a llegir preu/estat i oferir pagament sobre la mateixa matrícula. Un error tècnic no denega el dret ni permet saltar la revisió. Una intenció antiga, callback tardà o pagament històric requereixen tractament separat; aquest lot no reescriu snapshots ni callbacks.

## Proves executades i evidències

PHP 8.3.6 CLI, fonts parcials exactes, autoload real. Runner versionat:
`php sif/tests/run-uc116-documentary-payment-gate-pure.php`.

- **ABANS: 24 PASS / 96 FAIL**, sortida 1: casos adversarials reproduïts sobre els dos blobs originals de main.
- **DESPRÉS: 120 PASS / 0 FAIL**, sortida 0: quatre categories × deu estats × tres entrades (WEB policy, SIF create i SIF createForPayCheckout).
- PDO doble serveix files sintètiques al **lector real** de snapshots; espia SIF falla a la primera consulta/transacció. Cap SQL de mutació, connexió externa o lock real. Els 24 controls d'aprovació només proven que el guard deixa arribar a la següent barrera.
- **Regressió UC-106: 8 PASS / 0 FAIL**, runner existent exacte; matrícula antiga, fraccions, identitat i bloquejos AP/JASOM preservats.
- **Regressió JASOM/AP: 12 mètodes PASS**, `JasomNovicePaymentGateTest` i `Support/Assert.php` de la baseline, amb invocació local directa sense bootstrap BD. No és tota la suite UC-111.
- **Lint: PASS** dels dos PHP de producció i del runner nou.
- **NO EXECUTAT**: MySQL real, HTTP/autenticació/HMAC/CSRF, dues sessions, callback/Redsys, SMTP, PDF/AEAT, Apache i E2E. Proves d'entorn expressament ajornades per a campanya final; no s'han avançat.

[Log abans](../../05-proves-i-evidencies/UC-116/2026-10-16-payment-gate-before.log), [log després](../../05-proves-i-evidencies/UC-116/2026-10-16-payment-gate-after.log), [regressió UC-106](../../05-proves-i-evidencies/UC-116/2026-10-16-payment-gate-uc106.log).
CI s'ha de consultar al SHA publicat; cap PASS local acredita Actions.

## Coordinació i pendents per tancar UC-116

Inspeccionades les llistes de fitxers de #950/#958/#972/#906/#915/#963/#874/#885/#969/#974/#987; cap altera els dos fitxers de producció d'aquest lot. No es modifica el JS compartit, upload, guard de preu, handler de Secretaria ni configuració.

- **#958 actualitzada al mateix front**, commit `b75a44579111ea669ce3c7466a9ca40c4b1107d6`: set errors de replay/finalització reproduïts i corregits; 25+20 proves de storage/submission PASS. #972 ha d'incorporar aquest nou HEAD abans de verificar la seva branca completa.
- **#950 / #963**: reconciliar JS i completar gate d'alta, sense confondre contenció amb servei segur.
- **#987 / #906 / #915**: permisos i vies compartides de Secretaria; no obrir documentació social amb permisos USOC implícits.
- **Codi encara absent del circuit complet**: endpoint de càrrega autenticat, identitat inscripció→validació, descàrrega efímera, decisió manual atòmica, oferta de preu després de resolució, outbox sense causa sensible, recuperació d'orfes/versions i worker de purga amb prova física.
- **Decisions/configuració**: matriu detallada de permisos, prova mínima per categoria, pendents sense decisió, excepcions/final de mes, root privat i MIME/límits. No falta aprovar de nou la regla de no cobrar pendent.
- **Dades/proves finals**: verificar esquema i CHECKs efectius, originals privats, còpies/aliases/backups i retenció; provar pendent→bloqueig, aprovació→preu autoritzat, denegació→mateixa matrícula/AP/ordinari, replays, revocació i supressió. Sense dades personals en logs.

**Lliurament:** correcció executable i regressions d'una frontera real, amb documentació en el mateix canvi. **No és UC-116 acabada ni GO operatiu.** Cap merge, desplegament, FTP, migració, modificació d'original/codi-drive o activació de flags.


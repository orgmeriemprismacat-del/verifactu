# UC-111 / #915 — Secretaria de dues fases, reconciliació amb main (19/10/2026)

**Main fixat:** `2e896a69ed75921cf65d157b1264f8590341eec5` (tree `12cc1e74e4843dcc7f6fd946b56f555fb83e7342`). **HEAD de procedència #915:** `b51caa10944bd5f97ad4e1a0b9b82f9905b0ca6a`, base històrica apilada `fix/web-usoc-jasom-balance-20261015` (sha `c0d48fb49dc6abadcfa1d24d4c45eba38b42b3bd`). **Arxiu conservat:** `archive/uc111-pr915-before-main-reconcile-b51caa1-20261019`.

**Estat:** reconciliació selectiva EN BRANCA, **NO-GO del cutover de Secretaria**. Ni fer merge ni publicar a hosting/FTP, migrar BD, activar flags, enviar correus o modificar dades fiscals.

## Decisions i fronteres

Revisats `AGENTS.md`, registre i protocol de decisions, dossiers UC-111, #900 fusionada, #311/#755, #1109, #1018 i les PR documental/fiscal del projecte. Regla acordada `DEC-USOC-JASOM-SALDOS-2026-10-15-01`: la decisió de Secretaria projecta estat `VALIDATED/REJECTED` però **NO concedeix saldo**. Només després de JASOM íntegrament cobrat i conciliat hi pot haver grant promocional nominatiu. Els missatges al titular/Secretaria no poden anticipar concessió ni publicar dades personals o claus.

## Fonts i tractament dels dos solapaments

**21 paths de la font #915**: 12 eren inexistents a main; 7 dels 9 existents tenien encara el mateix blob que a la base de #915 i es promocionen selectivament, sense portar un arbre complet antic. **Dos existents havien divergit de la base històrica i s'han reconciliat expressament:**

1. `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php`: main tenia `b65a832dd27c72aee4624889325e56c627d76ecf` amb **503 incondicional abans de sessions, DB i HTTP**; l'antic candidat #915 `6ca24d15c4f4d816efdecbcdc8dc978d8b446806` feia entrada condicional per flag i l'handler de dues fases. **Nou blob `75a858281e7dbf9becbaf10a0d77144db899d04a`**: mantenir el bloc 503 de main byte-idèntic al començament, i deixar preparat tot el candidat millorat **després del `return`**, amb les seves comprovacions de rol/CSRF, preclaim, writer sense SMTP, projector/outbox i respostes sense filtracions. **Ni un flag activat externament no pot travessar aquest bloqueig**, i el codi de sota segueix inert. No es restaura el handler SMTP legacy.
2. `sif/config/sif.php`: main `0d258c927044dcd265a0d4a4af2aa2524963d4bc` conté controls de configuració d'altres fronts, que no es poden substituir per la versió antiga #915 `c3e95974734c44eeeb854ca21aa1056a0e785c75`. **Nou blob `f6962bf6860a8cdc3c2a4f7cd187d9ddde3de4e4`**: main íntegre + només `secretary_notification_email` opcional llegit d'`SIF_NOVICE_SECRETARY_NOTIFICATION_EMAIL`, valor buit per defecte. Cap adreça real ni secret versionats.

**Manifest final de procedència:**

| Fitxer | Blob final Git | Classificació |
| --- | --- | --- |
| `documentacio/04-casos-us/UC-111/2026-10-15-secretaria-two-phase-increment.md` | `9198a7b58c8515dd0dacd7382f8cb4809c4c69cb` | nou; històric conservat |
| `documentacio/04-casos-us/UC-111/README.md` | `8b7979f1b2910c1af77438fb2c01a9605389c808` | adaptat (base idèntica) |
| `intranet/LegacyNoviceDecisionWriter.php` | `4d545b38b5059abc92149b08139acb8036d2d98b` | adaptat (base idèntica) |
| `intranet/LegacyNoviceValidationLookup.php` | `9355acb731a92a08961a565bf5b3e20cca68a43c` | adaptat (base idèntica) |
| `intranet/NoviceSecretaryCutoverGuard.php` | `4785fe21db76d0350d8f994a73493c80469b5011` | nou; guàrdia pura |
| `intranet/SifInternalNovicePromotionClient.php` | `9cbe48879007b5d03e08bafbaf1027ae584fc3f4` | adaptat (base idèntica) |
| `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` | `75a858281e7dbf9becbaf10a0d77144db899d04a` | reconciliat: main 503 incondicional preservat |
| `intranet/js/alumnes-validar-descomptes.js` | `ed2394e494245d2073ad22b35b8a3edb5caae842` | adaptat (base idèntica) |
| `intranet/tests/uc111-legacy-decision-writer-runtime-test.php` | `bbac3cd4fc8f6a0efe520fdd8b1d3b365e2ef55a` | nou |
| `intranet/tests/uc111-legacy-decision-writer-structural-test.php` | `776dcd6314a4abff4f9bb4b4c33a46e078ad22db` | adaptat (base idèntica) |
| `intranet/tests/uc111-novice-client-host-contract.php` | `c630b0edf424a8f344f7a92f852ca25653d0ba9e` | nou |
| `intranet/tests/uc111-secretary-cutover-guard-test.php` | `ce1718c3c76fb936021059ec171bc7032c5d4607` | nou |
| `intranet/tests/uc111-secretary-disabled-http-test.php` | `b0c9178e78687a7df4708372aa8762e978f664d2` | nou |
| `sif/config/sif.php` | `f6962bf6860a8cdc3c2a4f7cd187d9ddde3de4e4` | reconciliat: conserva main + email opcional sense valor |
| `sif/public/api/novice-promotion/manage.php` | `e04de76cad0280907ec8b6d4c66a7e937a4556db` | adaptat (base idèntica) |
| `sif/scripts/process-uc111-secretary-outbox.php` | `6a238ad235d565642f0d4414a46d64798ae7bd8f` | nou; CLI/mail OFF |
| `sif/src/Service/NoviceSecretaryNotificationTemplate.php` | `a73fef16ada37cc8ec7f037e418b0b0740cc2a55` | nou; PII-free |
| `sif/tests/run-uc111-manage-input-pure.php` | `cdb2e2727c84a1042efbf68c5be833e8d2058290` | nou |
| `sif/tests/run-uc111-secretary-mail-template-pure.php` | `805eed07f297aa5bdd54524175ed57f2a189e9ab` | nou |
| `sif/tests/run-uc111-secretary-mail-worker-disabled.php` | `22d5c1fcd87af75173d2c857a562d38137c3d4d6` | nou |
| `sif/tests/run-uc111-secretary-safe-pure.sh` | `5e4008faa3b8746849ea225f0894e180b1c2309a` | nou |

## Recorregut preparat i errors

- INTRA `alumnes-validar-descomptes` / JS → handler **sempre 503** avui. El candidat sota el bloqueig exigeix sessió revalidada, rol per pàgina, same-origin, CSRF i `requestId`; ha de fer **preclaim journal `REQUESTED` a PAY** abans de mutar WEB.
- Writer `LegacyNoviceDecisionWriter`: una única transacció WEB i CAS `recent_titulat.VALIDAT 0→1/2`, sense SMTP. El lector no transforma dades `1junk`, NULL o booleans en estat aprovat. Amb error i commit incert no s'inventa un èxit.
- PAY `/api/novice-promotion/manage.php`: HTTP POST signat/HMAC i rols; gestiona `begin_decision`, `project_decision` i checkpoints. Finalització només si journal `OUTBOX_QUEUED` i decisió coherent amb actor/request. Outbox de notificacions desacoblada; worker privat CLI `process-uc111-secretary-outbox.php` **OFF** per defecte, sense envíament real.
- Timeout entre WEB i PAY, decisió contrària, reús de `requestId` amb payload diferent, falta d'email validat o SMTP incert: **reconciliació assistida**, mai doble grant, segon correu automàtic ni captura de pantalla com a prova fiscal.
- **SIF i WEB són BDs separades**: cap atomicitat distribuïda inventada. No generar saldo per aprovar/denegar. Decisions fiscals/retenció d'evidència continuen en fronts propis.

## Dependències i conflictes no ocultats

- **#1018 DRAFT** ara preparada sobre `main` amb parser cru `VALIDAT`, canvia `NoviceSecretaryDecisionJournalRepository`, `NovicePromotionDecisionReconciler`, `NovicePromotionSecretaryDecisionProjector` i `NovicePromotionSecretaryNotificationService` que també consumeix el recorregut de #915. **Abans de fusionar cap de les dues cal conciliació de codi conjunta, en l'únic propietari de cada fitxer**, preservant tots els nous guards; no crear alternatives ni considerar #1018 integrada pel fet de ser mergeable.
- #1109 matrícula i outbox WEB preparada en DRAFT; #1173 proveïdor autoritatiu personal/fiscal absent. #878 quarantena upload, #965/#1044 custòdia privada i #1046 grant encara en branques. #311 i #755 continuen P0 per cutover/reintents/SMTP.
- El `503` incondicional actual **no es retira en aquest canvi**. Una aprovació funcional existent no equival a autoritzar HTTP de secretaria, SMTP o desplegament.

## Proves verificades i ajornades

**Executat local PHP CLI 8.4.24 amb bytes idèntics als blobs de la font** (`git hash-object`):
- `intranet/NoviceSecretaryCutoverGuard.php` `4785fe21...` i `intranet/tests/uc111-secretary-cutover-guard-test.php` `ce1718c3...`: **15 PASS / 0 FAIL**, lints dels dos PHP PASS.
- `sif/src/Service/NoviceSecretaryNotificationTemplate.php` `a73fef16...` i `sif/tests/run-uc111-secretary-mail-template-pure.php` `805eed07...`: **7 PASS / 0 FAIL**, test amb autoload de producció copiat. No envia SMTP.
- **Revisió estàtica** del 503 main preservat abans de qualsevol include; de config main preservada i sense destinatari per defecte; de 21 paths contrastats. **No s'ha executat el handler complet sobre HTTP real ni el worker SMTP**.

**NO EXECUTAT:** PHP lint del nou handler combinat i config de 24 KB en còpia local integral, proves MySQL 8 de dues sessions/journal/outbox/concurrència, HTTP/HMAC/CSRF de navegador/rols, SMTP i destinataris reals, E2E, DDL, migracions, flags, AEAT i hosting. PASS històrics de PR #915 i CI amb steps absents no s'atribueixen al nou commit.

## Estat i finalització

**DOCUMENTAT:** sí. **IMPLEMENTAT:** candidatura preparatòria en PR #915, no a main. **PROVAT:** 15+7 comprovacions pures exactes i revisió estàtica; gates reals pendents. **VERIFICAT E2E:** NO. **DESPLEGAT:** NO. **UC-111 COMPLETA:** NO.

La documentació anterior (15–18/10) roman com a històric; **SUPERADA PARCIALMENT PER AQUEST DOSSIER** només la fotografia de l'antic main/base i la pretensió d'un cutover habilitable pel flag. No substitueix el contracte ni esborra proves antigues.

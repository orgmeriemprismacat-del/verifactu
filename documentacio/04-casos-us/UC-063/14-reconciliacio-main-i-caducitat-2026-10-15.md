# UC-063 · Reconciliació a main i caducitat — 15/10/2026

## Font del tall i integració

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Base integrada contrastada: `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7` (21:38:01 UTC), arbre `9253a1479077033972175bc7afbddaf94836be08`.
- #875 antiga: `722f5ab79437f64f0804ee3684d674fba53a077d`. S'ha integrat el main a **la mateixa branca** per merge de dos pares `885db7533bb512d72da0dd6c4b5aa33efde21340`, amb zero divergència i exactament els nou fitxers originals; cap dels seus blobs de main havia canviat respecte de la base antiga `7cb5a003...`.
- Es conserva íntegrament la correcció de correlació `DS_ORDER` a `RedsysCallbackService` i les regressions; #875 continua draft, **NO fusionada**.
- **Integrat ja a main:** #652 (recuperació tipificada `23000/1062`, lectura `FOR UPDATE`), #898 (journal signat, `GET_LOCK`, quarantine `REVIEW` i preflight de worker), #901 (CLI fail-closed), **#904** (front WEB/PAY, càrrega prèvia de `CourseRedsysGatewayGuard` i rutes de retorn). No reimplementar aquests fronts ni restaurar una pàgina WEB antiga.
- `original/` i `codi-drive/` no s'han modificat.

## Defecte de caducitat genèrica (D1)

`RedsysPaymentIntentService::create` reutilitzava una fila `PENDING` caducada si coincidia la identitat material, tant després de la primera lectura com després de la carrera de clau duplicada; també permetia inserir un intent ja vençut si el caller aportava `expires_at` passat. El comentari anterior al guard de `STATUS` ja exigia no reutilitzar intents caducats: **correcció d'una invariant tècnica existent, no decisió fiscal/comercial nova**.

Correcció proposada a la #875:
1. Sobre un intent existent, després del control `PENDING`, rebutjar `EXPIRES_AT` no buit caducat o invàlid amb conflicte **409**; fer-ho en les dues lectures (ordinària i guanyador amb `FOR UPDATE`).
2. Sobre un intent nou sense fila prèvia, abans d'`INSERT`, rebutjar `expires_at` no buit caducat o invàlid amb validació **422**. No registrar intencions que ja no autoritzen el pagament.
3. Marcar explícitament la zona horària **UTC** (com el circuit canònic CURS i el callback) i exigir roundtrip exacte `Y-m-d H:i:s`. `NULL`/buit conserven la compatibilitat històrica: no es crea un termini fals ni es reinterpreten registres legacy.
4. La semàntica de PACK/GRUP/REGAL i els seus guards específics no s'elimina. **Pendent de verificar** que cap caller extern passava horaris locals en comptes d'UTC; en cas d'existir, cal normalitzar a la frontera autoritativa, mai allargar silenciosament un intent.

## Regressions afegides en branca

- Primera lectura amb fila `PENDING` caducada → 409, sense `INSERT`.
- Guanyador de col·lisió caducat encara que el candidat nou tingui data futura → 409 després de lectura bloquejant.
- Nova sol·licitud amb termini passat o malformat → 422 abans d'`INSERT`.
- Intenció amb futur UTC vàlid → reutilització possible a les dues lectures.
- `sif/tests/run-uc063-expiry-probe.php` deixa de ser un diagnòstic intencionadament vermell; passa a ser una regressió separada executada pel workflow UC-063; `run-uc063-offline.php` cobreix la mateixa invariant amb els cinc tests unitaris nous.

**Estat de les proves noves al moment de documentar:** codi i regressions **escrits**, però no s'ha executat la suite PHP exacta de la nova branca ni MySQL 8/E2E. El runner GitHub del merge inicial `38812327552` va acabar amb els tres jobs en error **sense passos** (`steps=null`): NO EXECUTAT / infraestructura, no FAIL del codi ni PASS. Els 25 PASS de la revisió del 14/10 pertanyen als blobs anteriors i no s'atribueixen al nou servei.

## Coordinació amb altres PR

- #852 (`14a38ecf...`) modifica `RedsysPaymentIntentService.php` per introduir `GroupSchoolPayerTakeoverGuard` abans dels validators, **no** implementa la regla d'expiració. Cal aplicar ambdues peces selectivament al main vigent quan pertoqui; no fusionar el conjunt antic de #852 ni donar l'assumpció escolar per GO.
- #899 continua sent propietària de precharge de pagador PACK/GRUP i #904 ja està integrada. No s'han tocat ni el worker ni els journals de #898 ni les rutes WEB.

## Qualificació

**DOCUMENTAT:** sí, revisió incremental respecte al dossier 13. **IMPLEMENTAT:** en #875, no en main. **PROVAT/VERIFICAT (nou head):** pendent d'execució nativa PHP, lint complet, MySQL dues connexions i Redsys signat + callbacks/worker. **DESPLEGAT:** NO.

**NO-GO** per afirmar UC-063 completa, activar flags o fer FTP/PRE/PROD. Abans de merge: executar `php sif/tests/run-uc063-offline.php`, `php sif/tests/run-uc063-expiry-probe.php`, checks de PHP 8.2/8.4, la suite destructiva només sobre `sif_test*` consentida i un E2E de sandbox sense diners reals. La prova MySQL té gates explícits i no s'executa sobre DEV/PRE/PROD.

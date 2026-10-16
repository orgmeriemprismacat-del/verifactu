> **Nota de reauditoria 16/10/2026:** [17 · Estat CURS, recuperació i proves sobre main actual](17-reauditoria-estat-i-recuperacio-2026-10-16.md). **SUPERADA PER aquest nou tall** la manca d'execució offline indicada més avall: 36 + 2 proves del nucli i 23 del lector corregit executades en tres fusos. El fix de consulta d'estat només és en la branca d'aquesta reauditoria; MySQL, Redsys i E2E continuen NO EXECUTATS. No confondre els dos talls ni els seus SHA.

# UC-063 · Contracte d'alta Redsys reconciliat amb main — 16/10/2026

> **ESTAT POSTMERGE — 2026-10-16 · SUPERADA PER:** la integració del contracte bancari abans pendent en #960 s'ha fet mitjançant [PR #984](https://github.com/orgmeriemprismacat-del/verifactu/pull/984) i es verifica a `main@2a9852a77d4fc60875759f567464c053610cf4eb`. El fitxer `RedsysPaymentIntentService.php` té blob `4c6af7971804e6a61b8742a035d6cc7db5e5b02a`, byte-idèntic al servei de #960. Els **9 fitxers de tests** han estat reconciliats exactament, i el workflow conservat; #960 tancada sense merge en bloc com a **SUPERADA PER #984**. El criteri intern de 4 primers dígits és més estricte que la recomanació Redsys, no una nova obligació del banc. CI/MySQL/Redsys/E2E pendents. Cap desplegament, migració ni flags.


**Base canònica revisada:** `main@f3fb5bfca3583fc6964a29643a91b7830b34b5c3`. **Procedència:** [PR #960](https://github.com/orgmeriemprismacat-del/verifactu/pull/960), que té 73+ commits de retard a la base d'aquesta reconciliació. No s'ha fusionat en bloc.

## Invariant de l'alta

`RedsysPaymentIntentService::create()` rebutja **abans de validar snapshots especialitzats que poden llegir la BD REGAL** qualsevol dada de signatura incompatible:

- `DS_ORDER`: **4–12 caràcters ASCII** alfanumèrics, els **primers quatre dígits**, amb coincidència literal exacta; ` 1234`, `1234 `, `1234-ABC` i `ABCD1234` són 422, no són normalitzats. Els identificadors històrics ja persistits no es reescriuen.
- Moneda: únicament `EUR` (el banc utilitza `978`), acceptant representació `eur` com a `EUR` sense espais; `USD`, `EUR ` i cadenes arbitràries → 422.
- Terminal: numèric `^[0-9]{1,3}$` exacte, inclosos `1`, `01`, `001`, `123`, sense espais.
- Validar aquesta tríada primer **no canvia** el guard de caducitat ja integrat per #875, idempotència ni relectura després de col·lisió `1062`.

**Precisió normativa:** Redsys documenta el límit de 12 caràcters; els quatre dígits inicials són una recomanació del banc, però **una invariant interna més estricta ja aplicada pel nostre journal de custòdia signada**. No afirmar que el banc rebutja tota ordre amb prefix alfabètic.

## Reconciliació de codi, tests i fixtures

El fitxer de servei genèric resultant té **exactament el mateix blob** que el patch propietari de #960, `4c6af7971804e6a61b8742a035d6cc7db5e5b02a`, però ara procedeix de la base `main` vigent; no restaura la versió antiga del servei. Els hunks de tests i workflow de #960 s'han **aplicat individualment** a les versions vigents dels següents fitxers amb cerca exacta de context i **zero conflictes**:

`RedsysPaymentIntentRecoveryUnitTest`, `RedsysAsyncFlowTest`, `RedsysCallbackTest`, `RedsysCallbackWorkerTest`, `RedsysCourseEndToEndSimulatedTest`, `RedsysCoursePaymentStatusServiceTest`, `RedsysGiftPaymentStatusServiceTest`, `RedsysPackPaymentIntentServiceTest`, `RedsysPaymentIntentTest` i `.github/workflows/uc063-offline-idempotency.yml`.

Això inclou la correcció de fixtures MySQL abans invàlides, i la simulació de callbacks d'intents caducats **creant primer una intenció vàlida i fent després UPDATE de la data només a la BD de tests**; no suprimir els escenaris de `REVIEW` o idempotència.

El dossier històric [#960](https://github.com/orgmeriemprismacat-del/verifactu/pull/960) queda conservat en aquella PR com a antecedent. Aquesta consolidació és **SUPERADA PER** al seu contracte de codi/fixtures, no un merge massiu de 31 commits ni una nova política de facturació.

## Evidència i límits

La reproducció focalitzada sobre PHP 8.4.24 dona **25 PASS / 0 FAIL** entre UTC i banc (`DS_ORDER`, EUR, terminals), **no** és la suite de `RedsysPaymentIntentService`. Els mètodes unitaris de #960 han estat transportats al checkout de la branca, però falta executar-los realment contra una còpia autenticada. CI GitHub de PAY/SIF continua sota la incidència [#793](https://github.com/orgmeriemprismacat-del/verifactu/issues/793) pels jobs sense passos.

**Pendents postmerge:** PHP 8.2/8.4 CI real, MySQL 8 concurrència i transaccions, Redsys sandbox i callback signat, WEB/PAY DEV/PRE i verificació fiscal. **No desplegat**, sense canvis de BD, FTP ni flags.


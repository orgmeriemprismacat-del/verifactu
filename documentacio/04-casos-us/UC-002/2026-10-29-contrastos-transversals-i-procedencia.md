# UC-002 — Conciliació transversal UC-023 / UC-047 / UC-058

**Tall verificat:** main SHA 6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7; consulta GitHub 29/10/2026. **Metodologia:** lectura del codi, blobs, estats GitHub de les PR i dossiers. Cap prova PHP/Node/MySQL/HTTP/SMTP executada per aquesta conciliació. Vegeu [auditoria](2026-10-29-auditoria-documental-main.md), [contractes](2026-10-29-contractes-api-i-arquitectura.md) i [UML](2026-10-29-uml-operativa-main.md).

## 1. PR i integració real

| PR | Estat GitHub verificat | Implicació |
| --- | --- | --- |
| [#946 UC-047](https://github.com/orgmeriemprismacat-del/verifactu/pull/946) | **MERGED**; merge SHA bf529eff422da73372b4441a9e2944f9456cd4b8 | El README de UC-047 encara obre afirmant que la #946 no està integrada. Aquesta afirmació és **històrica/obsoleta**, no un estat real del 29/10. |
| [#1221 UC-058](https://github.com/orgmeriemprismacat-del/verifactu/pull/1221) | **MERGED** | No s'ha de tractar com a PR pendent perquè un dossier antic encara ho indiqui. |
| [#1331 UC-002/023/047/058](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) | **MERGED**; merge SHA 076bb4347e4a77bbe6ba485d1979fa9b9b08c9e5 | Codi de postcommit ordinari i de recuperació original integrat; [nota de fusió UC-058](../UC-058/2026-10-27-integracio-main-verificada.md). |
| [#1235 UC-023](https://github.com/orgmeriemprismacat-del/verifactu/pull/1235) | **OPEN/DRAFT, no merged** | Hi ha peces de primera F1 a main per altres integracions, però no significa que tot #1235 s'hagi integrat. |
| [#1218 UC-002](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218) | **OPEN/DRAFT, no merged** | Conté deltes propis i històrics: comparar-los per fitxer/blob, no afirmar que la PR sencera sigui a main. |
| [#1243 UC-002](https://github.com/orgmeriemprismacat-del/verifactu/pull/1243) | **OPEN/DRAFT, no merged** | No importar-lo en bloc; hi ha dependències d'altres fronts. |
| [#1261 UC-002/058](https://github.com/orgmeriemprismacat-del/verifactu/pull/1261) | **OPEN, no merged** | No confondre amb postcommit ordinari ja inclòs per #1331. |

GitHub *merged=true* és la prova de fusió de la PR. La presència d'un merge_commit_sha en un objecte que continua *merged=false* no és autorització per afirmar un merge.

## 2. Identitats, blobs i propietaris diferenciats

| Responsable | Ruta a main (present al SHA de la capçalera) | Blob SHA | Contracte |
| --- | --- | --- | --- |
| UC-002 cobrament ordinari | sif/public/api/payments/register.php | 7841f996a6a3893f3498df3c2d3391d3aa3ee823 | POST signat i registre CHARGE ordinari sobre F1/A emesa |
| UC-002 postcommit | sif/src/Service/Uc002OrdinaryManualReceiptPostcommitRuntime.php | 8285a47f446a510bb5d1f3686d946c470a77f9e9 | UC-047 i UC-058 després de COMMIT, sense SMTP ni segon CHARGE |
| UC-002 recuperació | sif/scripts/recover-uc002-web-payment.php | 9f6bc43f191acda5aca17156a6b5f8388b1b5866 | CLI privat de projecció ordinària/rebut original |
| UC-023 recuperació | sif/scripts/recover-uc023-web-family.php | 4496b3a323d286fa274df3f145ca318ddf6f0585 | CLI privat de família de fraccions; **present a main** |
| UC-023 recuperació | sif/src/Service/Uc023FamilyPostcommitRecovery.php | 42f931b201304cdae41f777de5f4dfa0691e8ddf | Reprendre UC-047/058 per UUID_PAYMENT original de fraccions; **present a main** |
| UC-023 emissió | sif/src/Service/ManualFirstFractionCanonicalIssuer.php | bf9c28274ba86a8f6aeba2cc9f07915b1169087f | Emissió primera F1 + CHARGE via circuit propi |
| UC-023 HTTP | sif/public/api/payments/uc023-first-manual-settlement.php | 66862384727193500812ab58420f0f2f84caff81 | HTTP **503 predispatch** efectiu; no accessible |
| UC-047 | sif/src/Service/Uc047PostcommitInvoiceSummaryRuntime.php | d6121f7fb18fb035ce674ab7d024c9db11d6cc75 | Resum versionat per UUID_PAYMENT original i flag propi per UC-002 |
| UC-058 | sif/src/Service/Uc023PostcommitManualNoticeRuntime.php | 773bd1ef44e4060312a9dfb393c9b26ff6aeeeac | Encolar rebut de fracció sense SMTP inline |

**Rectificació documental material:** el dossier [recuperació 26/10](2026-10-26-recuperacio-postcommit-uc023-047-058.md) afirma que els dos fitxers UC-023 de recuperació estan només a #1218. És **fals respecte al SHA auditat**: els dos blobs anteriors existeixen a main. La PR #1218 segueix oberta; no reescriure la fotografia històrica, sinó documentar que aquella classificació ha quedat superada.

## 3. Handoffs i invariants entre UC

| Etapa | Propietari del pas | Entrada acreditada | Sortida i propietat de recuperació | Prohibició |
| --- | --- | --- | --- | --- |
| Primera F1 amb rebut manual | UC-023, emissor fiscal canònic | Revisió bancària humana + aprovació fiscal, ambdues persistides | UUID_FACTURA i UUID_PAYMENT originals, només si COMMIT real | No emetre per register.php ordinari ni obrir 503 per aquesta documentació |
| Rebut manual sobre F1/A existent | UC-002, PaymentService + assignació fons | F1/A ISSUED, família CURS, rebut únic, rol/HMAC, import exacte i locks | UUID_PAYMENT original, CREATED/REUSED; postcommit independent | No inventar F1 ni doble cobertura |
| Consulta matrícula | Intranet + lector SIF | Relació INSCRIPCIO completa | READ_ONLY_SIF / NO_SIF_INVOICE; mai pagament | No assignar total de factura compartida íntegrament a un alumne |
| Projecció comercial WEB | UC-002 o UC-023 segons la família | COMMIT SIF i ACK del mateix UUID_PAYMENT | PROJECTED / PENDING, recuperació per original | No tornar a cobrar si WEB falla |
| Resum comercial fiscal | UC-047 | Rebut original confirmat i escriptor WEB autoritzat | VERIFIED / PENDING_OR_REVIEW | No crear nova factura ni CHARGE |
| Avís de rebut | UC-058 | Resum UC-047 verificat, identitat F1/CHARGE original | QUEUED_OR_REUSED / PENDING; worker separat | No equiparar cua amb SMTP SENT |
| Correu d'acord de fraccionament | Intranet, #1237 | Notes versionades i dos destinataris de la matrícula | SAVE_SEND actualment bloquejat 403/503 | No reutilitzar l'avís de rebut de UC-058 |

Les mutacions de diners de UC-002 es fan dins **una transacció SIF**. WEB, el resum UC-047 i la cua UC-058 són passos postcommit amb independència transaccional; no hi ha COMMIT MySQL distribuït entre servidors. Els ACK dubtosos exigeixen relectura del rebut original, no un nou CHARGE.

## 4. Contradiccions documentals a corregir pel seu propietari

| Document | Contradicció | Acció segura |
| --- | --- | --- |
| documentacio/04-casos-us/UC-047/README.md | #946 descrit no integrat, però GitHub confirma merge | **Responsable UC-047** actualitza només l'índex amb el nou estat, sense alterar proves històriques |
| UC-002/2026-10-26-recuperacio-postcommit-uc023-047-058.md | Helper i CLI UC-023 etiquetats només a #1218; ara a main | Aquest annex i el README UC-002 els reclassifiquen; conservar text anterior com a tall històric |
| UC-002/README.md (addendes 23-26/10) | #1331 en candidata, però fusionada | La capçalera vigent ja ho explica; no convertir les addendes històriques en estat actual |
| UC-058/README.md (blocs antics) | Blocs DRAFT de #1331 després del merge | UC-058 ja afegeix nota de fusió del 27/10: **no duplicar** |
| #1235 / #1218 | PR obertes amb fitxers comuns presents a main | Compare per blob i ownership abans d'un merge futur |

## 5. Estat de les proves i criteri de tancament

La presència dels fitxers i la fusió de #946/#1331 són evidència **de repositori**; no són proves de connectivitat al hosting. Continuem sense execució de les 24 suites UC-002, MySQL8 de concurrència, HTTP/CSRF/HMAC, SMTP ni E2E conjunta. Els endpoints d'Intranet i primera F1 continuen 503 i els flags pilot OFF. La UC-002 és documentalment **PREPARADA EN PR** però globalment **PARCIAL** fins a reconciliació i acceptació corresponents. No s'ha canviat cap fitxer propietari UC-023, UC-047 o UC-058.
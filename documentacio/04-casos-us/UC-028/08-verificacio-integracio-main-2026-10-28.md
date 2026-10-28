# UC-028 — Verificació postmerge: DESENVOLUPAMENT COMPLET A MAIN

**Data:** 28/10/2026 · **Decisió:** [DEC-UC028-INTEGRACIO-MAIN-2026-10-28-01](../../../00-control/01-governanca/DEC-UC028-INTEGRACIO-MAIN-2026-10-28-01.md) · **PR:** [#1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390) **MERGED**.

## SHA, fonts i preservació

| Referència | SHA |
| --- | --- |
| main immediat abans de fusionar | `9b0d86f752190496d29bf57aa896b5ee9c87fe39` |
| candidata UC028 comprovada | `6a152c85c0e27703f2c8553f29ee814fa441d0ec` |
| **merge i main immediatament verificat** | **`fdd153e718d26932e68f174e4d3a111dc6ae79c6`** |
| arbre del merge, idèntic a la candidata | `e70ea8d36f45b5561874bd4c5fc50347eb450178` |
| repositori de fons amb hunk del front #903 | `20ba6e18edf8d7678cae4e45aa379731df1dba90` |
| lector UC028 de procedència | `1e5b622cbe9d8580a9ca5be5aa378054dc5862a2` |
| workflow UC028 | `92a0c2ac76dc1c452401236c5c5864f67192d79f` |
| servei manual corregit | `dcae195e5ee42f01514d2d99303d7a83a6b2972e` |
| overlay PAY/Intranet | `c0027618038b66264ceea2899c8ebb12b135c7f9` |

A GitHub s'han contrastat els pares i el tree del merge, el ref `main` i els blobs individuals; la comparació `candidata...merge` dona **0 fitxers diferents**, amb només el commit de merge per davant. La comparació `main anterior...merge` dona **136 fitxers canviats** i zero rutes d'`original/` o `codi-drive/`. No s'ha integrat la PR #903 en bloc: només el seu hunk de 14 línies, publicat al front propietari `431315be15166b26a5ce45d2da0bcd52f6679f11`, s'ha extret de forma idèntica a main.

## Estat del codi

**DESENVOLUPAMENT COMPLET A MAIN, exclusivament UC-028 — registre de devolució sobre factura existent amb retorn extern previ.** Inclou font independent/atestació/custòdia, operador/ACL/CSRF/HMAC, preview/versionat/confirmació, un REFUND amb N trams, claims, procedència, consum de crèdit, titulació i consentiment acreditats, lectors de CourseChange/Cancellation, atomicitat/rollback, replay, audit i notificació recuperable postcommit. Un `REFUND_EXIT` indirecte ja existent només supera el guard compartit si el cas UC028 és `COMPLETED` i `RefundRegistrationMonetaryLineage::assertCompletedRefund` verifica tots els vincles. No admet reemborsaments nous per la via genèrica ni relació fiscal inventada.

El defecte preexistent `CREDIT_CREATE` UC071 amb scopes físics absents és un altre productor/consumidor que pot fallar abans de qualsevol UC028. Continua a #739/#927; aquesta qualificació no certifica UC071, UC029, UC002, UC006, UC090, els processos acadèmics, el banc ni les rectificatives UC005/074. No es relaxa cap guard ni es creen saldos ficticis.

## PASS / FAIL / NO EXECUTAT

| Comprovació | Estat acreditat |
| --- | --- |
| REFUND manual i transacció | 40 PASS, PDO simulat |
| Signatures/custòdia i signador independent | 34 / 37 PASS |
| Lectors CourseChange/Cancellation | 42 / 41 PASS |
| Workflow/procedència i notificacions | 61 / 40 PASS |
| Intranet PHP i navegador HTTP local | 59 / 13 PASS |
| Ledger idèntic a candidat assajat | **72 PASS**, PHP 8.3.6, PDO simulat |
| Lint PHP | 49/49 PASS |
| Comparació GitHub candidatura→merge | PASS: 0 diffs de fitxer |
| CI de la PR | FAIL de workflows sense proves remotes acreditades (#235) |
| MySQL real, locks/concurrència, HTTP entre hosts, banc, SMTP, hosting | **NO EXECUTAT / AJORNAT** (#1396) |

Els PASS són els assajos locals **ja executats** i fixats als mateixos blobs; les suites se solapen i no se sumen. El merge no ha reexecutat tests d'integració, i els jobs CI amb passos absents no es declaren verds.

## Desplegament i vigència

**DOCUMENTAT:** sí, **IMPLEMENTAT A MAIN:** sí, **PROVAT LOCALMENT:** segons matriu, **VALIDACIÓ D'ENTORN:** no, **DESPLEGAT:** no. L'overlay manté `activation_authorized=false`, 22 addicions i 3 replacements amb les dependències PAY preservades. Cap desplegament, FTP, migració/DDL, activació de flags, operació bancària, AEAT ni SMTP. La preparació de dades i l'acceptació posteriors són a [#1396](https://github.com/orgmeriemprismacat-del/verifactu/issues/1396).

**SUPERADA PER aquesta certificació** la qualificació prèvia «en candidata» del [dossier 07](07-tancament-desenvolupament-2026-10-28.md), README i registre de decisions. Les evidències i els SHA anteriors es conserven sense reescriure història.

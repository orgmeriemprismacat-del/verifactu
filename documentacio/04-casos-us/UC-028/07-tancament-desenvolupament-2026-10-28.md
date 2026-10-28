# UC-028 — Tancament de desenvolupament del registre de devolucions

**Vigència:** 28/10/2026 · [DEC-UC028-INTEGRACIO-MAIN-2026-10-28-01](../../../00-control/01-governanca/DEC-UC028-INTEGRACIO-MAIN-2026-10-28-01.md) · PR [#1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390) · front propietari [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) @ `431315be15166b26a5ce45d2da0bcd52f6679f11`.

**Estat:** DESENVOLUPAMENT COMPLET EN CANDIDATA, subjecte a confirmar la integració efectiva i els blobs de main. La prova/acceptació d'entorn continua ajornada de forma independent a #1396. No es declara complet el desenvolupament d'altres UCs.

## Traçabilitat del recorregut

1. Atestació independent Ed25519 d'un retorn **ja executat**, import i titular, amb justificant custodiat en privat. PAY només conserva claus públiques.
2. Operador Intranet amb sessió/ACL/CSRF → proxy signat HMAC → API PAY. Preview fixa actor, hash/TTL i fonts; confirmació revalida les mateixes precondicions.
3. Una transacció única registra un REFUND i N assignacions agregades, sortides de procedència o consum de saldo monetari, claims externs, auditoria i terminal. Fallada implica rollback global; el replay recupera el cas sense duplicar fons.
4. Els lectors CourseChange i Cancellation acrediten casos, decisions, factures i efectes productius sense modificar els seus writers. El dret sobre crèdits BILLING_PARTY requereix prova signada pel UUID exacte; no s'infereix titular del NIF fiscal.
5. `COMPLETED` fixa `source_binding_hashes`; consulta, repetició i outbox revaliden les fonts. Notificació postcommit, fora dels locks econòmics, amb recuperació del mateix intent.
6. El repositori compartit només reconeix la procedència d'un REFUND_EXIT indirecte **ja existent** quan `RefundRegistrationMonetaryLineage::assertCompletedRefund()` valida completament la prova. El hunk de 14 línies es publica al front propietari i s'extreu idèntic a la candidata, sense incorporar tot #903.

## Proves i límits

| Bloc | Resultat |
| --- | --- |
| Transacció manual, signatures | 40 PASS, 34 PASS |
| Lectors CourseChange, Cancellation | 42 PASS, 41 PASS |
| Workflow amb productors / notificació | 61 PASS, 40 PASS |
| Productor independent / Intranet / navegador | 37 PASS, 59 PASS, 13 PASS |
| Hunk de procedència provat sobre main en còpia temporal | **72 PASS** |
| Sintaxi PHP | **49/49 PASS** |
| CI remota anterior | FAIL de runners; jobs `steps=[]`, proves NO EXECUTADES |
| MySQL, concurrència, banc, HTTP real i SMTP | **NO EXECUTAT / AJORNAT #1396** |

El blob del ledger `20ba6e18edf8d7678cae4e45aa379731df1dba90` coincideix exactament amb l'assaig de 72 proves. No s'han reexecutat aquestes proves en l'entorn MySQL real. [Logs, ordres i manifests](../../05-proves-i-evidencies/UC-028/2026-10-28-development/README.md).

**Separació d'abast:** CREDIT_CREATE a partir de traspassos UC071 sense scopes físics continua essent una incidència anterior i independent (#739/#927), reproduïda abans de cap REFUND; no es relaxen guards ni s'inventa el saldo per resoldre-la. UC028 només registra retorns sobre drets econòmics persistits, amb prova externa, origen i titular. No tanca l'ordre bancària, rectificativa UC005/074, baixa acadèmica ni UC006/090/USOC.

**SUPERADA PER aquest tancament, només per al codi propi i el bloqueig #903:** la qualificació de «DESENVOLUPAMENT ENCARA NO COMPLET» del README, dossier 03/06 i manifest del tall anterior. Es preserva l'històric. `original/` i `codi-drive/` immutables, sense writer fiscal llegat, secrets, DDL, FTP, flags o desplegament.

## Estat posterior a la integració — SUPERADA PER dossier 08

GitHub confirma la fusió #1390 a `main@fdd153e718d26932e68f174e4d3a111dc6ae79c6`, amb arbre exactament igual a la candidata i ledger del mateix SHA provat. **DESENVOLUPAMENT COMPLET A MAIN** només per al recorregut UC028. [Prova del SHA, abast i estats independents](08-verificacio-integracio-main-2026-10-28.md). Els estats condicionals d'aquest document queden superats, les verificacions d'entorn continuen ajornades a #1396 i cap configuració no ha estat activada.

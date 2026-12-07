# UC-090 — Conciliació, fiscalitat canònica i pagador de rebut compartit

**27/10/2026 — PR #1295 (DRAFT / NO-GO global).** Canvis executables en branca, no a `main`; no s'ha desplegat ni aplicat SQL.

## 1. Econòmic: candidatura SIF amb pagaments i F1 bloquejats

`LateDiscountPostpaymentEconomicReviewService` rellegeix, sota el mateix lock canònic de matrícula, l'expedient immutable UC-090, la concessió, la vinculació 1:1 i la cobertura N:M congelada. Revalida l'import aprovat contra la factura F1 original, i crida el `LateDiscountFrozenLotPreviewAdapter` existent amb les fonts per cobrament i línia.

Per al cas simple, retorna **deute pendent i superàvit CANDIDAT**, sense saldos liquidables ni drets del pagador. Exemple: F1 de 100,00 €, reducció de 20,00 €, pagament de 50,00 € -> 30,00 € de deute pendent, **0 € a retornar**. Si s'han pagat 100,00 € -> 20,00 € candidats, encara no retornables. Una mateixa línia amb diversos pagadors segueix marcada `SHARED_LINE_PAYER_ALLOCATION_REVIEW`, sense redistribució inferida.

El servei utilitza els comprovadors canònics de pagaments confirmats, atribucions globals, procedència de moviments i F1 originals. Si hi ha refund, credit, reversal, factura ja rectificada, pagador absent, operació no vinculada, o font amb hash diferent de la congelada, **es bloqueja** en lloc d'estimar una quantia.

Nou `LateDiscountChargeDeclaredPayerSource`: resol el pagador **declarat** des de l'operació immutable del DS_ORDER i delega al lector existent `LateDiscountCommercialPayerEvidenceReader`, mai al primer/últim punter mutable d'una altra fracció. No es permet inferir un compte bancari de cobrament manual sense prova comptable independent. `bank_payer_verified=false` i `financial_effect_authorized=false` sempre. El bridge està disponible mitjançant `withCanonicalDeclaredPayerSource()`.

Endpoint intern HMAC de concessió `sif/public/api/late-discount/approve.php`: nova acció `economic-review`, amb grant explícit de la UC-090, només de lectura i rollback. La resposta omet identificadors personals de pagadors i només presenta les quanties candidates, banderes de revisió i **customer_choice_authorized=false**. Intranet afegeix el botó *Consultar deute i superàvit candidats*, client signat, AJAX i JS que mostra els cèntims amb `BigInt`, sense floats i sense activar cap opció de devolució.

## 2. Fiscalitat: propietari UC-074/UC-005, no una nova rectificadora

`LateDiscountFiscalRectificationHandoff` rep exclusivament un **acord fiscal humà verificat** d'una font SIF confiable, que lliga concessió, factura original, import i fingerprint. No inventa `R1/R3/R4`, motiu ni `DIFERENCIES/SUBSTITUCIO`. Revalida classificació `source_uc=UC-74`, decisió `RECTIFICATION`, modalitat i event UUID canònics i actor autoritzat. Delega `preview()` i `confirm()` al `RectificationCommandService` d'UC-005, amb permís fiscal de `InternalRectificationScopeResolver`. Una confirmació exigeix el fingerprint obtingut a la previsualització i `reject_previously_rectified_original=true`.

Aquest és **un adaptador de codi, no un endpoint fiscal nou**. Encara falta connectar-hi el lector real d'acord humà UC-074 per la factura concreta i provar el recorregut amb el repositori conjuntament integrat. Una rectificativa fiscal no confirma cap transferència, crèdit o consentiment.

## 3. Titularitat externa verificada (rebuts compartits)

`LateDiscountVerifiedReceiptPayerReader` utilitza `LateDiscountPaymentScopeReader` per validar **l'abast global del CHARGE**: sense desquadraments, reversions, allocations desconegudes ni participants omesos. Recupera l'operació d'aquell DS_ORDER immutable i delega a `SharedReceiptVerifiedOwnerResolver`, que exigeix totes les files independents `shared_receipt_verified_owner` amb orígens `PROVIDER_VERIFIED` / `ACCOUNTING_APPROVED` de la família completa. Una empresa pot resultar el pagador real tot i que el beneficiari d'una matrícula sigui una persona. El resultat proporciona una clau hash pseudonimitzada, no el CIF/dades de l'empresa.

**Acreditar el pagador extern no és acreditar el consentiment d'elecció, l'existència de superàvit disponible ni l'execució de devolució/saldo.** Aquest lector torna explícitament `payer_consent_verified=false`, `settlement_reconciliation_complete=false` i prohibeix efectes.

No s'ha afegit cap taula ni seed: es reutilitza l'esquema verificat existent. És necessari que el productor comptable/proveïdor alimenti les files de propietari. Les inscripcions amb diversos rebuts o múltiples F1 necessiten la conciliació específica de lots i de les rectificatives de cada factura.

## 4. Proves executades sobre el workspace local

PHP 8.4.24 i Node 22. Nous runners:

- `LateDiscountPostpaymentEconomicReviewServiceFakePdoTest.php`: **24 PASS** (100 € / 50 € pagats, reducció 20 €, pagadors compartits i rebutjos fiscals/econòmics).
- `LateDiscountChargeDeclaredPayerSourceFakePdoTest.php`: **19 PASS** (DS_ORDER original, origen PAY declarat, prohibició de titular bancari inferit, rebut manual sense prova).
- `LateDiscountFiscalRectificationHandoffPureTest.php`: **22 PASS** (classificació real UC074, revalidació, fingerprint UC005, no dret bancari).
- `LateDiscountVerifiedReceiptPayerReaderFakePdoTest.php`: **19 PASS** (empresa pagadora, tots els participants, relació del CHARGE, proves de proveïdor/comptable, no consentiment).

**30/30 suites PHP locals disponibles PASS; 573 comprovacions / 0 errors.** La xifra inclou tests antics de workspace, alguns amb dobles de serveis i dependències que no tenen els mateixos SHA que la PR actual; **no representa 573 tests E2E ni una regressió íntegra de `main` o del HEAD**. Les quatre proves noves sumen 84 PASS. Fonts i suites noves contrastades amb els seus SHA en GitHub després de publicar-les. Els PHP modificats i el JS tenen check de sintaxi local correcte.

**No executat:** MySQL8 real, DDL/migracions, locks i transaccions concurrents, HTTP/HMAC/CSRF real Intranet-DEV ↔ PAY-DEV, Redsys, AEAT, banca o SMTP. Aquest tall **no emet rectificativa ni activa diners**.

## 5. Bloquejos que continuen impedint finalitzar la UC-090

- **P0-B:** verificació end-to-end dels guards WEB/PAY de CURS, PACK i GRUP, pagaments ja congelats i ofertes anteriors al cobrament.
- **P0-C:** conciliació completa del **pagador efectiu per lot**, incloent-hi múltiples F1/fraccions, pagaments agrupats, historial de refund/credits/reversals i recepció del certificat bancari/comptable. La fotografia comercial original canvia després de la rectificativa: no substituir el hash per un nou sense registre de transició fiscal.
- **P0-D:** una decisió UC-074 **fiscalment aprovada per factura** i el seu productor SIF real, execució UC-005 i seguiment de fiscal record/AEAT; **PENDENT VALIDACIÓ FISCAL**.
- **P0-E:** autenticar la resposta del pagador o representant, conservar consentiment privat, generar i processar outbox, fer revalidació prèvia, invocar els serveis canònics UC-028/029/105 (sense duplicar workers) i recuperar efectes amb resultat bancari real. `LateDiscountChoiceJournal` i `LateDiscountCanonicalOutcomeJournal` encara tenen fonts de confiança pendents de connexió. No obrir aquests canals a partir d'una candidatura.

**No hi ha autorització de merge, FTP, SQL, flags ni moviment econòmic. PR #1295 DRAFT / NO-GO.**

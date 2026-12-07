# UC074→UC005 — snapshot executable i línies fiscals, front #1296

26/10/2026. Continuació «fes» de la responsable a la proposta de resoldre els bloquejos als propietaris. **UC005 i circuit comú UC074 continuen PARCIALS. Cap merge, desplegament, FTP, DDL, migració, flags ni prova d'entorn.**

## Tall i decisions

Main remot `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. HEAD inicial #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c`, branca `audit/uc074-policy-boundary-20261024`. Commit additiu sobre aquell HEAD, sense rebase/import d'altres branques. Els PHP de productor, classificador i lector i les dependències builder/fingerprint/repository tenien **el mateix blob** a main i els HEAD de #880/#1296 abans d'aquesta correcció.

Es mantenen DEC-SIF-2026-10-12 (imports exactes), la política R/subsanació/anul·lació del 10/10, i DEC-UC074-APROVACIO-ROLS-2026-10-24-01 d'aquesta candidata. El guard de policy-version de #1296 continua cablejat a `rectify.php` i pendent d'integració; no es reemplaça per confiança en la UI. La decisió comuna del 26/10 trobada al front de revisió Intranet encara no figura al main remot: aquí es resol el contracte R identificat, sense declarar-la integrada ni implementar NO_FISCAL_EFFECT/UC075/076/UI general.

## Defecte i correcció

La via `rectify.php?action=approve_classification` desava `correction_fingerprint` però no `changeset.correction`. `InvoiceQueryService` no podia recalcular el fingerprint ni habilitar el panell UC005. La via dedicada rebutjava `fiscal_lines` i el lector també les eliminava. L'aprovació perdia així un contracte que el builder canònic ja suporta.

Canvi dins **el propietari UC074 #1296**:

1. `FiscalCorrectionClassifier::normalizeCorrection` es fa rutina pública estàtica pura, reutilitzada per l'aprovació alternativa. No és un nou classificador. Admet la llista `fiscal_lines` d'1–100 elements, conservant els valors exactes; builder i impostos la validen sota lock. Diners de capçalera rebutgen floats, comes, exponent i subcèntims segons decisió existent; els camps opcionals nuls/buits es normalitzen abans de calcular el fingerprint.
2. `FiscalCorrectionApprovalService` filtra només els camps executables coneguts, exclou camps de servidor ignorats del snapshot, rebutja camps desconeguts i aplica la mateixa normalització **abans de fingerprinting**. Valida amb el builder real i l'ALTA immutable dins la transacció i lock existents, abans de desar la decisió. Preserva la restricció S a import final no negatiu. Desa `changeset.correction` normalitzat.
3. El replay conserva event/clau/evidència; rebutja una correcció o font diferent. Un event antic sense snapshot **no es repara ni s'edita** i no es dona per llegible: el retry exigeix tornar a aprovar amb una clau nova després de comprovar l'execució anterior. Això no és autorització per emetre una segona R; cal reconciliar els audits/UUID ja existents i conservar la idempotència fiscal del nucli.
4. `InvoiceQueryService` conserva `operation_description`, les línies de negoci i els camps d'identificació explícits ja admesos pel proxy. Manté projecció amb allowlist i recalcula fingerprint; una línia alterada o un camp natiu descartat **no pot mantenir ready_for_uc005_ui=true**. No s'exposen dades d'actor o camps de servidor al snapshot.

La normalització compartida conserva les restriccions del productor dedicat, també per billing: aquesta correcció **no amplia** l'admissió internacional ni els seus formats/rols/causes fiscals. ALTA, NIF/IDOtro original, compatibilitat R1/R3/R4, estats remots i flags es continuen revalidant al backend. No es deriva un R4 d'una devolució.

## Traspàs amb el propietari #880 i #1322

#880, commit publicat `a565d4e3c4a6a158896f66ce94ed458f298d2b63`, publica al seu propi proxy la conservació/validació de `fiscal_lines` i `operation_description`. No s'ha copiat aquell proxy a #1296 ni s'ha tocat InvoiceService/RectificationCommandService de #1322. No s'ha creat una PR competidora.

Recorregut provat offline: productor alternatiu **real** → repositoris **reals** amb PDO simulat → audit de snapshot → projector **real** → helpers exactes del proxy #880 → mateix fingerprint → builder **real**, amb dues línies fiscals ja suportades (exempta i 21%). El normalitzador dedicat també s'executa realment. **No és l'execució completa del classificador dedicat, del resolver HTTP ni de confirm/commit fiscal.**

El guard de policy-version de #1296 no s'ha mogut; `run-uc074-policy-version-no-db.php` es reexecuta sobre aquest front. Main continua sense aquella correcció fins a integració autoritzada. Les candidates #1313/#1316 i la resta del circuit comú romanen separades.

## Proves i evidències

PHP 8.4.27 local. [Logs versionats](../../05-proves-i-evidencies/UC-074/2026-10-26-snapshot/).

| Prova | Resultat i límit |
|---|---|
| Nou `run-uc074-rectification-snapshot-no-db.php`, contraprova HEAD original | **1 FAIL**: productor no desa snapshot. Resta **NO EXECUTADA** per sortida explícita de la sonda; no s'inventa un recompte global de FAIL. |
| Nou runner al candidat independent | **26 PASS / 0 FAIL**; productor alternatiu, builder/repositoris amb FakePDO, lector pur i normalitzador dedicat. |
| Mateix runner amb path de proxy #880 | **30 PASS / 0 FAIL**; afegeix traspàs/fingerprint/valors opcionals, helpers sense HTTP. |
| Suite pura existent del builder | **17 PASS / 0 FAIL** |
| Policy-version / scope UC074 | **7 PASS + 7 PASS** |
| Resolver estricte UC005→UC074 / guards fiscals | **14 PASS + 27 PASS** |
| Guard AEAT FakePDO / contracte source-queue | **29 PASS + 32 PASS** |
| Lint dels PHP afectats, YAML parse, diff --check | PASS |

El nou test cobreix replay sense nous events, correcció i font canviades, línia alterada, camp AEAT injectat, invalidació abans d'audit, representacions monetàries incorrectes, snapshot antic absent i camps opcionals sense deriva de hash. PDO només simula consultes/resultats i comptadors: **no acredita locks, atomicitat ni rollback MySQL**. La prova d'integració existent també exigeix ara el snapshot persistit, però **NO S'HA EXECUTAT** perquè `TestDatabase::fresh` aplica migracions/truncats.

El workflow nou prepara policy/snapshot/resolver en PHP8.2/8.4; els resultats locals són PHP8.4.27, no PASS de la matriu remota. El fitxer runtime ja existia al manifest: no s'introdueix una dependència runtime nova ni es toca el manifest propietari d'un altre front.

**SUPERADA PARCIALMENT PER aquesta candidata** la mancança de snapshot i de traspàs de línies documentada a #1322: hi ha codi i proves offline als propietaris, **encara no a main**. Històric i altres pendents es preserven.

## Pendents de composició i entorn

Abans d'operar: integrar selectivament els deltes dels propietaris després d'autorització, preservant main, i revalidar conjuntament #880/#1296/#1322. No fusionar les branques antigues en bloc. Proves completes PHP/MySQL de confirm/replay/concurrència, HTTP/CSRF/HMAC/rols/objectes, estat original AEAT, projecció WEB i PDF final continuen NO EXECUTADES. Configuració/pins/allowlists/parelles BD i secrets efectius es verificaran al moment acordat després de publicar el codi, sense modificar-los ara. Crash #696 i comprovacions expressament ajornades continuen ajornades.

DOCUMENTAT, IMPLEMENTAT i PROVAT localment en branca; verificació de fonts/evidències acotada; DESPLEGAT no. Cap acceptació de criteri fiscal internacional ni de funcionalitat global UC074.

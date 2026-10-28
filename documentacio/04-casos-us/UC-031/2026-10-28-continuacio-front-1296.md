# UC031 — Continuació del front #1296, 28/10/2026

Encàrrec exprés: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». Aquest commit continua la branca existent audit/uc074-policy-boundary-20261024, cap anterior `a24b5ab08cc64c89bc14f33b40e940237d82a584`, amb els deltes UC031 assignats al seu propietari i còpies exactes de les dependències necessàries. No crea una implementació alternativa.

Base canònica contrastada: `ebc252d5fbe687741405b14262c1feddb821b272`. [Decisió de desenvolupament i límits](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md). [Composició revisable #1392](https://github.com/orgmeriemprismacat-del/verifactu/pull/1392), [dossier](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/documentacio/04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md) i [proves locals](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/documentacio/05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md).

## Regla, recorregut i dependències

UC074/076 reconstrueix el registre des d'una factura immutable correcta, vincula la prova terminal i la modalitat S/N, S/X o S/S a l'aprovació, i executa el writer canònic. PENDING/0 no habilita una nova subsanació. El rebuig conegut conserva REJECTED/DEAD_LETTER; un certificat auditat amb el corrector aprovat permet continuar FIFO sense saltar altres factures, reobrir l'original, tancar incidents o netejar HOLD. Mètriques, detall i worker comparteixen aquesta distinció. Aprovacions pendents antigues requereixen nova proposta; replay exacte i errors de persistència es resolen sense backfill ni duplicacions.

Els deltes primaris segueixen a #1316 (productor/consumidor), #1296 (cas comú), #922 (terminal/worker) i #924 (mètriques/preflight). Els ports canònics provenen exclusivament de main ja integrat; els ports peer tenen el mateix blob que el candidat del propietari. Les diferències compatibles d'altres dependències es conserven. Les notes documentals són additives sobre la base d'aquesta branca; el manifest específic afegeix 30 entrades i n'elimina zero. No s'ha copiat el manifest antic d'aquest front damunt del main actual.

## Fonts d'aquest increment

| Fitxer | Tipus de continuació | Blob publicat |
|---|---|---|
| 00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md | shared_decision_reference | `230062a129ff1c14f7a6216541952bf20b1509d4` |
| 00-control/01-governanca/registre-decisions.md | source_history_additive_note | `bc9b4c0af59a631d7abf74b405c80cdb5453e70b` |
| sif/config/pay-domain-deployment.json | source_specific_additive_manifest | `a4ea7680e9086c25677fbdc39ef139f67e2e2905` |
| sif/config/uc074-fiscal-record.php | canonical_dependency_port | `adb8b54b1783397ec11a77f8b1e4c381fff0b16e` |
| sif/src/Contract/FiscalCorrectionCaseExecutorInterface.php | canonical_dependency_port | `e8ca7bbb8e9500bdedb62f196a2d334f7e5ede54` |
| sif/src/Contract/FiscalCorrectionCaseSourceInterface.php | canonical_dependency_port | `68fe81eb1ae56142a6a2ade89383b70a7caf3572` |
| sif/src/Contract/FiscalCorrectionCaseStoreInterface.php | canonical_dependency_port | `70a188788e9bb710279eec8c701fb2d72af1c175` |
| sif/src/Database/TransactionRunner.php | canonical_dependency_port | `2d34fbabf9b24c6cebcfb1a848f6b05644347da9` |
| sif/src/Repository/FiscalCorrectionCaseRepository.php | canonical_dependency_port | `1d2b1e812ad01c65c695446f5ae971396bcb07e5` |
| sif/src/Repository/FiscalQueueSchedulingHead.php | exact_peer_dependency_port | `2e3b8e96a7505ba914a1cee492996e5fd653c6fd` |
| sif/src/Repository/FiscalQueueTerminalResolutionRepository.php | exact_peer_dependency_port | `735d1f7d528fdf494da4be6e42156ccf33b8c22c` |
| sif/src/Repository/FiscalRecordRepository.php | exact_peer_dependency_port | `5a7722aada58b7c0d4449b9468400328d4c1db6e` |
| sif/src/Repository/FiscalSubsanationSourceRepository.php | canonical_dependency_port | `cbab313392c06825fc47c07f6592f746ec50c2e6` |
| sif/src/Repository/SifAuditEventRepository.php | canonical_dependency_port | `cca82bdd98446bf54a005ee8e1d1217145fab189` |
| sif/src/Service/AeatLatestSubmissionAttemptGuard.php | canonical_dependency_port | `50df73477038927355e7367ee51fa92d39b57e55` |
| sif/src/Service/AeatReconciliationRecordGuard.php | canonical_dependency_port | `7013a918d3e88a243cc349ab162f8081df12b72f` |
| sif/src/Service/AeatTerminalResponseConsistency.php | canonical_dependency_port | `57eee07b46d6d28284f4f154050feba8dbbb1220` |
| sif/src/Service/FiscalCorrectionCaseRuntime.php | canonical_dependency_port | `2e604a2b139df318c2469dff71728b687dd40c05` |
| sif/src/Service/FiscalCorrectionCaseService.php | canonical_dependency_port | `d9ac5aa7c14672705edf88c4bd4a3e101a5cbb49` |
| sif/src/Service/FiscalCorrectionCaseSource.php | own_delta | `c792227dd2688ef5881c936403c216b4853925fd` |
| sif/src/Service/FiscalRecordExecutionObserver.php | canonical_dependency_port | `25f988d42af7d607e37c51276b1a202c068b6b3a` |
| sif/src/Service/FiscalRecordLegacyCliWriteGate.php | canonical_dependency_port | `5bb174394d48e646ddf42e5cf4828fbe3d29d385` |
| sif/src/Service/FiscalRecordLegacyTestAuthorization.php | canonical_dependency_port | `c4f057fc581a1083da45a931ae46d39d442d3e94` |
| sif/src/Service/FiscalRecordPayloadBuilder.php | exact_peer_dependency_port | `07a381ce10607e81fd61475e9362574042b6da48` |
| sif/src/Service/FiscalRecordService.php | exact_peer_dependency_port | `0f2c5e2ee0ad0365a3a33f5f96d06cf0b8a4da84` |
| sif/src/Service/FiscalRecordTransitionValidator.php | exact_peer_dependency_port | `2ff19b7f0e51ac05f57442b37b552e7ab9b941b0` |
| sif/src/Service/FiscalRecordUc074AeatOriginGuard.php | canonical_dependency_port | `fcd0421f80497dd361fd2a6b1743ff899a7f0ac3` |
| sif/src/Service/FiscalRecordUc074ApprovalService.php | canonical_dependency_port | `3a50e966a4f75050687bbd391efd59aaf2de2591` |
| sif/src/Service/FiscalRecordUc074EvidenceGuard.php | canonical_dependency_port | `fe225766e27d65ca049a0634f3ae0307f65a3d85` |
| sif/src/Service/FiscalRecordUc074Fingerprint.php | canonical_dependency_port | `164732ebcbb0b9ecfc8a368dd7f67fed72e10661` |
| sif/src/Service/FiscalRecordUc074SubsanationSourceUnavailable.php | canonical_dependency_port | `a5089caa010adc45a1fe752604434e1df0d74df2` |
| sif/src/Service/FiscalRecordUc074SubsanationSourceVerifier.php | canonical_dependency_port | `0b3ab4823fa8f7011f6d0145c1e5837cf01b9285` |
| sif/src/Service/FiscalRecordUc075CancellationOrigin.php | canonical_dependency_port | `93fcdf8cc315edfa7e421b9be1bb4c30f7da4054` |
| sif/src/Service/FiscalRecordUc075ExecutionContext.php | canonical_dependency_port | `76ff27d7d3025154a6d719ff9c126e92570b89b2` |
| sif/src/Service/FiscalSubsanationAeatState.php | exact_peer_dependency_port | `774d4029c033c613766b6283b00591c3666e3ef6` |
| sif/src/Service/FiscalSubsanationExecutionAudit.php | exact_peer_dependency_port | `a50808665e98ffd490d3ae6bbda6d99c6c4eb5c7` |
| sif/src/Service/FiscalSubsanationFrozenInvoiceSource.php | exact_peer_dependency_port | `0227c5c0042979c00acd2cd08b653d5f76173d17` |
| sif/src/Service/InternalFiscalRecordApprovalScopeResolver.php | canonical_dependency_port | `d8b07e405c2aa0d384e3d0dbf1239b0ca1887dd9` |
| sif/src/Service/InternalFiscalRecordExecutionScopeResolver.php | canonical_dependency_port | `d330984ad48e5fad40d000dd09c651160cbbb9fb` |
| sif/tests/Support/CommonRecordCaseFixture.php | own_delta | `c776485f21509ade73e4f24b77aad51796aa4c21` |
| sif/tests/Support/SubsanationDatabase.php | exact_peer_dependency_port | `865467921ebe9248abe89bab9ea3fe804c6c3289` |
| sif/tests/run-uc031-common-case.php | own_delta | `426b58bffea6d1c6708b1a99b1eefc5c789fd5de` |
| sif/tests/run-uc076-common-closure-no-db.php | own_delta | `b5a27e5b4381a9fdea7b96e13db574246474416a` |

## Verificació i estat

**Codi del delta implementat; NO EXECUTAT l'arbre complet independent d'aquesta branca font.** Les bateries PASS publicades pertanyen a la composició exacta sobre main de #1392: productor/cas comú, consumidor, certificat/FIFO, read-model, worker amb transport sintètic, contractes offline i regressions. Els manifests fixen les fonts executades i els solapaments; no equivalen a AEAT/MySQL/hosting.

**DESENVOLUPAMENT COMPLET s'aplica al recorregut de la candidata composta #1392**, no a tots els altres perímetres d'aquesta PR font ni a la seva integració. Aquesta branca antiga no és un paquet de release qualificat i no s'ha de fusionar en bloc per obtenir el lot UC031. Cal incorporar selectivament la candidata canònica amb autorització posterior.

No hi ha merge, rebase, force-push, migració, FTP, desplegament, nova credencial, canvi de flag ni enviament AEAT. Històric original/codi-drive intacte. Configuració efectiva, casos fiscals operatius i verificació MySQL/hosting/AEAT segueixen ajornats a #1309/#712/#723. La fotografia de l'auditoria inicial de #1389 queda superada en candidata, no en main mentre no s'integri.

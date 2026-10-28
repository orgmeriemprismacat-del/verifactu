# UC031 — Continuació del front #1316, 28/10/2026

Encàrrec exprés: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». Aquest commit continua la branca existent feat/uc074-fiscal-record-approval-boundary-20261024, cap anterior `8e888c791caeab0a881b5202a217b3f07411905b`, amb els deltes UC031 assignats al seu propietari i còpies exactes de les dependències necessàries. No crea una implementació alternativa.

Base canònica contrastada: `ebc252d5fbe687741405b14262c1feddb821b272`. [Decisió de desenvolupament i límits](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md). [Composició revisable #1392](https://github.com/orgmeriemprismacat-del/verifactu/pull/1392), [dossier](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/documentacio/04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md) i [proves locals](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/documentacio/05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md).

## Regla, recorregut i dependències

UC074/076 reconstrueix el registre des d'una factura immutable correcta, vincula la prova terminal i la modalitat S/N, S/X o S/S a l'aprovació, i executa el writer canònic. PENDING/0 no habilita una nova subsanació. El rebuig conegut conserva REJECTED/DEAD_LETTER; un certificat auditat amb el corrector aprovat permet continuar FIFO sense saltar altres factures, reobrir l'original, tancar incidents o netejar HOLD. Mètriques, detall i worker comparteixen aquesta distinció. Aprovacions pendents antigues requereixen nova proposta; replay exacte i errors de persistència es resolen sense backfill ni duplicacions.

Els deltes primaris segueixen a #1316 (productor/consumidor), #1296 (cas comú), #922 (terminal/worker) i #924 (mètriques/preflight). Els ports canònics provenen exclusivament de main ja integrat; els ports peer tenen el mateix blob que el candidat del propietari. Les diferències compatibles d'altres dependències es conserven. Les notes documentals són additives sobre la base d'aquesta branca; el manifest específic afegeix 6 entrades i n'elimina zero. No s'ha copiat el manifest antic d'aquest front damunt del main actual.

## Fonts d'aquest increment

| Fitxer | Tipus de continuació | Blob publicat |
|---|---|---|
| 00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md | shared_decision_reference | `230062a129ff1c14f7a6216541952bf20b1509d4` |
| 00-control/01-governanca/registre-decisions.md | source_history_additive_note | `3c661763e4142193785d0afc1ad85a3b115a36c4` |
| documentacio/04-casos-us/UC-076/README.md | source_history_additive_note | `ab6219c614061c37255d4b721ed8239a940e9f06` |
| documentacio/06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md | source_history_additive_note | `b2018b9f5f453109405ab05e78a206de11633f45` |
| intranet/Uc076SubsanationWorkflow.php | own_delta | `71aab6a21fae7f3b664504bb38491b3e573620be` |
| intranet/tests/test-uc076-common-entry-http.py | own_delta | `33ec05f27d06d778f3c15ea91d2ee869486aab32` |
| intranet/tests/test-uc076-invoice-selection.php | own_delta | `88fbf873c0b9100259c99130bb48412199ffb577` |
| intranet/tests/test-uc076-preview-recovery-contract.php | own_delta | `63a98eaf0114928344c8e65aa44c20374bdc7226` |
| intranet/tests/test-uc076-subsanation-workflow.php | own_delta | `c07d230e0f5b2eef08b1a90bba133c80ba742dff` |
| intranet/uc076-registre-subsanacio.php | own_delta | `f40430f6a3e3c28799860096facf15e57c04d3e8` |
| sif/config/pay-domain-deployment.json | source_specific_additive_manifest | `77c969f14a1e15b3c3bbfa9b666e45ba273e5120` |
| sif/src/Repository/FiscalQueueSchedulingHead.php | exact_peer_dependency_port | `2e3b8e96a7505ba914a1cee492996e5fd653c6fd` |
| sif/src/Repository/FiscalQueueTerminalResolutionRepository.php | exact_peer_dependency_port | `735d1f7d528fdf494da4be6e42156ccf33b8c22c` |
| sif/src/Repository/FiscalRecordRepository.php | own_delta | `5a7722aada58b7c0d4449b9468400328d4c1db6e` |
| sif/src/Repository/SifAuditEventRepository.php | canonical_dependency_port | `cca82bdd98446bf54a005ee8e1d1217145fab189` |
| sif/src/Service/AeatLatestSubmissionAttemptGuard.php | canonical_dependency_port | `50df73477038927355e7367ee51fa92d39b57e55` |
| sif/src/Service/AeatReconciliationRecordGuard.php | canonical_dependency_port | `7013a918d3e88a243cc349ab162f8081df12b72f` |
| sif/src/Service/AeatTerminalResponseConsistency.php | canonical_dependency_port | `57eee07b46d6d28284f4f154050feba8dbbb1220` |
| sif/src/Service/FiscalRecordPayloadBuilder.php | own_delta | `07a381ce10607e81fd61475e9362574042b6da48` |
| sif/src/Service/FiscalRecordService.php | own_delta | `0f2c5e2ee0ad0365a3a33f5f96d06cf0b8a4da84` |
| sif/src/Service/FiscalRecordTransitionValidator.php | own_delta | `2ff19b7f0e51ac05f57442b37b552e7ab9b941b0` |
| sif/src/Service/FiscalSubsanationAeatState.php | own_delta | `774d4029c033c613766b6283b00591c3666e3ef6` |
| sif/src/Service/FiscalSubsanationExecutionAudit.php | own_delta | `a50808665e98ffd490d3ae6bbda6d99c6c4eb5c7` |
| sif/src/Service/FiscalSubsanationFrozenInvoiceSource.php | own_delta | `0227c5c0042979c00acd2cd08b653d5f76173d17` |
| sif/tests/Support/SubsanationDatabase.php | own_delta | `865467921ebe9248abe89bab9ea3fe804c6c3289` |
| sif/tests/Unit/AeatCorrectionPolicyTest.php | own_delta | `d2a9be2ab15eafce27f759807cc3341b93c238c9` |
| sif/tests/Unit/FiscalSubsanationWorkflowTest.php | own_delta | `f3c3186de98cf41957f5bea07b8f7a03efd4f03e` |
| sif/tests/Unit/SubsanationContractTest.php | own_delta | `1a8ba8041da9d64a79c24a3c1a0549b9bfe6f99e` |
| sif/tests/run-uc031-producer-offline.php | own_delta | `71a2d68297584e1f6de1f14f1186b1df376d8d1d` |

## Verificació i estat

**Codi del delta implementat; NO EXECUTAT l'arbre complet independent d'aquesta branca font.** Les bateries PASS publicades pertanyen a la composició exacta sobre main de #1392: productor/cas comú, consumidor, certificat/FIFO, read-model, worker amb transport sintètic, contractes offline i regressions. Els manifests fixen les fonts executades i els solapaments; no equivalen a AEAT/MySQL/hosting.

**DESENVOLUPAMENT COMPLET s'aplica al recorregut de la candidata composta #1392**, no a tots els altres perímetres d'aquesta PR font ni a la seva integració. Aquesta branca antiga no és un paquet de release qualificat i no s'ha de fusionar en bloc per obtenir el lot UC031. Cal incorporar selectivament la candidata canònica amb autorització posterior.

No hi ha merge, rebase, force-push, migració, FTP, desplegament, nova credencial, canvi de flag ni enviament AEAT. Històric original/codi-drive intacte. Configuració efectiva, casos fiscals operatius i verificació MySQL/hosting/AEAT segueixen ajornats a #1309/#712/#723. La fotografia de l'auditoria inicial de #1389 queda superada en candidata, no en main mentre no s'integri.

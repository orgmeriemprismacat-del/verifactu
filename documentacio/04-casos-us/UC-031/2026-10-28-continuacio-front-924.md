# UC031 — Continuació del front #924, 28/10/2026

Encàrrec exprés: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». Aquest commit continua la branca existent audit/uc054-queue-review-preflight-20261015, cap anterior `c034f93a19641e6efd4a215a75f6943739363d84`, amb els deltes UC031 assignats al seu propietari i còpies exactes de les dependències necessàries. No crea una implementació alternativa.

Base canònica contrastada: `ebc252d5fbe687741405b14262c1feddb821b272`. [Decisió de desenvolupament i límits](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md). [Composició revisable #1392](https://github.com/orgmeriemprismacat-del/verifactu/pull/1392), [dossier](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/documentacio/04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md) i [proves locals](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/documentacio/05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md).

## Regla, recorregut i dependències

UC074/076 reconstrueix el registre des d'una factura immutable correcta, vincula la prova terminal i la modalitat S/N, S/X o S/S a l'aprovació, i executa el writer canònic. PENDING/0 no habilita una nova subsanació. El rebuig conegut conserva REJECTED/DEAD_LETTER; un certificat auditat amb el corrector aprovat permet continuar FIFO sense saltar altres factures, reobrir l'original, tancar incidents o netejar HOLD. Mètriques, detall i worker comparteixen aquesta distinció. Aprovacions pendents antigues requereixen nova proposta; replay exacte i errors de persistència es resolen sense backfill ni duplicacions.

Els deltes primaris segueixen a #1316 (productor/consumidor), #1296 (cas comú), #922 (terminal/worker) i #924 (mètriques/preflight). Els ports canònics provenen exclusivament de main ja integrat; els ports peer tenen el mateix blob que el candidat del propietari. Les diferències compatibles d'altres dependències es conserven. Les notes documentals són additives sobre la base d'aquesta branca; el manifest específic afegeix 28 entrades i n'elimina zero. No s'ha copiat el manifest antic d'aquest front damunt del main actual.

## Fonts d'aquest increment

| Fitxer | Tipus de continuació | Blob publicat |
|---|---|---|
| 00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md | shared_decision_reference | `230062a129ff1c14f7a6216541952bf20b1509d4` |
| 00-control/01-governanca/registre-decisions.md | source_history_additive_note | `68f3427581fb9c0aaebc203211e72af42feab139` |
| documentacio/04-casos-us/UC-054/2026-10-26-regla-vigent-reintents.md | canonical_policy_with_additive_note | `9a9963f45f71fa849558d8263f770413ab70d2b9` |
| sif/config/pay-domain-deployment.json | source_specific_additive_manifest | `77cacd6507a56d46c1b6b311440edb66acb8f72a` |
| sif/src/Aeat/FlowControlledTransport.php | canonical_dependency_port | `e4025b7ce32df1a7db88cfb27180886f5578a3bb` |
| sif/src/Aeat/SerialWorker.php | exact_peer_dependency_port | `bf05937171ffef1c6ddfd2d13d581972e8e57b50` |
| sif/src/Aeat/SoapTransport.php | canonical_dependency_port | `7ce673b34eaad3ccefd35476cb989adf6462e4fe` |
| sif/src/Contract/AeatTransport.php | canonical_dependency_port | `50e3531de3d32ca0c9828750b6763dc98d56c17e` |
| sif/src/Database/TransactionRunner.php | canonical_dependency_port | `2d34fbabf9b24c6cebcfb1a848f6b05644347da9` |
| sif/src/Exception/AeatNotSentException.php | canonical_dependency_port | `f7b464deecfafde02388591f14f043e8f8d2526c` |
| sif/src/Repository/AeatOperationsReadRepository.php | exact_peer_dependency_port | `48366296e8dd74dc907f7f5e436d7b648654531d` |
| sif/src/Repository/FiscalQueueIncidentRepository.php | canonical_dependency_port | `232e7a62de7d97fae427e2206286a36c9eaa6440` |
| sif/src/Repository/FiscalQueueMetricsRepository.php | own_delta | `61a3d65915d49592c8d1e9909bf319aea607f9b6` |
| sif/src/Repository/FiscalQueueRepository.php | exact_peer_dependency_port | `c8560dc13a998a6032275018e105a2f0619bdbc0` |
| sif/src/Repository/FiscalQueueSchedulingHead.php | exact_peer_dependency_port | `2e3b8e96a7505ba914a1cee492996e5fd653c6fd` |
| sif/src/Repository/FiscalQueueTerminalResolutionRepository.php | exact_peer_dependency_port | `735d1f7d528fdf494da4be6e42156ccf33b8c22c` |
| sif/src/Repository/FiscalRecordRepository.php | exact_peer_dependency_port | `5a7722aada58b7c0d4449b9468400328d4c1db6e` |
| sif/src/Repository/FiscalSubsanationSourceRepository.php | canonical_dependency_port | `cbab313392c06825fc47c07f6592f746ec50c2e6` |
| sif/src/Repository/SifAuditEventRepository.php | canonical_dependency_port | `cca82bdd98446bf54a005ee8e1d1217145fab189` |
| sif/src/Service/AeatLatestSubmissionAttemptGuard.php | canonical_dependency_port | `50df73477038927355e7367ee51fa92d39b57e55` |
| sif/src/Service/AeatQueueHeadJsonProjection.php | canonical_dependency_port | `be66275b3e3300f8036b96596ba2025eef740cbd` |
| sif/src/Service/AeatQueueOperationalAlerts.php | own_delta | `58486c59d981c298db28f33685c8da5d7ee6250f` |
| sif/src/Service/AeatReconciliationRecordGuard.php | canonical_dependency_port | `7013a918d3e88a243cc349ab162f8081df12b72f` |
| sif/src/Service/AeatTerminalResponseConsistency.php | canonical_dependency_port | `57eee07b46d6d28284f4f154050feba8dbbb1220` |
| sif/src/Service/FiscalQueueProcessor.php | canonical_dependency_port | `44927c38c8fb5f6918788a9ca2992b4fb177f454` |
| sif/src/Service/FiscalRecordExecutionObserver.php | canonical_dependency_port | `25f988d42af7d607e37c51276b1a202c068b6b3a` |
| sif/src/Service/FiscalRecordLegacyCliWriteGate.php | canonical_dependency_port | `5bb174394d48e646ddf42e5cf4828fbe3d29d385` |
| sif/src/Service/FiscalRecordLegacyTestAuthorization.php | canonical_dependency_port | `c4f057fc581a1083da45a931ae46d39d442d3e94` |
| sif/src/Service/FiscalRecordPayloadBuilder.php | exact_peer_dependency_port | `07a381ce10607e81fd61475e9362574042b6da48` |
| sif/src/Service/FiscalRecordService.php | exact_peer_dependency_port | `0f2c5e2ee0ad0365a3a33f5f96d06cf0b8a4da84` |
| sif/src/Service/FiscalRecordTransitionValidator.php | exact_peer_dependency_port | `2ff19b7f0e51ac05f57442b37b552e7ab9b941b0` |
| sif/src/Service/FiscalRecordUc074AeatOriginGuard.php | canonical_dependency_port | `fcd0421f80497dd361fd2a6b1743ff899a7f0ac3` |
| sif/src/Service/FiscalRecordUc074ApiRequest.php | canonical_dependency_port | `4059ff669b9bd7074a1c55fc2cdeaf11a5f60db8` |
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
| sif/src/Service/FiscalSubsanationWorkflow.php | canonical_dependency_port | `e2056fbf6cec4170d238fb9f114a3b182f6ea753` |
| sif/src/Service/InternalFiscalRecordApprovalScopeResolver.php | canonical_dependency_port | `d8b07e405c2aa0d384e3d0dbf1239b0ca1887dd9` |
| sif/src/Service/InternalFiscalRecordExecutionScopeResolver.php | canonical_dependency_port | `d330984ad48e5fad40d000dd09c651160cbbb9fb` |
| sif/tests/Integration/AeatOperationsPreflightContractTest.php | own_delta | `81a69fd7ddd47b57e75cc822df5765e7b8f9d611` |
| sif/tests/Support/SubsanationDatabase.php | exact_peer_dependency_port | `865467921ebe9248abe89bab9ea3fe804c6c3289` |
| sif/tests/run-uc031-read-model.php | own_delta | `0e88b53eb7fb234744b8c255b620d681f557badd` |
| sif/tests/run-uc054-queue-alerts-pure.php | own_delta | `846e9cb298f47622ae157e01449d679951839678` |
| sif/tests/run-uc054-queue-head-no-db.php | own_delta | `a6c2c2de75f2c3837cb65ebd7a3f1f631d7784fe` |

## Verificació i estat

**Codi del delta implementat; NO EXECUTAT l'arbre complet independent d'aquesta branca font.** Les bateries PASS publicades pertanyen a la composició exacta sobre main de #1392: productor/cas comú, consumidor, certificat/FIFO, read-model, worker amb transport sintètic, contractes offline i regressions. Els manifests fixen les fonts executades i els solapaments; no equivalen a AEAT/MySQL/hosting.

**DESENVOLUPAMENT COMPLET s'aplica al recorregut de la candidata composta #1392**, no a tots els altres perímetres d'aquesta PR font ni a la seva integració. Aquesta branca antiga no és un paquet de release qualificat i no s'ha de fusionar en bloc per obtenir el lot UC031. Cal incorporar selectivament la candidata canònica amb autorització posterior.

No hi ha merge, rebase, force-push, migració, FTP, desplegament, nova credencial, canvi de flag ni enviament AEAT. Històric original/codi-drive intacte. Configuració efectiva, casos fiscals operatius i verificació MySQL/hosting/AEAT segueixen ajornats a #1309/#712/#723. La fotografia de l'auditoria inicial de #1389 queda superada en candidata, no en main mentre no s'integri.

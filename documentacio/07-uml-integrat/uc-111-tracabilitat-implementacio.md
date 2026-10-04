# UC-111 · Matriu de traçabilitat funcional, codi, UML i proves

## Estat canònic post-merge · 03/10/2026

Aquest bloc preval sobre les taules històriques que encara indiquen «MySQL pendent» o «IMPLEMENTAT_BRANCA».

| Bloc | Implementat a main/branch actual | Prova MySQL actual | Observació |
| --- | --- | --- | --- |
| alta / staging JASOM | sí | PASS | no obre pagament mentre PENDING |
| decisió secretaria | sí | PASS | POST, CSRF, same-origin, rol + API interna signada |
| reconciliació decisió legacy→SIF | sí, nova branca 03/10 | PASS | recupera VALIDAT 1/2; no inventa decisió |
| porta de pagament JASOM | sí | PASS | VALIDAT 0 bloqueja; 1/2 permet segons contracte |
| factura/pagament→grant | sí | PASS | només després de cobrament complet |
| idempotència callback/reintent | sí | PASS | un dret i una preparació de codi |
| read model alumne | sí | PASS | no exposa token/ciphertext |
| evidència privada SIF | sí | PASS unit/integration dins paquet | storage opac + hash + lifecycle |
| suite UC-111 específica | sí | **156/156** | GitHub Actions/MySQL 8 |
| suite SIF global | existent | **917 PASS / 6 FAIL** al main 02/10 | 5 pack + 1 RedsysSignatureValidator, fora UC-111 |
| desplegament/validació visual | no acreditat | pendent | no confondre CI amb producció |

**Separació de CI:** .github/workflows/uc111-integration.yml executa sif/tests/run-uc111-tests.php. La suite global continua a la seva pipeline pròpia i no es mascara.

## Estat vigent · revalidació post-merge 02/10/2026

El PR #14 està fusionat a `main`. El commit `f26625b0f80c1f9b030bd043ffbd5394150983e2` ha passat el workflow UC-111 amb **821 proves / 0 fallades** sobre MySQL 8 i PHP 8.3.

Això actualitza el significat de les files històriques de la matriu:
- `IMPLEMENTAT_BRANCA / MySQL pendent` → per les peces cobertes per la suite actual, **implementat a main i verificat en MySQL**;
- `TEST: NO EXECUTAT` → històric per als casos ara coberts;
- `endpoint segur pendent` → la consulta de promoció a la fitxa d'alumne disposa actualment de feature flag, POST, same-origin, sessió/autorització i CSRF;
- el gate JASOM i el projector de decisió tenen proves específiques PENDING/APPROVED/REJECTED i fail-closed.

Això **no** converteix automàticament en verificats els blocs que segueixen depenent d'integracions externes o de runtime no cobertes: custòdia de justificants, transport real de correu, connectors productius de canvi/baixa/refund, prova visual/manual i decisions fiscal/comptables.

Evidència: [UC-111 · revalidació post-merge 02/10/2026](uc-111-revalidacio-postmerge-2026-10-02.md).


**Data de tall documental:** 29/09/2026.  
**Branca contrastada:** `feat/uc-111-termini-i-auditoria-2026-09-22`.  
**Regla:** "fitxer present" no equival a "provat" ni a "desplegat".

## 0. Inventari de fitxes i diagrames UC-111

| Artefacte requerit | Fitxer | Estat 29/09/2026 |
| --- | --- | --- |
| fitxa funcional canònica | [uc-111.md](../06-fitxes-funcionals/uc-111.md) | EXISTIA · actualitzada |
| fitxes per acció A111-01…12 | [uc-111-accions.md](../06-fitxes-funcionals/uc-111-accions.md) | CREADA |
| casos d'ús ACTUAL/FINAL | [uc-111-casos-us-actual-final.md](uc-111-casos-us-actual-final.md) | CREAT |
| classes ACTUAL/FINAL | [uc-111-classes-actual-final.md](uc-111-classes-actual-final.md) | CREAT |
| seqüències ACTUAL/FINAL | [uc-111-sequencies-actual-final.md](uc-111-sequencies-actual-final.md) | CREAT |
| activitats ACTUAL/FINAL | [uc-111-activitats-actual-final.md](uc-111-activitats-actual-final.md) | CREAT |
| dades + estats ACTUAL/FINAL | [uc-111-dades-estats-actual-final.md](uc-111-dades-estats-actual-final.md) | CREAT · 10 blocs UML |
| 4 UML per cada acció | [uc-111-diagrames-per-accio.md](uc-111-diagrames-per-accio.md) | CREAT · 12 × 4 = 48 blocs |
| traçabilitat funcional/codi/proves | aquest document | CREAT |
| UML integrat cronològic | [uc-111-docent-novell-dret-futur.md](uc-111-docent-novell-dret-futur.md) | EXISTIA · actualitzat/enllaçat |
| auditoria inicial 22/09 | [lot 02](00-auditoria-casos-pendents-lot-02-uc-111-2026-09-22.md) | EXISTIA · marcada HISTÒRICA |
| auditoria tècnica evolutiva | [circuit cobrament/promoció](00-auditoria-circuit-cobrament-promocio-novell-2026-09-22.md) | EXISTIA · activa |
| classes generals SIF | [31](../04-estat-final/31-diagrames-classes-sif.md) | ACTUALITZAT amb UC-111 |
| seqüències generals SIF | [32](../04-estat-final/32-diagrames-sequencia-sif.md) | ACTUALITZAT amb UC-111 |
| matriu general de diagrames | [35](../04-estat-final/35-matriu-tracabilitat-diagrames.md) | ACTUALITZADA amb paquet UC-111 |

**Conclusió de l'inventari:** dins del paquet documental definit per aquesta auditoria **ja no falta cap tipus de peça** (fitxa, cas d'ús, classes, seqüència, activitat o traçabilitat). El que continua pendent és **validació del contingut contra runtime i proves**, no la mera existència documental. Els fitxers suplementaris no creen nous IDs: el catàleg continua en 142 UC/variants canònics.


## 0 bis. Estat executable verificat després del merge — 30/09/2026

El paquet UC-111 del PR #14 es va fusionar a `main` el 29/09/2026. Les indicacions històriques d'aquesta matriu que diuen «MySQL pendent», «no executada» o «IMPLEMENTAT_BRANCA» s'han d'interpretar segons el tall on es van escriure, no com l'estat actual de les peces cobertes per la suite.

**Evidència disponible:**
- GitHub Actions / MySQL 8, PR #14: **537 proves passades, 0 fallades**.
- `NovicePromotionPostPaymentFlowTest::testPartialThenFullPaymentThenDuplicateCallbackKeepsOneGrantAndOneCode`: PASS.
- `NovicePromotionStudentSummaryServiceTest::testStudentSummaryShowsGrantedAppliedAndAvailableWithoutExposingCode`: PASS.
- El paquet UC-111 és present a `main`.
- La revisió del 30/09 reforça la frontera de Consulta / Modifica alumne amb feature flag, POST, same-origin, CSRF, política de visualització de `/alumnes/mostrar-alumne/` i prova `NovicePromotionIntranetBoundaryTest`.

**No implica encara:** desplegament en producció, configuració del secret real, prova visual/manual del navegador, transport real del correu privat ni tancament de les decisions fiscal/comptables expressament pendents.


## 1. Cobertura per acció

| Acció | Fitxa | Codi ACTUAL / font | Codi FINAL/branca | UML | Proves | Estat |
| --- | --- | --- | --- | --- | --- | --- |
| A111-01 Alta JASOM | [fitxa](../06-fitxes-funcionals/uc-111-accions.md#a111-01--alta-jasom-i-obertura-de-sollicitud-de-docent-novell) | `web-actual/ajax/enviarInscripcio.php` | `NovicePromotionEnrollmentStager` | casos §1/2, seq §1/2, act §1/2 | Integration stager escrita | IMPLEMENTAT_BRANCA / MySQL pendent |
| A111-02 Evidència | fitxes d'acció | `enviarImatgeSocRecentTitulat.php` | storage segur no implementat | act §3 | no | PENDENT/BLOQUEJANT |
| A111-03 Decisió | fitxes d'acció | pantalla/JS/endpoint intranet + `VALIDAT` | `NovicePromotionSecretaryDecisionProjector` | seq §1/2, act §4/5 | integration escrita | IMPLEMENTAT_BRANCA / endpoint segur pendent |
| A111-04 Concessió | fitxes d'acció | generació legacy no acreditada completament | `RedsysCourseInvoiceService` → `NovicePromotionInvoiceLinkService` → `NovicePromotionGrantService` després del commit econòmic; `GrantReconciler` per conciliació | classes §2, seq §2, act §7 | integration escrita | IMPLEMENTAT_BRANCA / post-pagament cablejat / MySQL-runtime pendent |
| A111-05 Codi/correu | fitxes d'acció | correu legacy corregit per no exposar codi literal; emissió legacy no canònica | `RedsysCourseInvoiceService` → `NovicePromotionCodePreparationService` després del grant; email verification + delivery + private worker | classes §2, seq §2/3, act §7 | unit/integration parcials | IMPLEMENTAT_BRANCA / preparació de codi cablejada / transport real pendent |
| A111-06 Consum original | fitxes d'acció | consulta `promocions` legacy | `NovicePromotionRedemptionService` | classes §3, seq §4, act §8 | amount policy + integration preparada | IMPLEMENTAT_BRANCA / checkout pendent |
| A111-07 Canvi curs | fitxes d'acció | canvi general legacy | first + successive transfer review/confirmation | classes §3, seq §5, act §9 | policies pures escrites | IMPLEMENTAT_BRANCA / connectors pendents |
| A111-08 Baixa i derivat | fitxes d'acció | sense model canònic complet | review/activation d'aplicació original + baixa del **primer traspàs confirmat**; baixa directa de `derived_application.APPLIED` i successors múltiples encara sense servei específic | classes §3, seq §5, act §10, dades/estats §§5–6 | policies pures escrites | PARCIAL_BRANCA / aprovació real + orígens derivats/successius pendents |
| A111-09 Consum derivat | fitxes d'acció | no canònic | `NovicePromotionDerivedBalanceRedemptionService` | classes §3, seq §6, act §11 | 5 tests pures elegibilitat | IMPLEMENTAT_BRANCA / MySQL pendent |
| A111-10 Procedència | fitxes d'acció | dispersa | snapshot + projection + lineage policies | classes §4, seq §6 | projection/lineage tests escrites | IMPLEMENTAT_BRANCA |
| A111-11 Review refund JASOM | fitxes d'acció | manual/dispers | plan + review service | classes §4, seq §6, act §12 | fingerprint/approval tests escrites | IMPLEMENTAT_BRANCA / evidència externa pendent |
| A111-12 Execució/recovery | fitxes d'acció | no canònic | execution + recovery resolution/completion | classes §4, seq §6, act §12 | policies pures escrites | IMPLEMENTAT_BRANCA / integració real pendent |

## 2. Traçabilitat de persistència per tall

| Migració | Propòsit UC-111 | Consumidor principal | Executada en aquesta auditoria |
| --- | --- | --- | --- |
| 000008 | concessió `novice_promotion_grant` | GrantService | no |
| 000009 | outbox del codi | CodePreparation | no |
| 000010 | destinatari/claims de delivery | DeliveryAttempt | no |
| 000011 | challenge de correu | EmailVerification | no |
| 000012 | `novice_promotion_application` | RedemptionService | no |
| 000013 | derivats + transfers | lifecycle de canvi/baixa | no |
| 000014 | evidència de review transfer | CourseTransferReview | no |
| 000015 | REJECTED de proposta no emesa | cancellation review | no |
| 000016 | confirmació primer transfer | FirstTransferConfirmation | no |
| 000017 | reserva/aplicació derivada | DerivedBalanceRedemption | no |
| 000018 | saldo derivat amb `SOURCE_UUID_TRANSFER` | transferred cancellation | no |
| 000019 | tancament del transfer | transferred cancellation activation | no |
| 000020 | fonts de transfer successiu | successive transfer services | no |
| 000021 | root refund review | RootRefundReview | no |
| 000022 | recovery items | RootRefundExecution | no |
| 000023 | evidència resolució recovery | RecoveryResolution | no |
| 000024 | evidència refund origen | RootRefundExecution | no |
| 000025* | waiting state / tancament workflow | root refund lifecycle | no |
| 000026 | conservar evidència després del tancament | RecoveryCompletion | no |
| 000027 | reconciliar CHECK d'estats dels dos 000025 | esquema root-refund | no |

`000025*`: la branca conserva dues migracions històriques amb aquest prefix i noms diferents. El `MigrationRunner` ordena els fitxers per nom complet i registra `basename($file)` com a PK de `sif_schema_migration`, de manera que **no hi ha col·lisió de ledger entre els dos noms**. La incidència real era lògica: tots dos redefinien els mateixos `CHECK`; `000027` fixa additivament la unió final d'estats (`APPROVED_WAITING_REFUND` + `RECOVERY_RESOLVED`) sense reescriure hashes antics. Resta pendent validar el DDL real en MySQL.

## 3. Traçabilitat UML

| Vista | Fitxer canònic nou | Cobertura |
| --- | --- | --- |
| casos d'ús | [uc-111-casos-us-actual-final.md](uc-111-casos-us-actual-final.md) | ACTUAL legacy + FINAL SIF + subcasos |
| classes | [uc-111-classes-actual-final.md](uc-111-classes-actual-final.md) | legacy, concessió/lliurament, consum/canvi, lineage/refund |
| seqüències | [uc-111-sequencies-actual-final.md](uc-111-sequencies-actual-final.md) | alta/decisió, concessió, delivery, consum, canvi/baixa, refund |
| activitats | [uc-111-activitats-actual-final.md](uc-111-activitats-actual-final.md) | per pàgina/apartat i per lifecycle |
| dades + estats | [uc-111-dades-estats-actual-final.md](uc-111-dades-estats-actual-final.md) | legacy vs SIF, lifecycle original/derivat/transfer/refund i projecció SQL→graf |
| cobertura UML 1:1 | [uc-111-diagrames-per-accio.md](uc-111-diagrames-per-accio.md) | 12 accions × cas d'ús + classes + seqüència + activitat = 48 blocs |
| fitxa integrada històrica | [uc-111-docent-novell-dret-futur.md](uc-111-docent-novell-dret-futur.md) | font acumulativa; manté decisions/talls anteriors |
| auditoria dirigida | [00-auditoria-circuit-cobrament-promocio-novell-2026-09-22.md](00-auditoria-circuit-cobrament-promocio-novell-2026-09-22.md) | troballes i evolució tècnica |

## 4. Traçabilitat de classes FINAL → taules

| Component | Taules / recursos |
| --- | --- |
| EnrollmentStager / SecretaryDecisionProjector | `commercial_operation`, parties, `discount_validation`, legacy `recent_titulat` |
| GrantService | `commercial_entitlement`, `novice_promotion_grant`, factura/fact_rels/payment |
| CodePreparation / delivery | entitlement, code outbox, verified recipient/challenge |
| RedemptionService | grant + `novice_promotion_application` + operation/factura/payment |
| transfer services | `novice_promotion_application_transfer` + factura/rectificació |
| cancellation/derived activation | `novice_promotion_derived_balance` |
| DerivedBalanceRedemption | derived balance + derived application |
| lineage snapshot/projection | grant, original/derived applications, transfers, derived balances |
| root refund review/execution | review + recovery item + origin refund evidence |
| recovery resolution/completion | recovery items + resolution evidence + summary/closure |

## 5. Estat real: documentat / implementat / verificat / pendent

| Bloc | Documentat | Implementat en branca | Verificat estàticament | Proves pures escrites | MySQL executat | Integració real |
| --- | --- | --- | --- | --- | --- | --- |
| alta/decisió | sí | sí | sí | parcial | no | pendent |
| concessió | sí | sí | sí | sí/parcial | no | pendent |
| delivery | sí | sí | sí | parcial | no | pendent |
| consum original | sí | sí | sí | sí | no | pendent |
| canvi/baixa | sí | sí | sí | sí | no | pendent |
| saldo derivat | sí | sí | sí | sí | no | pendent |
| procedència | sí | sí | sí | sí | no | pendent |
| root refund/recovery | sí | sí | sí | sí | no | pendent |
| custòdia de justificants | sí | no completa | risc legacy verificat | no | n/a | pendent |

## 6. Gaps que continuen bloquejant "UC-111 acabat"

1. **Autenticació i endpoints:** no hi ha una ruta final acreditada que connecti web/intranet amb tots els serveis nous i imposi rol, CSRF, party identity i idempotència.
2. **Evidència documental:** la pujada legacy no compleix el model de storage privat auditable final.
3. **Aprovació externa:** les interfaces d'aprovació/evidència són contractes; cal adaptador real i auditat.
4. **Pricing/fiscalitat:** checkout real ha de persistir snapshots finals, rectificatives i factures zero sense pagaments inventats.
5. **Redsys/concurrència:** callbacks tardans i reserves han de compartir criteris de conciliació abans de release/freeze.
6. **Migracions:** no aplicades; el runner usa el nom complet i no pateix col·lisió de ledger pels dos `000025`. `000027` corregeix el conflicte real dels CHECK finals; cal validar l'aplicació DDL i l'ordre efectiu en MySQL.
7. **Proves:** MySQL i concurrència real ajornades; no marcar cap flux BD com a PROVAT.
8. **Desplegament:** no acreditat; `main` i producció no són la branca auditada.

## 7. Porta documental de tancament

UC-111 només passa a **AUDITADA_COMPLETA** quan:

- les 12 accions tenen fitxa, casos d'ús, classes, seqüència i activitat coherents;
- cada servei/taula/estat citat existeix al commit auditat;
- els adapters finals d'UI, autenticació, fiscalitat, pagament, correu i evidències estan traçats;
- les proves de happy path, reintent, error, concurrència i recuperació tenen resultat real;
- el root refund pot reconstruir i congelar la cadena sense doble recompte;
- la documentació general 31/32/35 i les matrius 07 apunten al mateix paquet canònic.

## 8. Navegació

[Fitxa UC-111](../06-fitxes-funcionals/uc-111.md) · [Fitxes d'acció](../06-fitxes-funcionals/uc-111-accions.md) · [Casos d'ús](uc-111-casos-us-actual-final.md) · [Classes](uc-111-classes-actual-final.md) · [Seqüències](uc-111-sequencies-actual-final.md) · [Activitats](uc-111-activitats-actual-final.md) · [Dades i estats](uc-111-dades-estats-actual-final.md)


### Bloqueig restant després del reforç de frontera · decisió secretaria → SIF

La ruta legacy `sendMsgValidatProfessorNovell.php` ja queda protegida amb POST, CSRF, same-origin, permís d'edició i idempotència de petició. Això **no acredita encara** que la decisió s'hagi projectat al SIF.

`NovicePromotionSecretaryDecisionProjector` està implementat i té proves pròpies, però en el tall revisat no hi ha un caller executable acreditat que, després del commit de `recent_titulat.VALIDAT`, resolgui l'operació UC-111 corresponent i invoqui `projectDecision(...)` amb l'actor autenticat. El bridge servidor→SIF ja està implementat a la branca de reforç del 30/09/2026 amb HMAC, rol de gestió, lookup idempotent del legacy i API interna que resol una única operació JASOM abans d'invocar el projector. A111-03 passa a **IMPLEMENTAT_BRANCA / E2E_HTTP_LEGACY_PENDENT** fins que la suite i una prova integrada amb les dues connexions acreditin el flux complet.

# UC-024 — Matriu de proves i evidència

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-024.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-024/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-024/README.md).

ClaimPaymentService resol factura i saldo amb guard específic, construeix el cobrament i el registra; el resultat s'ha de reconciliar amb el rebut i la reclamació originals; no es crea el deute en registrar l'ingrés.

**Frontera funcional:** ClaimPaymentService i guard de saldo no acrediten entrada activa: claim-payments/register.php retorna 503 abans de validar POST, HMAC o rol.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-024 classes · contrast parcial](../../documentacio/04-casos-us/UC-024/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-024/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-024/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-024 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-024/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-024/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-024/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-024 activitats · contrast parcial](../../documentacio/04-casos-us/UC-024/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-024/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-024/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

ClaimPaymentService resol factura i saldo amb guard específic, construeix el cobrament i el registra; el resultat s'ha de reconciliar amb el rebut i la reclamació originals; no es crea el deute en registrar l'ingrés.

**Correspondència amb la fitxa:** `UC24-FLOW-001`, `UC24-COMP-001`, `UC24-FISC-001`, `UC24-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-024.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

**Revisió:** 04/10/2026 — HEAD de branca pendent d’execució final  
**Regla:** “fitxer de test existent” ≠ “test executat sobre el commit objectiu”.

| ID | Prova | Cobertura actual | Estat al tall |
| --- | --- | --- | --- |
| T24-01 | Registrar cobrament total sobre factura existent sense nova emissió fiscal | `ClaimPaymentServiceTest` | IMPLEMENTADA, pendent execució branca |
| T24-02 | Reintent idempotent mateix payload | `ClaimPaymentServiceTest` | IMPLEMENTADA, pendent execució branca |
| T24-03 | Cobrament parcial per número visible | `ClaimPaymentServiceTest` | IMPLEMENTADA, pendent execució branca |
| T24-04 | Factura inexistent | `ClaimPaymentServiceTest` | IMPLEMENTADA, pendent execució branca |
| T24-05 | Builder: import/data/mètode/usuari | `ClaimPaymentPayloadBuilderTest` | IMPLEMENTADA, pendent execució branca |
| T24-06 | Preview no muta | `ClaimPaymentPreviewScriptTest` | IMPLEMENTADA, pendent execució branca |
| T24-07 | Process no prod usa ClaimPaymentService | `ClaimPaymentPreproductionScriptTest` | IMPLEMENTADA, pendent execució branca |
| T24-08 | E2 diferent amb mateixa claim_reference | afegida a l'auditoria | IMPLEMENTADA, pendent execució branca |
| T24-09 | Mateixa claim_reference contra una altra factura | afegida a l'auditoria | IMPLEMENTADA, pendent execució branca |
| T24-10 | Mateix ingrés ja registrat per un altre canal | `ClaimPaymentReceiptResolverTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-11 | OVERPAID: bloqueig de cobrament nou > pendent | `ClaimPaymentBalanceGuardTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-12 | actor + correlation + payment_action_event | `ClaimPaymentAuditFlowTest` + contracte API | IMPLEMENTADA, pendent execució HEAD |
| T24-13 | endpoint intranet: POST/origen/permís mutació | `ClaimPaymentIntranetBoundaryTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-14 | endpoint intranet: CSRF | `ClaimPaymentIntranetBoundaryTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-15 | correu post-commit/outbox | llegat SMTP directe | PENDENT |
| T24-16 | segona quota parcial E2 amb receipt diferent | `ClaimPaymentServiceTest` + builder tipificat | IMPLEMENTADA, pendent execució HEAD |
| T24-17 | E2E UI → SIF → DB → UI sobre sif_test/sif_pre | no acreditat | PENDENT |
| T24-18 | concurrència real de dos intents del mateix rebut | idempotència/unique key existent; manca prova concurrent específica | PENDENT |
| T24-19 | handler JS llegat i variable de curs en correus morositat | `ClaimPaymentLegacyBoundaryTest` | IMPLEMENTADA; va passar en CI anterior, HEAD nou pendent |
| T24-20 | factura SIF correspon a `source_inscription_id` i IDPAG | `ClaimPaymentInvoiceLinkRepositoryTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-21 | receipt tipificat BANK_REFERENCE / DS_ORDER / PROVIDER_REF | `ClaimPaymentPayloadBuilderTest` + `ClaimPaymentReceiptResolverTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-22 | baseline legacy ha de coincidir abans d’un CHARGE nou | `ClaimPaymentLegacySyncServiceTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-23 | projecció legacy, retry ja sincronitzat i delta anòmal | `ClaimPaymentLegacySyncServiceTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-24 | API signada, rols, anti-replay i contracte server-side | `ClaimPaymentInternalApiContractTest` + `InternalApiAuthenticatorTest` | IMPLEMENTADA, pendent execució HEAD |
| T24-25 | UI feature-flagged no envia factura/actor/claimCase | `ClaimPaymentIntranetBoundaryTest` | IMPLEMENTADA, pendent execució HEAD |

## Evidència que s'ha de conservar per tancar

- SHA del commit provat.
- sortida completa de `php sif/tests/run-tests.php`;
- migracions aplicades i nom real de la BD `sif_test*`;
- payloads anonimitzats E1/E2 i UUID_PAYMENT resultants;
- comprovació de no increment de `factura_registres`/`fiscal_queue`;
- comprovació del ledger i `ESTAT_COBRAMENT`;
- prova de permís denegat i CSRF denegat a l'endpoint final;
- evidència de deduplicació intercanal;
- evidència de baseline/projecció legacy i retry `requires_reconciliation`;
- comprovació que la UI continua OFF sense `SIF_CLAIM_PAYMENT_UI_ENABLED=1`;
- evidència d'outbox/reintent de comunicació si els correus s’inclouen finalment dins UC-024.


</details>

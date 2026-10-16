# UC-006 — Fitxa funcional i matriu de traçabilitat (baseline contrastada)

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-006.** Els executors econòmics de canvi i baixa ja són al codi local. Queden superades les negacions generals de la seva existència; això no acredita ingrés o devolució bancaris ni tota la cadena acadèmica.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

> **Nota 12/10/2026:** l'avís següent recupera una revalidació històrica de #656. #655 ja consta fusionada; consultar els estats actuals abans de reutilitzar els pendents del tall antic. No acredita E2E ni desplegament.

> **AVÍS DE VIGÈNCIA (11/10/2026):** Aquest document descriu una baseline històrica i conserva les troballes de la data del seu títol. Les frases «l'executor econòmic no existeix a main», «`ECONOMIC_PENDING`/acció `economic_complete` només #217», «migracions només PR» i les corresponents etiquetes `ACTUAL/FINAL` **han quedat superades** per codi present a `main@2dcee01273b6525941218bbf787ad373ee3d2eb1`. Abans de concloure sobre UC-006, llegir la [revalidació del HEAD de l'11/10](07-revalidacio-baseline-main-2026-10-11.md). Implementat a main no vol dir provat, verificat ni desplegat. L'auditoria històrica es conserva íntegra.

**Tall de referència:** `main@6912af0207c4125d2244aacb022a9bba4e628d25` · candidatura `#217@92c232a06dbc3f8ca504b4afbc281e79dd043251`. **Estat de la fitxa:** contrastada només en els punts amb font/funció explícita; l'entrega completa depèn de runtime i evidències. Vegeu [auditoria baseline](00-auditoria-reconciliada-2026-10-09.md).

## F-006 — Contracte funcional

**Objectiu:** decidir i executar la destinació dels drets econòmics d'una inscripció quan una baixa/canvi genera devolució, saldo, compensació, no retorn o incidència, mantenint separat el tractament fiscal i l'acadèmic.

**Actors i autoritzacions:** operador de gestió autenticat; servidor intranet amb sessió, autorització del recurs i CSRF; API interna SIF amb petició signada, anti-replay i actor/rol; actor amb `manage_roles` per baixa i `write_roles` per canvi de curs; operadors de conciliació bancària/retorn només quan existeix procediment i evidència autoritativa. No es pot deduir un rol concret de producció sense la configuració desplegada. Referències: `sif/public/api/enrollment-cancellations/manage.php` L75–146 i `sif/src/Service/CourseChangeCommandService.php` L583–606.

**Precondicions:** inscripció d'origen i actor únics; import i titular resolts per servidor, procedència econòmica identificable, saldo disponible, cap decisió incompatible concurrent; fotografia de previsualització encara vigent; classificació fiscal o estat de revisió adequats; per refund extern, confirmació i evidència del canal. Per qualsevol precondició ambigua, no s'aplica l'efecte i es retorna conflicte/revisió.

**Flux principal — baixa:** consulta fitxa alumne → modal baixa → `sifBaixa.php` (preview) → `EnrollmentCancellationPreviewService::preview` → mostrar decisions econòmiques/fiscals vàlides → `confirmacioBaixaSif_DonarBaixa.php` → `EnrollmentCancellationExecutionService::execute` → efecte econòmic + auditories dins de transacció → fase acadèmica/Moodle només quan `can_apply_academic` és veritat. Fonts: JS `alumnes-baixa-sif.js` L113–416, endpoints baixes, executor L32–285.

**Flux principal — canvi de curs a main:** consulta/modifica alumne → modal canvi curs → `alumnes-canvi-curs-sif.js` → `sifCanviCursPreview.php` → `realitzarCanviCurs_CanviCurs.php` POST/CSRF/permís → `/api/course-changes/manage.php` `confirm` → `CourseChangeCommandService::confirm` → (`FISCAL_PENDING` o `ACADEMIC_PENDING`) → completar l'acadèmic. **AVÍS:** aquesta ruta actual de codi no acredita materialització dels moviments econòmics; no presentar-la com a flux final segur.

**Flux objectiu del canvi segons #217, pendent de promoció:** preview/snapshot/fingerprint + fons amb procedència → confirm (`FISCAL_PENDING` si cal) → evidència UC-005/074 → `ECONOMIC_PENDING` → reservar destí sense activar-lo → `CourseChangeEconomicExecutionService::execute` transaccional → `ACADEMIC_PENDING` → projecció legacy i baixa origen/Moodle → finalització acadèmica, comunicació i event completat.

**Postcondicions garantides només pel disseny objectiu:** idempotència del mateix fet/payload, no consum duplicat de fons, saldo/remesa vinculat al creditor, moviments econòmics confirmats amb resultat i procedència, coherència de factures/rectificacions, cap canvi acadèmic previ al commit econòmic, i continuació recuperable si falla Moodle. La cobertura real de cadascuna exigeix prova.

## Decisions, alternatives i excepcions

| Regla | Font concreta i evidència | Estat |
|---|---|---|
| Baixa amb fons: `RETURN`, `CREDIT`, `COMPENSATE`, `PARTIAL`, `NO_RETURN`, `PENDING` | `EnrollmentCancellationDecisionValidator::capabilities` L9–26; `::validate` L29–168, main blob `fae02ec950c1f561cc6cde596851b3096b9dd6a6` | IMPLEMENTAT EN CODI; proves no executades ara |
| Atribució econòmica ambigua: només `PENDING`; sense fons: `NO_RETURN`/`PENDING` | mateix validador L10–24 | IMPLEMENTAT EN CODI |
| `PARTIAL`: suma exacta al dret i almenys dues destinacions | mateix validador L60–100 | IMPLEMENTAT EN CODI |
| `COMPENSATE`: destí obligatori i diferent d'origen | mateix validador L101–111 | IMPLEMENTAT EN CODI |
| `RETURN` exigeix `refund_confirmed`, mètode, referència i data | mateix validador L119–155; no equival a consulta al proveïdor Redsys | IMPLEMENTAT COM A VALIDACIÓ DECLARATIVA; evidència Redsys NO VERIFICADA |
| Factura emesa: `NO_FISCAL_EFFECT` amb classificació UC-074; `RECTIFICATION_COMPLETED` amb UUID rectificativa; `PENDING` amb motiu | mateix validador L160–194 | IMPLEMENTAT EN CODI; productor/evidència UC-074 pendent |
| Canvi curs amb fingerprint alterat | `CourseChangeCommandService::confirm` main L38–55 → conflicte | IMPLEMENTAT EN CODI |
| Canvi curs amb factures ambigües | `CourseChangeCommandService::confirm` main L57–63 → conflicte | IMPLEMENTAT EN CODI |
| Canvi curs: preu manual sense motiu | `CourseChangeImpactClassifier::classify` L16–31, main blob `e52114a6c64b20e34d8bcff033cd03654785bcd2` | IMPLEMENTAT EN CODI |
| Refund i saldo simultanis que superen dret econòmic | `EnrollmentCancellationExecutionService` + `EnrollmentFundMovementRepository`, main / #217 | IMPLEMENTAT EN CAMÍ BAIXA; concurrència intersessió NO PROVADA |
| Error fiscal/econòmic després de confirm, reintent | `CourseChangeCommandService`, #217 `CourseChangeEconomicExecutionService`; status i idempotència | CANDIDAT #217; encara NO VERIFICAT |
| Error Acadèmic/Moodle després de commit econòmic | #217 staging, `ACADEMIC_PENDING` + event | CANDIDAT #217; E2E i recuperació NO PROVATS |

## Superfícies, accions, mètodes i dades (matriu UC → acció → codi → prova)

| ID | Pàgina/apartat/UI | Endpoint/adaptador | Servei/acció | Dades i lock/efecte | Prova/evidència |
|---|---|---|---|---|---|
| P01-A1 | `alumnes-mostrar-alumne.php` (shell; meta CSRF L10–20; JS condicional L55–62), modal de baixa | `ajax/alumnes/sifBaixa.php` POST L8–50 | API `enrollment-cancellations/manage.php` action `preview`; `EnrollmentCancellationPreviewService` | snapshot sobre inscripció, fons, factures, permís | Codi identificat; test MySQL/E2E pendent |
| P01-A2 | modal baixa; selectors econòmic/fiscal i evidència refund; JS `alumnes-baixa-sif.js` L113–379 | `confirmacioBaixaSif_DonarBaixa.php` POST L23–60 | action `execute`; `EnrollmentCancellationDecisionValidator::validate` → `EnrollmentCancellationExecutionService::execute` | `enrollment_cancellation_case/event`, `enrollment_fund_movement`, `credit_balance`, `payment`, factura rel. | Tests de baixa presents; execució actual no acreditada |
| P01-A3 | modal baixa; estat recuperable | mateix servei; `action=status` | `EnrollmentCancellationCaseRepository::findByRequestId` | actor/request ID i event | Prova idempotència/E2E pendent |
| P02-A1 | modal canvi de curs i càlcul, JS `alumnes-canvi-curs-sif.js` main L140–388 | `sifCanviCursPreview.php` | `/api/course-changes/preview.php` → `CourseChangeCommandService::preview` | cursos, tarifa, descompte, pagat, fons/factures | SIF preview codificat; verificació en navegador pendent |
| P02-A2 | botó confirmar canvi; AJAX i CSRF JS main L453–547 | `realitzarCanviCurs_CanviCurs.php` main L238–432 | `/api/course-changes/manage.php` action `confirm` → `CourseChangeCommandService::confirm` | `course_change_event`, `course_change_economic_movement`, fingerprint, `idempotency_key` | P1: a main fase ECONOMIC marcada COMMITTED sense executor canònic |
| P02-A3 | canvi curs quan hi ha rectificació | SIF `manage.php` action `fiscal_complete` | `CourseChangeCommandService::completeFiscal` | `course_change_fiscal_effect`, classificació UC-074 | Integració de productor/confirmació real pendent |
| P02-A4 | canvi curs amb diners a moure (**només #217**) | SIF `manage.php` action `economic_complete` (PR #217 L120–148) | `CourseChangeCommandService::completeEconomic` → `CourseChangeEconomicExecutionService::execute` | `enrollment_fund_movement`, `enrollment_fund_movement_provenance`, `credit_balance`, refund/pagament, event | Candidat implementat; CI/E2E i concurrència pendents |
| P02-A5 | baixa origen + alta destí/Moodle | adaptador canvi curs, main L432–551; #217 L538–821 | `completeAcademic`; `Intranet::realitzarCanviCurs_modalCanviCurs` | registre legacy `inscripcions`, referència event, Moodle, eventual notificació | main existeix però ordre econòmic P1; PR staging sense E2E |
| P03-A1 | pantalla de factura «A TORNAR» (fora de flux canònic de baixa/canvi) | flux legacy a auditar | `ManualRefundService`, `CreditBalanceService` **no inferir wiring** | factura, refund, titular i conciliació | Consumidor i prohibició de doble mutació pendents d'inventari detallat |

**Patrons de seguretat confirmats per lectura:** la pàgina de fitxa posa el token CSRF en meta; `sifBaixa.php` valida POST, permís i `X-CSRF-Token`; canvi curs comprova POST, flag de feature, sessió, CSRF, same-origin, `assertCanEdit` i fingerprint; API SIF `manage.php` autentica petició signada i exigeix rols. **No** s'ha verificat la configuració de rols/flags o el secret de producció; cap dels controls UI substitueix els del servidor.

## Matriu de fonts estàtiques amb SHA

| Fitxer | Main / original SHA de blob | PR #217 SHA de blob | Notes |
|---|---|---|---|
| `original/intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php` | `d1d6e2c7dcb756f376599d837e2e9f2d79b33fb2` | — | Historic `GET`; immutable |
| `original/intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` | `8c597b8472d55f4d365616691df91f634ce9447a` | — | Historic `GET`; immutable |
| `codi-drive/intranet-actual/js/alumnes-baixa-sif.js` | `a5af63bcdb88b6258ba4155538b817dc8b30599a` | **idèntic** | Ja existeix, no copiar de #217 |
| `codi-drive/intranet-actual/js/alumnes-canvi-curs-sif.js` | `4883b2a9e6ffe2bf6e68009ce4ee4034dc05d826` | `c3549ab4262395b801cc4c04f16023514c938b78` | Canvia contracte d'execució; coordinar amb SIF |
| `codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php` | `1bcca5256482c501106c5d4cd7c158955a11ce40` | **idèntic** | POST/CSRF ja existeixen |
| `codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php` | `ac48cd23ed0a8f4ed95a74a064d4650c6c3abf9a` | **idèntic** | No duplicar |
| `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` | `88525cee65d18c2233b9c02f6d6424449fc6a8dc` | `9230ed71caee0e2a307fa32394cc0c250dede2c6` | Conflicte amb #223 |
| `sif/src/Service/CourseChangeCommandService.php` | `540ca6be663b9806574c5f0c41702fd726da5516` | `26a04ef003c507898bd1063d83589762f5b6deb2` | Gap P1 |
| `sif/src/Service/CourseChangeEconomicExecutionService.php` | NO EXISTEIX | `20c920879653da7abd1eb36ebb72358988fb884e` | Executor candidat |
| `sif/src/Service/EnrollmentCancellationExecutionService.php` | `10e47b3ab0cd991c7344aeb3b7337e21dfa426ef` | **idèntic** | Baixa existent |

## Riscos, criteris d'acceptació i taula d'estats

| Criteri | DOCUMENTAT | IMPLEMENTAT | PROVAT | VERIFICAT | DESPLEGAT |
|---|---|---|---|---|---|
| Baixa amb decisió contextual i base econòmica | Sí, font localitzada | Sí, codi main | No en aquest tall | No de runtime | NO VERIFICAT |
| Canvi curs segura separació econòmica/acadèmica | Sí, diferencial #217 | Candidat #217, NO main | No en aquest tall | No | NO VERIFICAT |
| Refund Redsys confirmat amb font externa | Parcial | Control declaratiu; verificador extern no acreditat | No | No | NO VERIFICAT |
| UC-074 classificació fiscal / UC-005 rectificació | Dependència documentada | No acreditada la cadena completa | No | No | NO VERIFICAT |
| UML de pantalles/fluxos amb correspondència al codi | Esborrany parcial en aquesta carpeta | N/A | N/A | Revisió independent pendent | N/A |
| Concurrència, reversions i recuperació post-SIF | Escenaris definits | Candidat #217 | No en aquest tall | No | NO VERIFICAT |

**NO-GO d'entrega funcional:** sense resolució de P1/CI/E2E no donar UC-006 per completada. El merge d'aquesta **documentació auditada** és independent del merge de la implementació econòmica.

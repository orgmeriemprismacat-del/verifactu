> **CONTROL DE VIGÈNCIA (14/10/2026) — SUPERADA PER [Matriu canònica P1 WEB–PAY–SIF](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md)** pel que fa a les afirmacions «#743 només en branca», «PACK/GRUP/REGAL pendents de pantalla» i al recompte d'integració. #743, #756, #777 i #788 consten fusionades; el text antic conserva l'evidència i els límits temporals de la seva revisió, sense atorgar GO d'entorn.

# UC-014 — verificació de decisions, implementació i evidència (12/10/2026)

**Objectiu de revisió:** comprovar que les dues decisions expressament aprovades relacionades amb #713 estiguin versionades, que el codi les apliqui quan correspongui i que hi hagi traçabilitat entre especificació, proves i desplegament. Aquesta nota és una **revisió estàtica del repositori**, no una validació d'entorn.

## Decisions i font canònica

- **DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01**: pagaments compartits distribuïts per l'ordre real d'inscripció, amb saldo pendent, no per `DS_ORDER` ni per data de pagament; pagador declarat prové del formulari PAY o del registre de transferència segons el canal. La regla és a `00-control/01-governanca/registre-decisions.md` i `00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md` de **main**.
- **DEC-PAY-BILLING-CONFIRM-2026-10-12-01**: pàgina de pagament → confirmació fiscal editable → efectuar el pagament; confirmació server-side, vincle amb l'intent, reintents sense mutació i prohibició de saltar-se-la. Mateixes fonts en **main**. #713 és documental i ha quedat tancada sense fusió; la presència dels documents a main s'ha contrastat per fitxer.

## Cobertura del codi de la PR #743

| Contracte | Codi / evidència | Estat |
| --- | --- | --- |
| Pantalla de confirmació de curs SIF | `web/pagina_confirmar_facturacio_automatic.php`, `web/PagamentCursAutomatic.php`, `sif/config/pay-web-routes.php` | IMPLEMENTAT EN BRANCA |
| Validació anti-bypass abans d'intent Redsys | `web/pagina_efectuar_pagament_automatic.php`, `web/inc/CourseBillingConfirmation.php` | IMPLEMENTAT EN BRANCA |
| Captura fiscal i pagador separat en SIF | `sif/public/api/redsys/course-intent.php`, `sif/src/Service/CourseBillingConfirmationPolicy.php` | IMPLEMENTAT EN BRANCA |
| Congelar la versió en la intenció i validar reintents | `sif/src/Service/RedsysCoursePaymentIntentService.php`, `SifRedsysCourseIntentClient.php` | IMPLEMENTAT EN BRANCA |
| Constructors de factura curs/USOC alumne i Alumne PrisMa | `LegacyCourseInvoicePayloadBuilder.php`, `LegacyUsocInvoicePayloadBuilder.php`, `PrismaStudentCourseCheckoutService.php` | IMPLEMENTAT EN BRANCA |
| Proves de contracte | `web/tests/uc014_billing_confirmation_test.php`, `web/tests/uc014_billing_checkout_wiring_test.cjs`, `sif/tests/run-course-billing-confirmation-pure.php` i tests integració | ESCRITES, SENSE PASS ACREDITAT |
| Release FTP | `sif/config/pay-domain-deployment.json`, `sif/config/pay-web-dependencies.json` | FITXERS DECLARATS, NO DESPLEGATS |
| Cobertura PACK/GRUP/REGAL/TALLER i antiga via 0/0 | `10-auditoria-confirmacio-facturacio-altres-canals-2026-10-12.md` | PENDENT D'IMPLEMENTAR |
| Proves servidor, MySQL 8, Redsys, callback, worker, PDF/QR, AEAT | No hi ha evidència d'entorn d'aquesta PR | PENDENT |

**Límit funcional:** la pantalla online no és un pas per a les transferències manuals; aquestes han de conservar la procedència declarada per l'operador i la traça de transferència. El repartiment PACK/GRUP per ordre d'inscripció és una decisió aprovada, **no una prova que tots els workers i adaptadors ja l'apliquin**.

## Reconciliació amb main

S'ha creat un merge commit de branca `64af02eefdba19aebd8474663b75189fa9940b4b`, amb `main` en segon parent (`96a329d88cc030261c330b666640220c8f71f491`). La comparació del merge-base va retornar **set fitxers nous a main, cap solapament** amb els fitxers de #743. Després, GitHub informava `mergeable=true`, `behind=0`; la PR segueix en esborrany.

## CI — no interpretar falsos errors com execució de proves

El commit de reconciliació ha generat workflows, alguns marcats `failure`. Comprovats:
- `PAY domain boundary` run `38202464917`, job `114658624353`: **0 passos retornats**.
- `SIF PHP MySQL tests` run `38202464745`, job `114658623763`: **0 passos retornats**.
- `UC-014 SIF course checks` run `38202464816`, job `114658624102`: **0 passos retornats**.

**Conclusió:** aquestes dades no acrediten execució de PHP lint, tests PHP, MySQL ni Redsys i tampoc són una evidència tècnica de defecte funcional. No marcar els tests com PASS ni com FAIL del codi sense passos/logs.

## Criteri de tancament i responsable d'acció

- Mantenir **NO-GO** per a fusió funcional total, activació PRE/PROD i paquet FTP fins que el circuit aplicable estigui verificat.
- Revisar NIF/CIF i destinatari fiscal real, canvis amb intent en vol, reintents i rebut mixt amb factura prèvia.
- Completar connectors per PACK/GRUP, REGAL i TALLER preservant destinatari(s) fiscal(s), import, origen del pagador i idempotència.
- Assegurar que el PDF/QR emès incorpora el mateix destinatari immutable de la confirmació.
- Quan WEB-DEV/PAY-DEV i `sif_dev` tinguin les fonts i dades sintètiques mínimes, executar comprovacions sense CLI de hosting mitjançant els punts HTTP de preflight autoritzats i, si escau, PHP via eines locals; l'accés de la responsable al hosting és **FTP**.
- Comunicar aquesta decisió i aquesta matriu per correu a la responsable, com a recordatori de revisió abans de marcar-la completada.

**Estat documental:** DOCUMENTAT a main. **Codi:** implementat parcialment a #743, no fusionat. **Proves:** no acreditades. **Desplegament:** no.

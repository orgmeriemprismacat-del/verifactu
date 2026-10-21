# UC-058 · Rebase selectiva del worker CURS sobre main e97d239b

**Tall de GitHub:** 21/10/2026, base `main@e97d239b3d015990aad70b7411b7ee55629d55ae`. **Candidat:** PR [#969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969), font `c9e48bb71ac60455d40ec32f5fef6dc1f988c532` arxivada a `archive/uc058-course-pre-rebase-20261021-c9e48bb7`.

Entre `main@c9b69d6da6f746131402725da030fc81cc83a681` i la base vigent hi ha **34 commits nous, 29 paths**; cap fitxer funcional/de documentació UC-058 propietari de #969 no és modificat per aquests commits. El canvi a `sif/config/pay-domain-deployment.json` és de l'altre front i es preserva íntegre; aquest manifest només es toca en la propietària #1020. La rebase de #969 ha estat reconstruïda sobre main amb fitxers de codi/test exactes de la font. L'únic registre global, `00-control/01-governanca/registre-decisions.md`, queda amb el text de main SHA `334080c60b6196afdd782317c412134e278f18b3` intacte i el bloc dels dos acords UC058 afegit una única vegada.

## Codi de la candidata i resultats del recorregut

- Productor `sif/src/Service/CoursePaymentNotificationService.php` (blob `1203153a67ea95d7d502e8fe83210497f621d4fe`): només després de liquidació SIF i projecció de cobrament WEB, `COURSE_PAYMENT_CONFIRMED` v1 amb `DS_ORDER`, matrícula, `IDPAG`, `UUID_FACTURA` i `UUID_PAYMENT` i clau idempotent. Replay de cobrament congela `confirmed_amount`, `projected_payment`, `remaining_after` i `payment_status` històrics.
- Worker `sif/scripts/process-course-notification-outbox.php` (blob `03f780f159c691f27ab00987d0b89d6c1c650308`): terminal sense WEB/SMTP; `PENDING` exigeix v1, entorn admès, opt-in operatiu, destinatari WEB i hash vigent. `--dry-run` acaba abans de PHPMailer/claim/CHARGE i és només prova de plantilla/destinatari. L'enviament real valida el `CHARGE/CONFIRMED/REDSYS` i `course_payment_fiscal_link` que acredita matrícula, factura, pagament i import exacte **abans del claim i després del claim abans d'SMTP**. Lot fix de 20: error preclaim informa i continua sense tocar PENDING; postclaim conegut es completa `FAILED/PRE_SEND_CONFLICT` sense SMTP; resposta de SMTP ambigua o `false` deixa `SENDING` sense reintent automàtic.
- Contracte `sif/tests/Contract/uc058-course-preclaim-pure.php` (blob `a2652a6e162b7045eff569b7a3f274599ab9794e`), i runner `sif/tests/run-uc058-worker-preflight-pure.php` (blob `9a5d66745a6739dd341a0ed1ee6520553700eeb7`): controls escrits d'ordre, seguretat, CHARGE i vincle fiscal, PDO/PHPMailer sintètics, inclosos dos perfils de deriva postclaim; cap socket real. No executats en PHP.
- Dossier de defecte i correcció: [2026-10-21-fiscal-link-delivery-guard.md](2026-10-21-fiscal-link-delivery-guard.md), amb origen a `RedsysCourseSettlementHandler::completeInTransaction` de main.

## Abast i dependències

`course_payment_fiscal_link` és una taula canònica del SIF; la seva existència en el repositori **no** demostra que la migració estigui aplicada en DEV/PRE/PROD. La verificació nova és exclusivament SELECT i falla segur abans d'SMTP si l'esquema no hi és. #903 és un rebut manual separat, #976/#1099 continuen el front GRUP, #902 transport PACK/REGAL ja a main. #1020 conté inspector read-only i declaració additiva de dues rutes al manifest PAY **en branca**, no integrat.

**PASS:** contrast textual/estructural V8 de 37 controls sobre els blobs propis, fitxers de codi preservats, cap canvi fiscal transversal. **NO EXECUTAT expressament:** lint i runners PHP/Node, MySQL8 concurrència, SMTP fictici en PHP i real, builder PAY, permisos d'host, Redsys, AEAT, PDF/QR, E2E. No transformar un PASS estructural en PASS runtime ni la candidata en GO d'entorn.

**Estat:** desenvolupament curat a #969, però **OPEN/DRAFT i NO-GO d'integració/release**. Sense merge, DDL, flags, FTP ni desplegament.

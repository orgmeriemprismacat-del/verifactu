# UC-058 — Enviament de confirmació amb AEAT ACCEPTED_WITH_ERRORS

Data: 13/11/2026. Abast: notificació fiscal del pagament de CURS i el diagnòstic postpagament del SIF.

## Criteri fiscal

L'AEAT distingeix `Aceptado`, `AceptadoConErrores` i `Rechazado`. Un registre acceptat amb errors **consta registrat**, encara que necessita subsanació o, si escau, rectificació de factura. No es pot modificar el registre original: la correcció s'ha de documentar amb un registre nou conforme al mecanisme fiscal aplicable.

Font oficial: https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf (apartat 9.1.2, pàgina 56).

## Política de confirmació del pagament

| `factura.ESTAT_AEAT` | Correu de confirmació fiscal CURS |
| --- | --- |
| `ACCEPTED` | Pot continuar amb les verificacions de cobrament, destinatari i PDF |
| `ACCEPTED_WITH_ERRORS` | **També** pot continuar amb aquestes verificacions, sense esborrar la incidència fiscal |
| `PENDING`, `QUEUED`, `RETRY`, `PROCESSING` | `WAIT_AEAT`, no s'envia encara |
| `REJECTED`, `REVIEW`, `DEAD_LETTER`, `ERROR`, `NO_VERIFACTU` | `REVIEW_AEAT`, no s'envia encara |

No s'envia si falta qualsevol altra evidència: CHARGE Redsys confirmat, identitat fiscal immutable del destinatari, factura `ISSUED`, PDF privat `READY` amb hash verificat i autorització del destinatari. El PDF original no s'altera ni es regenera per superar el control.

`CoursePaymentFiscalMailAttachment::isAeatRegistered()` és el predicat únic per a la preparació de l'adjunt i el `PostPaymentPipelineInspector`, que mostra `requires_subsanation=true` per als acceptats amb errors. La gestió d'incidències i la subsanació van per un circuit fiscal diferent i continuen pendents; aquest canvi **no** modifica estats de `factura`, `fiscal_queue`, `factura_registres` ni fa cap reenvament AEAT.

L'outbox d'email manté el mateix `UUID_NOTIFICATION`, destinatari i idempotència; `SENDING` ambigu no es reintenta i `SENT` no es reenvia. Els correus de pagament encara requereixen el worker de correu activat amb SMTP QA a DEV.

## Evidència i proves

- Prova sintètica sense MySQL ni SMTP: `sif/tests/run-uc058-aeat-accepted-with-errors-mail-no-db.php`; comprova que `ACCEPTED` i `ACCEPTED_WITH_ERRORS` passen a `WAIT_PDF` si no hi ha cap PDF, mentre que `REJECTED` i la resta d'estats no arriben a llegir els documents.
- Diagnòstic real de DEV després del desplegament: `scripts/comvive-postpayment-pipeline-inspect.php`, o consulta `notification_outbox`/factura filtrada per `DS_ORDER`.
- Una prova positiva de SMTP requereix PDF autoritzat, `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED=1`, bústia QA configurada i perfil `web_dev.params.autentificacioPagament` vàlid.
- La PR principal de format original i BCC obligatori a Resguard (#1747) és un canvi separat; aquesta correcció de l'estat AEAT ha de poder arribar a `main` independentment.

Estat: implementació en branca, pendent d'execució de proves PHP/MySQL/SMTP reals al servidor. No significa que s'hagin enviat correus.

# DEC-INTRA-FAC044-AUTOMATIC-INTAKE-2026-12-26-01 · v1.0

> **SUPERADA PARCIALMENT PER** [DEC-FAC044-ACCIO-INTRANET-2026-12-28-03](DEC-FAC044-ACCIO-INTRANET-2026-12-28-03.md): l'acció ordinària autenticada d'INTRANET substitueix els artefactes i crons d'aprovació/incorporació de les noves peticions directes i baixes individuals de rebut directe únic i factura exclusiva. Es conserven els circuits antics, abans aprovats, per a recuperació i abast no adaptat.

**ACORDADA expressament per Meriem, 26/12/2026**: «revisa i connecta tots els productors automàtics de gestió de devolucions, elimina l'opció d'incorporar peticions manualment de la interfície i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag».

## Abast i regla

La safata FAC-044 mostra els expedients canònics. La incorporació de peticions acreditades des de la UI de #2213 i la cua de #2332 queden **SUPERADES PER DEC-INTRA-FAC044-AUTOMATIC-INTAKE-2026-12-26-01** en el seu pas humà d'incorporació; no se superen les decisions de fonts independents, titularitat, idempotència, rectificatives, reserva o ACL. La gestió i decisió econòmica posterior, l'evidència signada d'un retorn i la conciliació es mantenen. Crear una reserva no retorna diners ni emet una factura.

- Baixa: EnrollmentCancellationReservation usa PendingRefundCases.
- Canvi: TransitionalCourseChangeFunds usa PendingRefundCourseChange amb reserva prèvia. La continuïtat del propietari UC071 (#2221) encara té validacions/implementació obertes.
- Anul·lació massiva: CourseCancellationNativeProducer i reconcileCourseCancellationChild mantenen el handoff natiu CUR010 i l'ACK UC006.
- Cobrament tardà després de baixa: CancellationLateReceiptHandoff usa reserveApprovedDirectRequest.
- EXCESS/DUPLICATE/PRICE_REDUCTION: les dues fonts independents signades ja publicades a SIF són la cua canònica. Nou consumidor privat PendingRefundAutomaticIntake que llegeix, repeteix preflight, transmet el token actual i reutilitza l'expedient existent. No inventa fets comercials, imports, titularitats ni proves.

## Execució i límits

Candidat exclusivament DEV, sense noves taules, flags, DDL, canvi de permisos, activació de crons ni execució en entorns físics. El procés privat `intranet/scripts/sync-pending-refund-intake.php --actor=svc-fac044-intake` comprova ACL vigent de l'actor tècnic reservat i l'entorn intra_dev; sense `--apply` només consulta. Amb `--apply`, només quan els gates ja existents estan autoritzats, consumeix la cua signada amb les mateixes fronteres HMAC i owner de SIF. Cal aprovisionar el compte tècnic real amb permisos READ+WRITE i concessió independent de cada petició (no es crea ni es concedeix ara), i programar-lo privadament en la finestra de vigència de les proves. No s'impersona cap treballador.

**Pendent de codi:** acreditar i publicar automàticament als productors comercials reals els excessos, duplicats i reduccions quan el fet és verificat i la procedència exacta és independent. L'existència de dues CHARGE o d'un callback repetit no ho acredita; una reducció requereix canvi efectiu i evidència immutable UC090. El consumidor només connecta peticions ja acreditades; no es declara que tots els detectors estiguin connectats. Revisar els propietaris de PACK/GRUP/USOC/REGAL sense duplicar lots ni ometre els especialistes. No es declara acceptació física, fiscal, ni GO.

## Proves

PHP WASM lint dels cinc fitxers PHP canviats, dues proves pures (ACL i cua), Node check i projecció DOM simulada PASS. MySQL, HTTP autenticat, crons i signatures reals no verificats; proves físiques pendents. Mode transitori, flags intactes.

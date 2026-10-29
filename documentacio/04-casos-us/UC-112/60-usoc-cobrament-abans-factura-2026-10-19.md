# UC-112/60 · USOC: impedir nova ordre si hi ha cobrament confirmat — 19/10/2026

**Codi de candidata:** [PR #1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181), propietaris d'origen #1096 CURS i #1098 runtime especialitzat. Base de codi `main@2e896a69ed75921cf65d157b1264f8590341eec5`. No és una fusió a main.

## Defecte funcional

Després del `UsocCommercialStager::stageStudent()` i la relectura bloquejada amb `CommercialOperationRepository::findByUuid(..., true)`, el flux `RedsysCoursePaymentIntentService::createUsocIntent()` només comprovava `UUID_FACTURA`. Si un `payment_transaction` havia quedat confirmat i relacionat per `UUID_PAYMENT` però la factura encara era pendent, el controlador podia arribar al reús de la intenció o a un nou pagament. El guard bancari de cinc fonts ja integrat a la mateixa candidata ajuda, però el punter comercial confirmat no ha de dependre d'una projecció de DS_ORDER.

## Correcció

Afegit `assertUsocCommercialUnsettled(array $operation)` al servei especialitzat, invocat després de llegir l'operació bloquejada i **abans d'inspeccionar `UUID_INTENT` o oferir una ordre**. Rebutja amb conflicte 409 quan qualsevol `UUID_PAYMENT` o `UUID_FACTURA` és no buit; permet només operacions sense cobrament ni factura. No s'escriu una factura, no es modifica la matrícula, no es crea cap ordre nova per aquest guard i no es toca `UsocCommercialStager` ni el flux d'entitat USOC.

## Regressions afegides

Dins del runner de la candidata `sif/tests/run-uc112-specialized-bank-reuse-no-db.php`, prova aïllada del mètode real via `ReflectionMethod`:

- Sense punters; amb NULL; amb `''`: autorització per continuar les altres comprovacions.
- `UUID_PAYMENT` present i factura absent, `UUID_FACTURA` present i pagament absent, ambdós presents, valors amb espais: conflicte 409.
- Control estructural: la crida al guard es troba després de relectura de l'operació i abans de la branca de reús.

**Proves d'execució no acreditades en aquest canvi:** runner complet de PHP contra les classes exactes, 12/37 subprocessos de la porta selectiva, MySQL8, callback signat, Redsys, worker, AEAT/PDF/SMTP i DEV/PRE. Les regressions estan escrites, però no es declaren PASS de runtime.

**Estat:** funcionalitat complementària IMPLEMENTADA EN CODI DE CANDIDATA. No s'ha fet merge, migració, FTP, activació de flags ni desplegament. DEC-UC112-RENEWAL i la pausa UC-115 segueixen vigents.

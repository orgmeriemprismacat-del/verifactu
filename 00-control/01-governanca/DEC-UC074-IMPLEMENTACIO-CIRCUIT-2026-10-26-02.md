# DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02

- **Estat:** ACORDADA expressament per la responsable, 26/10/2026.
- **Font:** «implementa tot el que fa falta per donar per implementat aquest cas d’us».
- **Abast:** implementar el circuit comú UC-074 i el consumidor de revisió de factures, segons [criteris acordats](DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md). Baixes i canvis romanen als seus UC. Les comprovacions del hosting es faran quan la responsable pengi el codi.
- **Branca pròpia:** `feat/uc074-common-workflow-20261026`, base `7b29731d544cb33d945731b5d9a22ca4e6efe74a`. Main observat `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; no s’ha fusionat.

## Dependències i límits

Es consumeixen selectivament les aportacions propietàries de #1296 (`77adaea33b8486e056159073189d4f3dee6d2c5c`, guard de versió) i #1313 (`7039d528ede10dc7e7fee99a364fef8d7d8ed7d2`, productor NO_FISCAL_EFFECT). Són dependències obertes, no integrades implícitament a main; no es reescriuen polítiques alternatives. #880 (`ce3f64160f71cb7ff30f89475e36744d76fcb600`) conserva la propietat d’UC-005/imports/adaptador. Les correccions de projecció de lectura i el snapshot d’aprovació es limiten al contracte necessari del circuit comú. La prova de composició ha necessitat preservar el `source_fingerprint` ja verificat a `RectificationCommandService::prepare()`, que el normalitzador descartava abans del commit: correcció de frontera amb #880, sense nova regla ni reimplementació d’UC-005.

La implementació afegeix estat durable sobre `sif_audit_event` existent, proposta immutable, confirmació amb permisos revalidats, adaptadors als executors existents i represa idempotent. No introdueix una classificació jurídica automàtica nova: reutilitza la política canònica; casos sense regla/font suficient són REVIEW_REQUIRED. La revisió manual explícita de rectificació reutilitza el validador existent. UC-004 i les incidències UC-008/081 són dependències no disponibles/en curs, amb sortida de revisió explícita.

No es creen devolucions bancàries ni es modifiquen inscripcions, Moodle o notificacions. No es copien monòlits ni s’editen `original/` o `codi-drive/`. No s’autoritza merge, desplegament, FTP, execució de migracions o activació de flags. Els flags nous queden OFF per defecte.

**Alternativa descartada:** classificador fiscal a la pantalla, crides directes als writers antics, duplicació de les PR propietàries o certificar un executor extern per la mera connexió.

**Estats:** DOCUMENTAT; IMPLEMENTAT en aquesta branca dins les sortides suportades i límits documentats; PROVAT LOCALMENT (22 suites PASS, 0 FAIL finals; evidències al dossier); VERIFICACIÓ D’ENTORN AJORNADA; DESPLEGAT NO. Les sortides sense productor autoritatiu suficient queden en revisió explícita; no s’inventen ni es certifiquen els UC externs.

## Addenda — autorització posterior de fusió

**SUPERADA PER [DEC-UC074-FUSIO-2026-10-26-03](DEC-UC074-FUSIO-2026-10-26-03.md) només la restricció anterior de merge.** La responsable indica ara que cal fusionar la branca amb main. La resta de límits (flags OFF, cap deploy/FTP/migració, hosting ajornat i sortides externes no certificades) continua vigent.

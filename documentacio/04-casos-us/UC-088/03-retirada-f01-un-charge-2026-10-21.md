# UC-088 · Retirada del planificador F-01 amb un sol cobrament (21/10/2026)

**DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01 — vigent a main.** Cada CHARGE / DS_ORDER / UUID_PAYMENT cobreix exactament un receptor fiscal. Un IDPAG pot agrupar inscripcions, però els receptors fiscals diferents exigeixen pagaments **separats** amb traçabilitat i imports conciliats.

## Retirada selectiva del disseny superat

L'adaptador `sif/src/Repository/PackMultiRecipientLockedCoverageRepository::planLocked` històric podia preparar particions de diferents receptors per un mateix `DS_ORDER`. Encara era una via només en DEV/TEST, amb un flag OFF, no un executor acreditat. **El nou codi propietari #856 rebutja explícitament amb SifException 409 a l'entrada, abans de consultar PDO, fins i tot amb flag ON.** Això evita que una futura configuració reactivi un contracte fiscal funcionalment retirat. No s'eliminen els auxiliars, plans i proves de l'històric, però la ruta d'adaptació de dades queda inutilitzable.

La prova `sif/tests/run-uc088-retired-one-charge-multirecipient-no-db.php` prepara una PDO sintètica que falla en qualsevol `prepare/query` i repeteix la crida en quatre combinacions d'entorn/flag. Per a totes s'espera `409` sense consultar SQL. **Runner preparat a la PR propietària; execució nativa amb checkout complet pendent.**

Aquesta retirada és **una barrera de compatibilitat**, no una implementació de pagaments fraccionats. El substitut haurà de comprovar receptor fiscal de cada cobrament, consentiment signat, quotes/assignacions en cèntims, cobertura fiscal prèvia, distinció pagador/receptor, locks, idempotència, reintents, custòdia i notificacions. No es poden activar `SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED` ni flags associats per reobrir la via antiga. Es conserva el codi de pantalla PACK #1194, guard preintent #1199, i 7×503 d'UC069. **No-GO fiscal/d'entorn** fins a proves i autorització separada.

# UC-027/072 — guards fiscals incorporats com a codi preparatori (11/10/2026)

## Estat exacte

Aquest lot porta **només** els dos guards purs de la PR #516, els tests unitàris i el runner de proves, sense modificar `EnrollmentCancellationExecutionService` ni `EnrollmentCancellationDecisionValidator`. No s'ha activat cap comprovació nova sobre devolucions, factures, rectificatives ni baixes operatives.

- `CancellationNoFiscalEffectEvidenceGuard`: una decisió `RECTIFICATION` no pot servir com a prova de `NO_FISCAL_EFFECT`; cal `source_uc=UC-74`, origen correcte, estat, política i fingerprint presents.
- `CancellationRectificationEvidenceGuard`: exigeix classificació `RECTIFICATION` i concordança R1/R3/R4, modalitat de rectificació i factura original.
- Tests nous: 8 mètodes pures als dos guards. Runner `php sif/tests/run-cancellation-no-fiscal-effect-pure.php` també executa la suite existent del validador UC-027.

## Requisits per activar-los (NO-GO)

1. Executar el runner en un checkout exacte del nou HEAD amb `php -l`; posteriorment reproduir MySQL 8 de test en BD descartable i incloure baixa amb factura/no pagada, baixa USOC/GRUP/PACK i casos R amb decisió i relació.
2. Portar els canvis del validador i de l'executor originals de #516 **selectivament sobre el main vigent**: mantenir totes les correccions de deute, refunds i concurrència.
3. Crear el productor UC-074 explícit de `NO_FISCAL_EFFECT` o acceptar `REVIEW_REQUIRED` per a casos encara sense aquesta decisió; mai interpretar l'absència de pagament com a absència d'efecte fiscal.
4. Recalcular el fingerprint de font sota lock i validar causalitat de la R amb **aquesta** baixa, resultat fiscal i imports; els guards actuals encara no ho fan.
5. No desplegar ni activar AEAT o devolucions fins a proves PRE, permisos i revisió funcional.

**La PR #516 no queda substituïda ni completada per aquest lot.** Només s'ha integrat codi preparatori, no la correcció funcional P0.

# Cobraments manuals i replay de reclamacions — #543/#393

13/10/2026. Base main fde66ab009a38f00b3b4079fbe657ab885dbabcf; fonts #543 dbb82b4307e5077e259b3ad7c987e88fb8c19556 i #393 1a30673c76bed3bdcb316fbb3a8d2e83ea020695. DRAFT / NO-GO.

92 paths font:39 blobs exactes a les rutes indicades (20 #543,19 #393; tres dossiers #393 reubicats a documentacio-pendent-validacio/UC-012/font393),20 main preservats,8 reconciliats,21 legacy pendents,4 docs històrics preservats exactes en font393/ en lloc de restaurar les rutes suprimides de main. 55 paths de diff amb runner/dossier/manifest/log. Main PaymentRepository/PaymentService i proves modernes es conserven exactes: no es restaura el snapshot antic que perdia guards de rebuts, savepoints aleatoris o imports SQL exactes. Els deltes diferents d'aquests nou paths continuen explícits a #738, sense afirmar que main els absorbeix íntegrament.

Els serveis nous d'atribució de #543 i el lifecycle/repositori de reclamacions de #393 es reuneixen al candidat. EnrollmentFundMovementRepository i ClaimPaymentBalanceGuard reconciliats additivament, preservant guards monetaris de main; compatibilitat de callers/mapping encara pendent. Config combina dashboard actual i debt_claims desactivat. Cap nou flag activat ni regla fiscal. El canvi d'atribució corregeix un error PHP real de la font: arrow function void que retornava usort; ara closure void sense retorn. Tres casos executen el comparador real: ordre de files equivalent, import diferent i línia diferent.

## Frontera i deltes

La pàgina/AJAX de workspace i les API claim-payments/debt-claims retornen incondicionalment503 JSON abans de dependències/sessió/config, sense flag de bypass. La restitució del cutover requereix reconciliar sessió/rol/CSRF, escriptures/ledger, dependencies i proves reals. 21 paths codi-drive de #393 no es modifiquen ni es copien en bloc: source heads,branches i blobs al manifest, deltes a #705/#717. #738/#751 conserven tota la feina històrica #215/#386/#242 i workspace/atribució sense cobertura íntegra acreditada. Les quatre docs de rutes antigues suprimides es preserven en carpeta pendent de validació. No confondre expedient UC012 amb deute universal, revocació PAY o baixa; circuits PACK/GRUP actius i #475 continuen separats.

Migracions de reclamacions/cancel·lació d'outbox exactes, no aplicades; esquema efectiu i notificacions han de contrastar-se amb #820 avant qualsevol integració runtime. Cap SMTP/outbox real executat. DebtClaimPaymentReplayInvariant es conserva a main actual (34 casos), no es torna a una versió anterior de31.

## Evidència

PHP8.3.6:102 comprovacions PASS (29 rebuts externs,34 invariants,19 servei/repositori amb PDO SELECT-only,12 fronteres CLI aïllades,5 gateway/transacció amb fixtures,3 comparacions d'atribució).64 lint PHP i sintaxi JS PASS.100 blobs font/base/main descarregats exactes;15 dependències de main amb SHA exactes. Les 21 fonts legacy tenen SHA d'arbre, no prova PHP/E2E nova. Les fronteres es proven amb inclusió CLI, no HTTP real. No MySQL/DDL/SMTP/HTTP/hosting/FTP/import/deploy. DOCUMENTAT/IMPLEMENTAT a candidata, PROVAT local acotat, VERIFICAT integritat i seguiment dels deltes, DESPLEGAT no.

Tancament de #543 i #393 ADMINISTRATIU amb deltes explícits, no cobertura funcional completa ni descart. DEC-PR-HYGIENE-2026-10-12-01. Preservar branches,heads i ascendència; no fusionar funcionalment a main amb aquesta higiene.

# UC-087/25 — Barrera PACK prèvia a l'intent: receptor únic per cobrament (21/10/2026)

**Propietària del guard:** [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) `RedsysPackPaymentIntentService.php@3f7a20e3d839cefde7578e384d9683d1d85dc680`.  
**Base de promoció selectiva:** `main@844e803ffcab6441009ae0c2c42e2b9fa94f2a93`.  
**DEC-UC088 vigent:** un `UUID_PAYMENT`/CHARGE té **un únic receptor fiscal**; receptors diferents dins del mateix `IDPAG` exigeixen **pagaments separats**. Cap `DS_ORDER` compartit per dos receptors.

## Codi i recorregut
En `sif/src/Service/RedsysPackPaymentIntentService.php`, immediatament després de comprovar que `snapshot` és un array no buit i **abans de llegir PACK, validar el consentiment signat, obrir locks, fer staging o reservar un intent Redsys**, es crida `self::assertNoUntrustedFiscalRecipients($snapshot)`. És la mateixa funció privada de #856, copiada **literalment** sobre el fitxer actual de main; es preserven constructor, lògica d'intents, custòdia bancària i canvis integrats a UC112.

La funció rebutja camps `confirmed_pack_recipients`, `recipient_map`, `billing_by_inscription` o altres mapes fiscals presents al root, i substitucions `billing`, `recipient_key`, `fiscal_recipient`, etc. en cada `items[]` o en `items[].inscription`, fins i tot si el valor és nul. No tracta les dades del navegador com a verificació fiscal. Preserva el `confirmed_billing` únic generat pel policy fiscal signat existent en un pas posterior; no altera aquest policy ni produeix nous pagaments.

**Important:** és una barrera defensiva; **NO implementa** repartiment de fraccions per receptor. Si l'operació necessita més d'un receptor real, el cobrament conjunt continua fail-closed fins que el front propietari implementi pagaments separats amb imports i cobertures atòmics. No fusionar `#856` íntegrament: la seva versió de `PackMultiRecipientLockedCoverageRepository::planLocked` i els planners anteriors permeten preparar múltiples receptors sota un mateix `DS_ORDER`, en contradicció amb DEC-UC088. El guard genèric de main segueix protegit per la bandera `SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED` (OFF); **cap bandera ha estat activada**.

## Proves
- **Revisió estàtica de fonts GitHub:** el mètode nou coincideix literalment amb el de #856; crida inserida abans de `$pack` i del staging a main; no hi ha altres deltes de producció. No es toca `codi-drive/` ni `original/`.
- **Runner pur nou** `sif/tests/run-uc087-pack-recipient-map-preintent-no-db.php`: usa `ReflectionMethod` de la classe de producció per fer 2 controls positius + 9 camps root rebutjats + 11 camps item i 11 camps inscription rebutjats = **33 comprovacions preparades** sense PDO ni xarxa.
- **NO EXECUTAT:** runner PHP natiu del checkout complet, PHP unitari bancari, MySQL8/locks, Redsys, HTTP, XML/AEAT, PDF, SMTP i entorn. Proves ajornades fins a fase autoritzada. Una inspecció estàtica no equival a haver executat el guard.

**Dependències no integrades:** retorn/estat PACK #1006, fraccions i assignacions per receptor #856/#1099 reavaluades per DEC-UC088, UC128 #945. IDOtro OFF, rutes 503 UC069 intactes; cap DDL, FTP, flags, secrets, dades reals, cobrament o desplegament. **Codi defensiu integrable; UC global encara PARCIAL / NO-GO d'activació.**

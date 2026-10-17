# UC-020b · Selecció compatible amb formulari i no-acumulació segura

**Data:** 17/10/2026 · **PR #973 DRAFT** · main SHA `b34fd91cb226e69cd621e8b52eb0a2aaa853eeb0`.

El formulari canònic `mostrarInscripcions.min.js` inicialitza `pagFrac='no'`. El primer writer documental provisional rebutjava exactament aquest valor, perquè només admetia `No`, `NO` o `0`: la matrícula sensible no fraccionada fallaria fins i tot amb les flags habilitades.

El writer ara admet el valor real `no`, però continua rebutjant explícitament `yes`, `1`, valor buit, malformat i altres formes no confirmades. L'exclusió de Carnet Jove, USOC, docent novell, descomptes simultanis, promocions, saldo i fraccionament s'ha consolidat a `web/inc/UC020bPendingSelectionGuard.php`. No s'interpreten els flags del navegador com a elegibilitat documental; aquesta decisió continua al SIF d'UC116.

La classe nova s'invoca en `UC020bPendingEnrollmentWriter` després de confirmar la categoria i **abans** de la consulta a la base WEB, GET_LOCK acadèmic, reserves o INSERT. El codi continua sota els flags DEV OFF, sense inferir rol, dret fiscal, pagament o plaça.

**Tests executats:** `web/tests/uc020b_pending_selection_pure.php` 51 PASS / 0 FAIL i dos `php -l` PASS en PHP 8.4.24. SHA de fitxer real comparat amb Git: classe `864e5fda6621d64c51c49ad34e9c8e6e9a2caeb2`, runner `b5307353920aec5b056ce0192202966f244a8df7`. Cobreix quatre categories, el literal no, variants legítimes no fraccionades, denegacions per combinació, categories/flags malformats i imports no relacionats.

També s'ha fet estricta la verificació UUIDv4 del client INTRANET `SifInternalSensitiveDiscountIntakeClient`, harmonitzant-la amb el resultat de l'API SIF. Els nous casos d'aquest client i del FakePDO d'alta WEB **estan versionats però no s'han executat en aquesta passada**.

**NO EXECUTAT:** FakePDO íntegre de matrícula WEB, MySQL InnoDB, HTTP real, HMAC real, sessió, navegador, SMTP, AEAT, Redsys, DEV/PRE i desplegament. No es dóna cap GO; la UC continua parcial.

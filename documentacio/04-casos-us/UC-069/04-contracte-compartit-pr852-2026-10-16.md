# UC-069 — Delta al front propietari #852

**Main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Pare #852:** `0ea489d3a2e9fb3e01a5a84c448eacc77bfa6506`. Continuació coordinada d'UC-069, sense nova PR competidora ni substitució completa de serveis des d'una branca antiga.

## Canvis limitats als fitxers compartits propietat de #852

1. `intranet/SifInternalApiClient.php`: els mètodes UC004 accepten un últim argument opcional `array $fiscalContext`. Preview admet província declarada, sense produir acceptació; confirm exigeix `confirmed_fiscal_snapshot === true`. El client normalitza província i rebutja camps aliens abans del transport. Consentiment i província formen part del JSON **abans** de calcular HMAC. No s'infereix consentiment d'un fingerprint. Capacitat pública `UC004_FISCAL_CONTEXT_VERSION=1` per impedir que el proxy passi arguments ignorats per un client antic.
2. `sif/src/Service/InvoiceService.php`: només per payload UC004, també els callers directes entren a `InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer`, propietat #944. Callback absent en entorn real → 403; callback buit → falta d'evidència abans del commit. Sense la dependència instal·lada, el nucli falla tancat en entorns reals. Es conserva l'excepció `test/testing` sintètica preexistent i els contractes de les altres famílies. La verificació del wrapper s'executa dins del callback ja usat pel nucli en alta/replay/recuperació de duplicat.

La resta dels dos fitxers es conserva sobre els blobs exactes del HEAD de #852: no es perd el treball escolar, els guards de caducitat o les millores de main que ja hi figuren. **No es toca fiscalitat escolar ni s'amplia aquest lot a F-03.** #944 conserva el proxy, el dispatcher, el gate i la persistència UC-069. Les dues PR requereixen consolidació conjunta abans de GO; publicar-les no les integra.

## Proves executades

- `php -n intranet/tests/test-uc069-signed-context.php`: **18 PASS** amb interceptació HTTPS en memòria. Signatura calculada pel client real; no TLS ni connexió HTTP real.
- El mateix runner amb `UC069_COMMAND_ROOT` apuntant a la candidata #944: **21 PASS**, inclou el dispatcher real, província normalitzada, confirmació booleana i rebuig abans del transport. Els 18 primers casos es repeteixen, no sumar-los com a escenaris diferents.
- `php sif/tests/run-uc069-central-entry-no-db.php`: **6 PASS**, també reexecutats amb el gate candidat de #944. Usa Reflection per comprovar el bloqueig abans de tocar dependències; no crea factura ni comprova SQL.
- Runner receptor de #944: **8 PASS** contra `InternalApiAuthenticator`, l'ACL i el validador SIF reals, amb claim de nonce simulat. Comprova HMAC, manipulació de província/rol i dades signades però invàlides.
- Regressions #944: **69 SIF**, **67 validador INTRANET**, **1 client antic**, **12 JS executius amb dobles** i **12 estàtics**, PASS. Lint local conjunt: **42 PHP PASS**.

[Evidència amb comandes, límits i hashes](../../05-proves-i-evidencies/UC-069/2026-10-16-contracte-signat-i-emissor.json). No és checkout complet ni suite F-03 completa. MySQL8, unicitat SQL de nonce, concurrència, HTTP/sessió/CSRF reals, Redsys, PDF/QR/XML/AEAT/SMTP i hosting **NO EXECUTATS**.

## Estat i dependències

**SUPERADA PARCIALMENT** la manca de productor HMAC d'UC-069 documentada al tall anterior: hi ha codi candidat al front propietari i prova conjunta local amb #944. El proxy de #944 rebutja client antic amb 503 i retorna el nou context al client compatible. Les entrades d'usuari continuen 503; no s'activa cap circuit.

Resta integrar de manera coherent #852 + #944, preservar les regles actuals del registre, contrastar #871 (imports), #942/#945 (identificació i dades fiscals) i les variants WEB/PAY #885/#856. El lector UC004 que fixa ES no acredita entitats estrangeres. **No declarar UC-069 global completada.** Les limitacions i NO-GO escolars de #852 continuen vigents.

Cap merge, FTP, desplegament, migració, flag ni dades reals.

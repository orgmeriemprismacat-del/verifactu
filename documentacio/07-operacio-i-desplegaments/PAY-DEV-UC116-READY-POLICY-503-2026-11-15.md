# PAY-DEV · UC116 justificants READY, HTTP 503 en preparació UC020b

**Incidència:** INTRA DEV mostra «El servei de justificants no està disponible. Cal revisar-ne la connexió i la configuració.» en intentar obrir i revisar casos documentals. **Diagnòstic de codi i logs; no és un GO funcional ni un canvi de permisos.**

## Evidència facilitada el 15/11/2026

- Cinc casos documentals nous tenen `discount_validation.STATUS=PENDING` i exactament una fila `discount_evidence.STORAGE_STATUS=READY`. Això acredita metadades de custòdia; la lectura efectiva de bytes/sha256 i les concessions de Secretaria continuen per provar.
- `discount_evidence_work.REVIEW=0` és coherent amb el fet que encara no hi ha una decisió manual. No s'ha de fabricar cap fila `REVIEW` ni `PRICE_PROJECTION` ni eliminar casos.
- Les concessions `SUBMIT_EVIDENCE` vistes amb `ACTOR_ID=web-uc116` són **per a pujada WEB**, no per a `READ_EVIDENCE` o `DECIDE_DISCOUNT` de Secretaria. Caducar el permís de pujada no fa caducar el document `READY`.
- El log de PAY aportat abans: `UC116_CUSTODY_FAILURE phase=UC116_POLICY reason=UNCLASSIFIED_FAILURE http=503`. A `manage.php` antic, aquesta fase també engloba connexió a WEB, `uc020b-projection.php`, `uc020b-intake.php` i `prepare-enrollment`.
- El preflight aportat (`checked_at_utc=2026-11-15T17:27:01Z`) confirma flags `SIF_UC020B_PROJECTION_DEV_ENABLED`/`INTAKE` activats però `SIF_UC020B_PROJECTION_WEB_WRITE_configured=false`, `projection_hooks_present=false` i `migration_117_structure=false`. Són dades del moment del preflight, **no una inspecció en viu de l'estat posterior**.

## Prova prioritària per reproduir sense tocar dades

1. Desplegar el diagnòstic privat additiu (des del commit integrat) a PAY-DEV:
   - `htdocs/public/api/discount-evidence/manage.php`
   - `htdocs/src/Http/Uc116EnrollmentFailureDiagnostic.php`
2. Des de la sessió autenticada d'INTRA DEV, fer **una sola** consulta d'un cas amb document `READY`. No prémer `ENVIA` fins a confirmar la custòdia, els grants i la projecció.
3. Al log privat PAY, cercar `UC116_CUSTODY_FAILURE`. Les fases possibles són:
   - `UC020B_WEB_CONNECTION`: connexió lectura WEB en origen.
   - `UC020B_PROJECTION_POLICY`: flag/DSN writer, mapes de grants o política JSON de projecció.
   - `UC020B_INTAKE_POLICY`: flag/polítiques JSON d'entrada.
   - `UC020B_CASE_PREPARATION`: comprovació del cas/estat/catàleg.
   - `PRIVATE_STORAGE_POLICY`/`EVIDENCE_PREVIEW`: custòdia i permisos del document.
   Els nous `reason` són **codis fixes** sense SQL, DSN, contrasenyes, dades personals ni payload.
4. Si `phase=UC020B_PROJECTION_POLICY` i `reason=UC020B_PROJECTION_WEB_WRITER_MISSING`, configurar **només al fitxer privat de PAY** els valors reals `SIF_UC020B_PROJECTION_WEB_WRITE_DSN/USER/PASSWORD` cap a `web_dev`; no reutilitzar credencials lectores sense autorització. Cap credencial al repositori/log.
5. Verificar `config/private/uc020b-projection-hooks.php` (proveïdor privat) i migració `2026_11_12_000117_documentary_administrative_denial.sql` abans d'operar. La migració requereix preflight de duplicats i validació de la FK; no executar ALTER a cegues.
6. Reexecutar el preflight de només lectura de PAY i provar `READ_EVIDENCE` amb concessió individual de Secretaria, seguida de la resolució i projecció recuperable. Un cas `READY` no demostra que hi hagi grants READ/DECIDE.

## Problema arquitectònic separat de la configuració

L'actual UI utilitza `prepare-enrollment` per obrir un document quan té WRITE. Aquest endpoint exigeix prèviament la política de projecció de preus i pot impedir fins i tot la consulta d'un document `READY` si el writer encara no està preparat. La correcció de diagnòstic **no elimina aquesta barrera**, ni és permís per exposar bytes sense `READ_EVIDENCE`. La separació estricta de `READ` dels writers s'ha d'implementar amb ACL/grants de cas i proves de regressió abans d'activar-la.

## Estat

- Documentat i diagnòstic de codi preparat en branca sobre main.
- No s'han executat validacions, ni inserit dades, ni concedit permisos; HTTP autenticat/FTP i comprovació de la configuració actual al hosting pendents.

# UC-005 — Bloqueig de la via CLI sense classificació UC-074

**Data:** 2026-10-11
**PR tècnica:** [#526](https://github.com/orgmeriemprismacat-del/verifactu/pull/526)
**Estat:** implementat només a branca, proves pures proposades; **NO-GO** per producció i preproducció.

## 1. Defecte i abast

La via executiva `sif/scripts/process-manual-rectification.php` podia emetre una factura rectificativa sense resolució UC-074. El constructor `ManualRectificationPayloadBuilder` assigna `type=R1` com a defecte quan el camp no arriba. La validació antiga del script només prohibia literalment `SIF_ENV=production`, sense cobrir `PROD`, `preprod`, `preproduction` ni altres variants.

El flux web UC-005 és diferent: `sif/public/api/factures/rectify.php` resol l'esdeveniment de classificació fiscal UC-074, valida l'actor i utilitza preview/confirm amb fingerprint. Aquest contracte no s'ha de substituir per una opció `--type` del CLI.

## 2. Control aplicat a la PR #526

S'incorpora `sif/src/Service/RectificationCliExecutionPolicy.php` als dos scripts:

- **Qualsevol entorn que no sigui LOCAL, DEV, DEVELOPMENT, TEST o TESTING és rebutjat**, tant al preview com al process; no es permeten aliases de producció/preproducció.
- **Processar** una rectificativa des de CLI queda deshabilitat **per defecte fins i tot en DEV/TEST**. Només es pot obrir per a proves manuals de desenvolupament amb `SIF_UNCLASSIFIED_RECTIFICATION_CLI_ENABLED=1`. Mai no habilita PRE/PROD.
- És obligatori indicar un tipus **R1/R3/R4** explícit i `--reason`, `--mode`, `--reference` únic. No s'accepten R2/R5, camps AEAT natius ni una substitució S amb import final negatiu o zero.
- El guard s'executa **abans de connectar-se a la BD**, per evitar efectes indirectes.

El flag temporal **no és una autorització fiscal** i només permet dades sintètiques/test dins DEV/TEST. El pas a entorns operatius ha de consumir UC-074 en el camí autenticat UC-005.

## 3. Proves

```bash
php -l sif/src/Service/RectificationCliExecutionPolicy.php
php -l sif/scripts/preview-manual-rectification.php
php -l sif/scripts/process-manual-rectification.php
php sif/tests/run-uc005-cli-safety-pure.php
```

El runner pur prova rebuig de PROD, PRODUCTION, PRE, PREPRODUCTION, absència de flag, tipus R2/R5/implícit, absència de referència, substitució S amb delta negatiu, i connexió posposada fins passar el guard. La seva presència no equival a un PASS acreditat. El workflow `.github/workflows/uc005-rectification.yml` també queda actualitzat.

## 4. Pendent P0: emissió directa de baixes USOC i altres serveis interns

**No es declara resolta la incidència transversal R1 implícit.** `ManualRectificationService` continua sent accessible a altres serveis PHP interns, especialment `UsocCancellationExecutionService`, i `ManualRectificationPayloadBuilder` conserva el fallback R1 fora del perfil multilínia.

Per eliminar el fallback global sense trencar les baixes/reemborsaments de negoci cal, abans de canviar el constructor:

1. Reutilitzar l'aprovació UC-074 verificada per actor, factura i fingerprint com a font de `invoice_type` de qualsevol emissió interna.
2. Traslladar l'execució fiscal USOC a la mateixa frontera d'emissió aprovada, mantenint el moviment monetari i la conciliació separats.
3. Substituir tests d'emissió directa sense classificació per escenaris aprovats i tests fail-closed.
4. Validar UC-005, UC-013, devolucions, idempotència i les BD `sif_dev`/`sif_test` en un checkout real.
5. Evitar classificar una baixa com R1/R4 només pel text del motiu o pel signe del delta.

**Fins llavors: NO-GO per a totes les vies rectificatives internes no acreditades.**

## 5. Traçabilitat

- [Contracte rectificatives negoci → AEAT](../../06-compliment-aeat/contracte-rectificatives-negoci-mapper-2026-10-10.md)
- [Issue P0 #528](https://github.com/orgmeriemprismacat-del/verifactu/issues/528)
- [UC-005 fitxa funcional](../../../documentacio-pendent-validacio/07-uml-integrat/uc-005-rectificar-factura.md)

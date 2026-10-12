# UC-001 · Reconciliació de la PR #809 amb main

13/10/2026. Autorització: DEC-UC001-INTEGRACIO-PR809-2026-10-13-01; petició expressa de Meriem de fusionar la #809. La restricció de publicació manual del lot anterior queda superada només per aquesta integració. Les notes dels dossiers 24–33 i els manifests descriuen les execucions locals originals; no són resultats sobre el nou arbre reconciliat.

## Fonts i resolució

- Base comuna: `b70bad733553e75cd5426c71c8853b09d164412d`.
- Head revisat: `a3eaf92d65cbe5b257552245c368241d9060abf4`.
- Main preservat: `15320c5a677c56cbe80888b523d01f2df43c3227`, 390 commits posteriors a la base.
- Revisats AGENTS.md, registre/protocol de decisions i README de repositori, documentació, intranet i SIF; dossiers UC-001 25/30/32. La classificació explícita aplica els controls preparats de #501/UC-001, sense dictamen d'elegibilitat fiscal nou.

S'han comprovat contra main les 93 rutes del delta. 72 són noves; 18 fitxers compartits mantenen el blob de la base a main. Els tres solapaments restants són el client SIF, el validador i els tests del validador.

`SifInternalApiClient` conserva totes les operacions administratives noves de main i incorpora el bloqueig de redireccions HTTP. El validador conserva els controls monetaris de main, sense duplicar el bucle de validació de línies, i incorpora règim explícit, causa E1–E8 i tributació zero per EXEMPT. Els tests conserven casos de les dues fonts sense duplicar mètodes. No s'han substituït InvoiceService, workers, outbox ni circuits Redsys per versions antigues.

La sessió, cerca, documents i connexions preparades queden limitats pels gates/pins existents DEV/TEST; cap valor operatiu es configura. La manca de dependències de la pantalla completa segueix fail-closed.

## Verificació d'aquesta reconciliació

PHP 8.3.6 local, fonts seleccionades i dependències exactes recuperades del main indicat:

| Comprovació executada | Resultat |
|---|---|
| Lint dels 43 PHP del perímetre inicial i dependències | 43 PASS, 0 errors |
| InvoicePayloadValidatorTest + ManualInvoicePayloadBuilderTest, invocació de tots els mètodes públics test* | 43 PASS, 0 FAIL |
| `php intranet/tests/test-uc001-invoice-page-cutover.php` | 82 PASS, 0 FAIL |
| `php intranet/tests/test-uc001-page-browser-assets.php` | 43 PASS, 0 FAIL |
| `php intranet/tests/test-uc001-session-approval-pins.php` | 38 PASS, 0 FAIL |
| `php intranet/tests/test-uc001-legacy-read-context-security.php` | 10 PASS, 0 FAIL |
| Integritat de 99 blobs recuperats i 31 lectures JSON | PASS |
| Marcadors de conflicte i mètodes duplicats als tres fitxers reconciliats | Absents |

No s'atribueixen a aquesta passada les suites MySQL/HTTP històriques dels dossiers. MySQL, navegador, servidor, PDF/QR i AEAT remot no reexecutats. Compatibilitat dels productors que ometen classificació explícita: PENDENT; aquests payloads fallen 422 i no reben un E1 inferit.

**GO d'integració del lot de codi autoritzat; NO-GO d'activació/desplegament PRE/PROD.** DOCUMENTAT/CODIFICAT/PROVAT LOCALMENT dins l'abast anterior; VERIFICACIÓ D'ENTORN i DESPLEGAMENT pendents. La PR i el seu merge acrediten la integració, sense alterar els estats fiscals o operatius pendents.

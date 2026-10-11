# Callbacks Redsys caducats — receptor canònic

**ID:** DEC-REDSYS-2026-10-12-01
**Estat:** ACORDADA quant al tractament encarregat per Meriem.
**Font:** instrucció del 12/10/2026: «cobrament signat tardà conservat per conciliació, estat REVIEW i cap emissió automàtica nova. Distingir-lo d’un duplicat ja liquidat. Recuperar el delta pertinent de #227».

## Regla i límits

La caducitat és la de `redsys_payment_intent.EXPIRES_AT`, no la del token del navegador. Signatura vàlida, ordre coneguda, import/divisa/terminal coincidents i resposta autoritzada són prerequisits. Una signatura vàlida no transforma una denegació bancària en cobrament.

| Cas | Resultat receptor | Efectes |
|---|---|---|
| Primera autorització després d’EXPIRES_AT | REVIEW | Notificació íntegra, intenció REVIEW i incidència idempotent; cap job |
| Repetició idèntica en REVIEW | REVIEW, duplicate=true | Mateixa evidència i incidència; cap job |
| Repetició idèntica de notificació VALIDATED amb job PROCESSED | DUPLICATE, queue_status=PROCESSED | Conserva UUID_JOB, UUID_FACTURA i UUID_PAYMENT; cap nou job ni downgrade |
| Repetició d’autorització acceptada abans de caducar amb job pendent | DUPLICATE | Conserva el job existent; la caducitat posterior no anul·la l’acceptació |
| Repetició contradictòria | Conflicte 409 | Manté evidència original i no crea feina fiscal |
| Resposta denegada tardana | ERROR | Cap job ni cobrament automàtic |
| Signatura invàlida / ordre desconeguda / dades no coincidents | Rebuig | No acceptar com a cobrament tardà conciliable |

El receptor no crea `factura`, `payment_transaction`, `CHARGE`, cua AEAT, PDF ni QR. El cobrament bancari possible queda conservat com a **evidència pendent de conciliació**, no com a moviment SIF ja liquidat. REVIEW no equival a devolució ni a anul·lació de diners. La conciliació posterior ha de comprovar l’operació real i la cobertura fiscal existent abans d’assignar o emetre; aquesta PR no implementa un desbloqueig automàtic.

Caducitat interpretada estrictament en UTC: `EXPIRES_AT <= now`. Un valor no nul malformat es tracta com a no elegible automàticament. NULL històric conserva el contracte existent de termini no declarat; obligar un TTL nou a tots els canals és una decisió/configuració separada.

## Recuperació selectiva de #227

Font: [PR #227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227), head `b7742a424aed4575cf73f9ccc9095a6324a66146`. Baseline contrastada: main `61168923b4502aa0d4161b5900f497138e479328`.

Es recuperen el detector de caducitat, persistència REVIEW, marcat d’intenció, incidència idempotent i prova del callback tardà. Es reconcilia amb el receptor actual i s’aplica al receptor canònic per tots els SOURCE_TYPE; #227 ho limitava a CURS. La incidència usa el journal actual. Els duplicats llegeixen el job existent en lloc de tornar a executar enqueue.

No s’arrosseguen AES/GCM, tokens, checkout, TTL, fallback legacy, fencing o builders de la PR antiga. L’alternativa d’integrar #227 sencera es descarta per aquest encàrrec: conté 68 fitxers i una baseline antiga. No es descarta la resta del seu contingut funcional.

Alternatives rebutjades: descartar l’evidència tardana; emetre automàticament només perquè la signatura és vàlida; convertir en REVIEW qualsevol duplicat després de caducar; reconstruir un job desaparegut automàticament en un replay.

## Traçabilitat i validació

- `sif/src/Service/RedsysCallbackService.php`: transacció curta sota lock d’intenció i notificació; classificació i journal.
- `sif/src/Repository/RedsysPaymentIntentRepository.php`: marcat REVIEW.
- `sif/tests/Integration/RedsysCallbackTest.php`: autorització tardana idempotent (CURS/GRUP/USOC_ALUMNE), duplicat terminal, duplicat pendent, denegació i contradicció. La fixture terminal representa estat del worker, no un E2E fiscal real.
- Runner selectiu: `php sif/tests/run-redsys-callback-review-tests.php` (receptor, intencions i worker; 65 proves). Suite UC més extensa: `php sif/tests/run-uc014-tests.php`.

**DOCUMENTAT:** aquesta decisió i registre. **IMPLEMENTAT:** PR #660. **PROVAT/VERIFICAT localment:** 65 proves PASS / 0 FAIL amb PHP 8.3.6 i MySQL 8.0.46, després d’instal·lar el runtime local; lint correcte. [Evidència](../05-proves-i-evidencies/REDSYS-CALLBACKS-CADUCATS-PR660-2026-10-12.md). GitHub Actions no executa passos; no és PASS de CI. **DESPLEGAT:** no. Meriem encarrega «passa els checks i fusiona»: GO d’integració de desenvolupament amb aquesta evidència local, sense autorització de producció.

Pendents operatius separats: prova Redsys real en PRE, conciliació manual i política d’impedir nous checkouts de l’origen mentre hi ha REVIEW en tots els canals. No inferir aquest bloqueig global de la implementació del receptor. La regla de no emissió automàtica d’aquest callback queda implementada perquè REVIEW no genera job.

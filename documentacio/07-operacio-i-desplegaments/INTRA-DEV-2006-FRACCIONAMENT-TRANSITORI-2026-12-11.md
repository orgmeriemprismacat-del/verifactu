# #2006 — Recuperació de Pagament / fraccionament transitori (11/12/2026)

PR #2179, base #1956, acord #2177. DRAFT / NO GO.

## Contrast verificat
- `codi-drive/intranet-actual/Intranet.php:7427–7458,7533–7563`: el modal original permet editar FRACCIONAT i FRACCIO, mostra recordatori i URL. L'antic UPDATE massiu i GET no es reactiven.
- `web/database/bootstrap/web_dev_2026-10-10.sql`: FRACCIONAT tinyint(1) DEFAULT 0; FRACCIO varchar(150) nullable.
- `sif/private/checkout-release/PagamentCursAutomatic.php`: FRACCIONAT determina l'oferta de pagament parcial.
- `sif/src/Service/RedsysCoursePaymentIntentService.php`: FRACCIONAT condiciona l'import admès; existeixen bloqueig d'origen i bloqueig transaccional de flux.
- `sif/private/checkout-release/realitzaPagamentAutomatic.php:374–379`: la ruta històrica afegia a FRACCIO un import i data de pagament. Per tant, el contingut no es pot tractar com una nota lliure ni substituir per un calendari inventat.

## Increment
Recuperació visual del valor Sí/No/No consta (valors atípics identificats), preservació de FRACCIO amb salts de línia i escapament, recordatori original identificat com a pendent. Es manté l'edició administrativa ja implementada (observacions, text i data de reclamació) amb control de concurrència i ACL. Cap escriptura de fraccionament, cap import, factura, saldo ni correu.

## Contracte pendent d'implementació
1. Acció específica de canvi de modalitat FRACCIONAT, no ampliació de l'editor de notes. Reutilitzar l'autoritat SIF i el bloqueig EnrollmentPaymentFlowLockRepository i el perímetre d'intents Redsys; no duplicar el motor.
2. Verificar identitat i IDPAG, titularitat i família comercial, estat acadèmic, atribució econòmica, imports confirmats, reserves/devolucions #2178 i treball compartit #1986. Si hi ha intent en curs o resultat incert, REVIEW sense canvi. PACK/GRUP/USOC no atribuïbles no s'editen individualment.
3. Revalidar abans de persistir, conservar FRACCIO i moviments confirmats, protegir les fraccions ja facturades. Definir tractament del pagament restant amb la política PAY vigent; no inventar calendari, cobrament o factura.
4. Traça durable del canvi (actor, valor anterior/nou, identificador idempotent, motiu), coherència de l'enllaç PAY/OTP i de les sessions/intents antics, recuperació postcommit entre BD. UI selector Sí/No només amb preflight autoritzat; relectura i notificació explícita després de commit.
5. Recordatori de dates i Guardar i enviar: acció explícita, control de duplicats, política de destinataris existent; no enviar des d'aquest increment.

QA pendent: proves de renderització, editor, ACL real, PHP 8.5/MySQL i navegador; intents antics/concurrents, pagaments parcials i històrics, baixes i IDPAG compartits. Proves preparades, no executades per instrucció. No desplegament ni merge a main; reconciliació selectiva pendent.

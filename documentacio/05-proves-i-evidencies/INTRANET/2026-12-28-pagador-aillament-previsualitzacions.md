# AL-021 · Aïllament de previsualitzacions i confirmació exacta (28/12/2026)

Base auditada e08a508ce746b79a86312abfa22e9047c87a4373; #2511 i #2496 preservades. Encàrrec de Meriem: acabar l'apartat i integrar a main, exclusivament Gestió del pagador. Correcció tècnica dels contractes existents DEC-INTRA-2179-PAGADOR-V2-20261214, DEC-INTRA-2179-DEUTE-SIMPLE-20261218 i DEC-INTRA-PAGADOR-V2-TANCAMENT-2026-12-28-01; no es pren cap decisió funcional/fiscal nova.

## Defecte i correcció

- El mateix gestor utilitzava `unset($_SESSION['payer_v2'][$id])` abans i després de preparar qualsevol previsualització, incloent MAIL i PAY. Consultar el correu o la vista PAY en una altra pestanya de la mateixa sessió anul·lava el tiquet de confirmació o recuperació, sense cap intenció de canvi. Ara només la previsualització CONFIRM pot substituir el tiquet i només se'n crea un si els guards existents donen pas a confirmar. MAIL/PAY no el llegeixen, creen, retornen ni esborren, inclòs quan no es poden validar. El resultat retorna el tiquet local o null, mai el contingut preexistent de sessió. No es canvien durada, actor, matrícula, DNI, UUID, resguard SIF ni el comportament existent de substituir deliberadament una proposta de confirmació per una altra.
- El resum de confirmació clonava el resum local del formulari encara que el servidor normalitzés camps fiscals/directori. Ara es renderitza el draft retornat pel servidor, lligat al tiquet, amb NIF i adreça si hi ha proposta fiscal o actualització del directori. S'exigeixen els IDs exactes de matrícula/IDPAG, versió, imports, camps i opcions explícites coherents, incloses ASSIGN/REPLACE/RELEASE (debt/release), invoice, sync, rotate i send. Una resposta de MAIL/PAY amb tiquet, una resposta obsoleta/d’una altra matrícula o incoherent no obre confirmació. Sense proposta de facturació no s'afirma que es manté una proposta anterior; les factures emeses no es modifiquen.
- Es conserven controls de sessió, ACL, HMAC, verificació de fons SIF, journal, OTP, titularitat i deute exclusivament pendent. Cap consentiment extra, saldo, escriptura de diners, canvi de PAY, fitxer general de Consulta alumne, migració, flag o desplegament.

## Evidències locals

PASS: `node --check intranet/public/js/gestio-pagador-v2.js`, `node --check intranet/tests/payer-v2-dom.cjs`, `node intranet/tests/payer-v2-corrective.test.cjs` (6 blocs), `node intranet/tests/consulta-alumne-pay-invitation.test.cjs` (3 blocs). Cobertura de límits de sessió per inspecció estàtica i resposta exacta de previsualització per contracte unitari; la fixture DOM es genera amb jquery del sistema i cobreix els valors canònics i l'absència de botó de confirmació a MAIL/PAY. Chromium no executable (binari absent), PHP CLI absent: la fixture DOM i PHP no es compten com a executades.

## Pendent de DEV

Amb un usuari autoritzat, obrir dues pestanyes de la mateixa matrícula: confirmar la proposta a A després de consultar MAIL/PAY a B, repetir la confirmació exacta després d'una incidència i cercar el resguard; repetir amb retirada OTP. Verificar el resum normalitzat vs el journal/operació efectiva, ACL/HTTP, persistència de dades, MySQL en concurrència i rollback, SMTP i paritat visual. No repetir cap enviament incert sense prova del transport. La nova correctiva no desplega ni activa gates; AL-021 resta PARCIAL i NO GO operatiu mentre manqui QA real.

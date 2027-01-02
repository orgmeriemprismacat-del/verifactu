# DEC-UC1764-MASCARA-CORREU-OTP-2026-11-17-01 — Adreça emmascarada del codi d'accés a pagaments

- **Data i aprovació:** 17/11/2026; acordada expressament per la responsable a la conversa («podem posar ... el correu que s'envia el missatge amb els tres primers caracters, asteriscos i el domini de correu?»).
- **Estat:** ACORDADA; IMPLEMENTAT a `main` via PR #1908 (squash `75f6682d0dd42b710cdd3eeca1699101ec911366`). Prova pura PHP i contrast estàtic WEB/PAY PASS; verificació HTTP/SMTP DEV i desplegament pendents.
- **Àmbit:** UC-1764, interfície de verificació CURS, PACK i GRUP, resposta de sol·licitud de codi OTP.
- **Regla:** després d'una acceptació SMTP, mostrar només el destinatari **real** amb fins a tres caràcters inicials de la part local, quatre asteriscs fixos i el domini intacte. Exemple `mer****@exemple.cat`. Per a parts locals d'un a tres caràcters, ocultar sempre almenys un caràcter. Si no s'ha confirmat l'enviament, no revelar el correu. No enviar mai l'adreça completa al navegador.
- **DEV:** els codis es redirigeixen a la bústia QA; mostrar la bústia QA emmascarada i **no** el correu original de l'alumne o responsable de grup, evitant una confirmació falsa de lliurament.
- **Alternativa descartada:** calcular la màscara al navegador des de dades acadèmiques/fiscals: exposaria el correu complet i podria mostrar un destinatari diferent del real.
- **Controls invariants:** mateix OTP/TTL/rate-limit/capacitat signada/sessió i mateixa font d'autoritat. No tocar Redsys, factures ni dades fiscals. Si manca el camp nou, conservar el text genèric. No registrar el correu complet en logs.
- **Traçabilitat:** `sif/src/Service/PaymentAccessEmailMask.php`, els dos serveis SIF OTP, dos scripts WEB i miralls PAY, manifest d'integritat i de desplegament, versions de caché. Proves: `php sif/tests/run-uc1764-masked-destination-no-db.php` i `node sif/tests/run-uc1764-masked-destination-ui-no-db.cjs`.
- **Riscos i pendents:** exposició parcial del domini expressament aprovada; el camp es lliura només després de la sol·licitud amb token signat i SMTP acceptat. QA HTTP/SMTP/FTP i desplegament pendents. Cap canvi de criteris fiscals.

**Complement 02/01/2027:** [DEC-PAY-OTP-MASCARA-TOTS-CIRCUITS-2027-01-02-01](DEC-PAY-OTP-MASCARA-TOTS-CIRCUITS-2027-01-02-01.md) amplia la mateixa regla a confirmacions i circuits REGAL/TALLER amb OTP i pont històric autenticat. Missatge sota el codi; CBC antic no autenticat manté resposta neutra.

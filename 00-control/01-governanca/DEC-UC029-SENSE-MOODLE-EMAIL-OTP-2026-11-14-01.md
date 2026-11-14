# DEC-UC029-SENSE-MOODLE-EMAIL-OTP-2026-11-14-01 — Saldo monetari WEB sense Moodle

**Data:** 14/11/2026
**Estat:** ACORDADA per instrucció expressa de la responsable, «no vull que es verifiqui a través del Moodle».
**Àmbit:** UC-029, UC-014, WEB/checkout, PAY/SIF, contacte de pagador autoritzat. Afecta #1494, #1619, #1741 i substitueix només l'estratègia d'identificació de la proposta anterior.
**Lliurament:** arquitectura acordada; només compensació fiscal i recuperació preparades en branca, no provades a DEV ni desplegades. La consulta i aplicació per codi de correu continuen PENDENT D'IMPLEMENTACIÓ I PROVES.

## Regla funcional

- La inscripció i el saldo han de poder funcionar **sense compte Moodle**. Cap handoff, username, ID d'usuari, cookie o API Moodle en aquest circuit.
- El correu electrònic de contacte del pagador **ja autoritzat** és el destí del codi temporal d'accés. No permetre que qui introdueix un correu arbitrari obtingui el saldo associat a un DNI del formulari.
- El codi temporal és un control de **possessió del canal i accés**; no demostra, ell sol, la titularitat fiscal o el dret de disposició del crèdit. SIF ha de validar el titular econòmic, la base d'autorització, el curs/IDPAG i l'import real sota bloqueig.
- Distingir correu acadèmic, contacte autoritzat del pagador i destinatari fiscal. Un centre que paga pot confirmar les seves dades fiscals sense demanar a l'alumne el codi; el contacte autoritzat del centre és el subjecte d'accés.
- Reutilitzar el sistema d'enllaç de pagament i outbox, sense reintroduir correus en clar al navegador ni nous workers paral·lels innecessaris. El model de contacte, repte, revocació, reemissió i historial de destinataris s'ha de coordinar amb la issue #1764.
- Les compensacions de saldo registren factura F1 per la tarifa completa, payment_transaction COMPENSATION, payment_allocation, enrollment_fund_movement i import_disponible restant; només Redsys TEST per pendent després de reconciliació. No confondre un descompte comercial amb una compensació monetària.
- Canvis de contacte/pagador invaliden accés i reptes anteriors, però no cancel·len un cobrament ja confirmat. Idempotència per operació/IDPAG i recuperació després del COMMIT SIF.

## Decisions pendents (no inferir aprovació)

La caducitat exacta del codi, límits de reenviament, plantilla, canal SMTP, font prèviament verificada de contacte i procediment de Secretaria/centre estan pendents de qualificar i documentar; veure #1764. El consentiment fiscal del comprador WEB i l'autorització econòmica no es poden substituir per l'OTP. No obrir endpoint públic per DNI o correu autodeclarat.

## Canvi de codi d'aquesta decisió

A la candidata #1741 es retiren tots els fitxers/DDL de pont Moodle, la lectura d'usuari Moodle i el formulari de connexió Campus; es restauren les pantalles originals WEB i es mantenen apagats els guards d'aplicació pública. Es conserven el servei intern d'emissió/compensació atòmica, el handoff durable i la recuperació WEB sense tornar a consumir saldo. Els anteriors prototips #1598/#1725 no s'han de fusionar com a requisit funcional del checkout actual.

**NO-GO:** ni verificació per Moodle, ni codi de correu implementat, ni accés a saldo habilitat en producció. Sense SQL/FTP/SMTP/AEAT o Redsys real; verificar DEV i revisar fiscalitat abans de qualsevol activació.

# DEC-SIF-CONCURRENCIA-WEB-PAY-INTRA-2026-12-25-01

## Decisió expressa de Meriem (25/12/2026)

> doncs acaba de corregir tot el que quedi pendent a nivell de codi i concurrència entre WEB, PAY i Intranet i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.

## Abast i contracte

- Preparació de codi PRE/PROD, no desplegament ni activació. Cap canvi de valors de flags, permisos de BD, crons, AEAT o QR.
- El senyal de tanca (qualsevol dels dos flags de fence) tanca l'entrada llegada abans de la qualificació completa. Si la configuració és parcial, les entrades SIF participants rebutgen la mutació.
- Reutilitzar l'edició i l'ordre Redsys originals; SIF.CURS i WEB intra-cancel-2008:<ID> comparteixen les fronteres acadèmiques i el projector. Ordenar IDs, usar NOWAIT; si hi ha competència, conservar l'operació original i no esperar retenint un altre lock. FLOW precedeix els locks de moviments/allocacions. Connexions físiques, no persistents i comprovació d'identitat.
- Cobraments manuals: alliberar la lectura WEB del terminal abans d'iniciar el projector independent postcommit. Una incidència posterior no autoritza una altra factura ni cobrament. Reserva UC004/UC023 durable; comprovar el graf fiscal i el comandament original.
- Traspàs/reversió: no crear moviments nous quan resta projecció pendent; mantenir la idempotència del moviment original.
- La cobertura del fence és del codi participant; no és prova de totes les escriptures legacy, de grants o de processos desplegats. La qualificació física requereix PRE/PROD aïllats, proves MySQL de dues sessions (incloent pèrdua de connexió, callbacks simultanis, baixes/canvis, rollback i ACK), revisió de tots els escriptors directes WEB/INTRA i drenatge de cues. NO-GO d'activació fins a aquesta validació.

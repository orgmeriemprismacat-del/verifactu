# DEC-UC111-CONTINUACIO-RECOVERY-2026-10-27-01

**Data:** 27/10/2026 (Europe/Madrid). **Estat:** ACORDAT l'encàrrec de continuar
la implementació, per instrucció expressa «continua amb la implementacio».
No aprova cap regla comercial o fiscal nova.

## Aplicació tècnica i alternatives

Completar la consulta CLI de recuperació sobre el servei de preview existent,
amb flags i límits DEV/TEST vigents. Només classificació per revisió: no ACK,
reenviament, desbloqueig de PROCESSING, concessió o mutació WEB. El client
signat #1018 continua com a dependència separada, sense còpia alternativa.

Reutilitzar una connexió WEB dedicada i comprovada entre les dues CLI. Validar
la sessió també abans/després de seleccionar una remesa, inclosa la buida, i
exigir un resultat SQL complet abans de contactar PAY. La consulta recovery
ha de detectar canvis de document, classificació i oferta mentre consulta PAY,
sense convertir una empremta de continuïtat en autoritat fiscal/persona.

Adaptar el testimoni acadèmic al zero USUARI ja preservat per UC087: el valor
és dada acadèmica, no identitat ni condició nova d'elegibilitat. La persona
segueix acreditada pel DNI/NIE complet. No crear un username, binding manual,
directori ni un valor substitutiu.

Alternatives descartades: segon transport/client, reintent automàtic després
de timeout, considerar una remesa parcial com a completa, llegir sota una
transacció del caller o exigir compte de campus positiu per identificar la persona.

## Límits i traça

Es conserven decisions d'identitat/exempció del 26/10 i regles del saldo ja
aprovades. No autoritza merge a main, desplegament, DDL/migracions, activació de
flags, correus, Redsys ni operacions fiscals reals. Les proves són offline;
MySQL/Performance Schema/transport real i entorn requereixen la seva qualificació.

Branca propietària #1109, partida `d4bd3b80a`; main consultat `159745089`.
DOCUMENTAT abans/junt amb el codi; implementació, proves i dependències al
[dossier de continuació](../../documentacio/04-casos-us/UC-111/2026-10-27-cli-recovery-i-sessio.md).

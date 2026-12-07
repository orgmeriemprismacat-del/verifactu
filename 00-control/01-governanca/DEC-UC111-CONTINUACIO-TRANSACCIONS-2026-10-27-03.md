# DEC-UC111-CONTINUACIO-TRANSACCIONS-2026-10-27-03

**Data:** 27/10/2026 (Europe/Madrid). **Estat:** ACORDAT l'encàrrec tècnic.
**Origen:** la responsable indica «continua amb la implementacio» després de
la consolidació dels cinc fronts a #1109 `b82a23e77`.

Continuar les correccions executables i les proves offline de les fonts ja
integrades, amb les mateixes regles de saldo, DNI/NIE complet i IVA EXEMPT/E1.
No es modifica cap criteri comercial, fiscal, de permisos o de retenció.

El journal, projector i productor de notificacions de Secretaria i el servei de
concessions han de comprovar BEGIN, SQL i COMMIT, inclosos els replays. Un retorn
fals o una confirmació perduda no equivalen a una fase durable ni a una concessió
confirmada. Les lectures de WEB no poden provenir d'una transacció aliena oberta.
Les lectures que exigeixen unicitat rebutgen múltiples coincidències. El lot de
concessions no continua utilitzant una connexió que ha quedat en transacció després
d'un error. No s'afegeix cap reintent automàtic després d'un resultat incert.

Alternatives descartades: confiar només en PDO::ERRMODE_EXCEPTION, retornar èxit
després d'un COMMIT fals, interpretar un rollback com a prova de no-commit, o
retirar el 503 per poder declarar el circuit operatiu.

Segueixen vigents les restriccions de la
[decisió d'integració](DEC-UC111-INTEGRACIO-DEPENDENCIES-2026-10-27-02.md): cap
merge a main, DDL, desplegament, flag operatiu, SMTP, Redsys o operació real.
Secretaria HTTP conserva el 503 incondicional. Les proves injecten errors amb PDO
simulat i no substitueixen MySQL, dues sessions ni qualificació del hosting.

Traça: #1109, dossier `2026-10-27-fases-durables-i-concessions.md` i evidència
offline del mateix nom. DOCUMENTAT abans/junt amb el codi; PROVAT només segons
les ordres i sortides registrades. HOSTING/DESPLEGAMENT: no.

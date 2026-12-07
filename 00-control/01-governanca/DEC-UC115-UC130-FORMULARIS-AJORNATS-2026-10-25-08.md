# DEC-UC115-UC130-FORMULARIS-AJORNATS-2026-10-25-08

Data: 25/10/2026. Estat de decisió: ACORDADA per continuar la proposta concreta de desactivació temporal. Lliurament: DOCUMENTAT i IMPLEMENTAT en branca; frontend i builder estricte PROVATS localment. Verificació d’entorn pendent. No desplegat.

## Origen de l’autorització

La resposta anterior de Codex explicava les reparacions de #1315/#1318 i preguntava expressament: «Vols que desactivi aquests formularis mentre continuï ajornada?», referida als formularis de llista d’espera UC115 i a l’endpoint legacy insegur. La responsable respon «continua». Aquesta instrucció autoritza continuar aquella desactivació temporal; no s’estén a implementar un servei de places, a enviar correus ni a desplegar. Es documenta la pregunta i la resposta literal per fer revisable l’abast assumit.

## Problema i regla

Els formularis de llista d’espera de cursos, packs i tallers apunten a `ajax/enviarLlistaEspera.php`, absent del codi canònic. La còpia històrica enviava SMTP per GET sense CSRF. La UC115 està ajornada per decisió del 16/10 i no s’ha de reactivar per completar un paquet.

1. Substituir els formularis de llista d’espera per un avís temporal d’indisponibilitat als renderers actuals. No recollir nom, correu ni telèfon per una petició que no es pot tramitar.
2. Els handlers de navegador de llista d’espera han de rebutjar l’enviament també si una pàgina antiga conservada en memòria mostra el formulari. No fer cap petició al handler absent ni afirmar que una sol·licitud s’ha enviat.
3. Conservar les inscripcions i pagaments ordinaris, els formularis de contacte existents —inclòs l’avís d’obertura de curs no reconegut, que té un endpoint diferent— i els guards/DDL UC115 ja preparats. No prometre plaça, reserva o torn.
4. No crear un endpoint buit per satisfer l’inspector, ni relaxar la comprovació de dependències, ni retirar entrades del manifest per ocultar una absència. Repetir el builder estricte i les comprovacions sobre el codi resultant.
5. La UC115 continua PARCIAL / AJORNADA / NO BLOQUEJANT PER AL P1 ORDINARI. La reactivació de la llista d’espera requerirà un contracte segur revisat i una decisió posterior; aquest increment no activa cap flag ni migració.

**SUPERADA PARCIALMENT PER aquesta decisió**, exclusivament per la representació i enviament dels formularis orfes, qualsevol lectura de «preservar sense eliminar la implementació existent» que exigís mantenir una captació activa sense backend canònic. Es conserva la decisió general d’ajornament, el codi històric immutable i la preparació de capacitat; no es retira cap servei operatiu existent.

Alternatives descartades: restaurar GET/SMTP legacy; implementar reserves o un nou servei de contacte sota l’abast UC130; deixar una confirmació d’enviament fictícia; silenciar el gate del paquet.

## Traçabilitat i verificació

Canals: WEB i consum del paquet WEB/PAY preparat a #1318; dependència explícita de #1315. Font inicial: `88a21efde567e0dea8b6ed7c5bc7872ad84980b1`, amb pont Intranet `3831f9142ddaf19eaa35f3b37ed713f83eeaed4f`. La implementació de l’owner es revisa a #1318; la còpia documental de #1315 no pressuposa integració a main.

[UC115 i ajornament](../../documentacio/04-casos-us/UC-115/README.md). El [dossier22](../../documentacio/04-casos-us/UC-130/22-pausa-uc115-i-paquet-complet-2026-10-25.md) i el seu JSON registren fitxers, resultats reals i hashes del frontend i del builder estricte intent05. La revisió de codi és independent de la validació d’entorn.

No s’amplia cap política fiscal. Hosting i credencials continuen pendents de verificació; protocol global -05 i postcobrament mantenen la revisió tècnica/fiscal corresponent. Sense merge, DDL/grants operatius, flags, FTP, SMTP, banc, AEAT ni desplegament.

## Confirmació posterior de la responsable

La responsable precisa: «vale ho ajornem ara i després ho farem, per ara continua amb el que queda». Es confirma expressament l’ajornament; no es reprèn ni s’implementa la llista d’espera en aquest increment. Davant la manca de connexió privada al hosting, també respon «Continua amb la preparació local; connectarem DEV després». Per tant, les proves i la reconciliació continuen en entorns locals sintètics i la validació DEV real es deixa per a una actuació posterior.

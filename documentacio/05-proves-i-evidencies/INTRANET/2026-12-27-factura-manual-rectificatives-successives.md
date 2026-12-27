# Factura manual transitòria · rectificatives successives i atribució històrica

Data: 27/12/2026. Seguiment de DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01,
FAC-008, FAC-016, FAC-036, FAC-043. Origen: petició de Meriem de completar
aquests supòsits sense activar flags. Destins: SIF/PAY i JS de factura manual
INTRANET; es reutilitzen l'ACL i els terminals que ja existeixen. **Codi candidat,
no GO operatiu. Pendent validació fiscal i QA física.**

## Contracte

- PACK, GRUP, REGAL i quotes USOC: la proposta UC074 reconstrueix els imports
  de cada línia a partir de l'F1 i les rectificatives prèvies, en ordre fiscal.
  La selecció és per ordinal immutable, no una distribució proporcional. L'aprovació
  i la confirmació UC005 recalculen la mateixa cadena. La confirmació, els vincles
  i l'ALTA queden dins de la transacció fiscal. Els imports vigents poden disminuir
  novament per diferències; una substitució reemplaça la base signada F1 més I
  prèvies, amb totes les identitats immutables. Substitució i esgotament de base
  tanquen aquesta cadena original segons el criteri UC004 existent. Els casos
  antics amb línia ambigua o sense aprovació acreditada no s'infereixen.
- La primera rectificació conserva el tancament comercial de l'original. Les
  correccions fiscals següents no reobren drets, diners ni autoritzacions TPV.
  La UI permet consultar imports vigents en una factura rectificada.
- Atribució històrica: una F1 parcialment coberta amb rectificatives és context
  vàlid. Les R amb devolucions, crèdits i altres moviments de la família han de
  quadrar amb el graf monetari natiu. Una R positiva amb assignacions independents
  només s'admet amb línia i rebut acreditats, imports conservats, vincle immutable i
  cap delta nou sobre la R. Cap capacitat de R s'afegeix al total F1 del contracte.
- Es poden recuperar assignacions F1 absents d'un CHARGE original amb punter
  físic immutable anterior a l'ALTA rectificativa i límits exactes de línia i rebut.
  El repositori torna a comprovar-ho sota bloqueig. Es preserven els guards
  de reserva, receptor, titularitat i descompte. Una F1 rectificada no rep lots
  prèviament no vinculats, ni s'autoritza emetre nova cobertura per aquest terminal.
  Si el preu WEB ha baixat per sota de la cobertura històrica només es recuperen
  punters ja existents. No es creen CHARGE, ni s'alteren lots, factures originals,
  drets REGAL, saldo USOC o projeccions WEB.
- Les R positives sense relació explícita de matrícula, els grafs amb línies
  o propietaris no acreditats, les substitucions sense una cadena demostrable
  i les noves cobertures posteriors a una rectificació continuen en revisió;
  no es presumeix una atribució econòmica ni s'elimina cap gate.

## Evidència i límits

- PHP WASM: proves no-DB de grafs i redempcions històriques, reduccions
  successives dels cinc tipus (PACK, GRUP, REGAL, USOC alumne/entitat),
  substitució de la base acumulada, prova de la referència anterior, línies
  esgotades, rebuig d'augment i de cadena terminal; cobertura parcial amb R
  independent, bloqueig de nous lots i recuperació del delta original acreditat.
- Lint PHP i comprovació sintàctica Node del JS. No s'ha executat MySQL
  físic ni HTTP/TPV/PDF/correu/AEAT; no es declara desplegat o validat a hosting.
- Sense DDL nova, canvis de secrets, .env, permisos, configuració ni flags.
  En DEV es mantenen exclusivament els gates que l'operadora tingui configurats.

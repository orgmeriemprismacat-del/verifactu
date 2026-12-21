# UC071 — Reconciliació amb main (21/12/2026)

Base exacta: 37ff8ad54985e042bbfa4382d40e2923cf73e9e3. Candidata anterior:
#2205, f70b467c999ff4bcf404ddac4f7a7b5e87932578. Aquesta branca substitueix
la candidata antiga per a revisió: no integrar totes dues. #2112 ja està
integrada; no es torna a implementar. #2220 i la resta de main es preserven.

## Canvis específics

- Confirmació, represa i estat passen pel controlador privat UC071; el
  modal continua emprant la previsualització del servidor i només refresca
  Consulta alumne quan el resultat terminal és correcte.
- Es conserven les connexions candidates de #2205 (execució acadèmica,
  PAY, despeses acumulades i cobrament posterior, projecció, correus,
  Moodle, evidència i recuperació). No s'activen cap mecanisme ni flag.
- FAC044: es conserven **els fitxers propietaris de main** i les seves
  proves. UC071 invoca transferReservedCourseCancellation amb la reserva
  pròpia sencera, el contracte FAC044_RESERVED_TRANSFER_EXECUTION_V1
  independent i la lease real. La clau de recuperació remet al mateix
  cas/version/prova; no s'allibera la reserva abans del traspàs, no es
  crea cap saldo i no es reautoritza cap devolució. La finalització del
  cas és propietat de FAC044, no del modal.
- No s'infereix una autorització a partir de la previsualització,
  l'elecció de canvi, el nom de Secretaria ni un booleà del navegador.
  Un supòsit fiscal que necessiti emissió o rectificació que no estigui
  acreditada no pot avançar. Una reserva parcial amb una resta no
  resolta no pot passar per l'API de reserva sencera.

## Matriu de revisió

Cada cel·la indica l'operació econòmica que ha de quedar provada contra
el motor original (P = import del curs de destí + despeses acumulades;
C = diners realment cobrats, no saldo disponible). La prova JS és
només d'estimació; no acredita l'execució econòmica o fiscal.

| Origen | Mateix import | Més car | Més econòmic |
|---|---|---|---|
| Impagat | C=0, pendent P | C=0, pendent P | C=0, pendent P |
| Parcial | traspassar fins P; pendent P−C si positiu | traspassar fins P; pendent P−C si positiu | traspassar fins P; excés C−P si positiu |
| Total | conservar titularitat; pendent o excés segons despeses | traspassar fins P; pendent P−C | traspassar fins P; excés C−P si positiu |

Cobertura addicional: desglossament de despeses i prioritat curs primer
en fraccions; AP i factura preemesa; factures de fraccions; titularitat
de pagador no alumne; històric i ajust; V5 reserva pròpia i excés; no
duplicate PAY ni efectes per represa. Cal regressió PHP/DEV de cada cas,
amb comprovació de moviment, factura, projecció, estat acadèmic, Moodle,
correus, traça i resultat a Consulta. No confondre una estimació o un
contracte privat amb un circuit públic executable.

## Estat de verificació i dependències

- Node: sintaxi dels dos JS i 85 particions, 108 acumulacions, 7 ajustos,
  3 previsualitzacions fiscals i 91 projeccions curs-primer: PASS.
- PHP CLI no disponible en aquesta sessió: proves PHP de regressió
  incorporades però no executades; no s'ha executat cap SQL real.
- La connexió privada de FAC044 no constitueix el productor acadèmic
  CUR010 ni un disparador HTTP. Requereix la lease compartida real,
  l'aprovació independent de l'operació i el corredor propietari;
  mantenir REVIEW mentre no existeixi aquesta composició. No inventar
  consentiments ni evidències.
- La validació funcional completa a DEV correspon a Meriem quan disposi
  del servidor. Aquesta reconciliació no és GO de producció.

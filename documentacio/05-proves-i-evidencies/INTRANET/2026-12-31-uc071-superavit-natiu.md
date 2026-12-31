# UC071 — superàvit natiu i rebuts fraccionats (31/12/2026)

PR #3033, AL-010/AL-011. Revisió del cap anterior
`f2942e9fc268bfcd9911c8c227715d4d9fd76554`. Main extern observat
`8fc7e54a144de10ebd232cee51008043bf263834` (PR #3074):
el delta posterior no se solapa amb els fitxers d'aquesta correcció.
No s'integra la PR a main.

## Defecte i correcció

El productor fiscal natiu V2 només admetia una transferència íntegra
sense superàvit. També excloïa les assignacions `INSTALLMENT_PAYMENT`
encara que el CHARGE i la seva atribució física fossin complets.
Amb un destí més econòmic no arribava a l'actual circuit FAC044 de
reserva pròpia de devolució; ni a la transferència equilibrada.

- Respectar el càlcul reconciliat de la sol·licitud: destí rep exactament
  min(pagat, preu nou), sense despeses; l'excés queda íntegrament
  reservat a origen (decisió pendent o devolució total autoritzada).
  No es genera cap crèdit disponible ni moneder.
- Els lots signats de traspàs i reserva han de sumar cadascun els
  seus imports exactes i, junts, cada rebut original sense residual
  ni duplicació. Amb diversos rebuts, el productor independent ha
  de signar la selecció; no es dedueix FIFO.
- Abans de PREPARED es valida la identitat FAC044, l'accés de l'actor,
  els permisos no duplicats, la informació requerida per la mateixa
  reserva real i l'absència d'un cas amb ID reutilitzat. Preflight
  sense inventar un UUID d'event: el repositori l'assigna després.
- La reserva es crea només pel propietari FAC044 existent, sota el
  savepoint del traspàs i PREPARE econòmics. El lector dels rebuts
  torna a verificar les arrels físiques, l'import complet i l'F1
  original signat; fins i tot si un lot queda íntegrament reservat.
  La recuperació no crea un altre cas ni traspassa de nou.
- Reconeixement de CHARGE confirmat amb assignació INVOICE_PAYMENT o
  INSTALLMENT_PAYMENT, mateix pagament/IDPAG/total i distribució
  exacta per cada F1, amb la mateixa verificació completa de lots.
  No es crea cap cobrament nou.
- Les rectificatives i F1 de reemplaçament conserven els checkpoints
  fiscals independents PREPARED/READY, i la mateixa signatura de
  l'operació. La reserva/traspàs són atòmics entre si, no amb les
  emissions fiscals que ja es comprometen separadament.
  No s'executa cap devolució bancària automàtica; FAC044/V5 continua
  sent propietari de la decisió i la devolució eventual.

## Matriu de verificació

| Escenari | Resultat de contracte |
| --- | --- |
| 90 EUR pagats, destí 60 EUR, excedent pendent | Transferència 60; reserva 30 al rebut original |
| Mateix import amb devolució total autoritzada | Mateixa reserva 30, FAC044 autoritzada |
| Dos F1 originals, lot compartit entre traspàs i reserva, un lot només reservat del mateix F1 | Cada lot i arrel exactes; ambdós F1 participen en traspàs |
| Cas, ACL o display FAC044 invàlids | REVIEW abans del productor fiscal |
| Lot reservat d'un altre F1 o arrel incorrecta | REVIEW |
| F1 original íntegrament reservat i sense cap traspàs | REVIEW: encara no existeix un contracte fiscal independent per a aquest emparellament |
| Assignació fraccionada confirmada i reconciliada | Admesa |
| Assignació aliena, pendent, import/IDPAG incorrecte | REVIEW |
| Diferència amb despeses o excés retingut al destí | V2 no ho infereix; mantenir circuit manual signat o REVIEW |

## Evidència i límits

20 suites Node del checkout parcial han passat, incloses les dues
regressions FAC044 i el nou contracte
`sif/tests/course-change-native-surplus-no-db.cjs`. Aquestes són proves
de codi/DOM, no una execució fiscal. Fixtures PHP afegides/ampliades:
`sif/tests/course-change-native-surplus-no-db.php` i
`sif/tests/course-change-native-evidence-completion-no-db.php`.
No executades (no disponible CLI PHP). Validació PHP/MySQL i DEV:
comprovar rectificació + F1 reemplaçada, reserva atòmica, autorització
i decisió pendent, devolució parcial posterior V5 sense doble
rectificació, identitat del pagador, dos o més F1, fraccions, rollback
i represa del mateix cas. No confondre una reserva amb una devolució
efectiva. No es canvien els criteris de devolució V5.

Continuen fora de l'automatisme V2: documents històrics sense prova
integral, successions/àmbits mixtos amb despeses i F1 sense traspàs,
excés retingut en el destí, i qualsevol cas sense proveïdors/ACL
independents. En particular la devolució parcial posterior es valida
al propietari V5 amb la reserva existent, no es crea una política fiscal
nova ni es canvia la selecció comercial confirmada.
Sense desplegament, flags, migracions, bases reals o enviaments.

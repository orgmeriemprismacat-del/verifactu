# FAC-044 · Projecció de retorn PACK/GRUP i acreditació fiscal UC-071

Data: 26/12/2026. Candidat DEV en mode transitori, increment parcial; NO GO global. Autorització de Meriem: implementar i integrar codi sense activar flags.

## Costat monetari
UC028 conserva l'àmbit complet de la família PACK/GRUP acreditat en el snapshot original Redsys de cada lot. La projecció WEB modifica únicament el membre del retorn i exigeix les leases CURS/UC014/WEB de tota la família, tant en PREPARE com en recuperació/ACK. El manifest conserva el roster i les revalidacions eviten inferir titularitat d'IDPAG o canviar la composició. No s'admeten multi-membre en una mateixa operació, famílies bancàries sense snapshot ni altres especialistes per aquesta via. No es canvien els contractes de projecció individual.

## UC-071
Handoff privat per acreditar una rectificativa total per diferències i una F1 nova ja emeses per propietaris natius, mateixa identitat fiscal i import de destí aprovat, ORIGIN exactes, hash ALTA, decisió UC074 i terminal UC005. Mapa signat de lots limitat a una parella de factures origen/destí. Registre existent course_change_fiscal_effect i revalidació del segell en recuperació del traspàs. Sense nova emissió fiscal en aquest propietari, sense efectes fiscals duplicats ni exposició d'un nou endpoint. No és una nova regla fiscal ni un GO d'operació.

## Validació
11 fitxers PHP amb lint PASS; suite pura del roster i projecció, 10 comprovacions de l'envolupant fiscal i 14 de normalització UC028 PASS. Sense MySQL8/HTTP ni validació fiscal real; no execució de crons, migracions, retorns, comunicacions ni canvi de flags.

## Pendents
- Completar terminals especialistes fiscals i monetaris (incloent USOC/REGAL, famílies no acreditades i operacions multi-membre).
- Atribució dels saldos amb múltiples F1 o consums previs amb graf complet i no doble consum.
- Emissió i rectificació automàtiques UC-071, inclosa la connexió del productor d'aprovació i l'orquestració multiàmbit de documents nous.
- Validar DB/HTTP i recuperació real del cas candidat. Mantenir OFF i NO GO.

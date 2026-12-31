# FAC044 · Primera factura USOC de l'alumne amb diners d'una altra inscripció (31/12/2026)

Seguiment de la #2961: el cobrament bancari real i el traspàs intern són operacions diferents. Abast AL-008, AL-025 i FAC-044; només Gestió de diners. Mode transitori, cap saldo acumulat, cap crèdit, cap flag activat, cap desplegament.

## Codi incorporat (pendent d'execució PHP i DEV)

- Quota íntegra de l'alumne d'un contracte WEB USOC ENTITY_FINANCING aprovat, matrícules i IDPAG revalidats pel propietari real. La quota de l'entitat és independent. Sense cas, rebut, intent, lot o document anterior incompatible. Un origen fiscal directe real, sense crèdits ni arrels heretades.
- FAC044 conserva la sol·licitud no executable, aprovació V3 signada, permisos del propietari fiscal, reserva i checkpoints PREPARED/READY; emissió amb clau de destí dedicada, traspàs V2 posterior sota FLOW i WEB. Escriptura nativa del moviment i prova dels cobraments CHARGE originals. Compensació documental del destí (no nou cobrament bancari, IDPAG ni moviment de fons); vinculació al cas USOC i PREPARE en la mateixa transacció SIF. WEB CAS/ACK i lectura verificada del propietari abans d'habilitar l'emissió de l'entitat.
- La clau de primera F1 no es pot utilitzar fora del propietari; les assignacions i l'enllaç de cobrament tenen una guarda específica. Rellegeix la prova de procedència per a devolucions de l'alumne. No es modifica el circuit de cobrament independent de l'entitat.
- Modal existent, sense canvis al shell ni colors; informa de la quota íntegra i la separació de l'entitat, sense presentar el traspàs com a ingrés.
- Mateixos permisos i gates existents de FAC044, UC074 i emissió fiscal. Cap nova ruta pública ni activació.

## Evidència de proves

- Node: 11 scripts de regressió Consulta alumne executats. 10 executen comprovacions; el d'aspecte visual retorna SKIP sense PRISMA_CHROMIUM. Regalen, traspàs lliure, ingrés USOC, gestió multiorigen (contractes de transport), curses de resposta i baixa: PASS. Tres errors de fixtures preexistents reproduïts a la base; actualitzades assercions de transport i dependències de modal sense canviar el contracte del servidor.
- Nova prova PHP pura de quota, clau, signatura de payload, partició i rebuig d'arrels heretades: **no executada**, falta executable PHP.
- DEV: **NO VERIFICAT**. Cap operació real feta a DEV, cap desplegament, ni verificació de transacció SQL/rectificació/emissió/WEB ACK ni captura nova.
- PENDENT VALIDACIÓ FISCAL: comprovar amb l'equip fiscal la rectificació i document de destí del circuit existent abans de posar-lo en servei.

## Pendents explícits

- Reassignació de la quota de l'entitat (pagador, compte independent, procedència fiscal i devolució) no implementada amb aquest canvi.
- Primera F1 amb quota parcial, multiorigen o arrel històrica: fora de l'abast del nou propietari; rebuig segur. Els circuits ja existents no s'amplien a aquestes combinacions.
- Executar PHP lint i proves pures + transaccionals; exercir permisos, carreres, replay de cada checkpoint, errors SIF/WEB, lectura d'origen del cobrament, full quota, recuperació i futura devolució. Validar visualment contra HTML acordat a DEV amb els mateixos controls i gates autoritzats. No donar FAC044 per completat.

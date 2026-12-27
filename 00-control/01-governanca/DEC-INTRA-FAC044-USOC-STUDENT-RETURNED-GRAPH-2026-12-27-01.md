# FAC044 · Quota alumne USOC i custòdia amb retorn previ

27/12/2026 · Meriem autoritza completar codi i integrar amb main en mode transitori, sense activar cap flag. Increment parcial; NO GO operatiu. Decisions anteriors de FAC044, UC028, UC071, CUR010 i separació de pagadors USOC vigents.

## Abast i motiu

- El consumidor de conciliació existent pot derivar un excés o duplicat acreditat de USOC_ALUMNE al propietari de reserva FAC044, amb la mateixa doble signatura, ACL de l'expedient i certificat de titularitat que PACK/GRUP. Només model ENTITY_FINANCING, família d'un membre, factura STUDENT original del cas USOC i preu WEB igual a la quota estudiant congelada. Cap reserva de la quota entitat ni transferència bancària.
- UC028 i PREPARE/ACK reconeixen aquesta família individual USOC amb l'àmbit original Redsys, comproven la factura estudiant i revaliden el model i locks. La clau de l'edició del lease PACK/GRUP es corregeix a edition_id (contracte real CUR010). L'antecedent de quota entitat conserva el terminal independent, sense modificar-lo.
- Custòdia CURS amb saldo positiu preexistent en una mateixa F1 abans de pagar: només arrels natives directes, cobraments íntegres exclusius, retorns UC028 confirmats i acreditats, consum causal complet, cap doble consum/credit/traspàs/reversió. El propietari llegeix tota la història bloquejada, verifica el net WEB/SIF i segella el graf. El guard previ ordinari conserva el comportament anterior; només la capacitat tipada del graf precedent pot acreditar les devolucions. Recuperació revalida el digest de la història. Alternatives de relaxar l'import net o confiar en el rebut fiscal sense provenance descartades.
- UC071: correcció del handoff ja existent. MODE_RECTIFICACIO usa DIFERENCIES al model SIF, no el codi I de transport AEAT. El document rectificatiu ha de tenir exactament una relació inversa cap a l'original acreditat; no s'admet una rectificativa multiorigen per error. No s'introdueix cap criteri fiscal nou.

## Evidència
12 PHP lint PASS, quatre grups sense BD PASS: graf net 8, projecció familiar (incloent USOC), handoff fiscal 14, baseline UC028 14. MySQL8/HTTP/concurrència i validació fiscal real no executats. Cap canvi de flag, cron, configuració/ACL efectiva, DDL, comunicació o devolució real. La connexió és candidata al runtime DEV existent; no indica desplegament.

## Deute explícit
- REGAL comprador: el contracte de rebut UC028 exigeix source_enrollment_id positiu; no convertir regal_id o beneficiari del dret en matrícula/pagador. Cal un contracte acreditat de compte comprador, integració amb reserva i custòdia del dret (inclosa invalidació/ús parcial o consumit quan correspongui) i terminal propi; no inventar autorització fiscal.
- Saldos amb més d'una F1 requereixen repartiment per àmbit i cobertura fiscal adequada (no assignar el total a una F1 amb cobertura parcial). Grafs amb transferències o compensació i saldos zero amb història continuen REVIEW.
- UC071 continua amb acreditació de parella ja emesa, no emissió automàtica. Cal planificar les operacions fiscals autoritzades per cada document i journal de reintents multiàmbit abans de connectar el terminal UC074/005/issueInvoice a l'orquestrador. PENDENT VALIDACIÓ FISCAL en la futura nova automatització.
- Validar els productors i executors contra MySQL8/HTTP i credencials/gates físics quan es faci la migració. No GO.

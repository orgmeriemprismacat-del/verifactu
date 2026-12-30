# FAC044 · Quota pròpia de l’alumne USOC — ingrés bancari acreditat

Data: 30/12/2026. Abast: AL-008, AL-025 i FAC-044. Continuació de #2954 sobre main 3fdf892a93.

## Implementat (candidat, no activat)

- Entrada contextual a Gestió de diners amb la mateixa graella, botons i shell corporatiu. Només s'admet al servidor el model ENTITY_FINANCING.
- Dues ordres diferents: F1 de l’entitat (sense cobrament) i F1 d’un instal·lament de l’alumne (amb ingrés bancari real identificat per l’operador). No inventar import, IDPAG, cobrament o tipus de moviment.
- El PAY original revalida el model WEB i llegeix l’oferta/ledger natius. El terminal ManualWorkspaceSpecialistCommand / ManualUsocStudentInstallment / InvoiceService conserva els rols de facturació i conciliació, lease, FLOW, propietat original i exclusió de la referència bancària prèviament registrada. La previsualització no té efecte.
- Mateixa ruta autenticada FAC044 amb exclusió de BEGIN i COMMIT genèrics, sense nova configuració. UUID d'ordre separat per actor, matrícula i tipus.
- ACK fiscal, rebut, saldo de la quota, projecció WEB i reserva de correu independents. Una recuperació consulta l'ordre original; només continua la projecció i reserva natives si corresponen a l'ordre verificat. Si no consta cap DISPATCH, la nova revisió exigeix el bloqueig i l'observació nativa encara apta.
- Cap moviment intern entre inscripcions en aquesta branca de cobrament.

## Evidència local d’aquesta sessió

Executat: comprovació de sintaxi JS i git diff --check; wallet, free transfer, incoming (contractes estàtics), baixa/pagador, row-wallet, economic history, shell, REGAL, FAC044 operator static, FAC044 simplified route static i usoc-student-contract (11 suites Node). Contractes d'API i guardes acreditats per inspecció i prova estàtica; no MySQL ni HTTP DEV.

Dues fallades d'asserts reproduïdes a main original 1f4b385d50: family-transport (format d'una crida client) i v12-main-screen (font-size de CSS). No modificar altres apartats.

No executat: la suite PHP fac044-usoc-entity-invoice-no-db ampliada (PHP absent, instal·lació del runtime WASM no disponible). Browser layout ampliat a 320/390/768/1280 px **no executat**: /usr/bin/chromium és un wrapper però el binari no existeix. No s'ha obtingut sessió DEV ni prova d'una matrícula real. No canviar l'estat a VERIFICAT.

## Pendents abans de donar l'apartat per completat

1. Primera F1 de l'alumne **finançada per un traspàs des d'una altra matrícula**, no per ingrés exterior: cal propietari natiu que vinculi el moviment antic, el rebut original, quota/cas USOC i emissió fiscal en una operació recuperable. No convertir un INTERNAL_TRANSFER en CHARGE ni fer servir aquest formulari per enregistrar un cobrament inexistent.
2. Reassignació de la quota de l'entitat: titularitat i compte independent, no saldo d'alumne. Cal journal monetari propi que consumeixi assignacions reals de l'entitat, exclogui devolució/doble ús i verifiqui fiscalitat, destinació i titularitat. No crear crèdits en mode transitori.
3. Proves de PHP, navegador i DEV: F1 inicial, parcial/múltiple, referència bancària duplicada, pèrdua ACK, recuperació WEB i ACL reals; verificar sense enviaments/efectes no autoritzats. Validació fiscal pendent si es canvia titularitat/causa fiscal.

Mode transitori, cap flag activat, cap migració aplicada, cap correu o cobrament real executat.

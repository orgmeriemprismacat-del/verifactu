# DEC-UC004-MANUAL-PARITY-PREVIEW-WIRE-2026-12-28-01

Data 28/12/2026. Aprovació d'abast Meriem: captures aportades d'UC004 DEV, camps calculats en gris (no blau), conceptes i detalls com Factura manual, reparar previsualització; integrar amb main en mode transitori, cap flag activat, cap simulació operativa. UC004/FAC-009/FAC-037. Complementa DEC-UC004-UX-GRUP-PREVISUALITZACIO-2026-12-28-01 i DEC-UC004-WEB-SNAPSHOT-42000-2026-12-28-01. Estat: IMPLEMENTAT i PROVAT OFFLINE; verificació, visual i desplegament DEV pendents.

## Motiu i abast

Les captures mostren l'antiga graella horitzontal i l'alerta genèrica «La previsualització no correspon a la selecció actual». La branca antiga del navegador barrejava vinculació de dades amb admissió de l'emissor V7; una resposta amb imports correctes i emissió declarada sense owner qualificat era rebutjada com a selecció incorrecta. Aquesta fallada és reproduïble offline. No disposem de la resposta JSON real de la captura i no es conclou que sigui exactament el seu motiu. Els errors de permís, SQL i prova comercial de la decisió prèvia continuen vigents.

- Mateixa estructura de targeta que Factura manual: capçalera compacta, concepte i detalls a tota l'amplada (verticals), imports en graella responsiva separada, línies lliures amb la mateixa estructura. Eliminar les regles antigues de capçaleres per columna. Valors de només lectura (inclòs total) gris neutre, fons gris clar i text gris fosc; controls editables blancs. Cap canvi del shell ni del flux.
- Separar comprovació del contingut (selecció, receptor, contracte signat, detalls, imports i propietats econòmiques) de l'admissió fiscal. Permetre revisar esborrany fidel mentre PAY no acredita que el pot emetre; impedir acceptació i confirmació quan falta readiness estricta o l'owner V7 QUALIFIED_V7. No tolerar canvis d'entitat, documents, membres o imports, ni crear un hash local o autoritzar emissió per un esborrany.
- Desglossar missatge de discrepància amb codis UC004_PREVIEW_... i referència correlacionada PAY (SIF_UC004_PREVIEW_REPLY, només versió, comptadors i readiness). La lectura automàtica del pas 3 conserva les dades i indica la discrepància en línia, sense modal interruptor. Pas 4 continua amb PDF/correu reals quan PAY els retorna; no inventar PDF si falta.
- Alternativa descartada: relaxar el gate/acceptació per fer passar el preview; mantenir CSS de taula i afegir més excepcions. Cap DDL, flag, permís, modificació de dades ni canvi fiscal. No es recupera tarifa GRUP a partir d'una diferència estimada.

## Evidència

24 Node PASS incloses proves contracte PHP–JS en sis escenaris de línies (CURS, PACK, GRUP acreditat i no acreditat, USOC, GRUP addicional), validació d'esborrany sense owner i discrepàncies. 35 PHP V7 i 45 PHP lector UC091 PASS, lint PHP WASM i DOM HTML real de la vista sense IDs duplicats. No execució MySQL, cap factura, cobrament o correu real. Chromium disponible només com a llançador sense binari; visual de píxels/DEV NV. [FTP i retest](../../documentacio/07-operacio-i-desplegaments/UC004-DEMO-DEV-2026-12-29.md).

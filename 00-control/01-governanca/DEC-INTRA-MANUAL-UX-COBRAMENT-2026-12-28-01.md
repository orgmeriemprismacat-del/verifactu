# DEC-INTRA-MANUAL-UX-COBRAMENT-2026-12-28-01

**Data:** 28/12/2026. **Abast demanat per Meriem:** corregir separació visual del cobrament independent, tipus de compra amb etiqueta/icona/color, informació en modal, opcions TPV i error de transferència en la pantalla de factura manual. Mode transitori, cap flag activat.

Continua DEC-INTRA-FACTURA-MANUAL-2026-12-21-02, DEC-INTRA-MANUAL-ACL-DEV-2026-12-27-01, DEC-INTRA-MANUAL-TPV-UC023-DEV-2026-12-27-01 i DEC-INTRA-MANUAL-TPV-INDEPENDENT-2026-12-27-01. No modifica cap regla fiscal ni crea un propietari econòmic.

## Implementació i alternatives

- El cobrament posterior de factura independent és necessari per no crear una segona F1. En lloc del desplegable aïllat entre pestanyes i cerca, accés a la targeta «Factura independent» i al resultat d'emissió pendent, en diàleg accessible. Reserva, estat, custòdia de comanda i terminal original intactes. Recuperació pendent visible a la mateixa targeta.
- Tipus CURS/PACK/GRUP/REGAL amb classes de color de Consulta alumne; també USOC amb el color rosa existent. Icones semàntiques de Material Icons que carrega el shell (PACK/REGAL equivalents en aquesta font), sense fonts noves. Aplicat en resultats, selecció, detall i especialistes.
- El botó d'informació consulta l'àmbit complet en diàleg, amb generació de lectura pròpia i comprovació de clau, sense seleccionar la compra, obrir la fase de cobrament ni canviar el pas. Es descarten respostes tardanes.
- Recuperar un TPV efectuat demana DS_ORDER original i conserva el contracte del propietari; data, import i estat només es mostren quan són acreditats. Nou TPV diferenciat, sense enviar un nou mode a l'API: factura prèvia -> consulta de factura/enllaç existent; CURS individual sense referència fiscal -> ruta preexistent /enllac-pagament-curs.php?idInsc=... amb ACL pròpia; PACK/GRUP -> circuit conjunt o factura abans de pagar, mai ordre individual improvisada. L'enllaç UC106 continua requerint les seves dependències originals; no s'activa cap gate. No s'implementa aquí un nou iniciador de pagament vinculat genèric ni es registra un TPV per una declaració manual.
- La previsualització vinculada podia retornar HTTP 503 per qualsevol error PAY i usar l'etapa AJAX_SEARCH_WEB després de la lectura WEB. Ara es registra AJAX_LINKED_SETTLEMENT, es conserven els codis de conflicte/validació/permís i es distingeixen les indisponibilitats. PAY genera referència i fase fixa de lectura, classe, errno i ubicació de codi sense dades del rebut ni SQL. INTRA registra HTTP/codi/referència PAY i la seva pròpia referència. Conflictes de referència/import/compra coneguts tenen missatge específic. No es transforma cap fallada en una absència de cobrament.
- Alternativa descartada: desactivar guàrdies, obrir permisos, simular recepció TPV, emplenar dates/imports no autoritzats, duplicar la lògica dels propietaris o crear un segon emisor. No s'han tocat DDL, secrets, configuració ni flags.

## Verificació

Sis comprovacions Node (purchase-dialog, enrollment-search, linked-settlement-boundary, v10-workspace, tpv-boundary i page-diagnostic) PASS, incloent comprovació aïllada de modal i respostes tardanes, i contracte de cerca parcial ja existent. PHP WASM lint dels sis fitxers PHP modificats PASS. Proves de codi i DOM aïllat, **no** operacions de cobrament simulades en DEV ni acceptació real. No s'ha reproduït l'error e5c9f7f1fe6ea7c9 a PAY: el missatge erroni sí queda corregit; cal log PAY/INTRA correlacionat si persisteix l'error operatiu. QA visual/HTTP/MySQL/Redsys/hosting NV, NO GO nou.

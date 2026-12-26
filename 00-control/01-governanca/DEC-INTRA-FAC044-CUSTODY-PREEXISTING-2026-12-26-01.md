# DEC-INTRA-FAC044-CUSTODY-PREEXISTING-2026-12-26-01

Acord de Meriem: acabar l'atribució amb saldos preexistents i terminals especialistes i UC071 ordinari, integrar main en mode transitori, cap flag activat. Base cb28cbb7308b després de #2380.

## Fracció prèvia CURS acreditada
El mateix propietari privat de custòdia CURS admet paid_before positiu de la intenció original, amb suma limitada al contracte original de la F1. Solament matrícula ordinària individual, F1 emesa abans de cobrament, una línia, titularitat i signatures existents. Cada cobrament preexistent ha de ser CHARGE CONFIRMED del mateix IDPAG amb una assignació completa sobre la F1 i exactament una arrel directa EXTERNAL_ALLOCATION, mateixa línia/matrícula, sense reversió, consum ni cap altre moviment. Els conjunts de rebuts, lots i assignacions han de coincidir i sumar exactament paid_before. Es congela prior_sha256 al compte signat i es rellegeix abans d'assignar; en recover es verifica exactament el mateix graf excloent només el nou rebut/arrel acreditats. No s'infereix el saldo pel total WEB. Cap nou CHARGE, factura o modificació de rebuts previs. El saldo residual després de retorns del rebut nou conserva les seves comprovacions originals.

Si WEB ja és paid_before+amount, no es torna a projectar; si és paid_before, el mateix PREPARE/ACK compartit aplica el target absolut i conserva data/estat segons si es completa el contracte. Un valor divergent queda REVIEW. Compatibilitat del compte i journal zero inicial anteriors: camps nous només per saldo positiu. Alternativa descartada: acceptar qualsevol saldo agregat o sumar increment rere increment en cada retry.

## Evidència i límits
4 fitxers lint PHP WASM PASS; 11 grups de regressió pura de disposició PASS, inclosos saldo previ, target, digest i recuperació. No MySQL8 real, HTTP, concurrència o execució del consumidor. Cap flag, cron, migració o desplegament canviat; NO GO operatiu. No admet grafs preexistents amb traspassos, compensacions, lots històrics, múltiples factures, rebuts sense titularitat ni rectificacions; no substitueix els terminals especialistes PACK/GRUP/USOC alumne/REGAL sense reserva o dret monetari acreditat.

# DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05

## Acord de Meriem · 28/12/2026

> doncs acaba d'automatitzar la rectificativa en l'anul·lació massiva i implementa la conservació com a saldo lliure quan no hi ha cobertura fiscal vigent. integra-ho amb el main, en mode transitori, sense activar cap flag i sense simulacions.

Supera parcialment [DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04](DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04.md): ja no cal preparar manualment la rectificativa prèvia en el cas ordinari delimitat, i una conservació sense obligació fiscal pot deixar diners lliures en el mateix llibre monetari.

- CUR010/AL012: només després de confirmar l'anul·lació original i rellegir el fill immutable, ACL, ticket, matrícula i cobrament real, una sola F1 exclusiva amb línia exempta d'IVA i arrel directa única, import original coincident amb pagat o preu i absència de reserves/efectes pendents. Proposta i confirmació interna UC074 amb emissor UC005; R1 per diferències, total íntegrament negatiu (operació íntegrament deixada sense efecte). Mateixa clau per fill/factura; no s'emet si ja hi ha rectificació. Preflight de nou i exclusió concurrent a l'emissor. UC006 valida la rectificativa efectiva, refresca la instantània i reserva abans del tancament acadèmic. La classificació fiscal s'ha de validar amb Facturació abans de l'acceptació funcional; si UC074 no admet la proposta, queda revisió.
- FAC044: conservar total o parcial d'una baixa o anul·lació ordinària amb cobertura fiscal neta zero acreditada per documents i esdeveniments canònics. Relectura reserva, lot, import WEB, ledger, receptor fiscal i alumne. Segell al mateix esdeveniment de decisió; només s'allibera la reserva; no es crea CHARGE, REFUND, credit_balance, factura o acreditació personal. Si hi ha cobertura vigent es conserva el circuit protegit anterior.
- AL025: llegeix saldo lliure des de la decisió segellada, la reserva i el romanent reals. Traspàs directe ordinari a matrícula activa, no pagada, mateix alumne i receptor fiscal, una F1 exclusiva vigent i capacitat suficient; vista prèvia vinculada a import i documents, confirmació explícita, escriptor/registre/ACK existents. No es requereix fitxer d'autorització extern en aquest recorregut.
- No s'activa cap flag ni s'afegeix configuració, migració o cron. Es mantenen ACL, gates existents, fiscalitat, HMAC, fences i validacions. No creació dels 15 expedients ni cap efecte DEV durant el canvi.
- Fora d'abast: factura compartida, múltiples arrels, impostos o fiscalitat especial, PACK/GRUP/USOC/REGAL, rectificacions complexes i no conciliades, destinatari diferent, destinació sense F1 o amb pagaments previs, múltiples decisions de conservació sobre el mateix expedient, romanents històrics sense segell. No forçar la classificació ni imputar saldo artificial.

[Runbook DEV](../../documentacio/07-operacio-i-desplegaments/FAC044-RECTIFICACIO-SALDO-DEV-2026-12-28.md). Proves pures locals i lint; DEV/AEAT/MySQL físics no verificats.

# DEC-UC014-CONTINUITAT-DESTINATARI-FRACCIONS-2026-11-16-01

> **SUPERADA PER [DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01](DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01.md), 30/12/2026.** El text següent es conserva com a antecedent. S'aplica la decisió nova a la facturació i als nous cobraments; no es canvia l'original d'una factura emesa.

**Data:** 16/11/2026.
**Estat funcional:** ACORDADA per la responsable en la conversa de la incidència de la segona fracció.
**Estat d'implementació:** **integrat a `main` amb PR #1883, squash commit `e083c7dd5dd3eeb10a767205b3273bc8e7176ba5` (16/11/2026)**. 38/38 proves PHP natives en fixtures aïllades; **NO verificat a MySQL8/HTTP/Comvive ni desplegat per FTP**. **PENDENT VALIDACIÓ FISCAL** per canvis reals de destinatari d'una mateixa prestació.

## Regla aprovada

En una matrícula individual de CURS amb factura/s d'un cobrament anterior, les fraccions successives corresponen a una mateixa prestació i mantindran per defecte el mateix **destinatari fiscal**. El pagador material (titular de targeta, persona que fa la transferència) pot ser diferent i no altera el destinatari.

**Abans de generar la intenció Redsys** i a la confirmació de dades fiscals del PAY, comparar la nova informació de facturació amb la darrera evidència fiscal canònica **dels registres ALTA i factures emeses de la mateixa matrícula**. Si hi ha diferència d'identitat fiscal, nom/raó social o domicili de facturació, mostrar alerta, no avançar al banc i derivar el canvi a revisió de Secretaria. No revelar al navegador les dades de factures anteriors. Canvis merament del correu de notificació poden gestionar-se per un canal separat sense mutar factures.

**La verificació no és només visual:** SIF ha de repetir la validació sota bloquejos i amb el destinatari confirmat abans de crear una intenció Redsys i quan liquida el callback. Un POST directe no pot evitar-la. Si hi ha historial fiscal ambigu, sense ALTA fiable o amb incidència AEAT, cal revisió, no autoritzar una factura alternativa o corregir-la amb SQL.

**Cas de prova:** matrícula 125374, IDPAG 2000074, primera F1 A2026/2942 (10 EUR), segona DS_ORDER 837771993415 (10 EUR) signada però worker INCIDENT. L'ordre bancària existent no es pot repetir; cal reconciliar-la pel DS_ORDER original o tramitar una devolució/revisió autoritzada.

## Fronteres i decisions relacionades

- DEC-FRAC-2026-10-11-01: es permeten les fraccions successives, una F1 nova només per cobertura no facturada.
- DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01: un sol receptor per CHARGE; en PACK/GRUP amb compres diferents, separar les fraccions per receptor segueix sent possible i queda **fora** de la política d'una única matrícula individual.
- Aquesta decisió **concreta per a CURS/una matrícula** el criteri de continuïtat, i deixa superada la lectura de la PR #1883 que permetia canviar automàticament el receptor d'una fracció CURS no coberta només perquè la factura anterior estava totalment liquidada.
- Normativa de referència: RD 1619/2012 art. 6 i 15, identificació correcta del destinatari i factures rectificatives; el mer fraccionament no es declara jurídicament préstec o finançament regulat.

## Estats i proves obligatòries

DOCUMENTAT: en aquesta PR, quan quedi enllaçada al registre canònic.
IMPLEMENTAT: integrat a `main` via PR #1883 amb API HMAC de comprovació, alerta a la revisió WEB/PAY i guard del SIF abans d'emetre la intenció Redsys i en el callback.
PROVAT: 38/38 casos PHP natius amb PDO sintètic i client HMAC simulat; evidencia `documentacio/05-proves-i-evidencies/UC-014/2026-11-16-fiscal-continuity-38-php-tests.json`. No equival a prova MySQL/HTTP.
VERIFICAT/DESPLEGAT: NO. MySQL8/Comvive/HTTP/TPV i recuperació de l'INCIDENT pendents.

Cap canvi a dades fiscals segellades, callback bancari, AEAT, ni regeneració de DS_ORDER. No afirmar que un canvi de destinatari és il·legal sense qualificar el contracte: via de revisió humana i fiscal.
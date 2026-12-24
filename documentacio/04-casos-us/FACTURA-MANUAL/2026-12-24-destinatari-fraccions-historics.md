# Factura manual: destinatari fiscal PACK/GRUP i rebuts històrics
## Mode transitori, PR #2227

- Integració amb el main vigent de 24/12/2026: canvis de rutes de la intranet i CUR-010. Es conserva el bloqueig d'edició d'origen durant la reserva i el commit de les comandes manuals de facturació, cobrament i conciliació.
- El destinatari fiscal d'una primera factura PACK/GRUP es pot seleccionar independentment del responsable comercial. Si difereix, la comanda original guarda la identitat fiscal (NIF normalitzat i hash del nom) i el terminal vincula l'operació a la mateixa selecció mitjançant un esdeveniment BIND_RECIPIENT dins la transacció de la primera F1. No es modifica el PAYER, participants, titularitat de diners ni el rebut.
- La cobertura comercial i el preflight TPV/replay Redsys exigeixen aquesta identitat quan hi ha un vincle original; els canvis de receptor d'una factura ja emesa continuen al circuit rectificatiu. La prova no autoritza la reemissió, ni és un nou pagament.
- Un rebut històric amb lots originals ja vinculats pot conciliar-se encara que hi hagi altres rebuts de la compra pendents de completar. Es validen tots els rebuts i els límits agregats per línia, factura i matrícula, però només s'afegeixen les assignacions absents del rebut cercat. Les altres comandes han de ser confirmades per separat.
- Els imports amb lots originals sense UUID de factura i línia es mostren separats dels imports ja conciliats; no es consideren diners disponibles ni autoritzen duplicar el CHARGE.

## Límit operatiu
Els terminals continuen amb TERMINAL_RELEASED=false. Ni els canvis de destinatari ni l'assignació històrica s'han provat amb MySQL DEV, TPV real, SMTP o AEAT. Falta un vincle fiscal durable i transversal per a lots històrics sense factura/línia (amb custòdia de la procedència i compatibilitat amb devolucions, baixes i canvis de curs). No s'han de modificar ni recrear lots originals sense una evidència immutable. La rectificació d'un destinatari ja facturat no es fa mitjançant una nova F1.

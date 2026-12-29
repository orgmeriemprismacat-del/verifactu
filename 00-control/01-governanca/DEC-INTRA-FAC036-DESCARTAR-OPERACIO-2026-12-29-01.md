# DEC-INTRA-FAC036-DESCARTAR-OPERACIO-2026-12-29-01

**ACORDADA expressament per Meriem el 29/12/2026:** «implementa el botó de descartar operació i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag». Abast: FAC-010/011 i cerca comuna FAC-036 de Crear factura manual. Complementa [DEC-INTRA-FAC036-SORTIDA-RESULTAT-PENDENT-2026-12-29-01](DEC-INTRA-FAC036-SORTIDA-RESULTAT-PENDENT-2026-12-29-01.md) i [DEC-INTRA-MANUAL-REVISIO-PREDEV-2026-12-28-01](DEC-INTRA-MANUAL-REVISIO-PREDEV-2026-12-28-01.md); no substitueix els criteris de tancament fiscal.

## Contracte i UX

- A l'avís «Tens una operació pendent de confirmar» de la cerca aparcada, mostrar **Descartar operació** al costat de Recuperar operació, amb confirmació explícita. Només s'ofereix el nou accés quan existeix la comanda independent original enviada i l'entorn és DEV (el propietari PAY de CLOSE_ISSUE és DEV-only). La càrrega incerta sense UUID original no ofereix un descart. El pas Resultat reutilitza el mateix controlador.
- En la cerca aparcada, l'única excepció nova al bloqueig de comandes és STATUS/CLOSE_ISSUE amb la mateixa comanda original i cap camp addicional. En confirmar, consultar STATUS de PAY i, només amb NOT_ISSUED de la mateixa comanda, sol·licitar CLOSE_ISSUE. NOT_ISSUED no és prova de tancament. Només l'ACK ISSUE_CLOSED amb UUID idèntic, can_repeat_issue=false, no_fiscal_write=true i no_money_write=true permet alliberar el bloqueig i tornar al pas de cerca. Es conserva el journal CLOSED i el tombstone durable PAY existent.
- Si ja hi ha emissió, TPV pendent/en revisió/retirat, recuperar el resultat original al pas 6 i no descartar. Davant negativa, ACK perdut, 403/503, identitat incorrecta o prova incompleta, fer STATUS del mateix UUID i conservar la recuperació i el bloqueig llevat d'un resultat terminal acreditat. No retirar un TPV ni tornar a executar ISSUE. Si es cancel·la la confirmació, no fer cap petició.
- Sense backend, ACL, CSRF, HMAC, gates, flags, DDL, secrets, propietaris ni regles fiscals nous. S'utilitza l'AJAX, journal i servei ManualIndependentIssueClosure vigents; aquest últim comprova l'absència d'evidència fiscal, monetària, de reserves i auditories sota el mutex de la comanda. No s'elimina cap registre fiscal. PRE/PROD no guanyen permisos de tancament.

## Alternatives descartades

Eliminar el journal o buidar la sessió, desbloquejar amb NOT_ISSUED, canviar l'idempotència, tornar a enviar ISSUE o forçar la retirada de TPV. Alternativa d'obligar a recuperar i navegar al pas 6: segura però innecessàriament llarga quan es vol descartar des de la cerca.

## Traçabilitat i proves

Fitxers de lliurament FTP intranet: `app/pages/facturacio-crear-factura-manual.php` i `public/js/facturacio-crear-factura-manual.js`. Requereixen el contracte ja integrat del PAY i transport DEV de DEC-INTRA-FAC036-SORTIDA-RESULTAT-PENDENT-2026-12-29-01; no es modifiquen aquests fitxers. S'actualitza l'inventari viu i es cobreix la navegació/reposició del mateix UUID.

**DOCUMENTAT/IMPLEMENTAT:** codi candidat en mode transitori. **PROVAT:** sintaxi JS i 7 suites Node focals sense BD (pending-navigation, startup, final-review, parity, V10, demo-final, essential-demo). Les dues darreres assercions de contracte de V10/essential-demo que havien quedat desfasades es reconcilien amb l'estat existent del main (issueParked i diagnòstic phase/origin); no es modifica el backend. Els tests de descart cobreixen l'ACK correcte, resposta perduda, 403/503, UUID/prova incorrecta, recuperació d'emissió i reserves TPV, emissió tardana, cancel·lació de confirmació i abast PRE. **VERIFICAT/DESPLEGAT DEV/PRE/PROD:** NV; no s'han fet peticions fiscals o econòmiques a hosting. Cap activació ni GO.

**Següent pas DEV:** pujar els dos fitxers d'Intranet de manera conjunta i comprovar la recuperació original, el descart sense efectes amb auditoria PAY, la negativa amb F1/cobrament/reserva i el desbloqueig només després d'ACK acreditat. Verificar el comportament visual i HTTP real amb l'ACL vigent.

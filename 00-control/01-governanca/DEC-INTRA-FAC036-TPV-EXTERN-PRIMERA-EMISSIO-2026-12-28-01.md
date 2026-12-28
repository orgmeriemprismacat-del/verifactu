# DEC-INTRA-FAC036-TPV-EXTERN-PRIMERA-EMISSIO-2026-12-28-01

Data: 28/12/2026. Acord de Meriem: completar la primera emissió dels rebuts TPV externs de PACK, GRUP, USOC i REGAL. Mode transitori, sense activar cap flag.

## Implementació candidata

- Reutilitza el panell privat PAY de recuperació de pagaments, l'ACL vigent de factura manual, i el registre de custòdia de la migració 000098. No crea una notificació Redsys sintètica ni una nova comanda. No hi ha cap migració nova.
- Prova del rebut efectivament liquidat, referència bancària i comercial, data/import, comerç/terminal, DS_ORDER canònic, titular fiscal i pagador acreditat; bloqueig d'àlies i ordre; revalidació amb fingerprint i deduplicació. Primer registre i emissió fiscal amb propietari natiu dins la mateixa transacció, sense inferir una titularitat no acreditada.
- PACK i GRUP: preus/descomptes del snapshot original; primera emissió de compra completa o fracció, repartiment explícit compatible amb ordre comercial, lots i atribució natius. Sense nou destinatari fiscal. Projecció posterior per propietari natiu, no s'envia correu automàtic de compra compartida des d'aquest terminal privat.
- USOC: quota d'alumne separada del finançament de l'entitat; primer rebut de cada titular mitjançant els propietaris natius, sense reutilitzar fons de l'altre titular.
- REGAL: propietari i vinculació originals; activació segons el cobrament complet i la validesa nativa, mai per una simulació de webhook.
- Recuperació del rebut existent amb comparació de prova/pla/assignacions i projecció separada. Si la projecció no està habilitada, el rebut roman registrat amb projecció pendent.
- Consulta privada dels rebuts existents: partició per destinataris fiscals, excés, saldo i assignacions incompatibles. **No executa una nova assignació multifiscal ni una emissió simultània a diferents destinataris**: el moviment físic únic encara necessita un propietari multi-F1 autoritzat amb prova de repartiment; es manté DEC-UC088. No es duplica CHARGE ni es canvia titularitat de rebuts amb assignació incompatible.

## Validació i límits

Proves pures locals de validació de prova, partició i bloqueig de claus privades, especialistes REGAL/USOC, esborrany compartit i fraccions. QA obligatòria de transaccions MySQL, recuperació postcommit, concurrència, projecció WEB, PDF i HTTP DEV. No s'ha desplegat ni executat cap operació real. NO-GO per a rebuts multidestinatari o incompatibles sense propietari i partició acreditats; no activar flags.

Resultats locals: sintaxi PHP 13/13; configuració de desplegament JSON vàlida; prova nova de primera emissió PASS, proves específiques REGAL/USOC i esborrany compartit PASS. Bateria de distribució compartida: 134 PASS / 1 FAIL (testGlobalFundGuardAcceptsExactMixedAttribution). Bateria UC088: error Unsupported replay scope is rejected before lookup. Tots dos errors es reprodueixen també amb l'overlay local anterior al canvi (no és una validació integral del main ni de MySQL).

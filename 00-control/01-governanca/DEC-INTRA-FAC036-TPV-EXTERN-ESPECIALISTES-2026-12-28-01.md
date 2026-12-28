# DEC-INTRA-FAC036-TPV-EXTERN-ESPECIALISTES-2026-12-28-01

Data: 28/12/2026. Abast: FAC-036, UC004, PACK, GRUP, UC086/USOC i UC017/REGAL. Candidata DEV, mode transitori, **NO GO operatiu**.

## Decisió

- Afegir al panell privat PAY de recuperació de pagaments una conciliació de rebuts externs acreditats amb **factura F1 existent i propietari comercial original**. Es conserva el flux ordinari CURS i independent de la PR #2530. La prova és un rebut liquidat verificat per un operador privat amb referència bancària, SHA-256 de l'evidència bancària i comercial, data exacta i pagador acreditat. No es fabrica ni signatura, ni notificació, ni intent. L'operador declara la prova custodiada: no és una consulta telemàtica al banc.
- Preview de només lectura; confirmació CSRF vinculada a actor, caducitat, prova i pla verificat sota el propietari de la factura. El pagador és independent del destinatari fiscal. Per a cobraments parcials de PACK/GRUP i UC004, cal un tall exacte per participant/factura o destí natiu; no repartir proporcionalment. El total restant complet pot derivar-se de la cobertura fiscal acreditada. El receptor fiscal únic i l'ordre de cobertura del propietari continuen obligatoris.
- PACK/GRUP: reutilitza cobertura, distribució, lots i propietari de diners natius; si la factura té diari UC004, se'n conserva la partició i terminal. USOC: quota d'entitat sobre la seva F1 exclusiva, sense ingressar diners al saldo de l'alumne. REGAL: factura original pendent/parcial, dret creat només quan consten tots els cobraments confirmats, i data de l'últim cobrament acreditat. UC004 natiu: distribució explícita entre destins de membre i línies lliures quan el propietari natiu admet l'operació.
- Un CHARGE REDSYS / RECONCILIATION per rebut extern, assignació a la cobertura existent, cap nova factura per aquesta operació. Reserva normalitzada de DS_ORDER, referència bancària i hash comercial, claims de pagament i bloqueig de reús per altres terminals. Es conserva el pla immutable i s'evita repetir el CHARGE en cas d'error de projecció.
- Projecció absoluta pels projectors actuals (PACK/GRUP i UC004) i UC047 dedicat per REGAL; si el projector UC047 no està disponible es manté el rebut registrat al SIF i la projecció pendent. USOC entitat no altera WEB. El bloqueig pendent impedeix que un altre terminal operi sobre els mateixos membres/factura fins a ACK. Es reintenta amb la mateixa prova.
- Sense flags nous ni activats, sense dades de backfill ni càrrecs reals. L'accés privat i els guards DEV, fiscal pause i fence existents continuen. No depèn del flag de publicació d'enllaços de pagament. Aplicar migració additiva `2026_12_28_000098_manual_external_tpv_invoice_receipt.sql` (després de 000097) abans de desplegar.

## Límits explícits

No crear F1 sense cobertura comercial/fiscal original a PACK/GRUP/USOC/REGAL; continua pendent aquest circuit de primera emissió especialitzada, la quota USOC d'alumne independent del propietari d'entitat fora d'UC004 natiu, els grafs amb titulars fiscals diferents que requereixen particions independents, i rebuts amb assignacions històriques prèvies incompatibles o intents originals incerts. No substituir ni reassignar una factura ni fabricar evidència. Proves de DEV i MySQL pendents; no simular un GO.

## Proves exigides a DEV

1. PACK i GRUP amb cobertura en una i diverses F1, total i dues fraccions de diferents pagadors; conservar imports exactes i propietat.
2. USOC entitat parcial i total: ni canvi a la quota alumne ni cap lot d'alumne.
3. REGAL pendent/parcial; verificar dret exclusivament després del total i ACK UC047.
4. UC004 amb destins natius diferenciats i reintents, inclosa fallada WEB postcommit.
5. Aliases, hash comercial, referència bancària, reutilització genèrica, callback tardà, destinatari diferent, intent incert, cobertura incompleta, concurrència amb devolucions. Sense cap emissió o cobrament duplicat.

## Resultats locals

- Lint PHP WASM dels fitxers modificats i JSON de desplegament: PASS.
- Prova pròpia de validació de prova bancària, repartiments exactes, clau reservada i prova de REGAL: PASS. Regressions pures de TPV extern CURS, instal·laments REGAL, primer instal·lament de targeta i propietari compartit UC004: PASS.
- Suite general de distribució compartida: 134 PASS / 1 FAIL (contracte de prioritat de membres; prova local amb dependències parcials). Suite general UC004 incompleta per divergències de les dependències de cobertura; UC088 falla en el mateix punt de reús amb l'overlay del codi anterior. No es declara una suite integral verda. MySQL, HTTP DEV i proves bancàries reals NV.

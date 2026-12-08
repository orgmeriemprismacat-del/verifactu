# DEC-UC017-FISCAL-DELIVERY-PAY-PROD-2026-12-08-01 — Lliurament fiscal separat REGAL

**Aprovació d'abast:** 08/12/2026, responsable del projecte («fes» a completar l'autorització fiscal PAY i preparar PROD només amb flags privats). Implementació en branca; no autoritza l'activació, el desplegament o la fusió a main. #2039 / #2061. Complementa la decisió de reactivació de #2039 i DEC-ENV-CODI-UNIC-MAIN-MULTIENTORN-2026-11-18-01.

## Contracte
- Compra REGAL: comprador i receptor fiscal separats; si coincideix el contacte fiscal acreditat, conserva el guard d'adjunt comercial; si difereix, únicament factura al contacte fiscal confirmat, targeta al comprador i resguard intern independent.
- Política automàtica `REGAL_PAY_FISCAL_DELIVERY_V1` seleccionada només per configuració privada. L'autorització és de l'operació i del lliurament a l'adreça congelada, no prova que la persona controli la bústia. La confirmació PAY autenticada per HMAC i journal ha d'estar lligada a l'intent, ALTA, CHARGE REDSYS confirmat, assignació íntegra, dret REGAL i callback PROCESSED; PDF privat i hash, destinatari i outbox revalidats abans i després del claim. Absència o divergència: revisió, no backfill ni inferències pel nom/NIF o ruta OTP.
- No simular UC069, no alterar permisos manuals UC049 ni reemetre factura/pagament. El fence comú preserva la idempotència i la conciliació d'ACK; cap enviament nou si ambigu. Transferències i factures manuals requereixen circuit i evidència propis. El resguard intern no pot rebre el PDF fiscal ni ser QA.
- PROD exigeix els cinc gates del cron REGAL de #2148 i, a més, `SIF_GIFT_FISCAL_DELIVERY_POLICY=REGAL_PAY_FISCAL_DELIVERY_V1` i `SIF_GIFT_FISCAL_DELIVERY_ALLOW_PRODUCTION=1`. OFF per defecte. DEV només QA; PRE contacte confirmat amb gates UC058; TEST/local denegats. Comprovar esquema SIF real (sif_dev/sif_pre/factures) i conservar el perfil WEB original i el cron privat de #2148. Només scope GIFT_FISCAL_CODES, no worker nou ni genèric. Desactivar un flag impedeix nous claims/enviaments, no implica revertir un SMTP ja acceptat.
- Acceptació SMTP no equival a recepció a la bústia. Prova/auditoria PROD i PRE es conserva amb entorn propi, DEV QA distingit.

## Alternatives
No usar UC049 manual amb operador fictici, no enviar factura al comprador no autoritzat, no activar el fiscal automàtic només amb els flags comercials. Es reutilitza el circuit UC058 amb política específica i evidència congelada.

## Estat
DOCUMENTAT i implementació candidata en #2061. Depèn de reconciliar #2148 (cron i gate PROD, perfil original). #2138 integrada; #2134 i proves PHP/MySQL/HTTP/QA/SMTP i concurrència pendents; no GO operatiu. #2076 continua fora d'abast. Pendent validació fiscal/privacitat del contracte de lliurament abans d'activar. Cap canvi de secrets, DDL, SMTP real o desplegament.

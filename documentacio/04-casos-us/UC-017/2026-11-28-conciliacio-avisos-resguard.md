# REGAL · Conciliació d'avisos interns i resguards

Seguiment #2068, #2025, #2027, #2035, #2036. Base main 451a7eadda78a5771674175897fb4e3845e4cdf0.

- Decisió comunicada: còpia interna dels correus de pagament REGAL a resguard.gestio@formacio.prisma.cat.
- KO: GIFT_TPV_DENEGAT_RESGUARD ja implementat amb còpia separada i sense URL de reintent; no duplicar-lo.
- OK: GIFT_PAYMENT_RESGUARD candidat, mateixa outbox i cron REGAL, clau estable per DS_ORDER, còpia de metadades sense targeta, factura, BCC o credencial. No espera PDF; requereix PROCESSED i CHARGE confirmat, origen comercial i HMAC PAY. No reescriu cap outbox anterior. Només s'afegeix quan el comprador s'encola per primer cop en cutover DEV/PRE amb evidència PAY. Històrics o snapshots sense evidència es revisaran separadament, no reenviar automàticament.
- Comanda: Gestió conserva avís governat; legacy intacte. No restaurar Botiga/Webmaster sense autorització explícita. No canviar hashes o reenviar SENT. Pendent decidir si cal avís curt addicional.
- Bescanvi: #2037 merged; sis correus i adreces Secretaria conservats. No canviar còpies acadèmiques per Resguard Gestió.
- DEV redirigit QA; PRE requereix gates SMTP existents; PROD no autoritzada per aquesta implementació. Cap canvi de flags o configuració.
- Proves preparades i NO EXECUTADES per instrucció. Validar SQL i cardinalitat real, transacció/outbox i rollback, fixtures HMAC, concurrència, espera PROCESSED i postclaim, compatibilitat cron/manifest, DEV QA, replays i no regressió legacy. Sense merge ni desplegament.

La decisió d'abast del resguard OK és minimitzar camps (ID intern, referència, curs, import, data) i mantenir-lo independent de la targeta/lliurament fiscal. No afegir dades personals del comprador mentre no es necessitin operativament.

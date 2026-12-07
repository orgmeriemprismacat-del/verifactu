# UC-017 · Paritat del resguard de pagament REGAL (07/12/2026)

Refs #2025, #2027, #2035, #2068, #2087 i #2103. Adaptació de la revisió amb la responsable: recuperar dades operatives del comprador/curs i estil original, mantenint la separació de credencials. L'abast no és els altres correus interns de comanda ni UC-018.

## Fonts originals i contracte

- `codi-drive/web-actual/realitzaPagamentRegalAutomatic.php` L250–287 i L466–501: dos enviaments independents (intern, comprador), mateix missatge original, destinatari intern antic. L'original exposava el codi i l'enllaç al resguard. El destinatari vigent aprovat és `resguard.gestio@formacio.prisma.cat`.
- El resguard OK utilitza assumpte "Confirmació de pagament del val regal - {DS_ORDER}", KO "Error en el pagament del val regal - {DS_ORDER}". No s'inclou el codi de bescanvi. El format conserva el requadre i la signatura corporativa. No s'envia el MIME comprador al resguard ni s'afegeix BCC.
- SIF OK: camps operatius provinents de snapshot/CHARGE i factura/dret contrastats. Nom comprador i curs (si són segurs), import, data de compra, ID intern, DS_ORDER, número visible si concorda amb l'outbox comprador, caducitat si concorda amb la política i dret immutable. No s'inventa cap dada i no es recalcula o canvia la vigència. Només s'afegeix el nom del comprador, no DNI, domicili, correu personal, dedicatòria, destinataris del regal, credencials o adjunts. Els enllaços corporatius públics de la signatura no són capacitats de bescanvi.
- El transport SMTP del resguard KO verifica de nou la política REGAL KO existent, la coherència d'entorn, el destinatari fix, l'absència d'adjunts i BCC, i que el destinatari QA no sigui cap àlies de Resguard. No canvia els flags KO ni el format del ledger/ACK. Proves pures de la barrera preparades.
- SIF KO conserva la prova bancària i la clau per destinatari, sense link de recuperació al resguard; el comprador conserva la presentació existent. No s'afirma que una denegació sigui un deute vigent. No es canvien política, cron, outbox ni flags del circuit KO.
- Legacy WEB/PAY: es mantenen el transport MailSMTPComvive i la configuració original de From/Reply-To autenticats; OK i KO tenen cos propi de Resguard. El comprador manté el seu missatge original (excepte bloqueig si el destinatari és algun dels àlies de Resguard). PRE requereix opt-in del resguard no productiu, DEV preserva mock/sink/redirect, sense redirigir a cap dels dos àlies de Resguard. No s'introdueix un nou writer fiscal o segon cron. El callback legacy no adquireix la garantia de l'outbox SIF: si SMTP falla, es registra diagnòstic genèric, sense reenviar automàticament ni impedir el correu comprador per aquest motiu.
- SMTP SIF conserva el remitent i Reply-To de configuració privada existent; no es copien credencials legacy. Cal comparar la configuració efectiva amb `autentificacioPagament` al servidor autoritzat sense imprimir secrets. El mirall del callback i SHA-256 del manifest PAY s'actualitzen.

## Ajust final dels correus comprador

- Per decisió de la responsable, els assumptes OK i KO del comprador recuperen el codi original acreditat (10 o 12 caràcters alfanumèrics). Només al missatge del comprador autoritzat; no es modifica el reenviament ni es copia el codi a Resguard, l'outbox o les metadades de custòdia. Si el format històric no és vàlid, no s'interpola a la capçalera.
- S'elimina l'explicació del canal fiscal quan no hi ha factura adjunta; si s'adjunta, es manté l'avís original.
- KO: enllaç a la pàgina de pagament quan el reintent està acreditat; per decisió de la responsable, recuperar les instruccions originals de transferència directament al correu del comprador, amb els comptes i beneficiaris de la plantilla compartida i el concepte no secret `REGAL-{regal.ID}` (decisió #2101 de 28/11/2026 i `web/app/RegalCurs.php`, `$paymentReference` quan el cutover és actiu). La plantilla històrica feia servir el CODI de bescanvi; es conserva aquest concepte només al callback legacy per coherència amb el correu de comanda legacy i per respectar la delimitació #2101. SIF no mostra el codi de bescanvi com a concepte ni envia instruccions bancàries quan no hi ha reintent verificat: demana contacte abans d'un altre pagament. Cap concepte secret a Resguard. Confirmació en dos dies laborables com a màxim des de la recepció correcta. El formulari de transferència continua desactivat i no es modifica el writer manual ni s'acredita la conciliació automàtica. Abans del desplegament operatiu, Secretaria ha de poder identificar i registrar el cobrament manual sense duplicar un TPV pendent o confirmat. El termini és el compromís comunicat per la responsable, no una automatització acreditada.
- Resguard OK/KO i legacy WEB/PAY sense explicacions tècniques residuals; es mantenen els controls interns.

## Conciliació històrica (només lectura, no backfill)

Consultar per ordre concret autoritzat, amb paràmetre SQL. La mera absència de fila no prova que no es va enviar: pot existir el correu legacy o una còpia anterior.

```sql
SELECT TEMPLATE_CODE, UUID_NOTIFICATION, STATUS, SENT_AT,
       UUID_FACTURA, UUID_PAYMENT, CORRELATION_ID
FROM notification_outbox
WHERE CORRELATION_ID = CONCAT('REDSYS|', :ds_order)
  AND TEMPLATE_CODE IN ('GIFT_PAYMENT_CONFIRMED','GIFT_PAYMENT_RESGUARD',
                        'GIFT_TPV_DENEGAT_COMPRADOR','GIFT_TPV_DENEGAT_RESGUARD');

SELECT a.UUID_NOTIFICATION, a.ATTEMPT_NO, a.STATUS, a.PROVIDER_REF
FROM notification_delivery_attempt a
JOIN notification_outbox n ON n.UUID_NOTIFICATION = a.UUID_NOTIFICATION
WHERE n.CORRELATION_ID = CONCAT('REDSYS|', :ds_order)
  AND n.TEMPLATE_CODE IN ('GIFT_PAYMENT_RESGUARD','GIFT_TPV_DENEGAT_RESGUARD');
```

Per a OK, SENT i ACK amb prefix QA: només acredita acceptació en proves; RESGUARD: acredita acceptació pel transport cap a l'adreça prevista, no lectura de la bústia. KO utilitza el seu ledger actual. Per a legacy, correlacionar el relay i bústia originals en un entorn autoritzat; no inventar un SENT. Casos SENDING/ACK ambigu, destinatari antic, falta de prova o discrepàncies: revisió individual, sense reenviament automàtic, sense modificar files immutables i sense exportar el contingut amb credencials. Si es confirma una còpia antiga amb credencials, avaluar exposició i accés amb la responsable; no reactivar, revocar o modificar regals automàticament.

## Acceptació pendent

- Lint PHP i suites pures (inclosa regressió de redacció OK/KO i paritat WEB/PAY).
- MySQL/HTTP amb callback signat, compra nova, repetició, KO->retry->OK, QR/AEAT desactivats, dates/num_visible absents, discrepància CODE_HASH, render sense adjunts.
- SMTP DEV QA: inspeccionar els dos missatges separats, format HTML/text i cap credencial al resguard; PRE només amb flags autoritzats. Verificar destinatari efectiu, From/Reply-To i evidències. Legacy no té ledger SMTP SIF; comprovar relay, fallada parcial i callbacks duplicats. No habilitar PROD per aquesta PR.
- Proves d'integració, dades històriques i comprovació hosting pendents. Cap canvi de secrets, DDL, activació SMTP, FTP ni reenviament.

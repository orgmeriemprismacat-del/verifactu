# UC-017 · Transport HTTPS de la targeta WEB (#2153)

**Decisió:** DEC-UC017-PDF-REGAL-HTTPS-2026-12-08-02 (#2154). #2149 integrada; #2151 obsoleta. Transport integrat a main (#2155); no desplegat ni validat a hosting.

## Contracte
Únic endpoint WEB `/ajax/uc017GiftCardInternal.php`, POST HTTPS exacte, hosts fixos per entorn (DEV, PRE, PROD; TEST no té WEB acordada). `metadata` només retorna prova JSON; `download` retorna PDF binari després que PaidGiftCardService hagi comprovat en SIF el cobrament confirmat, dret, destinatari i vigència, i signat l'autorització amb una clau separada. WEB confia en aquesta atestació del servei SIF, no en un estat de pagament de WEB; no té credencials SIF ni consulta la seva BD. Els UUID d'autorització no són per si sols prova de pagament. La clau de descàrrega només s'ha de lliurar al servei SIF/PAY autoritzat i al receptor WEB; no reutilitzar secrets de checkout o altres actors.

La petició no inclou PII ni codi, només ID intern, entorn, hash de personalització, prova i (descàrrega) identificadors d'autoritat. Timestamp ±90s, nonce únic admès de forma exclusiva a `.uc017-https-nonces` dins de l'arrel privada WEB; neteja limitada de nonces expirats, no nou worker ni BD. Reintents creen nonce nou. No es pot fer servir la signatura de metadades per descarregar. Client comprova TLS, host fix, MIME, mida i hash; sense redireccions, 4s connect / 15s total, sense fitxer temporal persistent. Si falla, no renderitza ni usa directori compartit.

## Configuració coordinada, DEV primer
Afegir a la configuració privada existent WEB i PAY, no substituir-la:
```ini
SIF_GIFT_WEB_CARD_HTTPS_ENABLED="0"
UC017_WEB_GIFT_META_HMAC_SECRET=""
UC017_WEB_GIFT_DOWNLOAD_HMAC_SECRET=""
```
Generar dos secrets aleatoris distints de mínim 32 caràcters per entorn i guardar-los només a la configuració privada WEB/PAY. No activar ni copiar valors reals a GitHub. WEB manté SIF_GIFT_WEB_CARD_ROOT (arrel dedicada dins htdocs/private, 0700, no symlink) i SIF_GIFT_WEB_PUBLIC_ROOT (DocumentRoot canònic WEB); només WEB necessita rutes. PAY no necessita cap ruta de WEB. El flag existent SIF_GIFT_WEB_CARD_ENABLED i cutover han de concordar entre WEB i PAY abans de noves reserves; el flag HTTPS per si sol no crea PDF. No retirar una configuració compartida anterior abans de conciliar intents marcats i canviar el transport coordinadament. En el codi nou, un intent marcat sempre usa HTTPS i falla tancat si està deshabilitat; intents antics no marcats mantenen el circuit SIF anterior. Si els flags operatius estan desalineats, el circuit no s'ha d'activar. Arrel PAY antiga no buida segueix sent un senyal de requeriment del document (no un fallback de lectura).

## Proves i acceptació pendents
- `php web/tests/gift_card_https_no_db.php`, `php web/tests/gift_card_web_custody_no_db.php`; prova sintètica no executada en aquesta PR. Les proves de protocol no acrediten MySQL, servidor HTTP, cURL/TLS, ni una autorització SIF real.
- DEV/PRE: comprovar accessibilitat exacta de l'endpoint, 404/405/403 sense flags o signatura, signatures separades, nonce reutilitzat, timestamps, entorn, discrepància de hash/mida i prova, no exposició pública ni dades a logs; metadata sense PDF abans de pagament, descàrrega només des del consumidor autoritzat; comprovar que el flux KO no pot invocar descàrrega. Validar mateix hash postpagament i resend, document absent/corrupt, timeout i reintents, inclosa retirada d'intent; cap nova factura/cobrament.
- Verificar desplegament WEB runtime i PAY, Apache, PHP/cURL i nonce exclusiu. Simular desalineació de flags i establir pla de tall. No GO per PROD fins a acceptació real. No canvis de BD, fiscalitat, SMTP ni cron.

## Activació coordinada PROD — codi integrat

Les PR #2148 (SMTP comercial), #2155 (HTTPS), #2150 (KO) i #2061 (lliurament fiscal separat) ja estan integrades. La #2156 no ha de duplicar el seu codi ni alterar els gates canònics. Vegeu DEC-UC017-SMTP-REGAL-PROD-INTEGRACIO-2026-12-08-01. Configuració objectiu després de QA, no instrucció d'activació immediata.

WEB i PAY: `SIF_ENV="production"`, `SIF_REDSYS_GIFT_CUTOVER_ENABLED="1"`, `SIF_GIFT_WEB_CARD_ENABLED="1"`, `SIF_GIFT_WEB_CARD_HTTPS_ENABLED="1"`, secrets HTTPS separats per operació (iguals entre els dos runtimes del mateix entorn), secret de checkout existent i URL PAY canònica. Només WEB necessita arrel física privada i DocumentRoot; PAY deixa les dues rutes buides. Aquests flags WEB/HTTPS són la configuració necessària del nou circuit, no nous requisits globals del gate SMTP: els intents anteriors no marcats mantenen el circuit SIF existent.

PAY i el seu cron privat REGAL:
```ini
SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED="1"
SIF_POSTPAYMENT_GIFT_SMTP_ENABLED="1"
SIF_NOTIFICATION_SMTP_ENABLED="1"
SIF_NOTIFICATION_ALLOW_PRODUCTION="1"
```
El drenatge només es declara quan està realment conciliat. El cron verifica SIF `factures`, WEB `gestio` i perfil original `params.autentificacioPagament` únic i vigent. El scope dedicat envia compra i resguard independent (sense codi/PDF al resguard); el genèric no consumeix REGAL nou a PROD. No habilita CURS/PACK/GRUP. El reenviament conserva el flag i els controls propis; l'autorització Intranet PROD no queda ampliada.

Lliurament fiscal separat, opt-in independent al mateix cron:
```ini
SIF_GIFT_FISCAL_DELIVERY_POLICY="REGAL_PAY_FISCAL_DELIVERY_V1"
SIF_GIFT_FISCAL_DELIVERY_ALLOW_PRODUCTION="1"
```
A més dels gates SMTP comercials, exigeix les seves guardes de política i evidència fiscal. KO té la seva autorització independent: `SIF_GIFT_DENIED_NOTICE_ENABLED`, `SIF_GIFT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED`, `SIF_GIFT_DENIED_NOTICE_SMTP_PROD_ENABLED` i cutoff `SIF_COURSE_LEGACY_NOTICES_START_AT` vàlid, amb els gates compartits; no activar reintent/OTP ni recuperació Intranet per implicació.

Plantilla PROD OFF i secrets d'exemple buits. Cal desplegar codi, instal·lar/programar el cron existent, preparar carpetes/secrets, validar connectivitat i acreditar QA DEV/PRE i conciliació abans de l'activació. No implica GO, SMTP real o canvi de runtime. Regressió canònica: `php sif/tests/run-gift-smtp-scope-no-db.php`; la #2148 registra proves PHP aïllades, no una acceptació real. 

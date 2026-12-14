# Recuperar l'edició d'observacions · PR #1957

Mode transitori, DEV exclusiu. La vista recupera Editar/Desar/Cancel·lar per matrícula. El POST separat revalida sessió, READ i WRITE (apartats.ROLS_EDITAR), CSRF, origen/XHR i l'edició pendent. SEND no concedeix WRITE. Es reutilitza la ruta ACL existent: la conciliació d'URL neta i permisos correspon a la tasca de routing, sense duplicar apartats.

El writer modifica només WEB.inscripcions.OBSERVACIONS, no PAGAMENT, A_PAGAR, avisos enviats, cues, factures ni SIF. El valor exactament llegit determina una versió SHA-256, diferenciant NULL i buit. El lock de fila/edició i la comprovació de versió impedeixen sobreescriure una observació modificada; 409 conserva el text local i exigeix nova consulta. Un esborrat explícit desa cadena buida. Es permet text pla (també salts de línia); límit defensiu 16 KiB i límit real de caràcters/octets de la columna, sense truncament. No s'inclou text d'observacions als logs.

## Activació NO autoritzada

Flag privat INTRA_PENDING_NOTICE_OBSERVATIONS_WRITE_ENABLED=0 per defecte. Configuració privada separada INTRA_PENDING_NOTICE_OBSERVATIONS_DB_DSN (mysql:host=...;dbname=web_dev;charset=utf8mb4), _USER, _PASSWORD. No reutilitzar el compte de lectura o d'outbox. DBA ha de comprovar InnoDB, ID únic i edició única, tipus/charset/límit d'OBSERVACIONS, absència de triggers o efectes automàtics no revisats, i donar SELECT mínim sobre inscripcions(ID,CURS,ANY,MES,`INSC CURS`,OBSERVACIONS), curs(CURS,ANY,MES,ESTAT) i UPDATE exclusiu de inscripcions(OBSERVACIONS). Revisar si el motor/versió requereix privilegis addicionals per al lock; no concedir UPDATE d'altres columnes per resoldre-ho. Confirmar que no es pugui accedir a producció. No executar DDL/GRANT ni habilitar flags en aquesta PR.

## Acceptació pendent

Executar suite PHP no-DB i lint de PHP/JS; HTTP autenticat READ-only/WRITE/SEND-only, CSRF absent/fals, GET, origen incorrecte, ID aliè/edició modificada, camps extra, límit real, text UTF-8/HTML literal, buidat, desament simultani amb dues sessions, repetició, rollback i desconnexió. Comprovar que no es modifica cap altre camp ni s'envia correu. Un 409 obliga recarregar (sense sobreescriptura); validar també els altres editors de les observacions existents, que poden tenir un contracte de concurrència diferent. Cap prova de BD/HTTP ni desplegament acreditats per aquest commit.

DRAFT / NO-GO es manté. La funcionalitat no requereix activar SMTP, AEAT ni el motor econòmic definitiu.

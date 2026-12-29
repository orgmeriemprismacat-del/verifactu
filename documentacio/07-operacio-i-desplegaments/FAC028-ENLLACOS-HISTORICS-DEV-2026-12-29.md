# FAC-028 — Enllaços i pagadors històrics DEV

## Comportament

La intranet original consultava el CIF de `inscripcions.ENTITAT` a `entitats` i el responsable de l'interval vigent a `entitats_resp`. El nou adaptador usa aquesta mateixa evidència per als casos de **checkout llegat realment transitori** i sense un pagador/operació canònics. No crea ni migra `payment_access_contact` ni fa cap escriptura de pagaments. Si no hi ha nom personal però sí mandat i correu únics, usa la raó social.

Les reclamacions DEFAULTER històriques validen el deute de WEB (M, A_PAGAR > PAGAMENT), tots els membres de l'IDPAG, producte i CIF, adreça, responsabilitat vigent, absència d'autoritzacions noves/revocades, bloquejos, generacions, intents, moviments monetaris i relacions fiscals/comercials SIF. Si existeix evidència canònica, una incidència de descomptes/novell o un grup ambigu, **no** es força el checkout llegat; cal el seu circuit autoritzat. Els flags de checkout i el fisc continuen com estaven; una combinació de cutover parcial continua bloquejada.

L'enllaç dc1 signat i estable es vincula a l'UUID del NOTICE; no conté DNI, nom, correu, import ni IDPAG. L'endpoint PAY DEV comprova l'acceptació QA real de l'outbox i l'event APPLIED, reobre l'abast sota els locks existents i exigeix la mateixa petjada del pagador/deute. CURS obre el checkout existent amb v1 de trenta minuts. PACK/GRUP es redirigeix a pagaments amb el localitzador dc1 i el gateway verifica de nou el mateix event **abans** de permetre el render privat i comprovar el producte; no genera un CBC ni necessita ampliar una clau històrica curta. El renderitzador usa els codecs g1/p1 existents. No es dona accés a un grup amb una invitació CURS ni al contrari.

Els casos canònics utilitzen els enllaços OTP/ci2/cp2/gp4 existents, amb els seus controls. Per a CURS sense rotació ni autorització de tercer, la invitació canònica no requereix l'activació de l'editor Payer V2 si totes les portes de checkout ja són vàlides. Els proveïdors privats de fons es carreguen només quan el circuit canònic CURS els necessita.

## FTP DEV

Desplegar tots els fitxers executables de la PR a PAY DEV conservant `sif/public`, `sif/src` i el mirall privat `sif/private/checkout-release`. El canvi `web/public/ajax/mostrar_pagina_pagament_grup_automatic.php` conserva la font WEB alineada amb el mirall PAY, però **no** habilita el gateway a WEB. El renderitzador `intranet/app/IntranetDebtClaimReminderMail.php` s'ha d'actualitzar també a la seva còpia privada PAY (vegeu FAC028-RECLAMACIONS-DEV-2026-12-29.md). No fer pública cap plantilla.

Reutilitza els secrets de checkout `UC014_COURSE_CHECKOUT_HMAC_SECRET`, `SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET`, `SIF_UC015_PACK_CHECKOUT_HMAC_SECRET` ja previstos per PAY i la bústia QA existent. No requereix flag nou, usuari nou, migració o nou secret. Si no estan configurats, el circuit falla tancat. No activar ni desactivar flags per forçar un cas.

## Acceptació real pendent

- Amb les dades reals DEV, seleccionar un alumne, una empresa amb mandat original vigent i un PACK/GRUP amb abast vàlid; validar imports i preparar.
- Verificar lliurament sense enviar; només els avisos amb evidència vàlida han de donar READY.
- Enviar explícitament a la bústia QA configurada; comprovar acceptació, còpia de Gestió, camp reclamat i data. Validar l'enllaç del correu real, sense fer cap càrrec no autoritzat.
- Canviar/retirar mandat o liquidar el deute i comprovar que l'enllaç deixa de resoldre. Comprovar PRE/PROD i fragments alterats. No repetir una acceptació.
- Els PENDING creats amb una petjada anterior incompatible requereixen revisió del mateix expedient; no es reescriuen ni es dupliquen esdeveniments d'outbox.

Validació local: contracte estàtic FAC028, 10 proves Node, lint PHP WASM i prova PHP sense BD de mandat, signatura, entorns, portes i codecs CURS/PACK/GRUP. No s'ha executat HTTP/MySQL/SMTP/Redsys real a DEV.

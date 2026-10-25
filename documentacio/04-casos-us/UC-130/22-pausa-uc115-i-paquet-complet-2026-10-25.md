# UC130 — Pausa de formularis UC115 i paquet de codi complet

> **Continuació posterior:** [revisió tècnica i integració local23](23-revisio-tecnica-integracio-local-2026-10-25.md). La responsable confirma expressament la pausa UC115 i deixa DEV per més endavant. Les proves/paquets d’aquest dossier són la fotografia anterior a les reparacions i reconciliació posteriors.

Continuació del 25/10/2026, posterior a #1315 `3831f9142ddaf19eaa35f3b37ed713f83eeaed4f` i #1318 `88a21efde567e0dea8b6ed7c5bc7872ad84980b1`. Implementació en PR, no integrada a main ni desplegada. El paquet PAY/WEB pertany a #1318, sobre la base propietària de #976; el paquet Intranet de #1315 manté explícita aquesta dependència.

## Decisió i comportament

La responsable respon «continua» a la proposta concreta de desactivar temporalment els formularis de llista d’espera. La [decisió -08](../../../00-control/01-governanca/DEC-UC115-UC130-FORMULARIS-AJORNATS-2026-10-25-08.md) registra la pregunta, resposta, abast i alternatives. Es manté l’ajornament UC115: cap reserva, aforament o llista d’espera nova.

Els tres blocs que oferien una sol·licitud sense backend canònic mostren ara «La llista d’espera no està disponible temporalment.», sense inputs ni botó d’enviament. Els entrypoints JavaScript existents retornen false, mostren l’avís i no llegeixen dades personals ni fan AJAX; això també protegeix un formulari antic que continuï al navegador quan es carregui el nou script. Es versionen les tres referències de script perquè la navegació actual reculli el canvi. Un navegador que mantingui tot el JavaScript antic en memòria no queda actualitzat remotament; el handler absent no s’ha restaurat.

Canvis runtime acotats a vuit fonts WEB: `Edicio.php` (dos blocs), `EdicioPack.php` (un bloc), els tres `mostrarCurs/Pack/TallerPostLoad.min.js` i les tres pàgines `pagina_curs/pack/taller.php`. `Info.php` i les funcions de contacte NoRec/news es conserven. Les inscripcions i pagaments ordinaris, consultes de params i estats no canvien. Cap manifest runtime, gate o inspector s’ha relaxat; no s’ha creat un endpoint fictici ni promocionat el GET/SMTP històric.

Propietaris reconsultats: #885 OPEN/DRAFT `a86de5f8436742b72bc2bca6dce276a74a80317f`, amb deltes de recuperació/routing als scripts compartits que es preserven; #900 MERGED sense solapament d’aquestes fonts. #976 `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6` i #1099 `701d17a22eb9cf5f3315e412dcbe052151b95132` continuen com a referències de revisió.

## Proves executades i paquet

- Test existent de recuperació WEB adaptat: 106 casos de recuperació, 18 peticions de contacte NoRec/news, quatre fragments PACK i 18 crides de llista d’espera bloquejades. JavaScript de producció amb dobles DOM/AJAX, sense connexions externes.
- Renderers PHP reals amb params actiu/inactiu: sis casos / 24 comprovacions PASS, amb metadades/connexió de params sintètiques i sense BD/HTTP/SMTP. Fixture independent conservada com a test executable.
- Regressió de dominis frontend PASS; sintaxi dels tres JS i cinc PHP modificats PASS; diff de l’increment PASS. S’hi afegeix revisió independent amb l’abast exacte a l’evidència.
- **Builder natiu intent05 amb --require-complete: exit0.** El test executable del paquet passa: 2.599 còpies amb bytes/SHA256 coincidents amb totes les fonts actuals, SIF834 PHP i WEB600 PHP sense errors, 1.110 includes de 363 fonts sense absències ni dinàmics pendents. Inventari declarat 774 SIF/806 WEB PASS.
- **codeDependenciesComplete=true; readyToActivate=false.** L’absència `ajax/enviarLlistaEspera.php` ja no és una dependència activa del codi. Els retorns PACK, tokens GRUP i sis serveis UC130 conserven els límits privats; no hi ha SQL candidat dins el runtime.

Comandes del paquet PAY/WEB, des de l’arrel de #1318 (PHP8.4 amb PDO MySQL disponible; `PHP_BINARY` pot indicar el PHP local revisat):

```sh
node sif/scripts/build-pay-dev-overlay.cjs /workspace/work/uc130-pay-complete-20261025-05 --require-complete
node sif/tests/uc130-pay-review-package.test.cjs /workspace/work/uc130-pay-complete-20261025-05
node web/tests/web_pay_route_recovery_frontend_test.cjs
node web/tests/pay_domain_frontend_test.cjs
php web/tests/uc115_paused_forms_render_test.php
```

El destí del builder ha de ser nou i buit. La reproducció amb el wrapper Docker utilitzat, els SHA de manifest/informes/fonts i l’arxiu de revisió es registren al [JSON d’aquest increment](../../05-proves-i-evidencies/UC-130/2026-10-25-uc115-paused-complete-package.json). L’evidència del builder del companion conserva també els intents fallits anteriors; el paquet Intranet inclou la decisió i els dossiers de continuació, sense copiar-hi el runtime propietari.

**SUPERADA PER aquest increment** la dependència de decisió UC115 que impedia completar el gate de codi als dossiers21 i als seus JSON històrics. Els PASS de migracions (125), formulari PAY HTTPS local (41), consumidor (15), fraccions (5) i bridge (58 per variant) corresponen a l’increment anterior, amb el runtime SIF intacte en aquest increment; no s’atribueixen a una nova execució ni a hosting.

## Límits conservats

Completitud del paquet de codi no acredita configuració efectiva, instal·lació o acceptació al hosting. No s’han executat hosting/credencials, banc real, SMTP, AEAT ni les 17 proves UC107 ajornades. El protocol global -05 segueix pendent de revisió tècnica/càrrega i postcobrament de validació fiscal. Les DDL candidates de consentiment i Intranet requereixen la seva revisió separada. L’arxiu és de revisió i no constitueix instrucció de pujada.

Sense merge, DDL/grants operatius, flags activats, FTP ni desplegament. La UC115 continua ajornada; no es declara UC130 tancada globalment ni una garantia acadèmica de places.

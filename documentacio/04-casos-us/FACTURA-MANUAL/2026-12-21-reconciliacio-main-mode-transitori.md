# Reconciliació de la PR #1954 amb main — 21/12/2026

**Encàrrec explícit de Meriem:** reconciliar la #1954 amb el main actual i continuar la implementació en mode transitori. No implica aprovació fiscal ni activació de Passar pagaments, de Factura abans de pagar, flags, AEAT, SMTP o desplegament.

- Main de referència: `5f778a38d5c65d3c91083eb7c7ab9a515e831b9d`.
- Cap de la #1954 abans de la reconciliació: `4072291908e92182f1cbaef6b674aa405d54a104`.
- Ancestre comú: `e0661eba2bfef8b84e77edb0cc04094f9c8f807c`. 126 commits propis, 1.589 commits de main no incorporats.
- 63 paths de la PR contrastats amb les tres versions. Els 11 fitxers modificats per ambdues branques s'han resolt per fusió de tres vies. No s'ha copiat una instantània antiga de main ni s'han alterat altres apartats.

## Resolució
- Intranet: preservar els portals de recompte d'alumnes, Duplicats, Curs superat/no superat i Informes Educació, permisos, rutes i mode d'entorn actuals. Paràmetres nomenats per a les dues pantalles que abans col·lidien posicionalment. Assets de factura manual amb hash de cache.
- PAY: preservar tots els elements del manifest vigent i els scopes REGAL i rebut de pagament; afegir els dos templates de factura manual només al worker específic amb els seus gates. Incloure el read model del cobrament existent al manifest. No es modifica l'autoritat de PaymentService ni es crea un escriptor alternatiu.
- Registre de decisions: conservar les entrades de main i les de #1954, inclosa DEC-INTRA-FACTURA-MANUAL-2026-12-21-02.

## Evidència
- PASS: `node --check` dels dos JS i `node intranet/tests/manual-invoice-mail-workspace.test.cjs` contra la combinació de fitxers, amb les quatre dependències no modificades recuperades del main de referència.
- PASS: JSON del manifest, tots els elements originals de `sifFiles`, `webFiles`, `webRuntimeFiles` conservats i sense duplicats; cap marcador de conflicte.
- No s'ha executat PHP/MySQL/HTTP: runtime PHP no disponible. Revisió PHP i proves E2E obligatòries abans d'activar. La reconciliació és en branca, no merge a main ni deploy.
- Continuen desactivats els flags de la plantilla privada; UC002 i UC004 mantenen els 503. La maqueta V9 és una simulació, no evidència de flux real.

## Continuació funcional
Ordenar el treball sobre el main reconciliat: editor de línies/DETALL i descomptes, selector de destinatari abans d'emetre, contracte de PDF, cerca d'operació i recepció autoritativa del cobrament (inclòs TPV), imputació a factura prèvia, circuits vinculats i rectificatius, idempotència i recuperació. Els rebuts no conciliats no són diners disponibles; no es dedueix disponibilitat per diferència ni es generen saldos en transitori. La qualificació fiscal d'operacions excepcionals continua pendent de validació fiscal.

## Increment posterior: línies de factura independent

- Línies numerades, conceptes i descomptes diferenciats, detall multilínia desplegable. La línia de descompte té import introduït positiu i total fiscal negatiu; es conserva el total brut i el descompte en camps separats.
- Validació tant a INTRANET com al constructor canònic SIF; descompte independent només contra base de formació exempta E1, sense inferir la imputació de descomptes subjectes a IVA ni alterar els emissors CURS/PACK/GRUP. Es bloqueja descompte igual o superior a la base elegible.
- PDF canònic de factura independent: concepte i detall separats al model, presents en la mateixa cel·la amb salts de línia escapats. No es reescriu cap PDF ja custodiat.
- Regressions Node de contracte i sintaxi executades correctament. Regessions PHP de càlcul, validació i multilínia afegides però no executades (PHP CLI no disponible en l'entorn).
- Encara no completats: origen acadèmic canònic, conciliació de pagaments existents/parcials i TPV, destinatari previ i previsualització de correu, rectificatives i recuperació integral. No es modifica l'activació ni el desplegament.

## Increment posterior: destinatari del correu i confirmació

- Cinquè pas d'emissió precedit del pas 4 Correu. Selecció explícita CONTACT o GESTIO; mostra de l'adreça i cos del missatge, número encara desconegut i PDF definitiu pendent. Còpia interna fixa i separada a resguard.gestio@formacio.prisma.cat.
- SIF lliga la destinació al fingerprint confirmat. El registre del correu principal reutilitza la plantilla/outbox de la còpia opcional antiga, però la decisió per noves factures és prèvia i obligatòria. Les dues notificacions es registren dins el commit; cap SMTP directe. UC049 revalida el destinatari després del commit, i el worker espera el document custodiat. La recuperació no sol·licita un nou destinatari; la consulta retorna l'estat de la cua.
- S'ha corregit la prevalidació UC049 del camí antic, que exigia autocommit. El camí antic només queda disponible per recuperar operacions amb elecció diferida, amb bloqueig de doble destinació.
- S'elimina la casella bancària separada; la confirmació final continua acreditant explícitament la comprovació humana del cobrament declarat i no es presenta com a verificació del banc. No s'activen flags existents. No es canvien les polítiques de data d'operació ni classificació fiscal sense una font autoritativa alternativa.
- Regressió estàtica Node i comprovació sintàctica JS PASS. Proves PHP de destinació, fingerprints i validació preparades però no executades (PHP CLI/MySQL no disponibles).

## Increment posterior: resultat, recuperació i entrada de rectificativa

- Resultat emès: acció Veure factura (enllaç canònic UC007), Descarregar PDF (UC080 autenticat, només identificador de document PDF READY/ARCHIVED, sense exposar camins privats), Consultar factures. UC080 conserva la pròpia ACL, la integritat i auditoria documental i els seus flags; un estat READY no concedeix descàrrega per si sol.
- La consulta inicial CURRENT_ISSUE és ara fail-closed: un error no permet continuar fins que es torni a comprovar. Una comanda enviada manté el bloqueig i es consulta per la seva referència original. No es resol encara la recuperació entre sessions/dispositius de totes les modalitats.
- S'afegeix la tria inicial positiva/rectificativa. La rectificativa canvia la cerca a número de factura, DNI/NIF o factura relacionada i obre la consulta canònica UC007/UC005 amb els permisos vigents. És una entrada al circuit existent, no la implementació de l'emissor rectificatiu dins del nou assistent. No es canvien flags ni s'activen escriptors.
- Proves estàtiques Node i sintaxi JS PASS. Pendent validació PHP, MySQL i navegació real DEV. Pendent especialment la cerca positiva d'inscripcions amb criteris de persona/escola/IDPAG/telèfon, fonts de preus i packs/grups, registre TPV, assignació a pagaments existents/parcials i rectificació integrada.

## Increment posterior: reconciliació actualitzada i cerca positiva d'inscripcions

- Main de referència actualitzat: `37ff8ad54985e042bbfa4382d40e2923cf73e9e3`. Reconciliació de 40 commits de main sobre #1954 a `ef2bf3add4a65c992b4761d3f7c029058b276556`. Conservats els 66 paths de la PR, inclosos inventari, decisions, rutes i capçalera d'Intranet (noves entrades de cursos). Sense merge a main ni deploy.
- Separació explícita positiva vinculada, independent i rectificativa. La positiva vinculada comença per Nom / Cognoms / DNI o NIE / Escola o entitat / IDPAG / Telèfon. Escola consulta el CIF a INTRANET abans de filtrar WEB; DNI utilitza també els àlies d'identitat acadèmica vigents. Cerca parametritzada, limitada i autenticada amb la mateixa ACL/CSRF del workspace.
- Un CURS o una unitat comercial PACK/GRUP per selecció, mai una llista arbitrària de participants. Candidats amb pendent positiu segons la projecció WEB original A_PAGAR/PAGAMENT; consulta de la família completa amb l'evidència SIF de parentiu, validació de col·lisions i responsable, relectura completa, comprovació de la petjada i selecció efímera lligada a l'actor. Si hi ha conflicte no es mostren els altres membres. Les substitucions per canvi de curs i les col·lisions d'IDPAG necessiten resoldre's amb el motor econòmic vigent.
- Preu net, cobrat i pendent visibles; preu original i descompte al detall, encara sense font original reconciliada (no s'inventa el preu amb la tarifa actual). Pendent amb fons #fde6e7 / vora #e5b7c2 / text #353232. Icona d'informació independent a la dreta; detall per inscripció amb dates i accés a Consulta informació de l'alumne. Referència de factura WEB és un avís, no cobertura fiscal confirmada.
- Proves PASS: PHP 8.5.13 WASM sense BD `intranet/tests/manual-invoice-enrollment-search-no-db.php` (sis criteris, grup complet, pack, responsable ambigu, IDPAG compartit, canvis d'import, actor i token incorrectes, cerca substituïda, pagat/major import); lint PHP dels quatre fitxers; Node sintaxi i `manual-invoice-enrollment-search.test.cjs` i regressió `manual-invoice-mail-workspace.test.cjs`. Aquestes proves no substitueixen SQL real, HMAC, HTTP, DEV/PRE o prova de pagament.
- **Límit:** aquest increment implementa lectura i selecció server-side, no l'emissor o registre de cobrament vinculats. No habilita cap escriptura, no prova que la diferència aritmètica sigui disponibilitat de fons ni infereix cobertura fiscal. Les línies econòmiques originals, cobrament existent/parcial i TPV (inclòs rebut ja cobrat no facturat), assimilació a factura prèvia, canvi de receptor, rectificatives i recuperació integral continuen pendents d'integració canònica. Els flags i els 503 es conserven. No es modifica l'AEAT.

## Increment posterior: relacions fiscals visibles i abast econòmic
- Abans de retornar candidats o revalidar-ne la selecció es comprova el permís econòmic FULL amb el lector canònic de mètodes de cobrament (batx server-side d'IDs de WEB). El resultat d'aquest lector només prova el permís i evidència positiva de mètode: no reconcilia ni concedeix disponibilitat. Per als grups i packs també es conserva l'evidència específica del parentiu.
- Un cop seleccionat l'àmbit, el backend consulta UC007 per INSCRIPCIO i ENROLLMENT, en blocs d'un màxim de 200 IDs server-side. Mostra números de factura visibles, estat i estat de cobrament, distingeix rectificatives i factures emeses abans de cobrar i enllaça a UC007. Duplicitats es col·lapsen; discrepàncies entre consultes, permisos denegats o respostes invàlides bloquegen la mostra. Es revalida la selecció després de les lectures externes.
- L'absència de relacions trobades **no** confirma absència de factures: UC007 cerca sobre fact_rels i la família rectificativa, i filtra per visibilitat. Poden existir relacions només a factura_linia, històriques o no visibles. No s'autoritza cap F1, cobrament o assignació a partir d'aquest resultat. Queda pendent la resolució econòmica i fiscal autoritativa transversal.
- PASS PHP 8.5.13 WASM sense BD: `manual-invoice-enrollment-search-no-db.php` ampliat amb FULL denegat, `manual-invoice-related-invoices-no-db.php` (duplicats, àlies, absència, truncament, canvi d'estat, permís i batx limitat), lint dels fitxers PHP nous/modificats; Node sintaxi i regressions estàtiques. HTTP/BD DEV no verificat.

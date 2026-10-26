# DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01 — matrícula sense revisió manual de l'autenticitat documental

**ACORDADA EXPRESSAMENT** per la responsable el 24/10/2026: «a nosaltres no ens pertoca confirmar que sigui autèntic no? i deixa'm sense revisar el document». **Abast:** UC-087, captura acadèmica WEB i confirmació fiscal PAY/SIF, amb UC-014/015/016 i inscripcions vinculades.

## Regla vigent

1. PrisMa **no verificarà manualment l'autenticitat física del DNI, NIE, passaport o altre document** de cada alumne com a requisit ordinari d'inscripció. **No** crear estat `PENDENT_VERIFICACIO`, tasques de Secretaria, aprovacions d'identitat, càrrega de còpies del document ni bloqueig per una revisió manual.
2. L'alumne **podrà completar la inscripció amb «Altre document acreditatiu»**. Validar automàticament tipus declarat, presència, longitud i sintaxi coherent; comprovar la lletra de control per a DNI/NIE i país emissor quan correspongui. Un format vàlid **no acredita** autenticitat; no prometre detecció de documents falsificats.
3. **Es proposa persistir** tipus i país emissor a `inscripcions`, conservant el número `DNI` i la compatibilitat històrica. No migrar dades ni inferir documentalment l'històric sense evidència. La proposta concreta d'esquema, opcions i compatibilitat requereix una implementació separada.
4. Abans del pagament, la pantalla PAY **continua confirmant i revalidant servidor-side les dades del receptor fiscal**, que pot ser diferent de l'alumne. No implica comprovació física del document ni aprovació de Secretaria. Si canvien les dades fiscals, cal nova confirmació/nonce i preservar els snapshots fiscals emesos.
5. **El bloqueig fiscal és diferent d'una revisió documental**: `IDOtro` roman OFF fins a autorització específica, amb fallada tancada abans del pagament quan les dades del receptor no siguin emetibles legalment. Cap cobrament automàtic alternatiu, cap escriptura fiscal antiga.
6. Obligacions documentals **específiques** d'ajuts, subvencions, descomptes o titulacions es regeixen per les seves UC i no justifiquen crear una verificació general d'autenticitat a UC-087.

## Justificació, alternativa descartada i límits

**SUPERADA PER** aquesta decisió: la proposta anterior no aprovada de deixar el document en «pendent de verificació de Secretaria» i condicionar el procés a aquesta revisió. No era una regla integrada ni un estat de BD aprovat.

La normativa general de facturació exigeix consignar les dades correctes del destinatari quan correspongui, però no estableix com a regla universal inspeccionar o autenticar físicament tots els DNI/passaports dels alumnes. Una normativa sectorial específica, si n'hi ha, preval. Fonts: [RD 1619/2012, art. 6](https://www.boe.es/buscar/act.php?id=BOE-A-2012-14696); [AEAT, registre Veri*Factu](https://www3.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/contenido-registro-facturacion-alta_.html); [AEPD, còpia de DNI en contractació](https://www.aepd.es/preguntas-frecuentes/1-tus-derechos/3-identificacion-con-dni/FAQ-0115-es-necesario-proporcionar-una-copia-del-dni-para-realizar-una-contratacion).

## Impactes i estat

**Codi actual contrastat:** `web/InscripcioCurs.php` té «NIF/NIE»/«Altres»; `web/ajax/enviarInscripcio.php` i `enviarInscripcioPack.php` només insereixen `DNI`; `web/Uc108Validation.php` valida NIF/NIE i tracta «Altres» de manera bàsica. El circuit fiscal existent ja disposa de `web/inc/FiscalRecipientIdentification.php`, `CourseBillingConfirmation.php` i `sif/src/Service/FiscalRecipientIdentificationBoundary.php`.

**DOCUMENTAT/ACORDAT:** en aquesta candidata. **IMPLEMENTAT:** no s'ha desenvolupat la nova persistència del tipus ni el país emissor. **PROVAT/VERIFICAT/DESPLEGAT:** no per al nou contracte d'inscripció. Es manté l'ajornament de proves d'entorn UC-087 #1150. Sense merge, DDL, FTP, canvi de flags o desplegament.

[Registre canònic](registre-decisions.md) · [UC-087](../../documentacio/04-casos-us/UC-087/README.md).

## Addenda d'implementació en branca (24/10/2026)

**Implementat a la PR #1307, encara no a main ni desplegat:** els formularis CURS, USOC i PACK recullen DNI/NIF, NIE, passaport, document d'identitat estranger o altre acreditatiu, amb país emissor; els handlers `enviarInscripcio.php`, `enviarInscripcioAfiliat.php`, `enviarInscripcioPack.php` validen servidor-side amb `web/inc/Uc087StudentDocument.php` i insereixen `TIPUS_DOCUMENT` / `PAIS_EMISSOR_DOCUMENT` atòmicament junt amb `DNI`. El hash de petició PACK incorpora també els dos camps nous.

La migració **preparada però NO EXECUTADA** `web/database/migrations/2026_10_24_uc087_student_document_type.sql` amplia `inscripcions.DNI` de 10 a 30 caràcters i afegeix les dues columnes **NULL per a històrics**. `Uc107EnrollmentMutex` es coordina amb el límit de 30; el normalitzador acadèmic d'identificadors no espanyols és ASCII per preservar la compatibilitat amb la collation i el lock UC-107. La pantalla `pagina_confirmar_facturacio_automatic.php` revalida el document acadèmic guardat quan ambdós camps nous són presents; els històrics amb tots dos NULL continuen llegibles i la facturació de receptor segueix independent.

**No s'ha reintroduït** cap cua, revisió d'autenticitat o verificació física de Secretaria. Els justificants específics de descompte i acreditació acadèmica UC-116 són un circuit diferent i no queden suprimits per aquesta decisió.

**Pendent de completar:** comprovació de col·lisions entre documents numèricament iguals de diferents països/tipus en la identitat històrica `UC107` basada en `DNI/CURS/ANY/MES`; relectura als checkouts PACK/GRUP segons els seus propietaris; circuits TALLER/REGAL/TASTET quan es reactivin. El límit fiscal IDOtro continua OFF; cap flag nou. Proves PHP/DB/navegador/postpujada no executades.

**Seqüència de publicació futura (amb autorització separada):** revisar còpies/DDL i aplicar migració WEB al mateix entorn, validar esquema i històrics, desplegar WEB/PAY compatible, executar proves natives (incloent UC-107 mutex i resguards de cobrament), revisar anomalies abans de permetre cobrament. No desplegar els nous handlers abans de les columnes: fallarien tancats en el prepare SQL. Cap execució d'aquesta seqüència en aquesta PR.


## Continuació 25/10/2026 · estat posterior de #1307

Les fotografies anteriors de captura limitada a CURS/USOC/PACK i els pendents d’implementació de TALLER/GRUP queden **SUPERADES PER** [UC087/30](../../documentacio/04-casos-us/UC-087/30-continuacio-captura-i-contractes-2026-10-25.md) quant al codi de la branca. El dossier vigent fixa els vuit commits de codi, els fitxers/blobs, les evidències i els límits: USUARI/UC106, decisió #1314 i fronts fiscals propietaris. No hi ha noves decisions d’identitat ni autenticitat física. Migració/flags/main/hosting sense modificar; proves natives i d’entorn continuen ajornades.

## Continuació tècnica posterior UC087/33 · 25/10/2026

La continuació no amplia la decisió d’identitat: conserva els replays i la conversió històrica d’USUARI, valida rang/metadades abans de nous efectes i no crea username per als documents no representables. Normalització de consultes, composició dels helpers, revocació de nonce i control d’ack específic de titulació són correccions tècniques sota aquesta decisió. [Codi, evidències i dependències vigents](../../documentacio/04-casos-us/UC-087/33-continuacio-preus-capacitat-i-runtime-2026-10-25.md). No s’autentiquen físicament documents ni s’activa IDOtro; no proves natives, entorn o desplegament.


## Continuació UC087/36 · 26/10/2026

[Dossier36](../../documentacio/04-casos-us/UC-087/36-recuperacio-v2-i-lectures-completes-2026-10-26.md): vinculació de recuperació a la matrícula original i lectures completes, sense verificar autenticitat física o crear identitats. Rectificació documentada de l'API num_rows. Mateixos límits d'autorització, proves ajornades i fiscalitat IDOtro OFF. Implementat només en branca #1307; cap nova decisió funcional/fiscal.


## Continuació UC087/37 · 26/10/2026

[Dossier37](../../documentacio/04-casos-us/UC-087/37-confirmacions-valides-i-replays-complets-2026-10-26.md): ACK malformat sense perdre la capacitat original, replays PACK/GRUP complets i contractes propietaris explícits. Format de transport no és autenticació ni aprovació fiscal. Mateixa regla sense revisió física del document, sense identitat nova ni IDOtro. Proves natives/d'entorn continuen ajornades; implementació només en branca #1307.

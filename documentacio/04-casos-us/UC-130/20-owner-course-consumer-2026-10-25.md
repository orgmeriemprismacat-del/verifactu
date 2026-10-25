# UC130 — Extensió acotada de l'owner canònic CURS

> **Tall posterior de reparació:** [dossier 21](21-resolucio-dependencies-migracions-2026-10-25.md). SUPERADES PARCIALMENT les limitacions de dependències declarades i outbox omès que segueixen: 109 fonts promocionades, runner complet de 102 migracions i proves sense exclusions. El paquet WEB complet manté el gate estricte pendent de la decisió sobre els formularis UC115; hosting no verificat. Les xifres i hashes d’aquest dossier són el tall anterior.

PR acompanyant basada en `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6`, HEAD observat de #976. No és una còpia de l'owner a main ni una nova implementació fiscal. El pont Intranet, el protocol de confirmació comercial i el paquet són dependències de [#1315](https://github.com/orgmeriemprismacat-del/verifactu/pull/1315). Cal reconciliar també #1099 abans d'integrar o activar cap paquet.

## Comportament i límits

El consentiment inicial UC130 es persisteix al SIF abans del primer intent amb la política `CourseBillingConfirmationPolicy`, la confirmació expressa actual, TTL de 1.800 segons, requestId i hash de la versió comercial i subconjunt. No exigeix un intent anterior ni actualitza la data d'un consentiment antic. Dos triggers impedeixen modificar o esborrar el consentiment. La candidata SQL és revisable; no s'ha executat al hosting.

`Uc130CourseCheckoutContext` construeix una prova amb constructor privat després de verificar la signatura de confiança, actor, terminal, consentiment, grup/versió/membres/preus efectius i edició/IDPAG originals de WEB sota locks. L'entrada nova `createForUc130Checkout` reutilitza el camí canònic de lock, saldo SIF, staging comercial, intent, ordre i callback. La prova conté el preu comercial de la línia i la metadata immutable del handoff; `A_PAGAR` només se substitueix en memòria per construir la instantània SIF.

Cada matrícula manté el seu IDPAG. Els receipts de germans que comparteixen IDPAG requereixen el mateix grup/versió/receptor i una atribució exacta de tots els fons a la seva pròpia línia congelada. Un pagament desconegut, una altra versió o un altre grup no es descarten per mera coincidència d'IDPAG. La projecció WEB es limita a la matrícula original i al contracte congelat; no torna a interpretar el preu WEB antic com a deute actual.

La petició econòmica té `checkout_request_id` estable i un hash que inclou els imports proposats. La instantània de cada intent conserva `uc130_checkout` per recuperar el mateix intent després d'un resultat incert, també si ja s'ha cobrat. Una fracció nova requereix una petició nova i el fraccionament habilitat a la font acadèmica; el consumidor no habilita `FRACCIONAT`. Per continuar només part d'una preparació múltiple, seleccionar les matrícules amb pendent i preparar un subconjunt amb consentiment vigent. Una selecció amb membres completament liquidats no crea nous cobraments per aquests membres.

El consumidor, el launch i el protocol de confirmació comercial comparteixen una admissió global per esquema SIF (`uc130:admission:` més el hash de l'esquema), anterior als locks comercials/WEB/SIF. Això elimina la inversió específica de locks entre confirmar la versió i consumir-la, mantenint les transaccions SIF canòniques per línia i els triggers del protocol -05. No és una transacció distribuïda; un resultat parcial es concilia mitjançant els intents originals.

`Uc130CheckoutLaunch` només prepara una capacitat xifrada curta sobre un intent canònic existent. El GET rellegeix estat, saldo i consentiment i mostra un resum. Un POST amb sessió/origen/CSRF genera els camps amb el mateix SDK Redsys V2, callback i context de retorn existents. El navegador continua amb un botó exprés al TPV; crear o mostrar el formulari no acredita cap pagament. La ruta pública nova és només DEV; els serveis TEST s'utilitzen en fixtures, perquè el retorn WEB TEST natiu no està definit.

Aquest checkout no substitueix els owners dels descomptes especialitzats: `TIPUS_DESC != 0`, una línia gratuïta seleccionada o un IDPAG original absent/zero requereixen el circuit corresponent o revisió, sense inventar una obligació ni eliminar snapshots de descompte. Els imports comercials autoritzats i el fraccionament no canvien la política fiscal de reduccions d'altres circuits.

Quan s’activa UC130, els quatre punts públics de creació CURS (`createForPayCheckout` i `create`), GRUP i PACK passen primer pel guard d’ownership. Aquest reté l’admissió i els locks de lectura WEB de l’IDPAG original, i consulta l’adscripció comercial activa amb una lectura actual del runtime privat PAY. Una matrícula UC130 no pot crear un intent legacy amb el preu WEB antic. Amb la funcionalitat apagada, el flux anterior es conserva. El guard s’executa abans de l’staging i de la transacció SIF; la prova tipada UC130 accedeix al seu punt canònic específic. No substitueix els writers manuals ni les polítiques especialitzades de deute retirat.

## Correccions canòniques mínimes i paquet

- Comparació de billing/payer congelats independent de l'ordre de claus JSON preservant tipus i valors: MySQL reordena les claus JSON d'una confirmació idèntica.
- Consum d'una prova UC130 tipada dins del creador CURS existent; el creador normal conserva el seu loader i controls.
- Saldo i projecció WEB UC130 amb atribució exacta per matrícula/contracte i relectura de SIF, mantenint el camí legacy existent.
- Compatibilitat del lector d'estat amb la projecció estructurada que produeix `InvoiceService`, conservant la verificació de notificació, MAC, import, UUID, cua i resultat del worker.
- El manifest propietari `sif/config/pay-domain-deployment.json` s'amplia només amb les set rutes runtime noves. Les fonts canòniques modificades ja hi eren declarades; la candidata SQL segueix fora de les migracions operatives.

El release complet del HEAD base té dos bloquejos aliens detectats en les fixtures: FK amb col·lacions incompatibles a `2026_10_14_000001_add_web_invoice_relation_outbox.sql` i fonts declarades però absents (69 SIF, 4 WEB i 27 WEB-runtime al tall d’aquest increment, inclòs `sif/config/discount-evidence.php`). No s'han reconstruït aquests fitxers ni canviat la DDL aliena. Les proves del consumidor exclouen expressament aquella migració; el builder PAY complet continua bloquejat. L’inventari exacte de les 100 dependències absents es conserva al JSON d’evidència. La comprovació acotada dels paths afegits no s'anomena PASS de release complet.

## Evidència

Resultats exactes al JSON del 25/10 i al cos de la PR; les proves són fixtures locals destructives limitades a esquemes Docker sintètics i netejades després. Hi ha proves del consumidor real i del callback signat→worker→factura/projecció, consentiment amb permisos limitats, reintents, fraccions, imports diferents del WEB, IDPAG compartits, launch mint/resolve i formulari V2 sense xarxa. No s'ha executat la sessió HTTP completa de la nova ruta PAY ni una crida al banc.

No hosting, credencials operatives, SMTP, AEAT, FTP, deploy, flags, grants, DDL operativa o merge. Les 17 proves UC107 ajornades es mantenen ajornades. La revisió tècnica del protocol global i la validació fiscal postcobrament segueixen pendents.

Fonts: [decisió tècnica -06](../../../00-control/01-governanca/DEC-UC130-CONSUM-OWNER-2026-10-25-06.md), [dossier del pont Intranet](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc130-commercial-workbench-20261024/documentacio/04-casos-us/UC-130/19-consum-economic-consentiment-i-enllacos-2026-10-25.md), [paquet/preflight](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc130-commercial-workbench-20261024/documentacio/04-casos-us/UC-130/18-hosting-package-preflight-2026-10-25.md).

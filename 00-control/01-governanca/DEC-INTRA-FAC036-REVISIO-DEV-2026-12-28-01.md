# DEC-INTRA-FAC036-REVISIO-DEV-2026-12-28-01

Data 28/12/2026. Aprovació de Meriem: revisar i corregir els bloquejos funcionals i estètics imprescindibles abans de les proves DEV del 29/12, integrar amb main, mantenir el mode transitori, no activar flags ni simular operacions. Continuen vigents DEC-INTRA-FAC036-TPV-ANALITZADOR-SIMPLIFICAT-2026-12-28-01, DEC-INTRA-FAC036-TPV-ANALITZADOR-FAMILIES-2026-12-28-01 i DEC-INTRA-FAC036-DEV-FUNDS-CORREU-2026-12-28-01.

## Implementació i motivació

- FAC-001/FAC-036: conservar el context del rebut en cerques successives (DNI, nom, factura o operació diferent) i permetre desvincular-lo explícitament. L'alternativa, esborrar-lo automàticament, impedia identificar compres amb pagador diferent. Ni la cerca ni la desvinculació registren diners.
- FAC-036: entrada directa a la mateixa acreditació TPV de CURS, PACK, GRUP, USOC, REGAL i independent, també des del cobrament sobre F1 independent existent. DS_ORDER, data i import, coincidència exacta amb l'evidència original de la sessió de l'Analitzador, confirmació explícita i ACL de BD existents; no es crea una notificació bancària ni una autorització manual fictícia. La font original ha de ser recent i única. Es manté el circuit de rebuts natius i el de revisió excepcional.
- Confirmació immutable: deshabilitar camps de repartiment i rebut en començar el registre, evitar un segon cobrament concurrent des del diàleg i mostrar la recuperació exacta en cas d'incertesa.
- Recuperació de resposta perduda: STATUS només esdevé PROJECTED quan el propietari comprova la custòdia original i l'ACK durable de projecció (CURS: journal; especialistes: PROJECTED_AT). La consulta no reemet, no projecta i no envia correu. El token completat de l'última operació especialista/independent existent permet únicament actualitzar la lectura durant 30 minuts, vinculat a l'actor. Cap nova escriptura amb aquest token.
- FAC-004/FAC-036: resultat ordinari amb número visible, import de la factura, cobrament, AEAT, PDF i estat real de correu principal/còpia per a les factures noves del rebut. Només s'afegeixen dades de factures vinculades al pagament verificat; si no es poden llegir, es manté el resultat econòmic i el vincle al visor. PDF subjecte a la mateixa ACL de descàrrega. La consulta no confirma l'enviament si encara és a la cua.
- Errors: text català per als estats habituals del terminal TPV, referència PAY validada i referència INTRA incloses també en errors de recuperació; sense publicar el missatge SQL intern.

## Desplegament DEV i límits

- INTRA: app/ajax/facturacio/facturaManual.php, app/ManualExternalTpvWorkspaceSession.php, public/js/facturacio-crear-factura-manual.js, public/css/facturacio-crear-factura-manual.css.
- PAY: src/Service/ManualExternalTpvWorkspace.php, ManualExternalTpvInvoiceReceipt.php, ManualExternalTpvReceipt.php.
- Cap DDL nou. Comprovar les migracions de custòdia i projecció ja descrites en les decisions anteriors; en particular, per al 1271 de SIF_FUNDS, sif/database/migrations/2026_12_28_999004_repair_historical_fiscal_view_collations.sql. Verificar les definicions, no només l'existència de les vistes. Deploy coherent de PAY i INTRA des del main vigent; revisar workers de PDF i correu, emmagatzematge privat, configuració/ACL del visor i servei OTP; no activar flags en aquesta PR.
- Proves: 10 suites Node, 7 scripts PHP sense BD; lint PHP/JS dels fitxers tocats. Les proves de contracte no són execució funcional en DEV ni certificació de conciliació real. Pendent validar en DEV amb CSV original i els circuits reals de cobrament/transferència, parcial/fraccionat, F1 i rectificativa, PDF, correu i OTP. Cap DML econòmic ni enviament real durant aquesta tasca.
- Ajornats: múltiples destinataris fiscals o expedients incompatibles, regularitzacions de fons consumits i repartiments excepcionals; no es relaxen ni s'estenen els propietaris econòmics. Cap canvi del criteri fiscal, cap GO de release.

Estat: IMPLEMENTAT i PROVAT sense BD; pendent verificació i desplegament DEV.

## Correcció urgent de la càrrega inicial (28/12/2026)

Meriem informa que després de #2623 només apareixen les pestanyes i els passos. Causa reproduïda executant el bootstrap real de cobrament independent: `updateCollectionControls()` llegia `linkedDispatching` abans de la declaració `let` (ReferenceError), interrompent l'assistent abans de `syncOrigin()`. Els panells HTML inicialment ocults romanien ocults.

Hotfix: inicialitzar l'exclusió mútua compartida abans de la primera crida, preservar tots els controls i gates previs, mostrar missatge de càrrega i diagnòstic visible si falla la inicialització, bloquejar controls parcialment inicialitzats en aquest cas. Fitxers DEV INTRA: `public/js/facturacio-crear-factura-manual.js`, `app/pages/facturacio-crear-factura-manual.php`. Sense DDL, PAY, flags, canvis fiscals ni enviaments. No revertir el registre TPV de #2623.

Evidència: la nova prova `intranet/tests/manual-invoice-startup.test.cjs` falla sobre el bootstrap anterior amb la mateixa excepció, passa amb el corregit; executa també les transicions d'origen i bloqueig de cobrament i comprova el diagnòstic d'error. 11 suites Node i lint PHP/JS PASS. L'instal·lació Chromium de l'entorn no disposa del binari executable; validació visual en navegador DEV pendent després del desplegament.

## Selecció sense desplaçament i diagnòstic fiscal vinculat (28/12/2026)

**Acord explícit de Meriem:** el pas de cerca desapareix quan es tria la compra; no desplaçar la pantalla cap al detall. Es conserva la selecció autenticada i el modal read-only. Focus a la capçalera sense scroll, només es recupera la part superior de l'assistent si la cerca ja l'havia deixat fora del viewport. Alternatives de detall, resultat de comprovació, editor fiscal compartit, correu i resultat final: proposta pendent de ratificació estètica; no canviar plantilles versionades ni signatures d'emissió prèvia sense versió nova.

Els logs DEV `fc10b6b6ef0199ef` i `8343c722587e3bbf` acrediten HTTP 409 a PAY, però només el factory `SifException.php:30` i no el motiu. L'etiqueta `UNKNOWN`/`ADMISSION` era incorreguda perquè l'expressió excloïa dígits. Ara es conserva l'acció UC023, l'origen (basename/línia, mai arguments o missatge intern) i la referència PAY/INTRA a l'error de previsualització vinculada. Es manté 503 quan el servei no està disponible i es tradueixen motius exactes coneguts; una discrepància de proposta segueix fallant tancada. No relaxa el preu original acreditat, els controls antifrau, ACL ni autorització fiscal. El 409 concret no està resolt: reproduir a DEV i consultar el nou origen. El log aportat no acredita un error de visor PDF, sinó de previsualització fiscal.

Fitxers de desplegament INTRA: `public/js/facturacio-crear-factura-manual.js`, `public/css/facturacio-crear-factura-manual.css`, `app/ajax/facturacio/facturaManual.php`, `app/SifInternalApiClient.php`, `app/ManualInvoicePageDiagnostic.php`. PAY: `public/api/factures/manual-workspace.php`. Proves: 12 suites Node PASS, inclosa execució JS real del canvi de selecció; lint dels 4 PHP i JS PASS. No DDL, no flags, no operacions econòmiques o enviaments simulats/reals. Estat: codi i proves sense BD; DEV i validació visual pendents.

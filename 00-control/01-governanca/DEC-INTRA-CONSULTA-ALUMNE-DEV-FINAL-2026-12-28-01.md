# DEC-INTRA-CONSULTA-ALUMNE-DEV-FINAL-2026-12-28-01 · Revisió de la consulta real i paritat V3

**28/12/2026 · Acord Meriem.** Acabar les correccions observades a DEV i integrar en mode transitori, sense activar cap flag. Complementa la neteja V3 i la unificació INTRA de l'auditoria. Manté la decisió específica de color del certificat, l'ACL de cada apartat, els escriptors propietaris i les comprovacions econòmiques.

## Observacions verificades en HTTP DEV autenticat (versió anterior al desplegament d'aquesta PR)

* El llistat tenia miniicones de color i fletxes ben alineades; imports pendents 80, 56, 77, 177, 60 i 57 EUR, i expedient amb 80 EUR pendents de retornar. No es veia l'avís repetit «Disponibilitat no acreditada» a cada fila. No equival a fons disponibles acreditats.
* Curs: estat del curs, codi complet amb aula, cinc fletxes i missatges lila. Personal i inscripció accessibles en lectura; editor retornava AUDIT_JOURNAL. Cap edició desada.
* Pagament ampliat no disponible; la consulta independent de l'import pendent i l'històric SIF responien. Gestió de diners retornava 503 i no es podia acreditar cap import traspassable. Detall GRUP retornava 409, no una confirmació de família segura. Cap cobrament, traspàs, devolució ni canvi de curs executat.

## Correcció

* Consulta informació: restablir la paleta exacta de la maqueta (capçalera #145680, botons #1e6093/#186293, tab #e3effa, títols #185684); sense canviar Certificat ni altres modals. Presentació humana dates/codis i camps absents, amb valor original escapçat al títol només quan el servidor autoritza avisos tècnics. X no significa No; el codi 2 de generació no implica emissió de certificat. Descompte en format monetari català, conservant consulta sense escriptura de preu/descompte.
* Pagament: tres targetes amb posicions estables, inclòs quan no hi ha el detall. Només s'emplenen imports WEB si la ruta ja autoritzada de saldo per ID exacta retorna WEB_ONLY/RECEIPTS_MATCHED i quantitats coherents; no es reetiqueta el saldo SIF com a pagament WEB. Si hi ha conflicte, denegació, resposta malformada o resultats tardans, es netegen les targetes parcials; es mostra l'estat una vegada. Es reconeix l'HTTP 500 antic de PAY amb referència vàlida com a error temporal 503 només al modal, sense saltar la lectura independent i sense convertir 403/409 en una autorització. No canvia el contracte de baixa.
* Wallet: «—» i un únic avís de disponibilitat quan la consulta no aporta imports. Els flags, la procedència, la identitat, el fence, els imports i les condicions per permetre una operació es mantenen. GRUP: diagnòstics acotats a etapa (fingerprint, cardinalitat, revalidació) sense PII ni relaxar la prova dels membres.
* Auditoria: distingeix configuració absent/no independent, connexió, sessió, engine i esquema. El preflight existent també prepara INSERT/UPDATE sense executar-los, per comprovar privilegis efectius de l'escriptor. Es conserva el journal INTRA, la seva credencial dedicada acordada, el secret d'evidència, la intenció UNKNOWN i l'atomicitat de CAS; no es crea una taula en una petició HTTP ni s'habilita una edició sense diari. No es recuperen les variables eliminades de condicions de curs.
* Conciliat el codi amb la previsualització WEB de factures i les noves metadades de cas presents a main; es mantenen assets, ACL i comportament d'aquells canvis. Renovades versions de CSS/JS del modal.

## Validació i desplegament

Proves locals PHP sense BD de camps acadèmics i evidència parcial de pagament; lint PHP; proves Node de disseny/contractes, llistat/saldos, revalidació i permisos. El test de layout Chromium queda NV (no disponible en aquest executor). HTTP anterior comprovat, nou FTP/HTTP, MySQL del hosting, grants i escriptures reals NV.

Després de desplegar l'INTRANET i PAY coordinadament, confirmar la taula `intra_dev.intra_student_edit_audit` de la migració acordada, el perfil/privilegis i el preflight. Si el 503 de wallet persisteix, contrastar el checkpoint INTRA i la referència PAY del proveïdor/propietat/fence (no inventar disponibilitat). Si el grup continua en 409, contrastar el nou checkpoint i les dades/fingerprints de la família i responsable abans de mostrar tercers. Revisió funcional del nou desplegament pendent. Cap activació de flags ni modificació de secrets.

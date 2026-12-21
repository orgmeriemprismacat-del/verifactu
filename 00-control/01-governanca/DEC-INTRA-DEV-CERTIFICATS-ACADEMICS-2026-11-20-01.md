# DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01

**Data:** 20/11/2026  
**Estat de la decisió:** ACORDADA (instrucció expressa: «arreglem lo dels certificats» després de revisar el circuit original).  
**Estat independent:** DOCUMENTAT · IMPLEMENTAT EN BRANCA · PROVAT ESTÀTICAMENT · PENDENT PROVA PHP/MYSQL/HTML/PDF/HTTP · NO DESPLEGAT.  
**Àmbit:** `intranet-dev.prisma.cat`, Consulta alumne, certificats **acadèmics**. No afecta el SIF ni les factures.

## Context i incidència

La pàgina original de Consulta alumne ofereix certificats segons l'estat acadèmic de la matrícula, la finalització del curs i la situació de pagament històrica WEB. `Intranet::generaCertificat()` ja conté les plantilles DIGITAL, PAPER, APROFITAMENT, INSCRIT i SOBRE.

L'antiga ruta `ajax/alumnes/mostrarCertificat.php` exposava per GET una generació de PDF que:
1. actualitzava `inscripcions.\`OBS CERT\`` per als certificats (però no per als sobres);
2. renderitzava amb Dompdf i desava bytes amb `file_put_contents($filename, $pdf)` relatiu al directori de treball;
3. retornava el nom del fitxer, que el navegador descarregava amb una segona URL, seguida d'un GET a `eliminarArxiu.php` que feia `unlink($filename)`.

Aquesta cadena no respecta la frontera física pública/privada nova, permet noms de fitxer de l'usuari i no és adequada per a l'INTRA-DEV actual. **No és un problema de factura VeriFactu.**

## Decisió

- Conservar íntegres els textos i lògica de les plantilles acadèmiques de `Intranet.php`, amb extensió opcional del mètode `generaCertificat($id, $tipus, true, true)` que retorna el HTML de **la mateixa plantilla d'impressió** abans de qualsevol `UPDATE` o escriptura de fitxer. La crida històrica de tres paràmetres conserva el seu contracte privat fins que els consumidors es migrin.
- Recuperar el modal original `#modalConsultaCertificat`, i els tipus visibles Digital/Paper/Sobre o Inscripció. `APROFITAMENT` resta suportat pel generador i l'API, sense afegir un botó nou que abans no existia.
- `GET /ajax/alumnes/certificat.php?action=preview&id_insc=...&tipus=...`: HTML sanititzat i de només lectura, sessió i permís READ, cap `UPDATE`, cap PDF públic.
- `POST /ajax/alumnes/certificat.php?action=download`: `id_insc` i `tipus` en JSON amb sessió, permís WRITE i CSRF de la Consulta. Comprovar elegibilitat **al servidor**; generar PDF en memòria i retornar `application/pdf` amb nom genèric sense DNI.
- **Conservar el registre acadèmic**: un cop generat correctament el PDF, registrar a `OBS CERT` la data i el codi (D/P/A/I) amb una única actualització SQL condicional (`UPDATE ... JOIN curs ... WHERE OBS CERT <=> ?`), elegibilitat revalidada i fins a tres reintents si canvia l'històric. El bootstrap WEB defineix `inscripcions` i `curs` com a **MyISAM**, de manera que ni `BEGIN` ni `FOR UPDATE` en garanteixen la concurrència. El sobre no modifica `OBS CERT`, com abans. El camp és `VARCHAR(150)` i es rebutja la descàrrega abans d'escriure si l'anotació superaria el límit, per evitar truncaments.
- No copiar fitxers PDF al DocumentRoot, no utilitzar `unlink()` o noms de fitxer derivats de la matrícula per al lliurament. Dompdf només utilitza `private/cache/dompdf` per a fitxers temporals interns i el PDF final no és conservat com a fitxer públic.
- Promoure selectivament la **mateixa versió Dompdf 3.1.0** que ja era font original de PrisMa, amb dependències `intranet/vendor/` fora del DocumentRoot, versió i llicència conservades. Restaurar el fons JPEG original a `public/img/` amb el mateix blob Git; el PDF el consumeix com a data URI local i la previsualització com a CSS local. Sense peticions de recursos de producció.
- Conservació de la distinció de permisos: READ pot consultar els certificats finals; la previsualització d'INSCRIT exigeix també WRITE, com a l'original. Qualsevol descàrrega exigeix WRITE; els botons no disponibles per inscripció continuen bloquejats. Les dades econòmiques WEB que determinen disponibilitat són un filtre acadèmic històric, no una nova comptabilització SIF.

## Exclusions

No s'activen el modal d'informació detallada de matrícula, l'edició personal, el canvi de curs ni la baixa. No s'emeten factures, no es modifiquen imports/IDPAG/fraccions, no s'envia cap correu i no s'afegeixen taules ni camps.

## Validació i desplegament

La prova estàtica `intranet/tests/academic-certificate-dev-static.test.cjs` verifica fonts, interfície, ACL, mètodes, fons, dependencies, journal i absència de GET mutadors. La prova `intranet/tests/test-academic-certificate-eligibility.php` defineix casos acadèmics purs, però necessita execució PHP local en checkout.

**Pendents abans de fusionar/desplegar:** lint PHP 8.4 inclòs el monòlit, extensió GD/DOM/mbstring, read/write real a `web_dev`, Dompdf 3.1.0 amb imatge/local fonts, PDF comparat visualment amb producció, sessió/rols 2 i 3, verificació `OBS CERT` exacta després de descarregar, i absència de mutació després de simple previsualització, seguretat/rutes Apache, manifest privat i FTP. Preparar rollback.

Traçabilitat: [PR #1956](https://github.com/orgmeriemprismacat-del/verifactu/pull/1956), [runbook](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-ALUMNE-2026-11-20.md), [decisió de consulta limitada](DEC-INTRA-DEV-CONSULTA-ALUMNE-DETALL-2026-11-20-01.md).

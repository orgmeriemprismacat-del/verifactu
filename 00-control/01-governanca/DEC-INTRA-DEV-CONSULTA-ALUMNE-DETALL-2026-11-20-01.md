# DEC-INTRA-DEV-CONSULTA-ALUMNE-DETALL-2026-11-20-01

**Data:** 20/11/2026  
**Estat de la decisió:** ACORDADA (correcció d'abast formulada per la responsable en revisar la proposta de Consulta alumne).  
**Estat de lliurament:** DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT ESTÀTICAMENT / NO VERIFICAT EN ENTORN / NO DESPLEGAT.

## Problema

La Consulta/Modifica alumne original barreja lectura general de l'alumne, detall de cada matrícula, edicions personals i referències econòmiques WEB anteriors al SIF. No és correcte recuperar-ho tot només perquè el canvi de curs i la baixa es trobin deshabilitats. El botó «Informació» de la matrícula invoca una fitxa amb pagaments, factura, IDPAG, reclamacions i altres camps que encara requereixen conciliació.

D'altra banda, el generador original de certificats és **acadèmic, no fiscal**. No s'ha de confondre la seva adaptació d'accés i distribució amb la reimplementació del document ni del SIF.

## Regles

1. A INTRA DEV, es recuperen cerca original simple i avançada, llistats, informació personal **de lectura**, inscripcions agrupades i observacions generals.
2. Queden ocults el botó `cns-informacio` i `#modalConsultaInformacio`, així com l'edició personal `editar-apartat` de la fitxa general, fins a revisió i decisió posterior. **No n'hi ha prou amb ocultar-los al navegador:** les accions `GET action=enrollment` i `POST action=contact` deixen d'estar autoritzades al backend.
3. Canvi de curs i baixa continuen deshabilitats. No es recuperen GET mutadors de pagament, fraccionament, factures o identitat fiscal.
4. Les observacions generals es mantenen com a funcionalitat no fiscal independent amb sessió, ACL WRITE i CSRF.
5. Els certificats es generen segons la lògica acadèmica original quan se n'aprovi l'adaptació d'entrada i sortida. **No cal un nou model SIF ni canviar la plantilla per defecte.** El lliurament antic encara no es pot recuperar directament perquè `mostrarCertificat.php` crea un fitxer temporal amb ruta relativa i `eliminarArxiu.php` executa `unlink()` sobre un nom rebut via GET. Adaptar l'emmagatzematge temporal, els permisos i el lliurament HTTP sense esborrat arbitrari.

## Alternatives i límits

**Descartat:** reutilitzar el JavaScript original complet i continuar bloquejant només les mutacions fiscals per GET; mantindria botons que no poden executar-se de manera coherent. **Ajornat:** recuperar el modal complet en mode parcial sense conciliar els camps econòmics.

No s'han modificat dades, DDL, flags, PRE ni PROD. Les proves estàtiques de la branca no acrediten PHP, DOM, MySQL8, autenticació, navegador ni desplegament FTP a Comvive.

## Traçabilitat

- PR: [#1956](https://github.com/orgmeriemprismacat-del/verifactu/pull/1956), branca `feat/intra-dev-consulta-alumne-segura-20261120`.
- Fonts contrastades: `original/intranet/ajax/alumnes/{mostrarCertificat,eliminarArxiu}.php`, `intranet/app/Intranet.php`, `intranet/app/pages/alumnes-mostrar-alumne.php`.
- Implementació: `intranet/app/IntranetStudentConsultationAccess.php`, `intranet/app/ajax/alumnes/consulta.php`, `intranet/public/js/alumnes-mostrar-alumne.js`.
- Prova estàtica: `intranet/tests/consulta-alumne-dev-seguretat.test.cjs` (34 comprovacions de contracte en V8 amb fitxers de la branca, sense servidor).
- Runbook: `documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-ALUMNE-2026-11-20.md`.
- Dependència: [issue #1568](https://github.com/orgmeriemprismacat-del/verifactu/issues/1568).

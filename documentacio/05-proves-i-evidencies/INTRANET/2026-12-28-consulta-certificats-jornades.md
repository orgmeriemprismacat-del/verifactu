# Consulta alumne · certificats: tipus, elegibilitat i jornades · 28/12/2026

Àmbit exclusiu AL-007 i AL-026. Base inicial b3781554eb331040643555ce2775bd6a626effd1; reconciliat amb main 879563142c5cfe6bdf3ec716187d6a82d7ac6fba. Continuació de DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01 i del tancament documental #2462.

## Implementació
- El llistat original assignava classe final a tots els registres i també a alguns pendents/actius. La lectura WEB conjunta resol el mode amb la mateixa funció eligible() del servei: final si compleix el resultat acadèmic, inscripció si compleix dates/estat/pagament, deshabilitat en cas contrari. En l’últim dia, quan se superposen els intervals originals, prioritat final només si és elegible. No es canvien els criteris econòmics ni les altres accions de fila.
- Lectura id+DNI, llistat, document i CAS comparteixen resolució única de curs o jornada (inscripcions.ANY/MES/CURS amb curs.ANY/MES/CURS o jornades.ANY/MES/CODI_CURS). Clau absent/ambigua o dret REGAL no provat: no disponible. El llistat no és autorització i l'endpoint torna a llegir. Error de lectura de certificats: botons inhabilitats, resta de la fitxa intacta.
- El codi original només aporta plantilla de curs; no s'ha localitzat una plantilla específica de jornada. Reutilització del format original, amb camps reals de jornades (TITOL, HORES, DATAI, DATAF, GTAF, FISS, CURS_ESCOLAR, DATA_RESOL) i redacció mínima de jornada sense afirmar modalitat virtual. No es consulta l'aula de curs ni s'inventa reconeixement. El text original de curs es conserva. Validació visual/documental de l'adaptació pendent de PrisMa a DEV.
- Permisos originals: consulta final READ, inscripció i tota descàrrega WRITE. Empremta de text, projecció només sota el gate existent, CAS MyISAM amb OBS CERT i comprovació REGAL, sobre sense journal. Cap flag, migració, dependència, desplegament ni escriptura de dades real.

## Evidència
- Node academic-certificate-dev-static: 80 PASS / 0 FAIL (contractes estàtics).
- Node consulta-alumne-async-race: PASS (fixture de navegació, previsualització i bloqueig de descàrrega).
- Regressió PHP ampliada (mode futur/actiu/final, solapament de dates, pagament desconegut, matrícula canviada i jornada). No executada: PHP CLI no disponible.
- NV: execució SQL/MySQL, grants del compte WEB, PHP/DOM/Dompdf, HTTP autenticat, PDF real i contrast visual DEV. No s'ha emès ni enregistrat cap certificat real.

## Acceptació DEV pendent
Cursos pendents/actius, darrer dia amb i sense resultat, acabats amb resultat i sense, no aprovat, canvi/baixa/deute/REGAL ambigu; jornada amb matrícula real activa i finalitzada, reconeixement real; clau duplicada; usuari READ/WRITE; DIGITAL/PAPER/SOBRE/INSCRIT i APROFITAMENT via contracte existent; previsualització vs PDF, OBS CERT abans/després, entorn sense flags modificats. No GO operatiu fins a verificació.

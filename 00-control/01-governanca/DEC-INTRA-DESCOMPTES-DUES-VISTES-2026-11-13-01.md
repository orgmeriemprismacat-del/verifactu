# DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01

**Data:** 13/11/2026 (Europe/Madrid). **Decisió:** ACORDADA expressament per Meriem.

## Aprovació, problema i abast

La responsable comunica que no funciona obrir el carnet, demana «fes tot el que dius en el punt 2» de la revisió de disponibilitat i autoritza duplicar la presentació per comparar-la: «tots dos apartats han de funcionar». La proposta visual no substitueix el disseny original ni es considera escollida definitivament.

El punt 2 comprèn unificar la disponibilitat de pàgina/cua/acció, explicar els bloquejos, refrescar permisos i configuració preservant reintents, i completar la preparació operativa de connexions, esquema, concessions i correus. Aquesta instrucció autoritza la implementació i les proves locals; no acredita que s’hagin modificat fitxers privats, aplicat DDL, habilitat gates o enviat correus al hosting.

Es mantenen les decisions `DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01`, `DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02`, `DEC-INTRA-DESCOMPTES-CASOS-CORREUS-2026-11-12-03` i les regles comercials UC019/020b/111/116. Aquesta decisió **amplia la presentació prevista el 12/11** amb una alternativa funcional; la ruta i disposició original continuen vigents.

## Regles acordades

1. **Dues rutes operatives:** `/alumnes/validar-descomptes/` conserva taules, columnes i SÍ/NO originals; `/alumnes/validar-descomptes-alternatiu/` ofereix una presentació separada amb Alumne/a agrupat, curs/edició, tipus de descompte real, control visible Revisar i selecció inicial «Tria…». Les dues mostren Docents novells i Descomptes i permeten aprovar, denegar i reprendre els mateixos circuits.
2. **Un únic circuit i una única autorització:** mateix controlador PHP, cua, JS, CSRF, APIs, writers, grants i notificacions. L’alternativa és una presentació de l’apartat canònic; el menú la deriva de la fila autoritzada de `/alumnes/validar-descomptes/`. No es crea una segona fila d’ACL ni es concedeixen permisos per un nou URL. Revocar l’apartat canònic afecta totes dues vistes.
3. **Històric separat:** roman exclusivament a `/dades/historic/validacio-descomptes/` amb el seu READ propi. Els estats d’aplicació i dels correus de l’operació actual són informació de treball de la fila, no una còpia de l’històric.
4. **Visor privat compartit:** PDF/JPEG/PNG verificats es mostren al navegador; obrir en una pestanya i descarregar són accions explícites. Es conserven binding de matrícula/cas, hash, MIME, límits de 2 MiB documental i 5 MiB titulació i concessions vigents. No es construeix cap URL pública amb DNI. La revisió humana no es dedueix d’un resultat automàtic d’elegibilitat.
5. **Disponibilitat coherent i actual:** la mateixa resolució de gates alimenta pàgina i cua. Documental WRITE exigeix UC116, UC020b, projecció i WRITE actual; la projecció desactivada no impedeix la lectura autoritzada del justificant. «Actualitzar» recupera els permisos i flags de la petició actual en les dues taules. Només els bloquejos de runtime poden desaparèixer amb un nou snapshot; registres duplicats, inactius o finalitzats continuen bloquejats.
6. **Causes concretes i reintents:** es distingeixen només consulta, circuit desactivat, inscripció no activa, registres incoherents i accés d’expedient absent. Davant d’un resultat incert es conserva literalment «No s’ha pogut confirmar l’operació. Torna-ho a provar amb la mateixa validació.». Canviar de vista o actualitzar no crea requestId, resolució, correu ni aplicació nous. Una denegació USOC recuperada conserva el seu circuit encara que el tipus de descompte final sigui 0 o 1.
7. **Correus separats de la validació:** ALUMNE i SECRETARIA es mostren individualment a partir de metadades verificades. RECORDED indica un avís registrat, sense haver consultat el lliurament actual; SENT indica acceptació SMTP registrada, no recepció acreditada a la bústia. Metadades opcionals absents es mostren UNKNOWN i no converteixen una validació confirmada en un reintent de negoci.
8. **Preparació operativa verificable:** es corregeixen les instruccions antigues, la precedència INTRA/PAY i els flags dels tres workers, mantenint l’autenticació original de `WEB.params.autentificacioSecretaria`. El nou preflight privat de PAY només consulta configuració/metadades i desa un informe privat; no executa DDL, concedeix accessos, valida matrícules o envia SMTP.

## Decisions tècniques i alternatives descartades

La selecció de presentació es fixa a la ruta PHP del servidor. Totes dues comparteixen l’emmagatzematge de reintents per actor i les mateixes fases persistides. El document només existeix com a blob de memòria verificat: es revoca l’URL en tancar/sortir, es tanca el visor en revocar consulta i es descarta una resposta que arriba després de la revocació. El timeout de peticions inclou la lectura del cos JSON/binari, per evitar una fila bloquejada indefinidament després de rebre només les capçaleres.

Es descarten substituir l’original, publicar una maqueta amb dades fictícies com a apartat operatiu, duplicar regles de negoci o rols, activar permisos automàticament per fer desaparèixer un 403, revalidar per corregir un correu, recuperar enllaços públics de carnet o considerar un preflight com a prova d’SMTP.

## Traçabilitat i estat

- Seguiment de la incidència posterior a #1745: [correcció de CSP/lectura del carnet, dos fitxers de runtime i evidència](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-VISOR-CSP-GRANTS-2026-11-13.md). Correcció tècnica de les regles 4 i 5, sense ampliar permisos. Recursos públics de #1745 observats al hosting; sessió autenticada i desplegament de la correcció pendents.

- Base de treball contrastada: `7f9f0a19e104281984bcf72d924ea3ba1ab43f2e`; integració amb el main més recent abans de publicar. Es preserven els desenvolupaments simultanis de notificacions INTRA i PAY/AEAT.
- Implementació principal: `intranet/app/IntranetDiscountValidationView.php`, `IntranetDiscountValidationAlternativeView.php`, `DiscountValidationAvailability.php`, `DiscountValidationNotificationStatus.php`, pàgina/cua/menú i `public/js/validar-descomptes-taules.js`.
- Diagnòstic privat: `sif/src/Service/DiscountValidationOperationalPreflight.php` i `sif/scripts/comvive-discount-validation-preflight.php`, registrats al manifest PAY.
- [Procediment vigent, dependències i acceptació](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-PREFLIGHT-2026-11-13.md).
- [Evidència local del lliurament](../../documentacio/05-proves-i-evidencies/INTRA-DEV/descomptes-dues-vistes-2026-11-13.json).

**DOCUMENTAT / IMPLEMENTAT:** aquest canvi i la seva PR. **PROVAT LOCALMENT:** suites PHP i DOM sobre les vistes/controladors reals, amb dades sintètiques; el detall, recompte i hashes són a l’evidència. **VERIFICACIÓ VISUAL DE NAVEGADOR:** pendent per restriccions de l’entorn d’execució, documentades a l’evidència. **VERIFICAT AL HOSTING / DESPLEGAT / SMTP REAL:** no acreditats per aquest lliurament. La PR/commit acrediten separadament la integració a main.

No es modifica cap política fiscal, import, saldo o autorització de cobrament. Les dependències d’entorn i la prova controlada de la matrícula real requereixen observar el servidor i la sessió corresponents; no s’infereixen dels tests locals.

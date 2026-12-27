# Consulta alumne V12 · àmbit de matrícules i coherència del llistat

27/12/2026. Abast AL-001/AL-002 (pantalla principal) després de #2454. Contrast amb els mètodes originals de cerca, agrupació i morositat, la vista V12 implementada i les correccions paral·leles de Consulta informació/factures.

## Correccions

- `IntranetStudentSearchReader`: agrupació per DNI i equivalència binària, no col·lació sola.
- `IntranetStudentListReader`: només files vigents i recompte efectiu del servidor; navegador actualitza conjunt de resultats i ignora respostes obsoletes.
- `IntranetStudentEnrollmentScope`: lectura WEB exacta de l'àmbit, àncora coherent i filtre original de duplicats, afegida al flux principal de consulta. Deduplicació dels grups, prioritat d'actius el dia final, estat deutor verificat. Referència parcial si manca edició, amb CTA únic de consulta informativa i classe separada dels selectors de destins econòmics. No simula imports, certificats, ni estat fiscal.
- Recuperació de només lectura amb reintent, avisos contextuals, zero verificat diferenciat de fallada, estils V12 encapsulats. Actualització de cache dels recursos compatible amb visor de factures.

## Evidència tècnica

- PHP DOM àmbit: 28 PASS (sense BD); llistat: 32 PASS; recuperació: 17 PASS; cerca sense BD PASS. Exemple de contrast d'identitats diferents segons bytes, grups solapats, catàleg ambigu o absent, àncora concurrent i recompte zero.
- Node: 20/21 fitxers de Consulta alumne correctes després d'incorporar els canvis concurrents de factures. Fallada preexistent a `consulta-alumne-gift-right-transfer.test.cjs` (assert del guard de transacció FAC-044); no es modifica el circuit REGAL ni la seva prova en aquesta revisió. Les proves de navegador V12 requereixen Chromium i jQuery; no executades.
- No hi ha canvis dels flags, permisos ni migracions SQL, ni execució d'escriptors. No provat amb DB MySQL o navegador autenticat de DEV, PRE o PROD. Les proves sense DB no certifiquen disponibilitat de connexions WEB/Moodle/PAY/SIF.

## Promoció i acceptació

Promocionar conjuntament el nou fitxer privat `intranet/app/IntranetStudentEnrollmentScope.php`, els lectors/endpoint, la pàgina i JS/CSS modificats. No publicar fitxers privats a DocumentRoot. A DEV, amb compte de consulta i dades de QA: cerca normal i avançada per cada camp, coincidències múltiples i buides, fitxa amb un registre i múltiples grups, colors/estats, icones, desplegables, canvi de filtre, registre sense edició i recuperació si el lector falla. Contrastar captures amb HTML V12 i original; comprovar la xarxa/HTTP i que no hi ha mutacions ni activació de gates.

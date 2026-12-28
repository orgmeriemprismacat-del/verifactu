# DEC-UC004-UX-PDF-ADMISSION-2026-12-28-01 · 28/12/2026

**Aprovació:** Meriem, revisió de la pantalla Generar factura abans de pagar del 28/12; especificació UI explícita. Disseny de l'assumpte i tractament comptable de les unitats: proposta implementada per preservar saldo i evidència; revisar a DEV. **Àmbit:** UC004, FAC-009/FAC-037, mode transitori DEV. No s'activa cap flag ni s'amplia la cobertura de famílies ajornades.

## Decisió i justificació

- Número de línia blau; inputs de concepte, detalls, quantitat i import unitari editables; import calculat i descompte GRUP acreditat gris. Elimina descompte addicional de la pantalla, deixa la fila negativa del grup, i no mostra la casella interna d'emissió abans de pagar (marca fiscal intacta). Sí/No segmentat, No per defecte.
- Quantitat i preu unitaris editables només si el producte reconcilia el brut de la tarifa original acreditada; no modificar per aquesta via les titularitats, l'A_PAGAR o el net del GRUP. Els camps signats opcionals `course_units`, i `presentation_version:2` preserven les propostes v1, les línies i capacitats SIF; una discrepància és 422 i mai una nova quota. El descompte addicional continua existint per a les propostes anteriors, però no és admès per la pantalla nova.
- L'estat intern pendent de verificació només es mostra a l'actor autenticat meriem_developer, alerta vermella; dades tècniques i versió en lila. Errors accionables continuen disponibles als operadors. No concedir rol o permís nou.
- Supera el criteri de mostra HTML com a document principal de DEC-UC004-DESGLOSSAMENT-PDF-CORREU-2026-12-28-01: renderitzador SIF tFPDF únic; PDF mostra real sense numeració/QR fiscal, recurs mateix origen privat, un per sessió, caducitat 10 min, ACL EDIT i actor verificats per cada GET, nonce aleatori; obrir/descarregar sempre. HTML només si el PDF no està disponible, impedit confirmar des de la nova pantalla. No s'emmagatzema document fiscal nou ni es publica cap fitxer.
- Correu v8 només en la presentació signada v2: assumpte definitiu `Factura [número] · PrisMa`; preview marcador de número, sense capçalera duplicada, inici directe i firma Gestió existent; llistat individual, bloc pagament compartit, mateixa reserva i digest. Històric v7 intacte. L'enllaç real de DEV és `https://pay-dev.prisma.cat/factura/#ip1.…`; no és /pactura/token ni un URL amb el token en el path. Preview no conté bearer.
- Log real `fe655c3c3541b63e`: MYSQL 1142 SELECT intra_cur010_edition_admission al CONFIRM. CUR010 manté el lock i ledger en SIF però consulta el marcador amb el PDO WEB ja disponible, provant schema, server_uuid i propietari del lock. El preflight de V7 comprova la mateixa admissió abans de mostrar ready; no suprimeix guards, no emet ni escriu rebut. Els callers amb WEB de la classe comparteixen el mateix ajust; els antics sense sessió WEB conserven contracte. No es concedeix SELECT WEB al compte SIF.

## Validació
27/27 proves Node de contracte, 15/15 asserts PHP de presentació/correu i lint offline PASS; cap emissió, enviament, pagament, DDL, canvi de permisos o simulació operativa. Acreditació MySQL/HTTP i visual del navegador (inclòs visor natiu) a DEV pendent. Retest de la mateixa proposta: comprovar si la facturació prèvia ja existeix abans de confirmar; no duplicar.

## Ajornats
Famílies heterogènies complexes, particions fiscals sobreposades, conciliacions històriques excepcionals i devolucions/compensacions multiarrel complexes. Sense canvi d'abast.

**Seguiment QA després de #2638:** 36/36 asserts PHP del propietari inicial V7 i contracte TPV parcial PASS; la prova aïllada de frontera PDF no carregava Uc004InvoicePresentation des del desglossament previ. Afegida dependència explícita de la fixture; contracte PDF PASS. És la prova de frontera existent, no el render tFPDF amb fonts, ni un visor HTTP real. QA DEV NV.

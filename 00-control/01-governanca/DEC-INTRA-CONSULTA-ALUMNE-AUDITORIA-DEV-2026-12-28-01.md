# DEC-INTRA-CONSULTA-ALUMNE-AUDITORIA-DEV-2026-12-28-01

**Data:** 28/12/2026. **Aprovació:** Meriem ha demanat explícitament revisar la pantalla i els modals al DEV real contra la maqueta pròpia, corregir les diferències i integrar a main en mode transitori, sense activar cap flag. Complement de [paritat d'abast](DEC-INTRA-CONSULTA-ALUMNE-PARITAT-ABAST-2026-12-28-01.md), PR #2641.

## Evidència DEV observada (sessió autenticada, només lectura)

- Cerca i dues fitxes de prova (3 i 11 registres); llistat amb miniicones semàntiques, mesos en text, sis posicions d'acció, capçaleres i plegables alineats, pendents WEB en euros i sense textos tècnics repetits. Es va veure un pendent de retorn acreditat i altres pendents de pagament. La fitxa presentava un correu partit al darrer caràcter i un panell docent novell sense drets.
- Consulta informació: s'han obert Curs, Dades personals, Inscripció i Pagament; capçalera amb tancament massa a prop del títol, etiqueta d'estat amb codi cru i accessos al curs més llargs que la maqueta. La configuració de Moodle no estava disponible (referències 64625a9536763d81 i ab680c04cfbcf8bd).
- Pagament: en una matrícula PACK els imports A pagar / Pagament WEB es mostraven com a decimals sense moneda; camps d'observacions i reclamació massa baixos; el panell buit de devolucions ocupava espai abans dels imports. En matrícula GRUP es veia pendent WEB contrastat, però no disponibilitat SIF (HTTP 503 a wallet_summary; sense atribuir import ni zero). Detall GRUP HTTP 503, ref. 0d7523e0b7e112ee. No s'ha obtingut cap prova que permeti atribuir la causa del 503 al gate, al transport, a la connexió o a l'evidència del propietari.
- Consulta factures: modal obert; cap factura accessible per a la matrícula GRUP seleccionada. Certificat d'inscripció: previsualització real carregada. Canvi de curs i baixa: modal obert sense seleccionar destí, confirmar o executar cap operació; es preserven els fluxos específics i avisos. Pagador no verificable en les matrícules observades, per les condicions d'accés/abast vigents.
- La URL dels actius JS/CSS desplegats acabava en invoice-pdf-diagnostics-20261228, anterior a scope-parity-20261228 i altres correccions de main. Aquesta auditoria no equipara el desplegament observat a la candidata nova. No es guarden dades personals ni transaccions de les fitxes.

## Correccions

- Tancament a l'extrem dret, sense reduir el botó; camps de Pagament amb mida i espai de la maqueta sobre el reset general; accessos de Curs abreujats amb descripció accessible i destins/gates intactes; persona amb correu amb més amplada a escriptori.
- Imports WEB només formatats visualment quan el decimal és vàlid; no s'interpreten lectures desconegudes ni es canvien valors originals. Etiquetes conegudes d'estat sense codi redundant a la capçalera/insígnia, codi original conservat com a tooltip i camp de dada.
- Resum devolucions després del resum econòmic si té casos o error; resultat buit verificat queda desplegable al final de Pagament; segueix dient que això no acredita diners. Errors i reintents visibles. Gestió de diners manté contingut i accions. Promoció docent novell s'omet exclusivament si la resposta validada confirma zero drets; errors i drets es mantenen.
- Etapes de diagnòstic de wallet_summary des de gate, ACL, ancoratge WEB, lectura PAY, projecció fins a revalidació WEB, i del lector de família GRUP/PACK. Error temporal de wallet mostra la referència de correlació retornada pel servidor. No es relaxen les comprovacions, no s'activen flags, no s'afegeix cap fallback que doni diners no acreditats.
- Cache bust conjunt dels tres actius frontals; adaptar proves de certificat i ruta de factures als contractes que ja eren a main (paleta corporativa específica i prova explícita de vincle abans d'obrir factura).

## Alternatives descartades

Ocultar errors econòmics, inventar disponibilitat o eliminar controls d'autorització per fer coincidir la maqueta, alterar propietat dels diners o fer efectives accions de prova sobre matrícules. Preservar el disseny de les pantalles específiques acordades posteriorment i els avisos materials.

## Estat i següent pas

DEV observat real, **nova candidata** codi implementat i contractes locals: Node 59/59 resultats PASS (dues execucions de layout amb Chromium saltades; 57 resultats amb comprovacions, incloent 92 comprovacions internes de certificat), node --check i quatre lint PHP WASM PASS. S'ha intentat executar navegador local però el wrapper Chromium no té binari real; la prova de layout queda disponible per executar amb PRISMA_CHROMIUM. La previsualització de certificat real és de l'anterior versió desplegada, no prova d'emissió o descàrrega. No hi ha desplegament FTP executat, MySQL/PAY real de la candidata, ni validació visual/HTTP posterior. Pendent promoure els set fitxers runtime versionats des del main vigent i repetir les consultes; si els 503 persisteixen, obtenir log de correlació de les noves etapes i contrastar configuració, ACL i propietari sense activar cap flag. No es declara paritat final o conciliació econòmica acreditada només pel merge.

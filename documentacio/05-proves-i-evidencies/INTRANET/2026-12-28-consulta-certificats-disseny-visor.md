# Consulta alumne · Consulta certificats — visor i formats
Data: 28/12/2026. Abast: només consulta de certificats. Mode transitori, cap flag activat.

## Referència i implementació
- L'HTML acordat Consulta-alumne-DEV-v3 (1).html defineix la fila d'accions (ordre i icona del certificat) però no concreta el contingut del visor. Es conserva la fila vigent i s'aplica al visor l'estètica del shell / Generar factures: capçalera #486aa9, accions secundàries #f0f8ff, botó de descàrrega corporatiu i peu estable.
- Formats originals: Digital, Paper i Sobre per finalització; un únic format per inscripció. El rètol Inscripció cobreix també l'edició futura i la jornada segons la política vigent, sense modificar la seva elegibilitat.
- La previsualització manté el document original (fons de 709 × 1091) i el PDF del servidor; només l'escala del visor es modifica. La mida real es pot recuperar sense retallar el document. Observacions de certificació i estat acadèmic es mantenen vinculats al registre del servidor. La descàrrega requereix permís i previsualització vigent; mentre es genera el PDF no es poden canviar formats ni tancar la finestra.
- No s'han alterat ni connectors, ni propietaris WEB/Moodle/PAY/SIF, ni plantilles de PDF, ni la política d'estats, ni els altres apartats.

## Evidència
- Execució prèvia de #2509: https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/52204425599 (PHP, MySQL aïllat, plantilles originals, Dompdf i registre de descàrrega: correctes).
- Regressió estàtica del visor sobre el main conciliat: 87 PASS, 0 FAIL.
- La regressió compartida consulta-alumne-async-race falla en la navegació del detall acadèmic (late detail cannot replace current enrollment), també sense aquests canvis; es conserva i s'executa en una feina independent per no impedir les proves documentals.
- Nova prova Chromium d'escriptori i finestra estreta amb markup/CSS/JS reals i resposta HTTP aïllada de prova. Pendent de resultat de CI; l'executable Chromium local no està disponible. La prova no substitueix ni DEV ni les proves de servidor.
- DEV: no s'ha desplegat, no s'han activat flags i no s'ha verificat el circuit amb sessió DEV i dades reals. No es declara tancament funcional de DEV.

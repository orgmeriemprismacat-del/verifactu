# AL-021 · Revisió DEV posterior a PR #2673 · 28/12/2026

**Abast:** petició de Meriem de revisar l'estat després de les correccions #2668 i #2673. Contrast del main immutable `5ce30d78588a6c13eb2f0384309b6c55606ec1cb`. No s'han modificat matrícules, diners, permisos, flags, OTP, correus, documents ni cap configuració. Només s'ha accedit a la fitxa de prova pròpia autoritzada. No es conserven dades personals ni identificadors d'expedients en aquesta evidència.

## Observat realment al navegador DEV

- PASS: sessió recuperada; shell, fitxa amb 11 registres i obertura de Consulta informació > Pagament.
- Els 11 registres de la fitxa consten No inscrit [0]; no són un cas positiu elegible per a l'actual AL-021. S'ha obert el CURS individual ja revisat anteriorment, amb pendent WEB de pagament visible i projecció general «WEB · rebuts SIF contrastats».
- FAIL/BLOQUEIG: el detall Pagament manté «Dades de pagament no disponibles o sense permís de consulta econòmica. No es pot confirmar l’estat del pagament.» DOM: zero elements `.payer-v2-open` i `.payer-v2-summary`. L'error general es presenta abans d'acreditar l'entrada del gestor. Les respostes HTTP 503 de wallet_summary també s'observen; no proven que siguin la causa del bloqueig de Pagament.
- La referència de l'actiu `alumnes-mostrar-alumne.js` desplegat acaba en `...dev-observed-20261228-baixa-reserves`; en el main immutable acaba en `...baixa-reserves-info-clean-20261228`. El token de `gestio-pagador-v2.js` coincideix però no certifica el contingut del fitxer ni l'execució del PHP. No es pot equiparar aquest desplegament amb la candidata.

## Contrast de codi i regressions

#2673 continua integrada: `IntranetPayerEnrollmentScope` compartit amb el servei, entrada independent de PREVIEW, lectura econòmica completa, ACL/OTP, gates i Inscrit [1] conservats. Els canvis posteriors del lector compartit proporcionen una alternativa de lectura parcial quan s'acredita UC042/lectura de balanç; no concedeixen accés V2 si falta evidència.

Reexecució sobre el main immutable:
- 13 blocs Node del pagador i PAY contextual PASS, node --check PASS.
- 5 regressions de Consulta informació Node PASS.
- 11 comprovacions de l'SQL d'àmbit en SQLite en memòria PASS. No és MySQL.
- PHP CLI no disponible; runtime PHP, MySQL, HTTP propi AL-021, paritat visual i fluxos de mutació DEV no verificats.

## Estat i següent pas

**NO GO operatiu.** Cal comprovar que els fitxers runtime de #2673 i les correccions de lectures compartides de main estan publicats coordinadament, contrastar el log `INTRA_DEV_ENROLLMENT_PAYMENT_READ_UNAVAILABLE` amb el hosting DEV, i repetir amb una matrícula de prova CURS individual Inscrit [1], IDPAG únic i abast acreditat. No relaxar permisos, gates, elegibilitat, evidència ni crear una matrícula sense autorització. No declarar desplegat o completat només pel merge o per l'absència del botó en un cas no elegible.

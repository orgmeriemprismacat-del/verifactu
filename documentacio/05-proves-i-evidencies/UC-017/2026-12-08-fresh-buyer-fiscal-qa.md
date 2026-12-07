# UC-017 / #2137 — Pagament fresh amb comprador fiscal

Candidata en branca, no merge ni desplegament. Es manté #2015/#2019 i els flags actuals. Captura inicial de província i classificació fiscal explícita del mateix document; dades de domicili llegides de WEB; migració JSON additiva sense backfill. DNI/NIE espanyol és NIF; IDOtro no s'infereix ni s'activa. Un comprador sense classificació fiscal queda exclòs del circuit automàtic, sense crear intent; la recuperació segueix el circuit OTP. El router comprova la sessió fresh abans de la ruta SIF; el receptor surt de la fila regal i es verifica contra el comprador autenticat. El contracte signat i la congelació SIF es mantenen. L'OTP manté la confirmació manual. No es canvien flags, secrets, DDL efectiu, FTP o PROD.

Pendent abans d'integrar: revisar UX i classificació estrangera amb #2134, compatibilitat de formularis antics, proves PHP i contractes existents, verificar migració WEB en DEV/PRE i acceptació HTTP amb sessió nova/caducada, URL directa/copied, POST manipulat, OTP, pagat, pendent/incert, reintents, callback independent de sessió i SMTP/Redsys TEST. No declarar GO.

## Continuació
- Reutilització del validador fiscal i de pagador de CURS abans de l'INSERT de noves reserves elegibles; no es relaxa IDOtro. Si no està classificat o el gate retorna revisió requerida, no hi ha emissió fresh; la reserva comercial continua i l'error de PAY indica recuperació OTP/contacte, sense crear intent.
- Origen null només amb Fetch Metadata same-origin/navigate/document, com CURS. Lectura mysqli amb comprovació explícita de resultats i tancament segur.
- Replay històric sense enriquir metadades ni emetre ticket; rebuig de POST antic si intentava ometre metadades ja desades. No es canvien claus UC107, ni els consumidors de #2134.
- Preflight WEB només lectura, sense PII. Migració no executada. Tests de contracte preparats; no es pressuposa execució nativa ni acceptació d'entorn.

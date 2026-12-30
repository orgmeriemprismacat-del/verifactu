# Consulta informació alumne · revalidació DEV i accés CSRF · 30/12/2026

Base del contrast: `f59241708f74707cc70daeb00ef056d3b6563d55`. Candidat reconciliat amb `f9753dd7a2717441a7ea95da22b2cf177f90ce01`, i `d42d041a6f8910471a9ffb3e6f62507fd38693a9`, conservant les correctives concurrents de recuperació FAC044 i avisos. Meriem informa que ha publicat tots els fitxers anteriors; això no verifica els blobs del hosting.

## Observat físicament després de l'avís de desplegament

- Consulta alumne: HTTP 401, «La sessió ha caducat o no està iniciada», ref `2d3f3e75b0ac59d8`.
- El GET d'accés mostra el formulari. En trametre'l mitjançant l'autorització segura: HTTP 403 `DEV_ACCESS_CSRF_REQUIRED`. Relectura encara 403. No s'ha reintentat el login automàticament ni s'ha modificat cap sessió, compte, credencial o flag.
- El codi rebutja abans de consultar les credencials. L'error sol és compatible amb un formulari caducat o un token de sessió absent/discrepant. No acredita quin dels casos s'ha produït; no es disposa del log físic nou. No és evidència d'error de password ni de connexió d'auditoria.
- No s'ha pogut reobrir la consulta autenticada, ni accedir a dades noves d'alumnes o fer desaments. No es pot declarar verificat el desplegament del canvi #2843.

## Correctiva de l'accés comú

- Es conserva el 403 i l'enllaç al GET fresc que també havia afegit la correctiva FAC044. Només un formulari HTML de login ordinari a l'arrel/index rep la recuperació visual; setup, logout i API conserven la resposta JSON.
- El token de formulari i el de sessió han de ser els 64 hexadecimals produïts pel servidor; es rebutja qualsevol POST si no hi havia un token de sessió vàlid abans de la generació. Comparació amb hash_equals, abans de login/setup. Cap replay de camps, autenticació alternativa o canvi de principal, throttle, allowlist, HTTPS, Origin, cookie ni identitat de BD.
- Log privat fix `INTRA_DEV_ACCESS_CSRF_DENIED reason=FORM_TOKEN_MISSING_OR_INVALID|SESSION_TOKEN_MISSING|TOKEN_MISMATCH route=login|setup`. Només un dels motius i una ruta; no registra tokens, sessió, usuari o contrasenya. El missatge explica que no s'ha comprovat la contrasenya.
- S'aplica [DEC-INTRA-LOGIN-RETRY-2026-12-27-01](../../../00-control/01-governanca/DEC-INTRA-LOGIN-RETRY-2026-12-27-01.md), sense nova política ni nova credencial.
- L'auditoria d'alumnes manté exactament [DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01](../../../00-control/01-governanca/DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01.md): connexió INTRA nova reutilitzant el perfil existent, propietat, evidència i operacions intactes. No es creen variables ni es modifica el bootstrap pinçat.

## Provat localment

- Node: 77/77 comprovacions (76 consulta alumne/context/propietat journal i 1 regressió FAC044 preservada); sense BD ni serveis.
- PHP WASM 8.5: lint dels tres PHP modificats; 51 comprovacions de login/retry/CSRF sense BD, 11 d'auditoria advisory, 14 de configuració d'auditoria d'alumnes. PASS suites pures d'edició, historial econòmic i resolució de factures històriques. El perfil d'auditoria existent queda en contracte.
- No s'ha reproduït una regressió local addicional dels editors/modal. No s'ha alterat el disseny ni les quatre pestanyes, el filtre o el flux econòmic.
- No s'ha executat PHP-FPM, login HTTP del candidat, MySQL, ni verificació de persistència o dades del hosting.

## Desplegament i acceptació

Publicar de la fusió només el fitxer runtime d'aquesta correctiva: `intranet/app/IntranetDevAccess.php` al servidor INTRANET DEV `app/IntranetDevAccess.php`. Proves i documents no es publiquen per FTP. No cal DDL, flag, pin nou ni credencial addicional. Si persisteix el 403, recuperar des d'un GET nou i obtenir només el log fix anterior.

Després de recuperar la sessió, repetir la consulta: cerca i quatre pestanyes, editors i journal (lectura i desament autoritzat amb cas de prova), matrícula, pagaments i TPV (parcialitat prèvia documentada), historial WEB/GESTIO i factures SIF/PDF (pin UC080 previ pendent de verificar), Moodle positiu, itinerari i accessos contextuals. No deduir resultat dels tests purs ni de la relectura històrica. El preflight privat existent `intranet/bin/consulta-informacio-dev-preflight.php` es pot executar amb el mecanisme privat de cron per comprovar les dependències del hosting, sense activar cap flag.

**IMPLEMENTAT** la recuperació estricta del formulari; **PROVAT** localment; **VERIFICAT** físicament només 401/403 anteriors al candidat; desplegament i QA autenticada NV. Cap GO funcional global.

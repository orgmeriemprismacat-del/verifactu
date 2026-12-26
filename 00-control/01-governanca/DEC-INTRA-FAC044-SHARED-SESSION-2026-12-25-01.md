# DEC-INTRA-FAC044-SHARED-SESSION-2026-12-25-01 — Sessió DEV comuna per a FAC-044 i Inici

**Data:** 2026-12-25. **ACORDADA expressament per Meriem:** «l'inici funciona correctament. doncs corregeix l'autenticació de gestió de devolucions i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.»

## Evidència del problema

Després de #2257 el log FAC044 indica `SESSION_PRINCIPAL`, HTTP 401, sense error MySQL, anterior a ACL i PAY. L'operadora acredita la cookie DEV amb path /, Secure, HttpOnly i SameSite Strict; Inici funciona. El gateway FAC044 canviava el directori de treball de public al root privat abans de la sessió; Inici no ho feia. Amb un session.save_path relatiu això resol una altra carpeta: reproduït localment amb sessió i fitxers sintètics, sense acreditar la configuració efectiva de Comvive. A més, FAC044 iniciava la sessió des del bootstrap genèric, mentre Inici utilitzava el seu scope privat, cookie i comprovació d'ID de compte prèvia. La causa específica del servidor es verificarà després del desplegament.

## Regla i implementació

- Corregir el cwd a public/ (mateix que index.php). Les dependències de FAC044 són absolutes; no modificar els altres gateways.
- Inici i FAC044 fan servir `IntranetDevAccess::currentSession`: cookie canònica de DEV, scope V2 verificat, servidor de BD i compte existent exactes, 1800 segons amb timestamp enter no futur, principal serialitzat limitat a classes permeses i revalidació del bootstrap existent (credencial, clau, rols actuals). No acceptar PHPSESSID, paràmetres HTTP d'identitat, un actor no acreditat ni una sessió alternativa. El login conserva el flux i logout; no s'amplia l'allowlist.
- El gateway i la pàgina mantenen els alias FAC044 i una ruta exacta. La porta maestra FAC044 es verifica abans d'obrir la sessió. La pàgina aplica després ACL READ/WRITE, permisos de cas, HMAC, CSRF, same-origin i portes de negoci intactes. No es modifica el SIF fiscal ni la BD. El nom de l'operador requerit per POST prové de la fila d'identitat acreditada, no d'un camp del navegador ni d'un Usuari inicial que pot no tenir NOM/COGNOMS.
- Diagnòstics privats diferenciats: SESSION_PRINCIPAL_MISSING, SESSION_PRINCIPAL_INVALID, SESSION_ACCOUNT_NOT_ALLOWED, SESSION_ACCOUNT_LOOKUP, SESSION_ACCOUNT_MISMATCH, SESSION_SCOPE. La informació sensible de principis/credencial es manté agrupada al navegador segons el contracte #2257. Cap identificador de sessió, contrasenya ni contingut de la cookie als logs nous.
- Alternativa rebutjada: copiar cookies, relaxar autenticació o permisos, habilitar una identitat legacy o duplicar bootstrap. No canviar `inc/comprovarSessio.php` ni els pins d'UC001 en aquesta correcció.

## Lliurament

Relacionada amb [DEC-INTRA-FAC044-ACCESS-DIAGNOSTIC-2026-12-25-01](./DEC-INTRA-FAC044-ACCESS-DIAGNOSTIC-2026-12-25-01.md). ACC-001/ACC-003 (portada/validació compartida) i FAC-044, cap nova decisió fiscal.

FTP INTRANET DEV: publicar junts `public/gestio-devolucions.php`, `app/IntranetDevAccess.php` i `app/pages/gestio-devolucions.php` sobre htdocs. No tocar secrets, flags, migracions ni PAY. Verificar Inici, accedir des del menú, les dues URLs, GET buit 200 si autoritzat, revocació de rol, caducitat, sense escriptura de prova real. Si falla, comunicar referència/codi i fase privada, sense cookie.

**DOCUMENTAT/IMPLEMENTAT:** fitxers indicats. **PROVAT:** PHP WASM 8.5.13 lint 4/4; 17 comprovacions de sessió amb lectors SQL simulats, reproducció del cwd relatiu, rols revocats i denegacions; diagnòstic 16 comprovacions, ACL i intake privat PASS. El fixture CLI injecta la ID que seleccionaria l'SAPI perquè no fa una petició HTTP. **VERIFICAT/DESPLEGAT:** sense prova MySQL8/PHP8.4/HTTP/FTPS real; no GO operatiu.

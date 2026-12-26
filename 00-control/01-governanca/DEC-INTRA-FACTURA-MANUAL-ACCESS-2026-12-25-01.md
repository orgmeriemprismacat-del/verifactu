# DEC-INTRA-FACTURA-MANUAL-ACCESS-2026-12-25-01 — Càrrega i diagnòstic factura manual

**ACORDADA expressament per Meriem, 25/12/2026:** «doncs corregeix tots aquests problemes de la pantalla de factura manual i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.»

## Motiu i abast
La ruta /facturacio/factures/crear-factura-manual/ respon amb «La pantalla de factura manual no està disponible». El controlador existent absorbeix les excepcions sense registre i la revalidació converteix fallades d'infraestructura en 401. El formulari no comprovava la presència dels recursos específics ni de l'entrada AJAX. La causa concreta del 503 de Comvive encara no és verificable des de GitHub.

- Conservar el gateway, host, mètode, sessió viva, ACL exacta VIEW+EDIT (una sola fila), CSRF, HMAC PAY i totes les condicions transicionals existents. No confondre obrir la pantalla DEV amb poder emetre o cobrar.
- Distingir 401 d'una infraestructura de sessió no disponible (503), 403 de l'ACL, 404/405/422 de l'entrada, i diagnosticar dependències i shell. HTML d'error DEV compartit amb referència opaca correlacionable. Log privat amb fase fixa, tipus, errno i basename/línia; sense missatge, SQL, credencials o dades de sessió.
- Comprovar fitxers desplegats després d'autoritzar l'usuari, protegir els errors del bootstrap AJAX amb JSON, mantenint la resposta de recuperació incerta del terminal i el control d'origen.
- Alternativa rebutjada: ometre ACL, canviar usuari/BD, reconnectar a PROD, recuperar codi antic, encendre flags o fer una emissió fiscal com a prova.

**No canvia** DEC-INTRA-DEV-RELEASE-2026-12-25-01, DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 ni DEC-INTRA-FACTURA-MANUAL-2026-12-21-02; cap decisió fiscal nova. FAC-008/010/011/012/036 comparteixen la pantalla; el motor i els scopes respectius queden intactes.

**DOCUMENTAT/IMPLEMENTAT:** increment de càrrega i diagnòstic en candidata. **PROVAT:** contracte Node estàtic i parser JS PASS. Prova PHP offline preparada, no executada perquè no hi ha PHP CLI. **VERIFICAT/DESPLEGAT:** hosting, MySQL, PHP/HTTP, FTP i emissió no verificats; no GO operatiu. [Guia i llista de transferència](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-FACTURA-MANUAL-DIAGNOSTIC-2026-12-25.md).

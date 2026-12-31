# AL-021 / UC-1764 — incidència DEV i correcció de la lectura del contacte (31/12/2026)

## Evidència i límits

Base `main@9085abc6877e43bf99123c15f0fbc447b4084cfa`. #2975 està integrat. A INTRA DEV, amb sessió vàlida, la pantalla històrica de contacte OTP es carrega (HTTP 200); l'acció **Consultar historial** de la mateixa matrícula individual històrica retorna HTTP 503 i «La gestió del pagador no està disponible». No s'ha executat SET, REVOKE, WITHDRAW_ACCESS, ASSIGN/REPLACE/RELEASE, emissió, enviament, pagament ni cap altra mutació. La verificació anterior del gestor V2 tenia referències 7c7032dc8c6b9d66 / 34db32ce664cb5ae; el nou intent OTP no tenia referència. El menú Developer no ofereix accés a logs PHP/SIF (Registre d'accessos encara pendent de desplegar). No hi ha observabilitat del servidor propietari ni prova de publicació de #2975 a hosting.

**Causa concreta de codi:** el controlador OTP convertia tots els errors del propietari a 503, fins i tot un rebuig o conflicte de lectura. El navegador conservava els resultats quan canviava l'ID o fallava la petició; una resposta positiva incompleta podia presentar-se com a historial buit i un READ amb registres mantenia l'estat «comprovant». La distinció entre retirar l'accés OTP i retirar l'assumpció del deute tampoc era explícita en la confirmació antiga. Aquests defectes són independents de la causa exacta de l'HTTP 503 persistent a DEV, que **no ha quedat acreditada**.

## Implementació (només UC-1764)

- `IntranetPayerContactResponse.php`: valida resposta HTTP/JSON, llistes de contactes i lliuraments, ID de matrícula i IDPAG positiu, `changed` d'acord amb l'acció. Distingeix 401/403/404/409/422 només en READ; la manca de resguard de canvi continua indisponible (503). No interpreta absència de servei com a absència d'historial.
- `alumnes-autoritzar-pagador.php`: manté ACL, origen, CSRF, HMAC, gates i circuit canònic de #2975; referència opaca i log INTRA_PAYER_CONTACT_FAIL després d'autorització, amb etapa i estat HTTP del propietari (o classe de fallada de transport), sense DNI, credencials, peticions ni resposta del propietari. No canvia cap contracte de PAY/SIF.
- `uc1764-payer-contact.js`: buida les dues taules en nova selecció, petició o fallada; només presenta una resposta acreditada del mateix ID, amb estat de finalització determinat. Bloqueja repetició a la vista d'un SET/REVOKE incert fins que s'hagi rellegit el mateix historial; no és idempotència persistent del circuit legacy ni substitueix els resguards V2. Aclareix que retirar l'accés OTP no envia un codi ni allibera el deute. Cache-bust de la pantalla.

Complementa DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01, DEC-INTRA-2179-PAGADOR-V2-20261214, DEC-INTRA-2179-DEUTE-SIMPLE-20261218 i DEC-INTRA-CONSULTA-ALUMNE-PARITAT-2026-12-30-02. Correcció tècnica del comportament existent; no canvia cap decisió funcional, fiscal o d'arquitectura; no recupera mandat obligatori, no altera titularitat ni diners, no introdueix saldos o noves dependències de PAY/WEB, no amplia ACL, no activa flags. No s'ha modificat Pagador V2 HTML/CSS/JS ni el shell, Consulta alumne general o el motor compartit.

## Proves executades

- `node intranet/tests/payer-contact-history.test.cjs` PASS: regressió contra JS anterior RED (taula anterior conservada en canviar ID); nova implementació GREEN. Casos de lectura vàlida, fallada, resposta aliena/malformada, llistes buides, bloqueig concurrent de petició i recuperació explícita abans de repetir canvi incert. Fixture local, cap HTTP real.
- `intranet/tests/payer-contact-response.php` PASS executat amb PHP 8.5.14 WebAssembly local, també verificació sintàctica PHP dels dos fitxers i el test. No és PHP del hosting ni MySQL.
- `node --check intranet/public/js/uc1764-payer-contact.js` PASS, `node intranet/tests/payer-v2-corrective.test.cjs` 18 blocs PASS, `python3 intranet/tests/payer-v2-entry-scope-sqlite.py` 11 comprovacions PASS. Proves de contracte locals, no certificació E2E.

## Tancament operatiu pendent — NO GO

Publicar de manera coordinada, quan estigui autoritzat: `intranet/app/IntranetPayerContactResponse.php`, `intranet/app/pages/alumnes-autoritzar-pagador.php`, `intranet/public/js/uc1764-payer-contact.js` amb `SifInternalApiClient.php` de #2975 i les dependències prèvies AL-021. No pujar tests ni documentació al hosting.

Per identificar la causa real cal accés de només lectura als errors PHP d'INTRA DEV i PAY/SIF DEV: cercar INTRA_DEV_STUDENT_CONSULTATION_FAIL per les referències anteriors, INTRA_PAYER_V2_FAIL / INTRA_PAYER_V2_OPEN_FAIL i la resposta real del propietari `/api/payment-access/contact.php`. Amb aquesta correcció, el READ legacy genera una referència INTRA_PAYER_CONTACT_FAIL post-ACL. Comprovar versions publicades i estat de gates/secrets/requisits (sense divulgar ni alterar valors), HMAC/ACL, connectivitat i disponibilitat real de taules a l'entorn. L'existència a main no n'acredita la publicació. No relaxar permisos ni gates com a remei.

Revalidar READ tant de V2 com d'OTP abans de fer QA d'escriptura en matrícula de prova autoritzada: ASSIGN, REPLACE, RELEASE, retirada separada d'OTP, titularitat immutable, concurrència, rollback i resguard idempotent. Verificar paritat visual en navegador real contra Consulta-alumne-Pagador-v2 quan obri. DEV NV per la candidata; PRE/PROD NV; sense desplegament ni activació. No afirmar completitud operativa fins a revalidació amb fonts reals.

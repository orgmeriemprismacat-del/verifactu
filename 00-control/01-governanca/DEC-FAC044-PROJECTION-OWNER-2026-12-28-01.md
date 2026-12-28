# DEC-FAC044-PROJECTION-OWNER-2026-12-28-01 · Composició privada nativa DEV

- **Estat:** ACORDADA per Meriem el 28/12/2026 (petició explícita d'implementar el fitxer, reutilitzar els serveis i les connexions existents, integrar amb main en mode transitori sense activar flags). IMPLEMENTADA candidata; proves locals sense BD, DEV nou NV.
- **Motiu:** PAY DEV `SIF_STUDENT_WALLET_READ_FAIL stage=OWNER reason=SHARED_OWNER_CONFIG ref=47b8a407d68a26ee`. Meriem confirma que no existeix `private/config/fac044-projection-owner.php`. El fitxer d'exemple requeria un proveïdor extern de cobertura.
- **Abast:** FAC044, lectura contextual AL-008/AL-025 i propietari compartit de projecció (UC071/CUR010 usuaris existents, sense ampliar cap abast de credencial). Continuïtat de DEC-INTRA-CONSULTA-ALUMNE-QUATRE-PENDENTS-2026-12-28-01. No substitueix ni amplia DEC-CUR010-AJORNAMENT-ACREDITACIO-DEV-2026-12-28-01.
- **Alternatives:** usuari WEB nou i plantilla manual (rebutjats per la instrucció de reutilitzar comptes), o cobertura constant/flags (rebutjada: no prova la participació dels escriptors). La composició nativa no genera cap validació ni permís fiscal.

## Implementació

El fitxer versionat `sif/private/config/fac044-projection-owner.php` no conté secrets ni flags i es distribueix amb el manifest PAY. `SharedTransitionalProjectionFence` continua seleccionant el perfil central FAC044 DEV ja autoritzat per `SifDatabaseCredentialBoundary`. La cobertura consulta exclusivament els PDO rebuts: identitat física sif_dev/web_dev, mateix servidor, sessions diferents, InnoDB, claus CURS, UC014 i intra-cancel existents, ID/IDPAG i edicions exactes de tots els membres; no obre una connexió, ni inicia una transacció, ni crea un mutex. Respecta els checkpoints PREPARE/ACK, inclosos CURS prestats pel projector. Cap alteració de l'escriptor, de l'ACL, de la identitat d'actor ni del contracte de retenció/protecció.

La cobertura real de tots els canals continua sent **obligatòria** per FAC044: reutilitza el mecanisme privat d'acreditació existent de CUR010, el digest de release/esquema i els inventaris i proves de concurrència; requereix també que el mateix artefacte revisat contingui el camp `fac044_projection` amb `reviewed: true`, `writer_cases_sha256` igual al digest del fitxer de casos, i `cases` amb CRONS, CUR010, EXTERNAL_SQL, FAC044_REFUND, FAC044_TRANSFER, INTRANET_MONEY, PAY_CALLBACKS, UC071, WEB_PAYMENTS. No s'ha creat cap artefacte d'acreditació ni s'ha aprovat la seva absència. Una prova CUR010-only és insuficient. Un operador ha d'acreditar els casos reals abans de signar la revisió. No cal un usuari de BD, un secret ni una variable nous.

Si manca el proveïdor independent opcional de titularitat/protecció de transferències, la consulta wallet retorna REVIEW sense imports (i diagnòstic fix privat); saldos natius acreditats segueixen la ruta pròpia. La confirmació d'una transferència continua requerint el proveïdor complet i el consentiment/autorització corresponent. No es converteix absència en zero ni s'infereix titularitat.

## FTP i verificació

1. Desplegar els PHP de producció de la PR i el manifest. La ruta del fitxer nou és `htdocs/private/config/fac044-projection-owner.php` a PAY DEV, fora de `htdocs/public`. Mantenir el directori i el fitxer legibles però no modificables pel runtime (p. ex. 0550 i 0440 si el propietari/grup són correctes), sense symlink. No canviar permisos recursivament ni sobreescriure una configuració independent existent amb capacitats addicionals sense revisar-la. No tocar `runtime-secrets`.
2. Validar l'acreditació existent amb casos reals de tots els canals FAC044; si manca, el log fix `SIF_FAC044_PROJECTION_COVERAGE qualification=UNVERIFIED` identifica la causa i els imports romanen REVIEW. Si manca la custòdia de transferències independent, `SIF_STUDENT_WALLET_READ_REVIEW reason=INDEPENDENT_TRANSFER_EVIDENCE` identifica el segon cas. No copiar una prova antiga a un release nou.
3. Reobrir Consulta alumne → Pagament/Gestió de diners a DEV; contrastar import i propietari exactes (matrícula ordinària, PACK/GRUP, rebut multi-IDPAG, crèdit històric), sense fer cap operació de diners. Revisar l'HTTP, els logs i el mateix actor/ACL; fer la prova de concurrència dels escriptors efectius abans de permetre efectes econòmics.

## Evidència i límits

- PHP WASM (sense BD): `tests/fac044-native-projection-owner-no-db.php` 18 comprovacions PASS, `tests/transitional-shared-projection-fence-no-db.php` PASS i `tests/student-wallet-summary-no-db.php` 164 comprovacions PASS; sintaxi dels PHP canviats PASS. Fixture existent actualitzada per reconèixer la consulta de metadades de la barrera TPV, no es modifica la barrera.
- DEV real/FTP/MySQL/credencials i permissions físiques, qualificació d'escriptors, custòdia i imports reals: NV. L'error original està documentat per logs comunicats; no es declara resolució operativa sense desplegament i prova posterior.
- Sense canvi de flags, DDL, secrets, criteris fiscals ni dades. Cap efecte econòmic executat.

## Confirmació expressa de Meriem · 29/12/2026

Resposta a la pregunta d'abast: **«Mantenir l'acreditació real per a operacions econòmiques; no simular-la»**. Queda confirmat el manteniment de la cobertura real de FAC044, també quan es reutilitza el compte central; no s'aplica l'ajornament de CUR010. La PR [#2718](https://github.com/orgmeriemprismacat-del/verifactu/pull/2718) ja és a main (merge `c9d2b41fc39e1c482cbe482967ea5c078aff0230`), preserva aquesta regla. En recarregar la consulta DEV s'ha observat HTTP 401 de sessió caducada (ref. `4db2ba09fed696ff`); la prova del candidat FTP i de la BD real resta NV.

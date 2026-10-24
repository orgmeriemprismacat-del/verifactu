# UC-020 · Evidència executada offline, paritat AP i recuperació de fallades PDO (18/10/2026)

**Revisió de main:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Treball en PR:** [#1162](https://github.com/orgmeriemprismacat-del/verifactu/pull/1162) (DRAFT, no fusionada). **Entorn d'execució:** PHP 8.4.24 CLI Linux, sense connexió a MySQL, sense secrets, sense serveis ni actuacions al hosting. El codi executat s'ha reconstruït localment amb els bytes idèntics als blobs GitHub, comprovats per `git hash-object` i `php -l`.

## Hashes exactes de les fonts executades

| Font versionada | Blob Git verificat | Finalitat |
|---|---|---|
| `sif/src/Repository/LegacyPrismaStudentHistoryRepository.php` | `7b6c74447d21c9277f27c229567c216c8764ee33` | Lector d'historial AP, 503 per PDO fals/excepció |
| `sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php` | `5a4fe6ad7cbd590bc73a72d1588b8fe683495047` | Tarifa AP original/congelada i denegació USOC |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` | Semàntica 503/409/422 |
| `sif/src/Domain/PrismaStudentDiscountPolicy.php` | `a72aceebd29f68f9892ae95603147948897c6713` | Regla `ALUMNE_PRISMA_WEB_LEGACY_V2` |
| `sif/tests/run-uc020a-pdo-modes-offline.php` | `1fa4b48fa5f82a3b8a0c157304b79826b086959d` | Runner independent de 32 casos, prova executada nativament |
| `sif/tests/run-uc020a-policy-sql-parity-offline.php` | `08bf90566743a43db30259cd03eb529a7ef5bae6` | Runner original del HEAD PR, 29 casos, executat nativament |

Els fitxers PHP reconstituïts abans de cada execució tenen exactament els hashes indicats: la prova no es basa en reproduir o descriure una classe hipotètica. Cap dada productiva, paquet de BD o clau fiscal.

## Resultats locals PASS

1. `php sif/tests/run-uc020a-pdo-modes-offline.php` -> **32 PASS / 0 FAIL, exit 0**. Exercita les classes reals i dobles de `PDO/PDOStatement`: a quatre punts de lectura (historial, tarifa base, tarifa amb descompte i font USOC denegada), prova sis errors cadascun: `prepare/execute/fetchAll=false` i `PDOException` a cadascun. Els 8 casos addicionals comproven fila vàlida i filtres, resultat buit legítim, tarifa 120→90, tarifes absent, denegació sense font (409), incoherència de preu (409), context incomplet (422). Cap error tècnic pot convertir-se en elegibilitat o absència real; les excepcions no filtren el text intern sintètic.
2. `php -n sif/tests/run-uc020a-policy-sql-parity-offline.php` -> **29 PASS / 0 FAIL, exit 0**. El test exacte del repositori comprova `GENERAT=1`, `INSC_CURS` D/M/null, pagament parcial, regal, factura només emesa, claus de consulta i evidència.
3. `php -l` -> **PASS** a les quatre classes PHP i als dos runners anteriors (verificacions natives separades, no prova d'entorn).
4. **PASS de revisió estàtica de dependències del manifest:** a `sif/config/pay-domain-deployment.json` blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, 7/7 fitxers crítics figuren exactament una vegada: policy AP, els dos lectors, `SifException`, checkout AP, servei d'intenció CURS, i endpoint `public/api/redsys/course-intent.php`. Aquest endpoint (blob `8e69e167f7a1c452c6b13c8667bc4d9889d587ce`) construeix explícitament els serveis i conserva els errors 5xx genèrics. **Això no és prova de paquet físic desplegat ni test HTTP.**

El runner preexistent `sif/tests/run-uc020a-history-pdo-failclosed-offline.php` (`305d4f1fa4114cad88650a0d382f4f98a32f26a1`) també incorpora 32 casos definits. En aquesta continuació no s'ha executat nativament el seu blob; conserva la procedència de la regressió inicial (20 PASS documentats al tall anterior), i el nou runner independent sí que prova els modes i les tres classes actuals. El workflow `.github/workflows/uc020-ap-sif-offline.yml` invoca tots dos runners i la paritat/unitària quan el runner GitHub funcioni; no confondre codi versionat amb una execució observada.

## Estat diferenciat

- **REVISIÓ ESTÀTICA:** PASS dels 7 fitxers del manifest i de la connexió de l'endpoint amb el lector/servici; inventari/README afectats en altres PR conservats sense editar.
- **PROVES EXECUTADES:** PASS offline 32/32 i 29/29 amb hashes exactes; lints PHP PASS. Cap prova de xarxa ni BD real.
- **CI GITHUB:** el run anterior `39150794929` concloïa `failure` amb job `117743847729` i `steps=[]` per `head=fac79405e07e45380b687d06efcc7133978ca945`. **NO EXECUTAT/NO VERIFICABLE** per a PHP; el HEAD nou amb proves addicionals requereix reconsulta, no se li trasllada cap PASS automàtic.
- **PROVES D'ENTORN EXPRESSAMENT AJORNADES:** MySQL/InnoDB (dos processos), concurrència real de matrícula/claim, HTTP WEB/SIF, Carnet Jove SOAP, SMTP, Redsys sandbox/KO/replay, factura, línies, SIF/PDF/QR/AEAT, dades històriques físiques, configuració de claus/BDD, permisos, DDL/GRANTs i DEV/PRE/PROD. **NO EXECUTAT**; cap operació real d'aquest tipus s'ha intentat.

## Dependències de propietari, sense duplicació

- [#1156](https://github.com/orgmeriemprismacat-del/verifactu/pull/1156): historial WEB AP/Jornada i mysqli fail-closed (branca).
- [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963): traducció de l'error AP/Jornada del preview a HTTP 503, privadesa `doc` GET i reconfirmació.
- [#1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052): `CourseRegistrationPriceGuard::assertEntitlement()`, lectura mysqli i preu/claim (parte de 020c/d ja integrada per #1097; no fusionar la PR en bloc).
- [#1060](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060): `PrismaStudentCourseCheckoutService` compartit UC019; [incidència PDO de reconciliació comunicada](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060#issuecomment-6253100848).
- [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973): UC020b documental sensible, amb decisions comercials, retenció i validació fiscal encara pendents; no declarar funcionalitat aprovada.

**Conclusió:** una peça concreta UC-020 ha estat corregida i provada amb PHP natiu. La UC-020 global continua PARCIAL, sense merge, sense desplegament, sense E2E ni autorització fiscal.

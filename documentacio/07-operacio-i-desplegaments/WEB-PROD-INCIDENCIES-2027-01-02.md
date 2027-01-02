# WEB PROD — incidències 02/01/2027

## Configuració urgent (manual, no incloure secrets a Git)
WEB PROD htdocs/private/config/runtime-secrets.ini:
```ini
SIF_ENV=production
WEB_ALLOWED_ORIGINS="https://www.prisma.cat;https://prisma.cat"
```
Si FPM/SAPI proporciona WEB_ALLOWED_ORIGINS, corregir també la definició efectiva perquè WebRuntimeSecrets respecta l'entorn preexistent. El guard ja accepta PROD per defecte si la variable no existeix; no desactivar Origin o X-Requested-With. CURS, PACK i TASTET comparteixen guard. No es necessita flag d'origen. Acreditar GET/HEAD i el resultat d'una POST autoritzada de prova amb una matrícula controlada; no repetir una operació incerta. No crear comandes o càrrecs per un test del guard.

## Fitxers FTP WEB (prefix htdocs/)
- app/inc/PublicContactPage.php
- app/inc/PublicPeopleListPage.php
- app/inc/PublicPeoplePresentation.php
- public/css1619773569/docents.min.css
- app/RegalCurs.php
- app/inc/PublicTutorDetailPage.php
- public/css1619773569/tutor.min.css
- app/Slider.php
- app/Slideshow.php

No pujar tests, documentació, codi-drive, secrets ni nou AJAX arrel. DocRoot htdocs/public. Els fitxers CSS de docents/tutor es recuperen del repositori original, no del hosting remot. Assets de fotografies existents htdocs/public/img/docents.

## Regal: configuració no resolta
Diagnòstic de només lectura a WEB PROD (gestio) i comprovar que PAY usa la mateixa font autoritzada; no copiar secrets a conversa:
```sql
SELECT COUNT(*) AS VIGENTS,
       MIN(OCTET_LENGTH(VALOR)) AS MIN_BYTES,
       MAX(OCTET_LENGTH(VALOR)) AS MAX_BYTES
FROM params
WHERE TIPUS = 'keyEncriptar'
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP);
```
Una fila vigent amb menys de 16 bytes és incompatible amb la política UC017 PROD. No rotar cegament: existeixen enllaços històrics i consumidors compartits. Una proposta de versionament amb clau v2 privada forta i compatibilitat de lectura acreditada requereix decisió explícita i promoció coordinada WEB/PAY/SIF. El preflight de la reserva falla abans de crear-la i enviar SMTP per aquest error concret; no inferir l'estat d'altres peticions. La vista prèvia cutover no publica cap codi de bescanvi vàlid abans de pagament.

## Verificació
PHP 8.2 WASM: 52 fitxers parsejats; llistat, contacte, tutor, 230 comprovacions de producció/slider, regressió 1201 i reproducció del guard origen PASS. Node: contracte de label REGALA PASS. MySQL, HTTP hosting, paritat visual i FTP pendents. No es modifica BD, flags o PAY.
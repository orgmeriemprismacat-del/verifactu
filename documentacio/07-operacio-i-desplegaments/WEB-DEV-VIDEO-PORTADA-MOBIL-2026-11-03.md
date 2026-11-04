# WEB-DEV · Vídeo de presentació i caràtula al mòbil — 03/11/2026

> **AMPLIACIÓ DEL 03/11/2026:** la responsable aprova el títol mòbil més llegible i la càrrega de YouTube només en fer clic; manté intacta la mida de la barra fixa. El nou paquet i els **7 fitxers FTP actualitzats** consten al [runbook vigent](WEB-DEV-CURS-MOBIL-UX-VIDEO-DIFERIT-2026-11-03.md). La menció «millora opcional no inclosa» del final d'aquest document queda superada per aquesta ampliació. No desplegar la llista antiga de quatre fitxers com si fos la darrera versió.

## Decisió funcional confirmada

**Origen:** correcció explícita de la responsable el 03/11/2026, després de
la PR #1475. No és una nova regla fiscal ni una UC de pagaments.

A les fitxes de cursos de PrisMa:

- **Mòbil amb vídeo:** es comença amb el vídeo de presentació, però abans
  de reproduir-lo es veu la seva **caràtula**, amb botó de reproducció.
- **Mòbil sense vídeo:** es comença amb la **imatge gran del curs**.
- **Escriptori:** el banner del curs es manté a la part superior de
  la informació i el vídeo es conserva a la pestanya «Descripció».
- No es duplica el vídeo dins de l'acordió mòbil de Descripció.

Aquesta confirmació **rectifica** la prioritat suggerida i implementada a
la PR #1475, que posava la imatge per davant del vídeo també al mòbil.
Vegeu l'[històric d'aquella correcció](WEB-DEV-PORTADA-CURS-MOBIL-2026-11-02.md).

## Causa de l'error de caràtula

L'original al mòbil cridava `Video::mostrarVideo()` (iframe immediat),
mentre que `Video::mostrarVideoInfo()` (imatge de `videos.CARATULA`,
botó PrisMa, iframe) s'utilitzava en la descripció d'escriptori.
Per tant, el mòbil mostrava el reproductor i interfície de YouTube sense
caràtula pròpia. A més, el camí d'imatge històric podia apuntar a
WWW, a un camí relatiu o a un fitxer no copiat a WEB-DEV.

## Implementació

- `web/app/Info.php`: recupera **vídeo > imatge** només en mòbil; passa
  `ID_IMG_LARGE` com a alternativa a la caràtula del vídeo i evita
  duplicar el reproductor a «Descripció».
- `web/app/Video.php`: mostra imatge de portada + botó + iframe.
  La imatge segueix aquest ordre:
  1. `videos.CARATULA` → `imatges.URL`, si l'actiu existeix al WEB.
  2. `informacio.ID_IMG_LARGE` → `imatges.URL`, si existeix.
  3. Miniatura de YouTube del vídeo, només com a últim recurs.
  Les URL pròpies antigues es mapen a l'entorn WEB actual, sense recuperar
  recursos des del domini de producció. Les URL i els ALT s'escapen.
- `web/public/css1619773569/info.min.css`: únicament al vídeo de
  portada mòbil, relació **16:9**, imatge amb `object-fit: cover`
  i marges del player ajustats.
- `web/public/pagina_curs.php`: pujada de versió del full d'estils per
  evitar que la memòria cau continuï fent servir l'estil anterior.
- `web/tests/public_course_cover_mobile_no_db_test.php`: regressió
  local sense BD per al vídeo primer, absència de vídeo, caràtula,
  alternatives, seguretat de URL i consistència del CSS.

L'iframe continua sent el reproductor estàndard ja existent de PrisMa;
no s'han modificat SIF, PAY, facturació, BBDD ni checkout.

## Còpia FTP, sobre DocumentRoot htdocs/public/

| Origen | Destí al servidor |
| --- | --- |
| `web/app/Info.php` | `htdocs/app/Info.php` |
| `web/app/Video.php` | `htdocs/app/Video.php` |
| `web/public/css1619773569/info.min.css` | `htdocs/public/css1619773569/info.min.css` |
| `web/public/pagina_curs.php` | `htdocs/public/pagina_curs.php` |

No desplegar `web/tests` ni `documentacio`; no executar SQL.

## Comprovacions d'acceptació

```bash
php -l web/app/Info.php
php -l web/app/Video.php
php -l web/tests/public_course_cover_mobile_no_db_test.php
php web/tests/public_course_cover_mobile_no_db_test.php
```

Comprovació **manual al servidor**:

1. Obrir en mòbil (320–430 px)
   `https://web-dev.prisma.cat/cursos/diversitat-linguistica-aula-adquisicio-catala-castella`:
   veure caràtula de vídeo i botó de play **abans del títol**,
   sense deformació de la imatge.
2. Comprovar amb Eines de desenvolupador que la URL de la caràtula respon
   HTTP 200; fer clic i reproduir correctament el vídeo.
3. Obrir «Descripció» i comprovar que no es mostra un segon vídeo.
4. Curs sense `ID_VIDEO`: es mostra el banner original `ID_IMG_LARGE`
   abans del títol.
5. Escriptori: banner primer, vídeo dins «Descripció»; sense regressió del
   botó de reproducció.
6. A `web_dev`, inspeccionar les relacions
   `informacio.ID_VIDEO → videos.ID/CARATULA → imatges.ID/URL`
   i `informacio.ID_IMG_LARGE → imatges.ID/URL` només si l'actiu
   segueix sense aparèixer. Verificar arxius físics a
   `htdocs/public/img/` i no fer servir WWW com a font d'assets DEV.

**Estat:** documentat i implementat en GitHub; prova unitària afegida.
Execució E2E navegador, coherència de dades WEB-DEV, FTP i desplegament
pendents de validació. No declarar aquests passos superats sense evidència.

## Millores estètiques opcionals, no incloses

- Potenciar un espai discret entre la capçalera i el vídeo per evitar
  que quedi enganxat al menú blau.
- Mantenir el botó play centrat i usar un degradat lleuger sobre la
  caràtula, només si hi ha problemes de contrast.
- Endarrerir la càrrega de l'iframe de YouTube fins al clic de reproducció,
  per millorar rendiment i privacitat; requereix una revisió específica
  de JS i consentiment/cookies, no es considera implementat.

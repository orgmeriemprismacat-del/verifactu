# DEC-WEB-VIDEO-MOBIL-2026-11-03-01 — Fitxa de curs: vídeo abans de la imatge al mòbil

- **Data:** 2026-11-03.
- **Estat:** ACORDADA (confirmació explícita de la responsable del projecte).
- **Aprovació / font:** conversa del 03/11/2026: «en el original, si té video comença per el video. si no hi ha video es comença amb la imatge. la portada del video segueix sense mostrar-se».
- **Abast:** WEB pública, presentació mòbil de fitxes de cursos; no afecta el SIF, PAY, bases de dades, matrícula ni validacions de pagament.
- **Relació històrica:** substitueix la interpretació aplicada a #1475. La PR #1475 i el seu runbook queden en l'històric, però el criteri de prioritat «imatge sempre» queda SUPERAT.

## Problema

A la vista mòbil original, `Info::mostrarImgLargeInfo()` triava el reproductor quan el curs disposava de vídeo. El mètode `Video::mostrarVideo()` només dibuixava un iframe, per la qual cosa es veia la miniatura/interfície generada per YouTube i no la caràtula personalitzada. La PR #1475 va amagar aquesta incidència substituint el vídeo per la imatge del curs, però incomplia l'experiència original de PrisMa.

## Regla exacta

1. Si `dispositiu=mobil` i `informacio.ID_VIDEO` existeix, la fitxa comença amb el **vídeo de presentació**. Abans de reproduir, el player té caràtula visible i botó play. L'origen de la caràtula és `videos.CARATULA` si existeix; si falta l'arxiu al WEB, imatge `informacio.ID_IMG_LARGE`; com a últim recurs miniatura YouTube.
2. Si no hi ha vídeo, l'element inicial és `informacio.ID_IMG_LARGE` (portada del curs).
3. A escriptori no es canvia l'ordre original: títol, banner del curs, contingut, vídeo dins de «Descripció».
4. No duplicar un segon iframe de presentació dins l'acordió mòbil.
5. Les imatges pròpies resideixen al WEB del mateix entorn, mai URL WWW fixa des de DEV/PRE. No suposar l'existència de derivats `-400/-700/-750`.

## Alternatives valorades

- **Posar sempre el banner abans del vídeo al mòbil:** descartada expressament perquè canvia el comportament original.
- **Mantenir l'iframe immediat sense caràtula:** descartada perquè no resol la incidència reportada.
- **Caràtula + botó de reproducció amb el component existent:** escollida, sense un segon reproductor ni un JS específic nou.
- **Carregar YouTube únicament després del clic:** millora opcional futura, pendent d'estudi de rendiment, privacitat i consentiment; no implementada.

## Traçabilitat, proves i límits

- `web/app/Info.php` i `web/app/Video.php`: regla de prioritat i selecció de caràtula.
- `web/public/css1619773569/info.min.css` i `web/public/pagina_curs.php`: format 16:9 mòbil i invalidació de cau CSS.
- `web/tests/public_course_cover_mobile_no_db_test.php`: regressió de renderitzat sense BD.
- [Runbook de WEB-DEV](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-VIDEO-PORTADA-MOBIL-2026-11-03.md).
- **DOCUMENTAT:** sí, en aquesta PR; **IMPLEMENTAT:** sí, en branca. **PROVAT:** codi equivalent de resolució de caràtula en un fixture PHP aïllat; prova real del repositori no executada. **VERIFICAT** amb navegació/HTTP/BD: pendent. **DESPLEGAT**: no.

Aquesta decisió no autoritza un desplegament a producció ni substitueix les validacions HTTP/FTP posteriors.

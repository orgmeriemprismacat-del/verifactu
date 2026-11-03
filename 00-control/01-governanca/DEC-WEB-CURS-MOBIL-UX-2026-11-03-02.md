# DEC-WEB-CURS-MOBIL-UX-2026-11-03-02 — Jerarquia mòbil i vídeo de curs sota demanda

- **Estat:** ACORDADA per la responsable del projecte (03/11/2026).
- **Origen de l'aprovació:** petició «1. ... FES», «2. ... molt just per no perdre accessibilitat», «3. ... fes».
- **Abast:** presentació de la fitxa pública de curs a WEB; sense modificacions a PAY/SIF/BD, regles fiscals, inscripcions o altres mòduls.
- **Decisió relacionada:** [DEC-WEB-VIDEO-MOBIL-2026-11-03-01](DEC-WEB-VIDEO-MOBIL-2026-11-03-01.md). No canvia l'ordre vídeo > portada confirmat prèviament.
- **Estat del lliurament:** IMPLEMENTAT a la branca de la PR, proves unitàries JS sense DOM real revisades; navegació, PHP/BD i FTP pendents.

## Regles aprovades

1. **Jerarquia mòbil de la fitxa:** reduir exclusivament a amplada de mòbil (fins a 576px) el títol H1 a una mida d'aproximadament 26–30px i «Curs en línia» a 18px, amb millor separació de l'etiqueta de perfils i les hores. No reduir la mida ni la llegibilitat de les etiquetes d'acreditació. Escriptori sense canvis.
2. **Barra fixa:** no compactar els quatre controls ni reduir-ne les àrees tàctils. Augmentar únicament l'espai final de desplaçament del contingut per evitar que la barra tapi les darreres seccions.
3. **Vídeo sota demanda:** a la fitxa de curs, el HTML inicial inclou caràtula local i botó real però **cap iframe de YouTube**; fer clic o activar el botó amb teclat crea llavors un únic iframe `youtube-nocookie.com`. En canviar de pestanya/obrir tastet, l'iframe creat es retira per aturar el vídeo i tornar a la caràtula. Mai duplicar frames en un segon clic.
4. **Privacitat i fallback:** si falta tant la caràtula de vídeo com la del curs, la fitxa diferida mostra un placeholder local: no carregar cap miniatura `i.ytimg.com` abans del clic. Es **precisa** així el fallback de la decisió 01 per al nou mode diferit; el player legacy dels packs segueix igual. El vídeo continua accessible en fer clic.
5. **Abast de compatibilitat:** els consumidors de `Video::mostrarVideoInfo()` fora de la fitxa de curs no adopten el mode diferit implícitament. Tampoc no es canvien els modals/tastets ni la lògica del checkout.

## Alternatives valorades

- Compactar les dues files de la barra inferior: **descartat** per risc d'accessibilitat.
- Canviar `Video::mostrarVideoInfo()` a diferit per defecte a tota la WEB: **descartat** per risc en packs, modal i altres pantalles sense JS adaptat.
- Desplaçar el vídeo al darrere del títol: **descartat** perquè contradiu el comportament original.
- Carregar una miniatura remota de YouTube abans del clic: **descartat en mode diferit** perquè encara faria una petició externa.

## Fitxers i criteris de verificació

- PHP: `web/app/Info.php`, `web/app/Video.php`.
- UI: `web/public/css1619773569/info.min.css`, `web/public/pagina_curs.php`.
- JavaScript: `web/public/js1619773569/prisma-course-lazy-video.js`, `mostrarCurs.min.js` i `mostrarCursPostLoad.min.js`.
- Proves: `web/tests/public_course_cover_mobile_no_db_test.php` i `web/tests/public_course_lazy_video_no_db.cjs`.
- [Runbook i desplegament FTP](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-CURS-MOBIL-UX-VIDEO-DIFERIT-2026-11-03.md).

**Criteris d'acceptació:** cap iframe al DOM ni petició a YouTube/ytimg abans del clic, vídeo carregat després de la interacció, aturada real en canviar de pestanya, títol llegible i CTAs de mida original. Verificar versions mòbils, ordinador, amb i sense vídeo. No atribuir cap PASS HTTP/FTP sense evidència.

Aquesta decisió no autoritza desplegar a producció ni reconfigurar l'analítica o el consentiment.

# DEC-INTRA-PUBLIC-2026-11-04-01
**Data:** 04/11/2026  
**Aprovació:** demanada per la responsable com a primer pas de migració.
**Estat de desenvolupament:** staging estructural i auditat; no desplegat.

## Decisió
Separar INTRANET en `public/` (DocumentRoot exclusiu), `app/` privat
i `templates/` privat. CSS/JS sí són recursos públics; AJAX només
els controladors HTTP revisats. Les classes, SQL, configuració, secrets i
lògica de plantilles no pertanyen al DocumentRoot.

## Motiu
El ZIP de DEV acredita PHP intern i còpies datades sota public; Git
contenia CSS/JS/AJAX al nivell de `intranet/`, sense `public`.
El bootstrap actual exigeix un manifest SHA-256 privat sobre 46 fitxers,
per la qual cosa un canvi de ruta/contingut parcial bloqueja la sessió.
No s'ha vist el manifest privat real.

## Abast actual
Crear estructura Git `intranet/public`, stage de CSS/JS sense
desplaçar els originals, regla Apache candidata, mapa temàtic per
`ID_FUNCIO`, prova unitaria, procediment i riscos. Cap deploy.
La separació del runtime PHP/manifest, els endpoints AJAX i els fitxers
estàtics server-only queden pendents de cutover verificat.

## Alternatives i riscos
Rebutjada còpia íntegra del ZIP en bloc a Git (privadesa i seguretat),
i rehash unilateral dels fitxers (trenca pinning). No fer peticions HTTP
al server, mutacions de BD ni activacions fiscals d'aquesta tasca.

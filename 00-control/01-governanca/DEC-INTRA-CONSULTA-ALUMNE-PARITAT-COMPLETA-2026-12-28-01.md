# DEC-INTRA-CONSULTA-ALUMNE-PARITAT-COMPLETA-2026-12-28-01

**Data:** 28/12/2026. **Aprovació:** Meriem, petició explícita de revisar tota Consulta alumne contra la maqueta, llistat i modals, i integrar a main en mode transitori sense activar flags. Implementació de presentació; acceptació visual DEV encara pendent.

## Fonts i abast

Maquetes pròpies recuperades de la conversa [Consulta alumne](https://chatgpt.com/c/6b2de84e-0af8-83eb-b227-f0c9981d7f41): Consulta-alumne-DEV-v3, Info-alumne-dev-v3, Baixa-de-curs-v4 i Consulta-alumne-Pagador-v2. Comparació amb el codi vigent de main i les captures aportades per Meriem. Complementa DEC-INTRA-CONSULTA-ALUMNE-PARITAT-MAQUETA-2026-12-28-01; no supera la decisió específica DEC-INTRA-CONSULTA-V12-CERCA-2026-12-25-01 ni el shell comú.

- Cerca normal/avançada: densitat de la maqueta; mantenim capçalera corporativa acordada, telèfon bàsic, nom avançat, filtres reals i shell comú.
- Fitxa personal: jerarquia i tipografia compactes, icona d'edició delineada, desplegables alineats i etiqueta Última matrícula.
- Inscripcions: capçaleres centrades amb les primeres columnes; sis posicions fixes d'accions mini amb paleta semàntica; els controls no autoritzats no es creen ni es reactiven. Correcció d'un bloc CSS mòbil que englobava per error els indicadors de pagament i les regles d'alineació també necessàries a escriptori. La resta de regles i imports de la decisió anterior es mantenen.
- Observacions generals: compositor inline directament en l'històric verificat amb permís d'edició; cancel·lació només quan hi ha esborrany. Mateix POST, límit, ACL i protecció contra doble desament/resultat incert. Autoria/data i opció d'ocultar es mantenen.
- Modals: capçalera blau petroli i tancament quadrat blanc compartits; context amb alumne i matrícula seleccionada quan la fila existeix; estils de contingut i botons coherents a Consulta informació (quatre pestanyes), Baixa V4, Pagador V2, tipus d'inscripció, Gestió de diners, Factures, Canvi de curs i Certificat. Canvi de curs conserva la seva amplada especialitzada; el visor de certificat conserva formats, selecció, PDF, dimensions i controls originals. Les maquetes de Canvi, Factures i Certificat són esquelets de navegació, no contractes funcionals: no se substitueixen els circuits reals per demostracions.
- Altres inscripcions a Gestió de diners: primer els imports disponibles verificats, amb quantitat; altres consultes dins un desplegable neutral. Si no consta un positiu disponible no es representa com a saldo zero. La relectura pot retirar la quantitat i reubicar el mateix botó sense perdre el seu handler/focus. Traspàs subjecte al circuit de validació existent. No s'infereix titularitat, crèdit, deute ni elegibilitat.
- A pantalles estretes es conserva el desplaçament horitzontal del llistat, la integritat de les columnes i la disposició responsive dels modals. No es copia cap persona, import de prova, URL Moodle fictícia, selector de simulació o escenari de les maquetes.

## Alternativa descartada

Copiar literalment HTML/JS simulat o ocultar controls de seguretat i avisos reals per reduir soroll. La paritat és visual i de navegació; prevalen les dades reals, permisos, avisos operatius i circuits existents. Les diferències funcionals deliberades s'expliciten a dalt.

## Evidència i operació

Codi: intranet/public/js/alumnes-mostrar-alumne.js, intranet/public/css/alumnes-mostrar-alumne.css, intranet/app/pages/alumnes-mostrar-alumne.php (cache bust conjunta), tests de consulta i visor. 30 proves Node PASS (inclosa suite certificat 92 contractes interns), node --check i lint PHP WASM PASS. No execució de navegador: binari Chromium absent; no MySQL, HTTP DEV ni FTP. No s'han alterat DDL, dades, permisos, lògica econòmica, flags ni mode transitori. Acceptació amb captures DEV i els fluxos reals de cada modal pendent. Promoure conjuntament els tres fitxers de runtime indicats; els tests i aquesta decisió no són fitxers d'FTP.

**SUPERADA PARCIALMENT PER [DEC-INTRA-CONSULTA-CERTIFICATS-VISOR-2026-12-28-01](DEC-INTRA-CONSULTA-CERTIFICATS-VISOR-2026-12-28-01.md) (28/12/2026):** exclusivament la capçalera i creu del modal Certificat adopten #486aa9 i creu blanca sense requadre, per petició expressa de Meriem; formats centrats i escala independent. La resta de modals, shell, regles i controls de la decisió es mantenen.

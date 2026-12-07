# DEC-UC017-PDF-REGAL-EXTRACCIO-2026-11-28-01 — Extreure el generador PDF de RegalCurs.php

**Data:** 2026-11-28. **ACORDADA** per a desenvolupament en branca: petició expressa de la responsable «Extreure el generador PDF de RegalCurs.php».

Separar el renderitzador de targeta comercial (HTML/CSS i Dompdf) de la reserva WEB. Alternativa descartada: copiar la classe sencera o mantenir una segona plantilla. Font canònica `web/app/GiftCardPdfGenerator.php`; el mirall privat PAY és còpia idèntica amb manifest i inventari de release. El generador retorna HTML o bytes PDF, sense BD, SMTP, reserva, cobrament o escriptura de fitxer. Paràmetres de text sense escapar; escapament únic intern; base WEB d'entorn confiable. Mantenir A4 horitzontal, dissenys, URL d'imatges, títol per hores/curs i nom/ruta legacy. El càlcul de mida del títol es comparteix amb la previsualització; cadena buida retorna classe buida.

No canvia la regla UC017: només la reserva nova amb cutover desactivat pre-genera la targeta pública legacy. El camí SIF no pot publicar la credencial abans de cobrar. El consumidor futur postcobrament, custòdia privada, autorització de descàrrega i SMTP queden fora d'aquest refactor. Cap regla fiscal nova; PDF comercial diferent de factura fiscal. DEC-UC017-UC018-REPRESA-2026-11-23-01 es conserva.

**Evidència:** comparació dels fragments de CSS/HTML amb la font original, control d'inventari i hashes. Prova sense BD `php web/tests/gift_card_pdf_generator_no_db.php` preparada; PDF real/Dompdf, fonts, assets, prova visual i DEV/FTP pendents. DOCUMENTAT / IMPLEMENTAT EN BRANCA; no desplegat, merge no autoritzat. Seguiment #1916.

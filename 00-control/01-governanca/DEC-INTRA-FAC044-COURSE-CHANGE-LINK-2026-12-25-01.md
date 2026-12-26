# DEC-INTRA-FAC044-COURSE-CHANGE-LINK-2026-12-25-01

## Decisió

Gestió de devolucions mostra «Tramitar canvi de curs» en un expedient individual amb CHANGE_PENDING, opció explícita, reserva íntegra i retorn anterior conciliat si n'hi ha. Conserva el modal d'expedient obert després de marcar el canvi pendent. L'accés obre Consulta alumne i el modal habitual de la matrícula exacta; no és un nou comandament econòmic.

La navegació utilitza un fragment amb UUID, matrícula i document. El servidor comprova l'ACL de Consulta alumne, l'edició, l'ACL FAC044, la decisió, la matrícula, la reserva i l'opció vigents en cada lectura contextual. No es confia en imports, tipus de canvi o observacions de la URL. El modal mostra l'expedient, reserva, opció i darrera decisió; ofereix tornar a l'expedient. La reserva no és saldo disponible. En navegar no hi ha escriptures ni es modifica l'estat.

## Límits

Es conserva el contracte del main: CHANGE_PENDING només per Anul·lació de curs, no s'amplia a Baixa ordinària. El circuit #2007 per una matrícula X encara és de comparació orientativa; l'oferta del 25% es mostra com a acord, no s'aplica al càlcul orientatiu. La confirmació exigeix el propietari econòmic i el lliurament bloquejat de la reserva; no s'activa ni es relaxa cap protecció. Cap flag, migració o desplegament.

## Validació

Node: sintaxi dels tres JS, refund-inbox-v53-change-option-no-dom.cjs, refund-course-change-link-no-dom.cjs, consulta-alumne-v3.cjs PASS. Tests PHP de projecció actualitzats però no executats (PHP absent). DOM complet i QA HTTP/BD reals pendents. Provar expedient individual, opció 0/25, canvi de decisió o expedient tancat, permisos, retorn parcial conciliat, recàrrega i navegació a una altra matrícula; verificar que la reserva i les factures no canvien.

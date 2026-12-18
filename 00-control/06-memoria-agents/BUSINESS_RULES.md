# Regles econòmiques i fiscals
- Cada pagament confirmat genera factura nova si no existeix factura prèvia; si existeix, assignar-hi cobrament. Fraccions anteriors no bloquegen següents; permetre fraccionament amb curs iniciat.
- Exempció art. 20.Uno.9 LIVA indicada; anticipada abans d'inici, ordinària després (decisió de projecte a contrastar normativament).
- PACK/GRUP: 1 CHARGE per rebut, N assignacions, factura pel descobert; multireceptor pendent en snapshot octubre.
- ID_PAG únic per inscripció, compartit PACK/GRUP, reserva amb lock, necessari SMTP inicial. Corregir max(idpag)+1 a Intranet.php i equivalents.
- Dades fiscals mínimes: DNI, nom fiscal, adreça, població, província, país (Espanya per defecte).
- Descomptes tipus 0 REGAL (pausat), 1 Alumne, 2 Carnet Jove, 3 Jornada, 4 Afiliat USOC, 5 Discapacitat, 6 Família nombrosa, 7 Monoparental, 8 Violència de gènere, 11–99 Promocions; acum i percentatge.
- Docent novell UC-111/116/117: saldo promocional parcial, caducitat, concessió única, preferit postpagament.
- USOC afiliat descompte ordinari; curs finançat: alumne 10€, entitat resta, validació secretaria; model ENTITY_FINANCING i assignacions SIF a revisar.
- Casos prioritaris: canvi curs, baixes, despeses gestió, factura prèvia, fraccionat, duplicat Redsys, reintents DS_ORDER, transferència multif factura, empresa/responsable paga, descompte posterior, promocions, pack dues línies, grup, morositat, pendent superació curs, PDF/QR, errors AEAT/PDF, operacions informatives.


# Reconciliació de la PR #1954 amb main — 21/12/2026

**Encàrrec explícit de Meriem:** reconciliar la #1954 amb el main actual i continuar la implementació en mode transitori. No implica aprovació fiscal ni activació de Passar pagaments, de Factura abans de pagar, flags, AEAT, SMTP o desplegament.

- Main de referència: `5f778a38d5c65d3c91083eb7c7ab9a515e831b9d`.
- Cap de la #1954 abans de la reconciliació: `4072291908e92182f1cbaef6b674aa405d54a104`.
- Ancestre comú: `e0661eba2bfef8b84e77edb0cc04094f9c8f807c`. 126 commits propis, 1.589 commits de main no incorporats.
- 63 paths de la PR contrastats amb les tres versions. Els 11 fitxers modificats per ambdues branques s'han resolt per fusió de tres vies. No s'ha copiat una instantània antiga de main ni s'han alterat altres apartats.

## Resolució
- Intranet: preservar els portals de recompte d'alumnes, Duplicats, Curs superat/no superat i Informes Educació, permisos, rutes i mode d'entorn actuals. Paràmetres nomenats per a les dues pantalles que abans col·lidien posicionalment. Assets de factura manual amb hash de cache.
- PAY: preservar tots els elements del manifest vigent i els scopes REGAL i rebut de pagament; afegir els dos templates de factura manual només al worker específic amb els seus gates. Incloure el read model del cobrament existent al manifest. No es modifica l'autoritat de PaymentService ni es crea un escriptor alternatiu.
- Registre de decisions: conservar les entrades de main i les de #1954, inclosa DEC-INTRA-FACTURA-MANUAL-2026-12-21-02.

## Evidència
- PASS: `node --check` dels dos JS i `node intranet/tests/manual-invoice-mail-workspace.test.cjs` contra la combinació de fitxers, amb les quatre dependències no modificades recuperades del main de referència.
- PASS: JSON del manifest, tots els elements originals de `sifFiles`, `webFiles`, `webRuntimeFiles` conservats i sense duplicats; cap marcador de conflicte.
- No s'ha executat PHP/MySQL/HTTP: runtime PHP no disponible. Revisió PHP i proves E2E obligatòries abans d'activar. La reconciliació és en branca, no merge a main ni deploy.
- Continuen desactivats els flags de la plantilla privada; UC002 i UC004 mantenen els 503. La maqueta V9 és una simulació, no evidència de flux real.

## Continuació funcional
Ordenar el treball sobre el main reconciliat: editor de línies/DETALL i descomptes, selector de destinatari abans d'emetre, contracte de PDF, cerca d'operació i recepció autoritativa del cobrament (inclòs TPV), imputació a factura prèvia, circuits vinculats i rectificatius, idempotència i recuperació. Els rebuts no conciliats no són diners disponibles; no es dedueix disponibilitat per diferència ni es generen saldos en transitori. La qualificació fiscal d'operacions excepcionals continua pendent de validació fiscal.

## Increment posterior: línies de factura independent

- Línies numerades, conceptes i descomptes diferenciats, detall multilínia desplegable. La línia de descompte té import introduït positiu i total fiscal negatiu; es conserva el total brut i el descompte en camps separats.
- Validació tant a INTRANET com al constructor canònic SIF; descompte independent només contra base de formació exempta E1, sense inferir la imputació de descomptes subjectes a IVA ni alterar els emissors CURS/PACK/GRUP. Es bloqueja descompte igual o superior a la base elegible.
- PDF canònic de factura independent: concepte i detall separats al model, presents en la mateixa cel·la amb salts de línia escapats. No es reescriu cap PDF ja custodiat.
- Regressions Node de contracte i sintaxi executades correctament. Regessions PHP de càlcul, validació i multilínia afegides però no executades (PHP CLI no disponible en l'entorn).
- Encara no completats: origen acadèmic canònic, conciliació de pagaments existents/parcials i TPV, destinatari previ i previsualització de correu, rectificatives i recuperació integral. No es modifica l'activació ni el desplegament.

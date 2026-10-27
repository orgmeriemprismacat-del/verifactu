> **SUPERADA PARCIALMENT PER [2026-10-27-reconciliacio-main159-owner880.md](2026-10-27-reconciliacio-main159-owner880.md)** la composició vigent i l'atribució de proves al main actual. Es conserva aquest tall com a història; no acredita main159 ni desplegament.

# UC005-OPDATE-05 — data de l’operació original, front #880

Main revisat cf062bcf0260d551f0c0f2d6dfd4471adfbc718c; #880 base a565d4e3c4a6a158896f66ce94ed458f298d2b63. AGENTS/registre/protocol i contracte negoci→mapper del 10/10 preservats. La matriu de tipus ja exigia verificar la data efectiva original al registre final; no s’aprova una regla fiscal nova.

El builder canònic no traspassava operation_date. Ara usa FechaOperacion immutable, o data d’expedició original si s’omet al registre; contrasta DATA_OPERACIO si existeix. Data invàlida/null explícit → 422, drift → 409. Sense snapshot, només el camí sintètic CLI ja restringit conserva data emmagatzemada/expedició original. El client no substitueix la font amb operation_date. No s’edita l’original ni codi-drive ni es crea un segon builder.

Prova pura nova **8 PASS**, contraprova amb blob anterior fallida. Confirm de serveis real al front #1322, amb SQL en memòria: tipus/mode/data comprovats al registre natiu, inclòs mixt. Diners111/identitat30 PASS. Workflow offline ampliat; cap PASS de CI pressupostat. Dossier general i manifests a #1322; consumidor #1333 i aprovació #1296 romanen separats.

**SUPERADA PARCIALMENT** la manca de data al builder del tall anterior. Previews nous necessaris; replays de R antigues amb payload divergent requereixen reconciliació, mai canviar referència per reemetre ni backfill fiscal. IMPLEMENTAT/PROVAT LOCALMENT en candidata, no main/hosting/AEAT/MySQL. No merge, deploy, FTP, migració ni flags.

# REGALA / BESCANVIA / CURS — suggeriments de població accessibles
28/11/2026 · continuació #2065. Base 77d44f9457103250cc6c75d783637681ee208902. UC-017/018 i CURS.

## Implementació candidata
- Un únic component dins del JS postal; mateix endpoint GET i URL de cada canal. Només catàleg ES amb CP de cinc dígits. Entrada manual sempre disponible. No es canvien país documental, fiscal, DDL, dades, endpoint ni validació servidor.
- Combobox editable amb listbox, filtratge local insensible a accents, fletxes, Enter explícit, Escape i Tab sense selecció; focus a l'input i estat anunciat. El valor només canvia per selecció explícita; errors de catàleg no bloquegen el camp manual.
- Respostes tardanes descartades per generació, identitat DOM, CP/país i guarda de vista de BESCANVIA; abort quan s'edita el CP o canvia país. Els resultats no reobren llista fora del camp o després de descartar-la.
- Text de poblacions extret de la resposta sense inserir-ne el HTML al DOM actiu; IDs locals únics. Miralls privats PAY, manifest i configuració de paquet actualitzats.

## QA pendent (no executar en aquest front)
- [ ] ES 08912 i CP amb diverses poblacions: obrir amb teclat, fletxes i Enter; Escape/Tab sense canviar valor.
- [ ] Entrada manual, accents, zero suggeriments, error HTTP i HTML inesperat; sense impedir enviar una població vàlida.
- [ ] Canvi ràpid CP A→B→A, país ES→FR→ES, abandonar camp o formulari abans de resposta; cap llista antiga ni dades sobreescrites.
- [ ] Tornar a formulari amb dades recuperades, canviar curs/regal, repetir consulta; comprovar que una selecció actualitza validació.
- [ ] Mòbil/tàctil, focus visible, lector de pantalla, paritat WEB/PAY i verificació de paquet.
- [ ] Executar `node web/tests/population_accessibility_no_db.cjs` i regressions postals i formularis.

DOCUMENTAT: sí. IMPLEMENTAT: candidata. PROVAT: no (runners/CI/navegador ajornats). VERIFICAT: revisió estàtica del canvi i manifest. DESPLEGAT: no. No certificació WCAG. UC087 continua en front independent #2077; no incorporar-lo aquí.

# DEC-INTRA-FAC036-DEMO-UX-2026-12-28-01 — revisió final de l'assistent

**Data:** 28/12/2026. **Origen:** sol·licitud de Meriem de completar els casos
imprescindibles i respectar el disseny acordat abans de la demostració del
29/12. Complementa [DEC-INTRA-FAC036-DEMO-2026-12-29-01](DEC-INTRA-FAC036-DEMO-2026-12-29-01.md)
i conserva el shell compartit i totes les autoritzacions prèvies.

## Implementació

- Compra seleccionada: capçalera compacta amb titular, etiqueta de tipus,
  IDPAG i retorn a la cerca a la part superior. Modal d'informació i detall
  dels membres existents; no duplicar els imports d'una inscripció individual.
- Imports projectats: cap valor absent o mal format es mostra com a zero.
  El pendent positiu destaca i el saldo zero es marca com a liquidat
  quant a la projecció WEB, no com a cobertura fiscal acreditada.
- Modalitats de cobrament: factura pendent per defecte només si la compra
  està íntegrament pendent amb imports coneguts i cap referència antiga
  ni factura anterior pendent; si hi ha factura anterior, proposar transferència
  sobre l'original; si la compra consta cobrada o és una cerca històrica,
  prioritzar consultar el rebut existent. Una transferència amb pendent
  desconegut o zero deixa l'import buit. Les opcions continuen sent
  propostes, no autoritzacions de moviment.
- Independent: distingir emetre sense moviment, registrar transferència, TPV
  efectuat, pagament segur i consulta. La confirmació de servei prestat i
  la data van després de la decisió de cobrament. Conservar les verificacions
  del servidor i mostrar opcions en dues columnes (una en mòbil).
- No anunciar el checkout nou de compra compartida com si fos una invitació
  individual: ocultar aquesta modalitat si no hi ha una factura pendent
  identificada i no és CURS. Els cobraments PACK/GRUP acreditats, les
  factures pendents i el circuit de cobrament propi es mantenen. Per a
  factures existents no es crea una segona factura.
- Factures relacionades: etiquetes textuals i de color d'emissió i cobrament
  en català; estats desconeguts es marquen per verificar.
- Recuperació: resum visible de disponibilitat incompleta amb detalls
  desplegables de cada diagnòstic i referències; no ocultar comandes pendents
  ni considerar una consulta fallida com a absència de moviments.

Alternativa descartada: relaxar els guards o activar flags per fer que les
opcions semblin disponibles. El SIF segueix sent l'autoritat de les propostes,
documents, correu, registres, cobrament i recuperació. No hi ha canvis del
nucli fiscal, plantilles ni de configuració; cap DDL ni dades noves. No es
declara validació fiscal, visual ni operativa física.

## Desplegament i evidència

La PR modifica només JS, CSS i la pàgina PHP de FAC-036, regressions Node i
documentació. Cal publicar aquests tres fitxers juntament amb el release
coherent de PAY/INTRA de la guia [FAC036-DEMO-ESSENCIAL-2026-12-29](../../documentacio/07-operacio-i-desplegaments/FAC036-DEMO-ESSENCIAL-2026-12-29.md).
29/29 programes de prova Node (inclosos els nous casos de selecció, imports,
estats i text independent) i lint PHP WASM de la pàgina PASS. S'ha intentat
obrir Chromium per una prova visual local però manca el binari executable;
no s'ha fet la comprovació visual, HTTP, MySQL, Redsys, AEAT o SMTP de DEV.
Cap factura ni cobrament executats. La guia anterior continua definint
els casos ajornats i els requisits de configuració.

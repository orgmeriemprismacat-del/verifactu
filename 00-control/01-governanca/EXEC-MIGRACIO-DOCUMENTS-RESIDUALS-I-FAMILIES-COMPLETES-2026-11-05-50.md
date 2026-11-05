# Lot documental residual i preservació de famílies completes

**ID:** EXEC-MIGRACIO-2026-11-05-50.  
**Estat de decisió:** ACORDADA per l'encàrrec de completar la preparació, amb les
decisions funcionals UC011 expressament aprovades el 05/11/2026.  
**Lliurament:** contracte tècnic documentat; implementació i resultats d'execució
s'acrediten separadament. Cap aplicació DEV, hosting, desplegament o fusió.

## Origen i abast

La responsable exigeix resoldre els 39 documents abans de tancar la preparació,
preservar els identificadors i les relacions acreditades, reutilitzar els
migradors existents i preparar una execució idempotent sobre dades preexistents.
El 05/11/2026 ha aprovat el tractament documental de les vuit factures amb
emissió anterior al cobrament, les classificacions R expressament consultades,
els vincles originals aclarits i la conservació dels documents duplicats amb
una sola anul·lació efectiva.

Les decisions funcionals, els seus límits i les cites d'aprovació són a:

- [Arxiu documental finit de vuit factures](DEC-UC011-HISTORICAL-BEFOREPAYMENT-ARCHIVE8-2026-11-05-01.md).
- [Classificació de rectificatives històriques](DEC-UC011-HISTORICAL-R-CLASSIFICATION-2026-11-05-02.md).
- [Addenda de classificació](DEC-UC011-HISTORICAL-R-CLASSIFICATION-ADDENDUM-2026-11-05-03.md).

Aquest contracte regula la projecció documental WEB/SIF del lot resultant.
No modifica ni amplia les decisions fiscals. Les marques de duplicitat i les
correccions de vinculació són procediments additius diferenciats, amb la seva
autoritat, proves i artefactes privats.

## Partició i procediment

1. Els 39 documents tenen entrades independents i disjuntes de les 335 ja
   preparades: 26 per la ruta ordinària UC011, vuit pel permís documental finit
   i cinc amb el procediment addicional de duplicitat. La pertinença es comprova
   amb el manifest privat revisat; els números i les dades individuals no es
   publiquen al repositori.
2. El contrast dels grups explícits de la font amb la còpia WEB acredita 33
   candidats a projecció documental, en 28 grups. Les sis factures sense
   inscripció vinculada conserven la seva identitat documental a GESTIO/SIF i
   l'ajornament de vinculació ja acordat. No se'ls inventa cap inscripció,
   IDPAG, titular, cobertura o pagament.
3. El grup de factura antic no és l'IDPAG. La projecció conserva els dos camps
   segons les seves fonts i no dedueix assignacions financeres d'una coincidència
   de grup, import, destinatari o nom.
4. S'empren `WebInvoiceHistoricalPlanPreparation`,
   `WebSifInvoiceBridgePlanner`, `WebSifInvoiceBridgeReadService`,
   `WebInvoiceRelationOutbox`, `WebInvoiceRelationWriter` i el seu journal
   existent. No s'introdueix un segon escriptor WEB ni un importador SIF.
5. El lot nou té una política finita pròpia amb quantitat i digests fixats de
   font, material, context, arxiu privat i preservació. No s'afegeix cap document
   al permís de coexistència de 65 ni es reutilitza la identitat d'un lot antic.

## Famílies amb diversos documents nous

Una família pot contenir diversos documents del mateix lot, incloses
rectificatives de la mateixa original. Abans d'excloure aquests documents de la
comparació amb el conjunt preexistent, el lector comprova per a **tots** els
documents del lot les claims d'origen úniques, capçaleres, línies, relacions,
material d'idempotència i arestes de rectificació acreditades. Un UUID indicat
pel sol·licitant no és una prova d'origen.

Només després es comparen totes les files antigues, les relacions de grup SIF,
les arestes antigues i totes les files WEB amb la fotografia revisada. Els
documents nous validats són l'única exclusió admesa. Una fila addicional,
absent o divergent fora d'aquest conjunt atura el procés en revisió; cap
comprovació sobreescriu ni elimina dades.

Per a una factura ordinària d'un grup que la font acredita sense documents
SIF previs, s'admet una família prèvia buida només amb prova explícita de buidor
de les relacions SIF del grup i absència d'arestes entrants alienes al lot. Les
claims i el material de tots els documents nous continuen sent obligatoris.
Aquesta possibilitat queda limitada a la política finita nova; les polítiques
anteriors mantenen les seves comprovacions.

Les marques de duplicitat i la vinculació efectiva corregida no canvien els
imports, números, capçaleres, hashes ni arestes originals conservades. Les
comprovacions de preservació continuen contrastant el graf físic antic; els
lectors històrics mostren també la interpretació efectiva aprovada.

## Proteccions i coordinació

- No genera ni executa cobraments, devolucions, drets financers, PDFs nous,
  registres AEAT o hashes fiscals, ni avança comptadors o cadena fiscal.
- No modifica el ledger de migracions ni els seeds. L'estructura segueix les
  migracions canòniques i els guards del MigrationRunner existent.
- Preflight i dry-run precedeixen qualsevol escriptura controlada posterior;
  el journal, la represa i el postflight han de distingir preparat, importat i
  projectat. La idempotència preserva cada document i detecta continguts diferents.
- Les proves locals empren esquemes descartables amb noms de laboratori i
  processos propis sense xarxa. Aquest contracte no autoritza SQL sobre les
  bases reals ni cap activació fiscal.
- Els dumps, les entrades revisades, els detalls personals i els deltes es
  conserven fora de Git. El repositori publica codi, contractes i evidència
  agregada verificable.

L'alternativa de copiar files sense preservar la família, reutilitzar un lot
antic o inventar una vinculació per a les sis factures ajornades queda
descartada: impediria acreditar la compatibilitat amb les dades preexistents.

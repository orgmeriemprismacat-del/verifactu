# EXEC-MIGRACIO-POSTFLIGHT-FK-I-GUARDS-2026-10-29-11

**Estat de l'encàrrec:** ACORDAT per la responsable el 29/10/2026.
**Font:** «no funciona el descargar. ontinua», després del lliurament `c3e6f4981`.
Continua el desenvolupament i les proves locals de #1410. No aprova SQL a les
BD reals, efectes SIF prohibits, activació, desplegament o merge.

## Correccions i composició autoritzades dins l'encàrrec

1. Lliurar el dossier privat amb una via de descàrrega verificable. La carpeta
   Drive indicada prèviament per la responsable s'ha identificat amb el compte
   correcte i permisos només del seu propietari. Es pot lliurar-hi una còpia,
   sense ampliar permisos ni publicar el dossier o l'enllaç a GitHub. La publicació
   de codi continua separada de les dades personals.
2. Completar el postflight físic de FK reutilitzant el SQL SELECT-only existent
   i el tokenizer existent. Vincular resultats a esquema/UUID, SHA del generador,
   inventari visible abans/després i consistència declarada. La cobertura de
   tot l'esquema i la visibilitat efectiva no s'autocertifiquen. Faltes, duplicats,
   truncacions, FK fora d'esquema o deriva continuen UNKNOWN/REVIEW. Cap nou
   parser, writer, registre de migracions o GO global; les proves només a lab.
3. Reforçar `SifUnregisteredDashboardSchemaGuard`, que comparava només noms de
   columnes i una part d'índexs/FK. Verificar les metadades físiques canòniques i
   rebutjar tipus/defaults/nullable/índexs/FK/triggers desconeguts abans de cap
   possible registre canònic. Conservar els estats inicials admesos: zero taules
   o les cinc completes sense CHECK; no adoptar ni corregir objectes. El default
   de col·lació heretat de taula no s'inventa com a requisit; les columnes sí
   es contrasten amb les definicions acreditades. No editar SQL originals/ledger.
4. Revisar la ref propietària UC011126b54e3 i preparar els dos CSV tècnics que
   consumeix el seu builder R existent. Reutilitzar material i CSV ja generats,
   preservant duplicats i referències sense parella, sense inferir originals,
   mode/reason, elegibilitat o drets per IDPAG/grup. Un descriptor pinat de la
   comanda propietària no és execució/importació. No duplicar el classificador
   R, builder fiscal, writer o política UC011; mantenir perfils previs i gates.

## Alternatives i pendents

Es descarta crear un altre executor de prefix SIF: el primer fitxer pendent ja
té un efecte prohibit i el prefix autoritzat és zero. Separar seeds no resol
DROP, DML, ordre o recuperació. Els efectes complets i la seva aplicació futura
continuen PENDENTS dels propietaris i de decisió expressa quan pertoqui.

Les 976 divergències del dossier no s'aproven per aquesta continuació. Cap JSON
d'acceptació manual, UPDATE corrector, factura/cobrament/AEAT/hash fiscal nou,
DROP/TRUNCATE, ledger manual o reconstrucció d'història sense proves.

Traça: #1410, acords08–10, procediment consolidat i evidències locals. La decisió
és de continuació de l'encàrrec; no certifica el desenvolupament global complet,
integració a main, estat actual del hosting o desplegament.

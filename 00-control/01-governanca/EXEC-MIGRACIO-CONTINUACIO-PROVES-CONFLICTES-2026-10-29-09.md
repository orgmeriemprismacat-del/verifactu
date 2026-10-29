# EXEC-MIGRACIO-CONTINUACIO-PROVES-CONFLICTES-2026-10-29-09

**Estat de l'encàrrec:** ACORDAT per la responsable el29/10/2026.
**Font verificable:** «continua», en resposta al lliurament de la consolidació
`5c8253848`, que deixava explícits el contracte de conflictes i l'execució SIF pendents.
Autoritza continuar el desenvolupament i les proves locals de #1410, no executar
SQL a BD reals, activacions, desplegaments, DROP/TRUNCATE o merges.

## Continuació dins les regles vigents

La mateixa clau amb contingut diferent continua en revisió i no se sobreescriu.
Es prepara una prova tècnica de coincidència actual: reconstruir les files
originalment conflictives amb els comparadors i dumps pinats, contrastar el
recompte exacte amb l'índex immutable i comprovar les files del destí actual
amb el comparador tipat existent. Només una coincidència actual exacta pot
acreditar que aquell conflicte ja no existeix; no s'accepta un flag manual,
un recompte zero exportat o la modificació del manifest original.

La comprovació es repeteix a la connexió/esquema/UUID efectius abans del lot,
sota el mateix lock i transacció. La finalització WEB comprova també les
taules WEB copiables amb conflictes però sense lots nous. L'abast seleccionat,
els conflictes globals i les exclusions es publiquen separadament: no es
transforma una conclusió limitada a WEB en GO global o dret fiscal/comercial.

**PENDENT DE DECISIÓ**, sense implementar acceptació: triar destí com a autoritat
quan persisteix una divergència, aplicar correccions de negoci o admetre
excepcions històriques. Aquest encàrrec no aprova cap d'aquelles files.

SIF continua en planificació: completar la matriu d'efectes/dependències,
precondicions i recuperació per fitxer reutilitzant inventaris i fonts. No
autoritzar l'execució dels efectes prohibits ni editar SQL canònics/ledger.
Els propietaris UC010/UC011 han de delimitar-los abans d'una ruta executiva.

## Alternatives i traça

Es descarten descomptar comptadors del manifest, confiar en JSON de resolució
manual, crear un writer de correcció, saltar el primer pendent SIF o registrar
DDL parcial com a migració completa. No se substitueixen propietaris,
generadors, parser SQL, autoritzadors o regles funcionals/fiscals.

Amplia la implementació tècnica de l'acord08; **SUPERADA PARCIALMENT** la manca
de mecanisme per comprovar conflictes antics quan el destí actual ja coincideix.
La resolució material efectiva i la migració global continuen sense acreditar.
Traça: #1410, procediment consolidat i evidències locals d'aquesta continuació.
DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT AL HOSTING / DESPLEGAT són estats
independents. Cap autorització fiscal nova.

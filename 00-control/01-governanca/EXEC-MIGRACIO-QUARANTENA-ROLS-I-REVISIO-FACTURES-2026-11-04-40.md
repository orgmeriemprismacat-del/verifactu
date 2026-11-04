# EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40

**Data:** 04/11/2026. **Responsable:** responsable del projecte, resposta
expressa al lliurament C39 / PR #1410, commit `b1f26f6`.
**Estat:** ACORDADA la preparació INTRA amb quarantena, inclosa la semàntica
READ de navegació aclarida posteriorment, i la revisió de factures.
La qualificació material/fiscal dels casos de factura no queda aprovada.

## Confirmació i canvi d'abast

Fonts literals de la responsable:

1. «Preparar permisos dels rols coneguts i deixar en quarantena les
   referències als rols absents 10/11/12/72. si».
2. Sobre «Interpretar funcionalitats.ROLS com READ amb identificadors
   exactes»: «a que et refereixes?». Després de l'explicació sobre accés de
   menú i identificadors1/10, aclareix: «pero es que les funcionalitats el que
   fan es que apareguin en el main i vagin a l'apartat en qüestio. Te sentit
   que tingui READ pero encara que tinguin WRITE no hi ha res que s'escrigui».
3. Sobre la proposta de copiar les 65 factures només a GESTIO:
   «no, no. revisem aquestes factures absents. si son factures correctes
   s'hauria d'implementar la migracio».
4. Davant la petició genèrica d'un altre suport, aclareix: «gestio es la base
   de dades original no? i te factures que son les factures i despres hem de
   migrar aquestes factures a gestio-dev i al sif-dev per tenir la migracio
   completa no?». Es confirma `gestio.factures` com a font original de les
   còpies i projeccions històriques, no com a document pendent de trobar
   en una segona base de dades.

**SUPERADA PARCIALMENT PER C40** la situació PENDENT del punt1 d'EXEC39:
la quarantena i preparació dels permisos coneguts estan aprovades. El punt2
va quedar inicialment pendent d'explicació; l'aclariment posterior confirma
la funció de navegació i l'ús de READ per representar-la. No s'interpreta
que WRITE sobre un enllaç executi cap escriptura ni es creen permisos nous
WRITE/APPROVE/ADMIN de funcionalitat.
**DESCARTADA** la proposta GESTIO-only del punt3 com a solució final;
**SUPERADA PER C40** la seva presentació com una simple còpia administrativa
pendent de confirmació. Cal revisar els casos i preparar la migració que
correspongui si són correctes, inclòs el handoff UC011 quan pertoqui.

## Permisos INTRA: una sola implementació, aprovació separada

Preparar amb el builder existent `scripts/migration/prepare_intra_rbac_backfill.py`
les relacions d'usuari/rol i els permisos d'apartat dels rols acreditats.
Conservar en revisió privada les referències als rols absents10/11/12/72,
amb literal i procedència originals. No inventar definicions, assignacions,
substitucions o equivalències; el rol textual0 continua sent vàlid.

El builder anterior exigia `--approve-function-read` per emetre qualsevol
domini SQL, fins i tot sense voler aprovar funcions. Afegir al mateix builder
una selecció explícita `--permission-scope user-and-apartat`; conservar
`all` per defecte i els seus gates previs. L'abast parcial no emet
`intra_role_permission`, ni requereix ni atribueix aprovació READ a les
funcions. Aquesta selecció continua sent útil per separar els dominis.
Amb l'aclariment posterior, també es pot preparar l'abast `all` amb el gate
existent `--approve-function-read`, conservant la parcialitat aprovada i el
mateix SHA revisat. Les associacions de funció s'emeten només com READ.
Analitzar totes les fonts i deixar explícit l'abast triat; cap segon
migrador, canvi d'autoritzador runtime o taula nova.

Mantenir `--partial-known-only`, confirmació expressa de parcialitat, SHA
canònic del snapshot revisat, guardes de font/destí, només files absents,
raw ACL intactes i SQL transaccional amb ROLLBACK per defecte. La preparació
amb originals abans de copiar no és un snapshot actual postcòpia: cal tornar
a exportar i revisar el destí real abans d'una aplicació posterior.
L'encàrrec no executa grants o SQL sobre INTRA real.

## READ aclarit: navegació i identificadors exactes

`funcionalitats.ROLS` s'utilitza al PHP legacy per seleccionar les fitxes de
funcionalitats visibles al menú d'inici. La proposta READ representaria
aquesta associació d'accés/visibilitat al model normalitzat. No converteix
les accions de la funcionalitat en consultes de només lectura: les facultats
d'edició d'apartats es controlen separadament amb `ROLS_EDITAR`.

El filtre legacy usa `ROLS LIKE '%rol%'`: un identificador1 pot coincidir
amb10/11. La proposta d'identificadors exactes elimina aquestes coincidències
parcials. L'aclariment de la responsable, com a resposta a aquesta proposta,
confirma preparar READ com a navegació segons els identificadors exactes,
sense ampliar permisos d'edició. Les taules
normalitzades de permisos de funció/apartat no substitueixen per si soles
l'autoritzador runtime legacy. No presentar una importació com un canvi
funcional ja integrat o validat al hosting.

## Factures: revisar i preparar el circuit correcte

Revisar exactament les65 absències administratives dels snapshots pinats:
identitat original, numeració, tipus, dates, dades fiscals, imports/precisió,
relacions SIF, originals i material, estat documentat i dependències de les
rectificatives. Distingir coherència tècnica del registre de qualificació
fiscal/material. Un camp NULL, falta de PDF, indicador de pagament o grup
compartit no permeten inventar emissió, cobrament, original o motiu d'una R.

Reutilitzar el material i els reconciliadors preparats, el classificador i
l'importador històric UC011 de #870; no incorporar factures al runner no
fiscal ni crear un writer fiscal paral·lel. Les factures correctes han de
tenir preparada la seva ruta de migració, sense reduir-la arbitràriament
a GESTIO. Els casos que requereixin informació o revisió material es lliuren
amb bloquejos concrets i el material necessari per resoldre'ls.

EXEC13 conserva la protecció de factures existents i la separació entre
comparador administratiu i importador propietari. C40 amplia la preparació
cap a la revisió i implementació condicional dels casos qualificats; no
autoritza sobrescriure factures històriques o executar imports. No marcar
evidence/reviewer/eligibility a true per convertir un absent en importable.
Les decisions fiscals i la validació externa pendents continuen **PENDENT
VALIDACIÓ FISCAL** on correspongui.

## Acreditació des de la font original i implementació preparatòria

L'aclariment posterior concreta la font autoritzada: les65 absències
administratives es preparen des dels24 camps originals de `gestio.factures`,
amb les mateixes claus i valors. La còpia administrativa no requalifica
fiscalment una factura i no ha d'esperar a inventar dades fiscals absents.
Les31 factures administratives preexistents divergents continuen protegides.

Preparar un perfil administratiu explícit al mateix motor de lots existent,
separat del format i exclusions no fiscals per defecte: només
`gestio_dev.factures`, les24 columnes i PK `id`, font i destí inicial pinats,
manifest amb SHA extern i reconstrucció exacta de les absències. Conservar
UUID/BD, preflight físic, motors/FK/UNIQUE/triggers, transacció, MDL/locks,
journal i represa. Una clau que apareix idèntica és no-op; si difereix,
REVIEW/rollback sense UPDATE. Gate i confirmació administratius específics;
cap connexió SIF ni barreja amb altres dominis o UPDATE. No obrir l'exclusió
genèrica de factures ni crear un runner paral·lel. L'excepció acotada C40
supera la prohibició de preparar la còpia absent d'EXEC13, mantenint íntegra
la seva protecció dels registres existents i del circuit fiscal.

Per a SIF, preparar candidats documentals amb el builder històric propietari
existent, sense fingir revisors humans del LegacyPayloadAdapter. La revisió
independent de les relacions és una revisió d'origen separada dels links;
no exigeix automàticament un segon sistema/PDF/llibre bancari. Acreditar
l'origen amb el registre original pinat i el renderer legacy revisat.
Concepte1→CONCEPTE, concepte2→DETALL TEXT i una sola línia/import conserven
el que imprimia l'original; no dividir imports o truncar textos per cabre
en una columna equivocada. Conservar el tractament fiscal declarat per
l'original, sense una certificació fiscal nova ni pagament inventat.

Els candidats canònics són preparació tècnica i no GO d'importació.
Qualsevol camp fiscal/relació que la font no determini es manté pendent
concretament, especialment tipus/mode/motiu de la rectificativa; no bloquejar
indiscriminadament totes les ordinàries per un flag genèric o per absència
`facts_rels`. El propietari UC011 conserva importador, preflights i els gates
reals d'execució; cap nou writer fiscal, cap actor/revisor humà fictici.

## Lliurament i límits

Versionar codi, decisions, instruccions i resultats agregats; conservar
snapshots, SQL amb dades, worklists i evidències personals fora de Git.
Respectar MigrationRunner, ledger, idempotència, represa i propietaris.
Proves amb fixtures i processament offline pinat, sense executar SQL sobre
web_dev, gestio_dev, intra_dev, sif_dev o producció. Cap DROP/TRUNCATE,
ledger manual, factura modificada/reemesa, cobrament, hash/registre fiscal,
AEAT, activació, desplegament o merge a main.

DOCUMENTAT, IMPLEMENTAT i PROVAT s'han d'acreditar separadament;
VERIFICAT AL HOSTING i DESPLEGAT no s'infereixen d'aquesta preparació.

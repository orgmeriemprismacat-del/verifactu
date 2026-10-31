# Tancament de la preparació de migracions — proves C31

S’ha completat la preparació tècnica dins l’abast autoritzat. No és una
migració aplicada, conciliació material resolta o autorització d’entorn DEV.

| Verificació executada | Resultat i límit |
| --- | --- |
| Reconstrucció WEB MySQL8.0.40 |35 operacions,34 anteriors preservades; nou registre buit de peticions |
| Mètodes reals MySQL WEB |14/14; dades sintètiques preexistents preservades, CREATE/no-op/revisió i DBA gate |
| Regressió pura |299/299,54 compilacions,57 fonts/44 contractes/22 helpers estables; inclou10 purs WEB i10 SQLite |
| SELECT-only GESTIO en MySQL | Cinc escenaris, set SELECT per escenari;13 actives, intranet retirada i staging opcionals |
| Fonts SIF |99/99,463 pins estables;148SQL i classificació86domini/4tècniques conservats |
| Mermaid | Quatre ERD validats amb el parser instal·lat |
| Preparació integral real | Exit0/401,946s;95 taules/903 camps,782 fitxers/56 directoris;3.075 candidates/60 lots/37 destins |
| Postflight amb snapshots aportats | Exit2 REVIEW vàlid/145,212s;40 fitxers/sis directoris |

Tots els SQL de laboratori s’han executat exclusivament en esquemes nous
`migration_lab_*`, en MySQL8.0.40 local sense xarxa/ports, rootfs de només
lectura i datadir temporal. El contenidor propi s’ha retirat després de
conservar la prova. Cap SQL, inclòs SELECT, sobre WEB/GESTIO/INTRA/SIF DEV
o producció. Cap DROP/TRUNCATE, grant, seed o circuit fiscal activat.

El contracte `create:subscriptors` reutilitza el literal CREATE pinat del
candidat revisat. No executa SET/PREPARE/EXECUTE ni genera peticions, dates
o consentiments històrics des de mailing. Es comproven el mestre existent,
revisió DBA, taula divergent, view, drift i represa sobre peticions existents.
La visibilitat global de triggers no es certifica a partir d’un zero observat.

GESTIO executa el SELECT canònic real amb substitució exclusiva del literal
d’esquema per un nom local de laboratori. L’adaptador SQLite separat prova
la classificació de metadades; no es presenta com a MySQL o hosting. No
exigeix ni rebutja el staging opcional, i no obliga a migrar intranet retirada.

Els dos assajos offline utilitzen els originals aprovats i destins històrics
aportats, sense connexió a BD. Els hashes identifiquen bytes, sense acreditar
frescor o servidor. S’han rehashat tots els782+40 productes i comprovat els
marcadors finals privats. El finalitzador WEB accepta el report de preparació
i rebutja el report de postflight com a autoritat d’execució.

La còpia compara497.727 files d’origen/494.652 destí:493.676 coincidències,
3.075 absències i976 divergències, sense només destí. La comparació dels24
camps administratius conserva65 absències/31 divergències; no escriu factures.
Els lots, vuit artefactes de dades UC011 i quatre CSV són byteidèntics aC30;
el report UC011 només canvia el SHA del runner additiu. Perfil126b/32pins
i contracte fonta44 conserven l’abast; cap consumidor propietari reexecutat.

INTRA conserva l’únic builder. La projecció privada de les1.896 files base
identifica nou camps ACL ambigus entre403; l’analitzador estricte els bloqueja.
No s’han generat grants. Les set taules RBAC del destí inicial són buides;
els zeros no acrediten permisos postcòpia. Les FK físiques continuen sense
recompte qualificat i les referències temporals sense instant no s’avaluen.

La preparació té disposició per a les95 fonts/903 camps,31 polítiques de destins
i20 regles entre serveis. Les revisions materials no són migradors absents.
Coverage SIF estructural/claims tècnics és de#1410; importació fiscal és de#870.
Els passos SIF superiors a14 segueixen LAB-ONLY. No s’han habilitat DEV,
activació, desplegament, merge, hashes fiscals, cobraments o factures noves.

Les sis suites PHP C28/541 comprovacions conserven únicament els16 inputs
intactes i el seu abast històric; no s’han reexecutat aC31. Es conserven els
assaigs previs i fallades de harness: un format de capçalera Markdown SIF
corregit abans de la passada99, i interpolació percent d’un harness SELECT
corregida sense alterar el SQL font. No s’han reetiquetat els rebuts.

Per espai s’han arxivat sense pèrdues només les sortides pròpies C29r2/C27r2
amb inventari, bytes, modes, SHA i CRC verificats; originals i C30r2 intactes.
El primer contenidor local es va retirar abans de les proves per capacitat;
les metadades i logs es conserven. Cap prova de laboratori s’atribueix a DEV.

[Procediment únic i matriu finita](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md) ·
[Resultat estructurat](migracions-4bd-2026-10-29/continuation-preparation-development-completion-c31.json).
Dumps, deltes, IDs, literals, paths privats i empremtes de dades fora de Git.

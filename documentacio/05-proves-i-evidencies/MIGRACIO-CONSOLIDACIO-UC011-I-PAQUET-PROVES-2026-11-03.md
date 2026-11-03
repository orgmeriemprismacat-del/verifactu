# Consolidació UC011 i paquet privat — evidència C35

**Abast:** preparació de la migració, sense aplicació real.
[EXEC35](../../00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-CONTRACTE-UC011-2026-11-03-35.md),
[procediment únic](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
i [agregat publicable](migracions-4bd-2026-10-29/continuation35-uc011-consolidation-proof.json).

## Què es consolida i què conserva el seu propietari

El paquet C34 era íntegre per al commit faf691b0, però la branca responsable
#1410 havia avançat fins a fcb701398. C35 incorpora amb els bytes exactes els
tres fitxers del productor, contracte i test de l'export d'història UC011,
sense substituir la resta de la continuació ni fusionar branques.

El contracte de nou fonts passa d'a44 a afcda232. Canvia el pin del publisher
que valida la privacitat dels objectes imbricats; les altres vuit fonts es
conserven. El perfil seleccionat d'importació de factures 126b/32 pins és
independent i no s'ha canviat. No es crea cap segon importador, reconstructor
o publicador. Els descriptors de transport continuen inerts, sense habilitar
la invocació propietària o la importació.

| Existent | Construït aquí | Justificació | Acció posterior |
| --- | --- | --- | --- |
| Productor i contracte dels cinc CSV UC011 de #1410 | Consolidació exacta dels tres fitxers de fcb701398 | El paquet anterior no contenia els pins de privacitat revisats | Fer servir el paquet regenerat i el seu commit, sense barrejar codi nou amb reports antics. |
| Suite propietària de #1440 | Execució nativa de 146 casos i comprovació de 13+9 pins | La integritat de codi no acreditava els 116 casos integrats encara pendents | Conservar les evidències del conjunt exacte; conciliació material i MySQL separats. |
| Preparador, verificadors i productors existents | Regeneració completa amb 57 pins de codi i 48 contractes | El productor i contracte han canviat; els reports no s'editen per adoptar-los | Verificar el paquet amb l'empremta externa revisada abans d'aplicar lots. |
| Notes i inspector SIF existents | Quatre referències exactes de registre i annex EXEC35; C34 com a fixture Git | Conservar la traçabilitat sense rebindar fitxers UC011 que no hi apareixen | Mateixos 148 SQL i rutes 86/4; prefix>14 només laboratori. |
| Transport privat i sidecar separat | ZIP comprovable, extracció real i ancoratge al codi revisat | Materialitzar un lliurament que es pugui verificar després de traslladar | Finalitzar el comprovant amb el commit real; dades i hashes de dades fora de Git. |

## Proves executades amb les fonts finals

| Comprovació | Resultat acreditat | Límit |
| --- | --- | --- |
| Passada consolidada Python | 427/427 PASS; zero errors, fallades o skips; 116 fonts compilades | Connexions i xarxa reals prohibides. |
| Fonts SIF | 131/131 PASS; 475 pins estables; perfil current90-c35 | Mateixos 148 SQL,90 classificacions i rutes 86/4; no és execució SQL. |
| Suite propietària PHP existent | 146/146 PASS en 3,062 s; PHP 8.4.24; 14 lint correctes | Checkout #1440 e46618f7, 13 pins de suite i 9 de contracte; fonts immutables. |
| Estàtic i workflow |PASS; 56 fonts Python; YAML parsejat i regressió del contracte inclosa | Cap resultat de GitHub Actions atribuït. |
| Paquet C34 amb codi C35 |Rebutjat amb exit2, report anterior intacte | El paquet anterior continua lligat al seu codi; no s'ha reetiquetat. |

La suite PHP ha executat 22+8+21+14+44+3+34 casos amb el runner propietari
existent. Inclou les regressions de privacitat imbricada i tanca els 116 casos
integrats pendents del dossier49 només per a aquesta composició sintètica.
S'han utilitzat fixtures i HMAC exclusivament sintètics, amb subprocessos del
reconstructor per als tests. No s'ha executat el reconstructor sobre dades
reals ni s'han utilitzat secrets reals, bases reals o cap circuit fiscal.
Els 427,131 i146 corresponen a passades amb àmbits diferents; no s'afegeixen
com si fossin un únic recompte de casos independents.

No s'ha executat una nova qualificació MySQL ni validació del hosting. Les
proves MySQL anteriors conserven els seus inputs i abast; els resultats sense
BD de C35 no els substitueixen.

## Preparació, postflight i compatibilitat dels artefactes

La CLI integral acaba amb exit0 en 463,055 s: 787 artefactes,
57 directoris i 60 lots per 3.075 absències candidates en 37 destinacions.
El postflight sobre els exports històrics aportats acaba amb exit2 de revisió
vàlida en 243,193 s: 40 artefactes i sis directoris.
Els 827 artefactes es rehashen independentment, amb 57 pins de codi i 48 de
contractes estables abans/després i coincidents amb el codi final.

Els lots i els quatre CSV d'identitat conserven els bytes C30. Dels nou
fitxers del handoff d'història UC011, els set fitxers de dades conserven els
bytes C34: cinc CSV, el JSONL de literals i el manifest de fonts.
Els dos fitxers de metadades actualitzen només la referència del propietari,
els seus nou pins i la procedència de codi comprovada. La comparació és de
contingut, no només de recomptes. La preparació offline no invoca el consumidor
UC011; l'execució PHP anterior és una qualificació sintètica separada.

## Verificació del paquet i transport privat

La CLI verify-package retorna exit0 a la ubicació original en
2,77 s i després de reanomenar el directori
al mateix filesystem en 2,679 s; es restaura
la ubicació. Cap execució crea fitxers o obre connexions.

El ZIP privat conté 788 fitxers i 58 directoris comptant el report i l'arrel,
amb rutes, bytes, permisos, CRC i SHA comprovats i l'origen conservat.
També s'ha extret realment tot el ZIP a TMPFS privat, amb tots els inodes nous
i modes 0700/0600. Sobre aquesta extracció, la CLI actual retorna exit0 en
2,433 s per als 787 artefactes/57 directoris,
amb l'empremta externa revisada. Font i extracció romanen intactes.
És un transport local real d'artefactes, sense transferència entre servidors
ni aplicació de dades.

Aquesta evidència acredita el build i el roundtrip; el sidecar definitiu
s'ancora separadament al commit real i als seus 105 pins de codi/contracte.
No s'afegeix a dins de l'arbre pristí. El ZIP, els dumps, les rutes privades,
les empremtes de dades i el contingut personal continuen fora de Git.

## Estat de les dades i límits conservats

La classificació cobreix 95 taules d'origen i 903 camps; el catàleg preveu 301
taules de destí, amb 131 rutes o polítiques de taula acreditades i 170 revisions
de població. Les 590 referències de codi continuen comprovades. Cobertura
d'esquema, integritat del paquet i dades correctes són comprovacions diferents.

Als exports aportats continuen 497.727 files d'origen, 494.652 de destí,
493.676 coincidents, 3.075 absents i 976 divergents. Les factures administratives
conserven 64.472 d'origen, 64.407 de destí, 64.376 coincidents, 65 absents i 31
divergents. Aquests recomptes no són un export actual del hosting ni
autoritzen un writer administratiu sota EXEC13.

Continuen les nou revisions ACL, la conciliació material UC011, les FK
físiques desconegudes i la comprovació temporal INTRA sense instant explícit
no avaluada. UC090, INTRA/permisos i la resta de propietaris mantenen els seus
contractes. gestio.intranet continua exclosa del circuit.

Mateixos MigrationRunner, ledger i 148 SQL. SIF per sobre del prefix 14
continua LAB-ONLY. Preparació actualitzada i proves sintètiques correctes no
acrediten totes les dades conciliades o un GO global DEV.
Cap SQL a DEV/producció, factura modificada/reemesa, cobrament, grant/seed,
registre/hash fiscal, AEAT, activació, desplegament o merge.

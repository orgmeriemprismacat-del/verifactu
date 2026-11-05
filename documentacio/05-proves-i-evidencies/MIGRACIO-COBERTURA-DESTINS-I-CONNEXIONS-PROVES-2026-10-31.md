# Migració: cobertura de destins i connexions per BD

**Estat:** IMPLEMENTAT i PROVAT OFFLINE a la continuació de #1410/#1441.
**Abast:** [EXEC32](../../00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-DESTINS-I-CONNEXIONS-2026-10-31-32.md).
**Resultat global de dades:** NO COMPLET. Cap SQL o connexió a DEV/producció.

La conclusió C31 de preparació tancada no acreditava dos punts: l'inventari
individual de tots els destins i una execució de lots entre servidors diferents.
Aquest lliurament completa aquests mecanismes dins el planificador i el runner
existents. No elimina ni substitueix els migradors, el ledger o les polítiques
històriques per fer desaparèixer revisions.

## Implementació

- `build_table_migration_plan.py` enumera301 taules previstes:90 WEB,15 GESTIO,
  27 INTRA i169 SIF. Reutilitza els catàlegs de DDL, mapes de camps i polítiques
  existents. Una política de columna no aprova tota una taula.
- `nonfiscal_batch_runner.py` resol tots els perfils seleccionats abans de
  connectar. Els perfils complets per esquema exigeixen host, usuari,
  contrasenya i UUID esperat, amb port opcional; cap fallback parcial.
  L'UUID observat ha de coincidir abans de locks o escriptures. Es conserven
  els lots, journal, readback, represa, allowlists i guards.
- `prepare_four_db_migration.py` vincula l'inventari i els quatre SQL de
  recompte al mateix report de preparació, juntament amb els altres artefactes.
  Els SQL són SELECT-only; una taula absent no es converteix en zero.
- La [guia única](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
  inclou ordres de plans, estructura, lots, represa, verify, conflictes,
  highwater, RBAC, FK i handoffs, amb les connexions i els límits de cada eina.

L'inventari actual té131 rutes/polítiques de taula explícites i170 revisions
propietàries. La [revisió individual d'aquests170 casos](../05-bases-de-dades/diagnostics/migracio_comptes_destins_2026_10_31/target_population_review.json)
aporta584 referències de codi/decisions verificades; identifica166 funcions
o rutes de preservació i manté quatre dubtes explícits. És una anotació de
revisió, no una aprovació de població ni una prova de dades actuals. No són
170 migradors absents ni una autorització per omplir taules runtime.

## Execucions reals d'aquesta continuació

| Comprovació | Resultat executat | Límit |
| --- | --- | --- |
| Proves locals consolidades |352/352 PASS; zero errors, fallades o skips;111 fonts Python compilades | Connexions de xarxa i BD reals prohibides pel harness; les connexions del runner són simulades. |
| Perfils per esquema |14 proves noves, incloses dins les352 | Tres endpoints simulats; apply, represa, verify, UUID incorrecte, perfil incomplet, ports, secrets i selecció parcial. No MySQL multihost real. |
| Cobertura de destins |15 proves noves, incloses dins les352 | Tots els destins representats; política desconeguda i política de columna no es transformen en buits aprovats. |
| Vinculació d'artefactes |Cinc proves noves, incloses dins les352 | Inventari i quatre SQL vinculats; alteracions invaliden el paquet. |
| Fonts SIF |107/107 PASS,466 pins estables, quatre referències del registre i annex EXEC32 | Mateixes148 fonts SQL,90 classificacions,86 rutes de domini i quatre tècniques; cap autoritat funcional nova. |
| Preparació integral amb els dumps aportats |CLI exit0 en420,536s;787 fitxers/57 directoris vinculats | Paquet privat;60 lots,3.075 files candidates i37 destinacions. No aplicació. |
| Postflight offline |CLI exit2 de REVIEW vàlid en180,073s;40 fitxers/sis directoris vinculats | Exports històrics aportats, no exports frescos del hosting. |
| Verificació independent del paquet |787+40 fitxers rehashats, noms/directoris/modes0600/enllaços comprovats | Mateixos57 pins de runtime i45 de contractes abans/després i al codi verificat. |
| SELECT de recompte |301 recomptes exactes:90/15/27/169; gramàtica SELECT-only comprovada | SQL generat i contrastat; cap consulta executada. |

Els lots, vuit artefactes de dades UC011 i els quatre CSV d'identitat conserven
els bytes C30. El report UC011 actualitza únicament la procedència del codi
existent; el consumidor propietari no s'ha executat. El finalitzador WEB
accepta el report de preparació actual i rebutja el report de postflight com
a paquet executable.

Les proves MySQL C31 es conserven amb els seus inputs i abast; aquesta
continuació no les reetiqueta com a proves dels perfils nous. No hi ha PHP
o MySQL natius al PATH actual. No s'ha recreat el contenidor ja retirat ni
ampliat la capacitat de l'entorn per afirmar una qualificació nova.

## Dades que impedeixen declarar la migració completa

| Àmbit | Origen | Destí | Coincidents | Absents | Divergents |
| --- | ---: | ---: | ---: | ---: | ---: |
| Projeccions de còpia no fiscal |497.727 |494.652 |493.676 |3.075 |976 |
| Còpia administrativa de factures |64.472 |64.407 |64.376 |65 |31 |

El primer àmbit té lots preparats per als absents; no s'han aplicat. Les976
divergències no s'han sobreescrit. El comparador administratiu continua sense
writer sota EXEC13; no presenta els65 absents com si ja estiguessin copiats.
UC011 conserva la importació fiscal, el material i la seva autorització.

El snapshot INTRA aportat encara té les set taules RBAC buides. La projecció
postcòpia anterior documenta nou anomalies ACL; no s'han reinterpretat ni
emès grants. Les FK físiques actuals continuen UNKNOWN, i sense `--intra-as-of`
la coherència temporal és NOT_ASSESSED. El postflight observa anomalies de
referències; ni un recompte zero parcial ni una taula no buida les resolen.

La migració completa exigeix aplicació autoritzada, verificació posterior de
valors i relacions, resolucions materials, derivacions i exclusions aprovades,
i proves actuals dels propietaris. SIF>14 continua LAB-ONLY. Cap factura
modificada/reemesa, cobrament, AEAT, hash fiscal nou, seed/grant, canvi manual
del ledger, activació, desplegament o merge s'ha executat.

Les fallades inicials de la passada focal eren fixtures del pipeline sense
el nou inventari: es van actualitzar amb inventaris sintètics i amb REVIEW
quan la política és desconeguda. Les352 proves consolidades són una execució
posterior completa i correcta; no s'ha relaxat el guard per fer-les passar.

Els dumps, deltes, manifests personals i rebuts detallats es conserven fora
de Git. L'[evidència agregada](migracions-4bd-2026-10-29/continuation32-target-coverage-and-routing-proof.json)
publica només metadades, recomptes i resultats, sense files de negoci.

# EXEC-MIGRACIO-COBERTURA-DESTINS-I-CONNEXIONS-2026-10-31-32

**Estat:** continuació tècnica de l'encàrrec ACORDAT #1410.
**Font:** instrucció del 31/10/2026 després de `58bd18dd`: «assegura't que
totes les dades estiguin migrades, que les taules estiguin totes omplertes
i fer les instruccions per implementar tota la migracio».

## Precisió del resultat i límits

La responsable demana cobertura de tots els destins i instruccions completes,
amb migradors o SQL adequats. Això no revoca la prohibició explícita de SQL a
DEV/producció, sobreescriptura de divergències, síntesi històrica/fiscal,
concessions de permisos inferides, activació, desplegament o merge.
Una taula amb files no prova completitud; una taula buida pot ser correcta
si la política històrica ho exigeix. No fabricar operacions per omplir-la.

La revisió identifica dos límits de la conclusió anterior de tancament:
la classificació de 95 fonts/903 camps no és un inventari exhaustiu dels
destins, i un únic compte/host no cobreix necessàriament les tres BDs del
runner no fiscal. Es completa aquesta preparació; no es declara aplicació.

## Inventari de destins dins el planificador existent

Reutilitzar `build_table_migration_plan.py`, els seus catàlegs físics i DDL
planificats, els mapes font-camp i les polítiques aprovades. Enumerar cada
taula prevista de WEB/GESTIO/INTRA/SIF amb la ruta de dades i evidències.
Una política de columna no classifica tota la taula. Si manca una política
de població, explicitar revisió propietària; no aplicar un default de buit.
El recompte de catàleg previst no certifica estructura aplicada ni dades.

Preparar diagnòstics SELECT-only de recompte exacte per a les taules previstes,
amb noms revisats i sense USE, DML, DDL o SQL dinàmic executable. Una taula
absent ha de continuar visible com a problema, no convertir-se en zero.
Conservar els imports, camps, PK i IDPAG originals, les exclusions i els
mateixos handoffs UC011; no afegir un segon importador o splitter RBAC.

## Connexions per esquema al mateix executor

El runner no fiscal conserva els lots, journal, allowlists, comparació i guards.
Afegir perfils privats complets WEB/GESTIO/INTRA amb host, usuari, contrasenya,
port i UUID de servidor esperat. Qualificar tots els perfils seleccionats abans
de connectar; cap fallback parcial entre perfils ni al compte global.
El perfil global anterior continua disponible quan no s'han configurat perfils
per esquema. El socket de laboratori conserva el seu mapatge explícit aïllat;
no barrejar-lo amb perfils de hosting. Comprovar l'UUID abans de locks/escriptures.
Cap secret, host o compte nou al report o journal. La selecció parcial continua
sent parcial; verificar globalment vol dir visitar tots els lots del manifest.

## Instruccions, proves i estat

Completar la guia única amb credencials externes, plans, ordre, dry-run,
aplicació, represa, verify, referències, highwater, RBAC i handoffs propietaris.
Els SQL de fonts/revisió no substitueixen les proteccions dels executors.
Provar encaminament i bloquejos amb dades sintètiques i mocks sense xarxa;
executar la preparació offline amb els inputs i hashes actuals acreditats.
No reetiquetar els rebuts anteriors com a proves dels inputs nous.

EXEC13 conserva la comparació administrativa de factures sense writer;
UC011/#870 conserva la importació fiscal. Els 976 conflictes, les absències
administratives i els permisos ambigus requereixen dades/decisions del seu
propietari. Aquest encàrrec no els resol automàticament ni autoritza UPDATE.
MigrationRunner, ledger i 148 SQL SIF es conserven; prefix superior a 14 només
laboratori. L'aplicació real i la verificació del hosting continuen pendents.

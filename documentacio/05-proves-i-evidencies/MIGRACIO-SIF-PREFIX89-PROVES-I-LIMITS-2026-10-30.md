# Continuació20 — proves del prefix SIF1–89 i límits

**Implementat i provat localment en candidata, sense aplicació real.** El mateix
MigrationRunner qualifica els89 fitxers pendents: els88 originals i una correcció
additiva de capacitat UC090. Els146 SQL previs i el baseline de58 registres es
conserven. No s'han editat registres del ledger manualment.

La [guia i matriu d'implementació](../05-bases-de-dades/MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md)
i l'[evidència agregada amb SHA de fonts i rebuts](migracions-4bd-2026-10-29/continuacio-prefix89-transicions-check-lab.json)
delimiten aquest resultat. Les dates d'execució són del30/10/2026; el namespace
històric del paquet continua sent `4bd-2026-10-29`.

## Tres assajos natius completats

| Assaig | Resultat real | Preservació i represa acreditades |
| --- | --- | --- |
| Prefix1–89 amb dashboard inicial legacy |155 comprovacions natives; PHP Docker sortida0; postflight i CLI posteriors correctes |58 registres originals amb totes les cel·les/timestamps i singleton preservats;147 registres finals; set substitucions CHECK; vuit CHECK del dashboard; ACTION_CODE64; replay sense SQL |
| Prefix1–89 amb dashboard omès per crear-lo canònicament |149 comprovacions natives; PHP Docker sortida0; resultat atòmic igual a stdout; collector i CLI correctes |Mateix resultat final; represa dels CREATE/ALTER interromputs abans del registre i preservació dels controls/sentinelles de fixture |
| Increment sobre el laboratori històric existent |PHP Docker sortida0; resultat atòmic, postflight i CLI correctes;95→147 registres |294.413 files de quatre taules, quatre taules de governança buides, singleton i63.977 claims tècnics preservats; tots els95 registres previs/timestamps intactes;52 registres nous només pel runner |

Els dos perfils complets sumen **304 comprovacions natives**. En tots els casos
s'ha exercit la CLI real: `--plan` retorna1 per contracte, replay retorna0, i
límit90/destí protegit retornen2 abans de connectar. El replay no afegeix registres.
L'increment històric verifica12 grups d'identitat, tots a zero, i fa dos plans
complets amb89 postflights durant el replay sense feina.

**No s'afirma que el procés unittest global original acabés correctament.** Els
supervisors Python de dos assajos van morir amb SIGKILL9. La causa no està
acreditada; els comptadors OOM observats no la demostren. El PHP legacy havia
acabat realment amb sortida0 i resultat atòmic; se'n va recuperar l'evidència
correlacionada i es van executar postflight i CLI nous. Els altres casos es van
executar en contenidors persistents, amb comprovació de sortida real i collector
completat. Els receipts inicials i fallits es conserven sense reetiquetar-los.

## ALTER57/58 sobre les dades originals afectades

L'assaig complementari ha executat un unittest complet, sortida0, **131,318s**, i
PHP natiu sortida0. Carrega118.484 files originals de `commercial_operation_party`
i12.930 d'`enrollment_fund_movement`: **131.414 files**.

La font tipada coincideix amb el readback abans i després dels dos ALTER. Es
preserven totes les cel·les originals, metadades, índexs, FK, CHECK, defaults,
comentaris i comptadors AUTO_INCREMENT de la fixture, amb l'únic canvi de tipus
NIF previst. Els dos camps nous d'abast de factura queden NULL. Replay: zero DDL.
Els183 pins d'entrada, inclosos147 SQL, coincideixen abans/després.

Una càrrega anterior va quedar interrompuda amb100.600 files. Abans de reprendre,
es van acreditar exactament aquelles files i l'estructura; només es van inserir
les30.814 absents, amb155 checkpoints i cap sobreescriptura. No es va restaurar
ni escriure cap ledger en aquesta prova de component. Les FK que apunten a pares
originals no carregats s'han quantificat com a límit de fixture: no són un
postflight d'orfes globals.

## Dos inventaris de95 taules diferents

| Inventari | Cobertura |
| --- | --- |
| Fonts històriques GESTIO + INTRANET_PRISMA |81+14 taules,903 camps; classificació completa, cap bloqueig de classificació i tres revisions inicials |
| Dump inicial de destí SIF |95 taules,1.391 camps i1.104.645 files:26 taules poblades i69 buides |

Les294.413 files del laboratori històric i les131.414 del component són
**425.827 files de sis corpus originals en fixtures separades**. No formen una
restauració completa de totes les dades SIF. Els claims tècnics addicionals no es
compten com a files originals. Les files originals de `fiscal_chain_state`(1) i
`fiscal_sequence`(2) no s'han restaurat en aquests assajos; els comptadors
AUTO_INCREMENT de fixture no en proven la preservació.

## Estructura mesurada i CHECK del baseline encara pendents

| Objecte | Oracle inicial95 | Final després del89 | Diferència |
| --- | ---: | ---: | ---: |
| Taules |95 |169 |+74 |
| Columnes |1.391 |2.220 |+829 |
| Índexs diferents per taula/nom |440 |669 |+229 |
| Parts de les definicions d'índex |632 |966 |+334 |
| FK declarades |134 |215 |+81 |
| CHECK |0 |140 |+140 |

Són recomptes SELECT-only. El perfil fresh parteix deliberadament de90 taules
sense les cinc del dashboard; l'increment històric parteix de111 taules amb el
prefix37 aplicat. Aquests baselines no substitueixen l'oracle inicial95.

**C20 no tanca tota l'estructura necessària.** S'han identificat52 CHECK
canònics absents del baseline en19 taules preexistents. El seu tractament
additiu, preflight de dades i represa corresponen a **C21**, fora del paquet C20.
Els140 CHECK finals del89 no acrediten aquells52. No reparar el ledger ni
reexecutar a cegues els58 fitxers històrics per intentar recuperar-los.

## Proves de components i preparació offline

Els rebuts diferenciats acrediten31 casos natius de transicions CHECK;21 dels
passos39–56;9 dels57–87;53 del comparador CREATE;38 del dashboard; i55
comprovacions natives de capacitat/autoritzador UC090. Els controls purs,
regressions i lint figuren separats al JSON per evitar sumar casos amb assertions.
L'última prova del nucli/dashboard/planificador comparteix1.203 pins estables.
Els guards no escriuen dades ni ledger.

El preparador offline complet ha acabat amb sortida0 en365,952s:48 fonts de
runtime,18 contractes,79 evidències de classificació(77 del repositori i dues
del propietari seleccionat),15 referències selectives,147 SQL i32 fonts UC011
estables. Les3.075 candidates en60 lots/37 destinacions són byte a byte iguals
als paquets C12/C19 assajats. Les regressions Python tenen95 resultats correctes
i una omissió explícita perquè no es va proporcionar el socket de la prova FK.
No es presenta aquella omissió com una prova nativa executada.

## Dependències i resultat que encara no s'afirma

- UC011 manté importador, classificació material i writer propis. HEAD112b s'ha
  revisat només en lectura; no s'ha adoptat. El perfil seleccionat continua126b,
  amb32 pins verificats. El defecte conegut de representació de candidats continua
  documentat. Les65 factures administratives absents i31 divergents són revisió.
- Les976 divergències copiables i tres de configuració no s'han sobreescrit.
  El generador RBAC existent, semàntica de permisos i cutover continuen separats.
- UC125 encara necessita contracte autoritatiu de persistència i consumidor de
  confirmació. La revisió de269 entrades SQL/138 blobs relacionats no ha acreditat
  DDL de subscripcions; no s'inventa consentiment o data des de mailing.
- C21 ha de resoldre el buit dels52 CHECK del baseline. La verificació global de
  totes les dades, FK, custòdia, banc, funcionalitat i hosting queda separada.

Cap SQL s'ha executat a BD reals, ni s'han reemès factures, generat cobraments,
hashes fiscals/AEAT, concedit permisos reals, activat SMTP/fiscalitat, desplegat o
fusionat. Per sobre14, aquesta modalitat continua limitada a laboratoris. Una
aplicació posterior a DEV necessita revisió i autorització expressa del seu estat.

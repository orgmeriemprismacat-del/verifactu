# INTRANET · baselines, imports i migració de permisos

**Data de revisió: 14/10/2026. Estat: guia documental; cap SQL executat ni cap BD live consultada o modificada.**

Aquest README completa el [resum del canal](../README.md). L'objectiu és identificar l'estructura de cada entorn i evitar imports repetits, no redissenyar la BD ni declarar-la preparada per producció. La revisió no aporta evidència que obligui a un redisseny general; això tampoc acredita compatibilitat completa, permisos activats ni E2E.

**Tall de contrast de les fonts:** `main` a `9a7c4d92216b71828be886036024b0cd99f533f2`. Les dates dels exports citats són 10–11/10/2026; no es presenten com una inspecció actual dels servidors. Els estatuts d'execució dels informes antics s'han de revalidar abans de reutilitzar-los.

## 1. Variants: comparar composició, no només recompte

| Variant documentada | Taules | Composició | Ús i límit |
| --- | ---: | --- | --- |
| Bootstrap legacy | 14 | Esquema històric MyISAM de `intranet_prisma` | Reproducció legacy alternativa al model nou; no importar totes dues vies. |
| Greenfield base vigent al tall | 15 | 11 taules conservades + 4 noves, InnoDB | Instal·lació nova sobre esquema buit; no inclou notificacions. |
| Variant intermèdia | 16 | Model amb `model_calendaris` conservada i `intra_apartat_permission` incorporada | Antecedent de migració, no un pas obligatori després del greenfield actual. No fer DROP automàtic. |
| Greenfield ampliat | 17 | 15 de la base + `notificacions` + `notificacions_usuaris` | Ampliació separada; les dues taules consten al DDL de DEV del 11/10. |

**Ambigüitat addicional del número 15:** l'auditoria del 11/10 també documenta una baseline anterior de **12 taules legacy + 3 noves**, amb `model_calendaris` i sense `intra_apartat_permission`. Té el mateix recompte que el greenfield vigent, però no el mateix contingut. No identificar-la com a model nou complet només perquè tingui 15 taules.

Les **11 taules conservades** del greenfield vigent són `apartats`, `codis_errors_intranet`, `entitats`, `entitats_resp`, `funcionalitats`, `motiu_canvi`, `params`, `pendents`, `rols`, `usuaris` i `xarxes_dates`.

Les **4 taules noves** són `intra_user_role`, `intra_role_permission`, `intra_apartat_permission` i `intra_sif_action_journal`. El greenfield exclou `apartats_`, `calendari_moduls` i `model_calendaris`. L'exclusió del disseny nou no autoritza esborrar-les en un entorn existent.

Fonts: [greenfield DEV](schema-next/intra_dev_greenfield_2026-10-10.sql), [auditoria de composició i traça](../../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md) i [mapa del DDL exportat](../../documentacio/05-bases-de-dades/MAPA-RELACIONS-4-BD-DEV-2026-10-11.md).

## 2. Baseline per entorn: què està acreditat i què no

| Entorn | Evidència documental disponible | Comprovació actual | Acció següent |
| --- | --- | --- | --- |
| DEV · `intra_dev` | El mapa del dump `intra_dev (1).sql` del 11/10 descriu 17 taules i 9 FK, incloses notificacions | No consultada en aquesta revisió | Contrastar el DDL actual i les versions concretes dels objectes; no repetir el bootstrap. |
| PRE · `intra_pre` | Hi ha un pla/SQL greenfield; la declaració inicial de buit és històrica | Baseline físic no acreditat en aquesta revisió | Inventari propi; no copiar l'estat ni les conclusions de DEV. |
| PROD · `intranet_prisma` | L'auditoria cita el dump del 10/10: 14 taules MyISAM | No consultada ni modificada | Conservar com a antecedent; qualsevol futura intervenció necessita un pla explícit separat. |
| TEST | No hi ha un esquema TEST independent d'INTRANET confirmat en les fonts d'aquest lot | No acreditat | No inventar nom, connexió o autorització. |

**Fitxa a completar per cada entorn abans de proposar SQL:** identificador no sensible del servidor, esquema efectiu, data i responsable de captura, versió del servidor, origen de l'export i hash del fitxer, llista de taules amb motors/collations, columnes/tipus/defaults, PK/UNIQUE/FK/CHECK i índexs, presència de dades, versió del codi lector/escriptor i permisos aplicatius actius.

Registrar les migracions amb **ruta completa + commit/hash + evidència d'execució**, no només el prefix numèric. Si no hi ha registre fiable, indicar **NO ACREDITAT**; l'absència de registre no prova que no s'hagi aplicat el canvi. No crear una nova taula de migracions per completar aquesta fitxa.

L'evidència de permisos ha de separar ACL d'aplicació i privilegis del compte MySQL. No incloure contrasenyes, tokens, dades personals ni dumps amb dades d'usuaris al repositori; utilitzar agregats o fixtures sintètiques. Qualsevol còpia/restauració amb dades requereix custòdia adequada.

## 3. Regla de decisió abans de qualsevol import

| Situació observada | Tractament |
| --- | --- |
| Esquema buit, host i destí confirmats | Escollir **una sola via** segons l'objectiu acordat: reproducció legacy o model nou. La guia no autoritza executar-la. |
| Qualsevol taula ja existent | No executar cap bootstrap complet. Comparar objectes i precondicions de cada migració. |
| Greenfield vigent de 15, íntegre | No aplicar `000001` ni `000002`: els canvis ja estan incorporats al SQL base actual. Avaluar notificacions com a ampliació independent només si corresponen al recorregut. |
| Baseline antiga de 15 amb `model_calendaris` i sense `intra_apartat_permission` | No confondre-la amb l'anterior. Avaluar `000001` només si tots els objectes que crea són absents i es compleix el seu preflight; revisar `000002` separadament. |
| Variant de 16 amb permisos incorporats | No repetir `000001`; inspeccionar camps/índexs de `motiu_canvi` i notificacions objecte a objecte. Conservar `model_calendaris` fins a una decisió de retirada acreditada. |
| Baseline de 17 amb les dues notificacions | No executar cap dels dos `000003` per tornar-les a crear. Comparar també columnes, índexs i restriccions: 17 no identifica una única versió del DDL. |
| Import parcial, només una taula de notificacions, objectes inesperats o divergències | STOP de l'import automàtic. Preparar un delta específic, revisable i provable, sense recrear ni esborrar per quadrar el recompte. |

**No executar `migrations/*.sql` en bloc ni utilitzar l'ordre alfabètic com a pla de migració.** Els comentaris de `000001` que parlen de completar un greenfield de 15 es refereixen al seu antecedent; no al greenfield actual, que ja conté la taula i els índexs.

Les precondicions escrites als comentaris no són un bloqueig automàtic. `USE intra_dev` selecciona un esquema però no acredita quin servidor és; revisar host i destí abans de qualsevol futura execució. No adaptar scripts DEV a PRE/PROD canviant només el nom de la BD.

El postflight ha d'identificar la variant completa. Els 15 objectes/7 FK del greenfield base i els 17 objectes/9 FK del dump ampliat són referències diferents: una diferència esperada no justifica eliminar taules. La verificació exigeix comparar la definició de les restriccions, no només comptar-les.

## 4. Dos `000003`: mateixa ampliació funcional, DDL diferent

| Fitxer | Finalitat declarada | Diferències comprovades als fitxers |
| --- | --- | --- |
| [`2026_10_11_000003_add_notifications_greenfield.sql`](migrations/2026_10_11_000003_add_notifications_greenfield.sql) | Reconstrucció del dump del 11/10 en un esquema nou sense notificacions | `CREATE TABLE IF NOT EXISTS`; no fixa `USE`; no conté `ORIGEN_UPDATED_AT`, `idx_intra_notif_source_version` ni els dos CHECK que apareixen a l'altra variant. |
| [`2026_10_11_000003_add_notificacions_and_recipients_dev.sql`](migrations/2026_10_11_000003_add_notificacions_and_recipients_dev.sql) | Ampliació additiva de DEV amb les dues taules absents | `USE intra_dev`; `CREATE TABLE` sense `IF NOT EXISTS`; incorpora `ORIGEN_UPDATED_AT`, `idx_intra_notif_source_version`, `chk_intra_notif_severity` i `chk_intra_notif_action`. |

**No són dues migracions successives ni dos fitxers intercanviables sense contrast.** El primer mateix avisa que `IF NOT EXISTS` no valida l'estructura preexistent. El prefix compartit no és una identitat suficient per registrar aplicacions.

Aquesta revisió constata la diferència **entre fitxers**; no ha demostrat una incidència a la BD real ni ha decidit quina variant està desplegada. Abans d'activar el consumidor concret cal verificar el DDL que requereix la seva versió. Si falta un objecte necessari en una BD existent, cal un delta additiu específic provat; executar l'altre CREATE complet no és una migració del que ja existeix.

No es modifica ni es reanomena cap migració històrica en aquest lot. No es declara cap variant com a única canònica pel nom del fitxer, ni s'infereix que qualsevol entorn de 17 taules sigui compatible amb tots dos consumidors.

## 5. Migració de permisos: estructura no equival a autorització activa

El model nou prepara tres relacions d'autorització, però conserva les dades legacy. L'auditoria descriu rols serialitzats amb separador `|`; cal verificar els valors reals i el lector concret, sense assumir que totes les columnes tenen la mateixa semàntica.

| Origen legacy | Destí estructural | Decisió/validació necessària |
| --- | --- | --- |
| `usuaris.ROLS` | `intra_user_role` | Correspondència de cada token amb `rols.ID`; gestionar buits, desconeguts, duplicats i múltiples rols sense concedir permisos implícits. |
| `funcionalitats.ROLS` | `intra_role_permission` | Mapar funcionalitat i acció efectiva; no convertir automàticament un rol en `ADMIN` o en tots els permisos. |
| `apartats.ROLS_VISUALITZAR`, `ROLS_EDITAR`, `ROLS_ENVIAR_MSG` | `intra_apartat_permission` | Validar el mapatge a `READ`, `WRITE` i `SEND_MESSAGE` contra els controls del servidor. És un mapatge a verificar, no un backfill executat. |

Els CHECK permeten també `APPROVE` i `ADMIN`; la seva existència en el DDL **no acredita** que s'hagin de concedir, ni a quins rols. No atribuir privilegis a un ID concret sense el contracte funcional.

**Seqüència de treball proposada, pendent d'execució:**

1. **Inventari i contracte:** identificar lectors, writers, recursos, accions, regles d'herència si existeixen i política davant valors desconeguts. Separar visibilitat de menú i autorització efectiva dels endpoints.
2. **Mapatge i càrrega inicial controlada:** definir transformació determinista, cobertura de tots els registres d'origen i informe de rebutjos. Provar la reexecució sense duplicats ni ampliació de privilegis; conservar l'origen. Cap escriptura en producció en aquesta fase documental.
3. **Comparació sense activar:** comparar decisions legacy/nova amb fixtures sintètiques i una matriu usuari–rol–recurs–acció. Les diferències s'han d'explicar i aprovar; la compatibilitat no justifica perpetuar una concessió insegura descoberta.
4. **Canvi controlat:** declarar una única autoritat de lectura i escriptura de permisos per fase; incloure sessions, caches, canvis concurrents i revocacions. No autoritzar amb un OR permanent entre les dues vies ni utilitzar el legacy com a bypass quan falla el model nou.
5. **Reversió i retirada:** definir com es preserven els canvis i les revocacions fets després del tall. La reversió no pot restaurar ACL antigues que tornin a concedir permisos revocats. Retirar els controls anteriors només amb equivalència/decisions aprovades i evidència de regressió.

**Acceptació mínima a demostrar:** usuari sense rol; rol inexistent; diversos rols sense duplicats; lectura permesa amb escriptura denegada; enviament de missatges separat; accés directe a endpoint sense passar pel menú; revocació amb sessió/caché prèvia; reexecució del backfill; canvi concurrent durant el tall; reversió sense recuperació de privilegis revocats. Tots aquests casos estan **PENDENTS DE PROVA en aquest lot**, no marcats PASS.

## 6. `motiu_canvi`: traça administrativa i autoritat del SIF

Es manté `motiu_canvi` per documentar el motiu administratiu. L'esdeveniment econòmic/fiscal i les seves decisions corresponen al SIF, amb referència a `course_change_event.UUID_EVENT` quan pertoqui. No replicar factures, pagaments ni decisions fiscals en aquesta taula.

El greenfield incorpora `SIF_UUID_EVENT` nullable, `ID_INSC_DESTI`, `ACTOR_ID`, `CORRELATION_ID`, `REASON_CODE` i `OCCURRED_AT`, amb els índexs de la traça. Això no prova que el writer estigui desplegat. Les afirmacions antigues d'absència del writer s'han de revalidar sobre la versió del recorregut que s'activi.

Conservar els registres històrics sense inventar UUID ni dates; `ANTIBUG` no s'interpreta com a timestamp fiable. No crear catàlegs de `TYPE_CANVI`/`TYPE_CANVI2` sense conèixer-ne els valors i el contracte.

L'acceptació del writer que es validi ha d'incloure: mateixa operació SIF repetida sense duplicació; conflicte del mateix UUID amb contingut diferent sense sobreescriptura silenciosa; SIF confirmat i projecció INTRA fallida amb recuperació; mapping d'actor verificat; i cap nou efecte fiscal pel simple reintent de la traça administrativa. No donar per provat aquest comportament per l'existència d'un UNIQUE.

## 7. Pendents delimitats i criteri de tancament

| Pendent | Classificació | Evidència per tancar-lo |
| --- | --- | --- |
| Baseline física actual de DEV/PRE i antecedent productiu actualitzat quan pertoqui | Evidència d'entorn pendent | Fitxa per entorn, export/hash i comparació de DDL amb data; cap extrapolació DEV→PRE. |
| Elecció/compatibilitat dels DDL de notificacions | Divergència entre fitxers confirmada; impacte real no reproduït | Contracte del consumidor concret i contrast objecte a objecte de la BD; prova del delta només si resulta necessari. |
| Autoritzacions normalitzades | Mapatge, implementació i activació per revalidar | Transformació revisada, proves negatives/positives, revocacions, tall i reversió verificats. |
| Projecció administrativa de canvi de curs | Recorregut i prova per revalidar | Writer/versió identificats, persistència idempotent i recuperació demostrades. |

**Aquest lot només tanca la guia documental.** No tanca la migració de permisos, no valida una BD live, no acredita desplegament i no dóna GO. Tampoc converteix els pendents generals d'INTRANET en un bloqueig global de P1: l'impacte s'ha de justificar pel recorregut P1 concret que en depengui.

## Fonts i antecedents conservats

- [Resum INTRANET](../README.md).
- [Auditoria de motiu, composició i migracions del 11/10](../../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md).
- [Mapa de les quatre BDs exportades el 11/10](../../documentacio/05-bases-de-dades/MAPA-RELACIONS-4-BD-DEV-2026-10-11.md).
- [Greenfield DEV contrastat](schema-next/intra_dev_greenfield_2026-10-10.sql).
- [Migració històrica `000001` contrastada](migrations/2026_10_10_000001_add_apartat_permissions_and_query_indexes_dev.sql).

**SUPERADA PER aquest README:** qualsevol lectura de les notes antigues que assumeixi «15 taules = una única baseline», «executar totes les migracions en ordre», «17 taules = notificacions compatibles amb qualsevol versió» o «taules RBAC creades = permisos nous actius». Es conserven les fonts; no es reescriu la història ni s'atribueix execució als scripts.

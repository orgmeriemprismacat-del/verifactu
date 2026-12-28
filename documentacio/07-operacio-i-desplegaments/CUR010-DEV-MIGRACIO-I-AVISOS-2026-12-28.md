# CUR-010 · completar la preparació DEV: migració d'anul·lacions i avisos (28/12/2026)

## Evidència de la responsable

Meriem confirma a phpMyAdmin de WEB DEV que `SHOW COLUMNS FROM web_dev.curs LIKE 'CUR010_ADMISSION_REQUEST'` no retorna files. El 503 del canvi LOGO corresponia a la versió anterior, que exigia aquest camp. **SUPERADA** per la decisió de taula auxiliar de 28/12: no afegir-lo a curs. LING ACTIU→PENDENT ha quedat desat, amb zero lots de comunicació seleccionats. És evidència del cas concret, no de tot el circuit. La responsable demana completar la implementació i confirma que l'original també notificava internament.

> **Actualització 28/12:** [DEC-CUR010-CONCURRENCIA-PHP](../../00-control/01-governanca/DEC-CUR010-CONCURRENCIA-PHP-2026-12-28-01.md). La responsable prefereix no instal·lar els triggers. Els serveis PHP ara comparteixen la barrera en els camins qualificats, però l'anul·lació sense readiness físic continua NO GO mentre existeixin escriptors no qualificats. El catàleg següent és l'alternativa física documentada anteriorment, no una ordre d'instal·lació; no executar DDL ni retirar comprovacions per superar el gate.

> **Continuació:** [DEC-CUR010-CONCURRENCIA-FAMILIA](../../00-control/01-governanca/DEC-CUR010-CONCURRENCIA-FAMILIA-2026-12-28-01.md): marcadors d'edicions germanes verificats a INTRA/PAY i escriptor d'identitat directe qualificat a nivell de codi. La retirada de la barrera física continua pendent dels call sites legacy i acceptació MySQL. No executar els scripts de triggers com a instrucció nova.

> **Catàleg legacy INTRA:** [DEC-CUR010-CATALEG-LEGACY-INTRA](../../00-control/01-governanca/DEC-CUR010-CATALEG-LEGACY-INTRA-2026-12-28-01.md): 49 SQL reals classificats; els admesos comparteixen el mutex de CUR010. Encara no s'ha retirat el readiness físic atesos els escriptors d'altres canals i la prova de dues sessions pendent. No instal·lar els triggers automàticament contra la preferència de la responsable.

## 1. Prerequisits físics: no repetir migracions existents

Descarrega i executa en phpMyAdmin, només en DEV, el diagnòstic **SELECT-only** [2026_12_28_cur010_dev_schema_preflight.sql](../../intranet/database/diagnostics/2026_12_28_cur010_dev_schema_preflight.sql). Retorna taules, camps absents, índexs, els 11 triggers, 6 rutines i altres triggers de les taules afectades. Si el compte no pot veure metadata de l'altre esquema, consulta des del compte d'aquell esquema (no significa necessàriament que manqui). No detecta per si sol la correcció de tots els cossos, grants o concurrència.

Abans de canviar DDL: còpia de seguretat DEV, aturar tots els escriptors WEB/PAY/INTRA, comprovar absència d'operacions CUR010/UC006/UC071 en curs, auditar definicions i ordre dels triggers i els permisos del compte centralitzat. No és requisit crear comptes nous. Les antigues notes dels candidats referents a comptes dedicats no substitueixen l'acord de connexió centralitzada. No canviar el definer ni atorgar permisos generals per fer passar la comprovació.

En `web_dev`, aplicar **només els prerequisits que faltin**, després de contrastar les versions instal·lades:
1. [USOC payment model](../../web/database/migrations/2026_10_15_usoc_payment_model.sql), si falta la columna USOC_PAYMENT_MODEL; aquest camp és referenciat pels triggers. No repetir si ja hi és.
2. [Journal UC071](../../intranet/database/migrations/2026_12_12_002007_course_change_web_dev.sql) i [journal UC006](../../intranet/database/migrations/2026_12_13_002008_cancellation_web_dev.sql), si absents. Acreditar esquema i migracions complementàries de UC071/UC006 ja existents. Claus úniques d'edició i índex IDPAG revisats abans de DDL. Si manquen, revisar duplicats/definicions abans de crear cap índex.
3. [Barrera base CUR010](../../web/database/schema-candidates/2026_12_25_cur010_admission_fence_dev.sql): crea la taula auxiliar buida `intra_cur010_edition_admission` amb els tipus/collations de la clau d’edició original, PK (ANY,MES,CURS), REQUEST_ID i CREATED_AT, la funció de readiness i cinc triggers. No modifica `curs`. No instal·lar el candidat antic de columna.
4. [Barrera REGAL](../../web/database/schema-candidates/2026_12_25_cur010_gift_admission_fence_dev.sql).
5. [Barrera pagador GRUP](../../web/database/schema-candidates/2026_12_25_cur010_group_payer_admission_fence_dev.sql).
6. [Journal i escriptor acadèmic especialista](../../web/database/schema-candidates/2026_12_25_cur010_specialist_academic_dev.sql). Aquest script substitueix **només** el trigger base `cur010_admission_update` revisat al pas 3. Mantenir escriptors aturats durant la substitució.
7. En `sif_dev`: acreditar `edition_lifecycle_event` i prerequisits UC006/FAC044 i, si absent, aplicar [aprovació CUR010 especialista](../../sif/database/schema-candidates/2026_12_25_cur010_specialist_approval_dev.sql).

Els fitxers són candidats existents, no un paquet nou per executar a cegues. Si una instal·lació és parcial (taula auxiliar, columna antiga, funció, trigger o journal existent), aturar-se i contrastar `SHOW CREATE` amb el candidat. MySQL DDL fa commit implícit; no confiar en rollback per desfer un DROP/CREATE parcial. Mantenir escriptors aturats. No reconstruir una taula amb dades ni esborrar una arrel. Si existeix la columna antiga, reconciliar marcadors amb arrels SIF i preparar el canvi controlat amb escriptors aturats; no eliminar la columna ni copiar marcadors automàticament. La comprovació de readiness rebutja aquesta versió mixta. No executar scripts en PRE/PROD. Revisar els triggers amb la responsable, sense avançar la seva decisió global.

## 2. Verificació posterior

La clau auxiliar ha de coincidir exactament amb els tipus/collations de `curs` i existir una sola fila per edició protegida. L’absència de registre equival a admissió lliure només amb la resta de garanties. Verificar el bloqueig del pare i del marcador en dues sessions MySQL abans de l’acceptació física.

Repetir el diagnòstic. Si les quatre funcions existeixen, executar a WEB DEV:

```sql
SELECT cur010_aux_admission_guard_ready() AS base,
       cur010_aux_gift_admission_guard_ready() AS regal,
       cur010_aux_group_payer_admission_guard_ready() AS grup,
       cur010_specialist_academic_ready() AS especialistes;
```

S'espera 1/1/1/1. Això és necessari però no suficient: encara cal acreditació de l'owner econòmic SIF, permisos, leases i prova conjunta amb els propietaris reals. Es conserva el comportament fail-closed abans d'efectes. LOGO ref `ea9b1d6631ba685ca86a2957d11d4c9a` rebutjat abans d'escriptura; comprovar estat actual i absència d'arrel abans d'una confirmació nova. La resta de referències incertes no es repeteixen: recuperar la mateixa operació. No modificar cap flag.

## 3. Comunicació PENDENT

**Actualització posterior acordada per Meriem:** [DEC-CUR010-PENDENT-AVIS-SECRETARIA-2026-12-28-01](../../00-control/01-governanca/DEC-CUR010-PENDENT-AVIS-SECRETARIA-2026-12-28-01.md) supera només l'absència de còpia interna si no hi havia tutor: ara es prepara un únic avís a Secretaria en aquest cas. El paràgraf següent descriu el comportament anterior, no el vigent en aquest supòsit.

Original `desarCanvisEstatEnviarMsg_PreviIniciCursos`: per cada tutor actiu de l'aula A, excloent NOM PENDENT, es preparaven dos correus: resguard Secretaria (original `resguard.secretaria@prisma.cat`, perfil actual CUR010 `resguard.secretaria@formacio.prisma.cat`) i correu corporatiu tutor. Ambdós dins del mateix condicional; zero tutors implica zero correus, inclòs el resguard. No enviar un avís intern independent sense una nova decisió funcional. Els alumnes es gestionen a Avís cursos pendents.

Normalització de la signatura comuna per a ACTIU/PENDENT/ANUL·LAT: acceptar els formats Text i cadena dels camps de l'actor autenticat, i cognom absent; rebutjar dades no textuals o caràcters de control. Mateixa identitat, nom, departament i perfil SMTP originals, sense correus nous ni credencials duplicades. UI explicita ambdues còpies i que cada lot complet PENDENT són dos correus. No tornar a posar LING a ACTIU/PENDENT només per provocar un correu; la petició anterior ja ha fet efecte.

## 4. Proves i estat

- PHP WASM lint i proves locals de selecció, snapshot, composició postcommit real del codi (dos sobres, rols ARCHIVE/TUTOR_CORPORATE, dues redireccions QA, cap escriptor/flag/ACK natural), planner i envelope; prova JS de sintaxi. Cap SMTP real executat.
- SQL de diagnòstic nou inventariat a nivell de codi; sense accés MySQL per executar-lo físicament.
- No s'ha fet la migració ni el desplegament físic, i no s'ha repetit LOGO/LING. Mode transitori, cap flag activat, cap simulació operativa. Queda obert l'acceptació de DEV després d'aplicar els candidats i comprovar el correu de test, no una declaració de GO.

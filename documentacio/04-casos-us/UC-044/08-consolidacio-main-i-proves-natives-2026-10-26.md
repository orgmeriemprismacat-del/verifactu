# UC-044 · Consolidació sobre main i verificació nativa — 26/10/2026

## Resultat i procedència

Implementació del manteniment documental composta a `feat/uc044-complete-20261026`,
sobre `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
S'han recuperat selectivament els 38 paths de #930, HEAD
`d33ba9f4fa54e86b5f99cb4350d07ced6c8f6b31`, contra la seva base
`ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Cap col·lisió amb main.
El manifest d'evidència identifica origen, destí i hashes finals. No s'ha
reescrit #930 ni fusionat main. El treball UC-074 preexistent queda al seu worktree.

Contracte aplicat: [grup WEB ↔ document SIF](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md),
amb [protocol de decisions DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md).
La petició de la responsable del 26/10/2026 autoritza completar la implementació;
no introdueix una regla fiscal nova ni una autorització de desplegament.

## Canvis respecte de #930

1. **Defecte natiu reproduït i corregit:** `SELECT ... FOR UPDATE` sobre
   `factura` i `WEB.inscripcions` requeria privilegis addicionals que el compte
   de manteniment no ha de tenir. Ara aquests orígens es bloquegen amb
   `FOR SHARE`: impedeix canvis concurrents amb SELECT, sense donar UPDATE
   fiscal ni sobre matrícules. El vincle WEB i la comanda SIF conserven
   `FOR UPDATE`, amb els seus permisos de columna. Es manté l'ordre de bloqueig.
2. **Regressió de rebut aliè corregida:** el doble de WEB buscava la comanda
   a les taules de SIF de la mateixa connexió i fallava abans de provar el
   guard. Ara es crea un rebut real pel recorregut de recuperació i se'n
   contradiu explícitament la identitat; no es comparteixen taules entre BDs.
3. **CLI portable:** el runner antic redefinia PDO després de `php -n`, però
   PDO és compilat estàticament a la imatge PHP oficial. El diagnòstic fa
   servir `ConnectionFactory` amb les mateixes credencials dedicades de lectura;
   el runner substitueix aquesta dependència amb un PDO subclassificat.
   No modifica el text de l'entrypoint ni hereta credencials del caller.
4. **Runner natiu i CI:** `sif/tests/run-uc044-mysql.php` cobreix MySQL 8.4,
   permisos per columna, triggers, recuperació i dos processos concurrents,
   més HTTP real amb HMAC. El workflow afegeix un job amb MySQL descartable.

## Evidència executada

[Evidència, ordres, resultats i manifest SHA-256](../../05-proves-i-evidencies/UC-044/2026-10-26-native-validation.json)
i [log íntegre](../../05-proves-i-evidencies/UC-044/2026-10-26-native-validation.log).
PHP 8.4.27, MySQL 8.4.13. **125 casos PASS, 0 FAIL**:

| Runner | PASS | Frontera real |
|---|---:|---|
| Política V2 | 11 | PHP, sense BD |
| Manteniment | 43 | Servei/store reals, PDO simulat |
| Diagnòstic | 13 | PHP, snapshots sintètics |
| CLI | 10 | Entry point PHP real, factory/PDO dobles |
| Gates d'entrada | 4 | Processos PHP, sense HTTP |
| ACL/CSRF intranet | 12 | PHP amb sessió/ACL simulades |
| Writer compartit | 4 | Regressions PDO simulades de main |
| UI | 10 | JS real amb DOM/fetch/storage dobles |
| MySQL + HTTP | 18 | PDO/MySQL/InnoDB, processos i HTTP reals locals |

També PASS: sintaxi dels 18 PHP del perímetre, sintaxi JS/CJS i parseig YAML.
La suite general del repositori i GitHub Actions no s'han executat aquí.

Els 18 casos natius comproven: tres orígens amb línies NULL; reparació amb
comptes restringits; JSON natiu i replay; preview obsolet; resposta de commit
WEB perduda; auditoria final SIF fallida després del commit WEB; dos processos
amb la mateixa comanda i un únic rebut; bloqueig real d'un canvi concurrent
sobre matrícula; historial; triggers fins i tot amb owner; denegació d'UPDATE
fiscal/identitat/origen; rol només lector; graf fiscal i diners intactes;
HTTP 405, HMAC invàlid, consulta signada i anti-replay, preview/confirmació i
reintent amb REQUEST_ID nou, i denegació HTTP al lector.
Les fallades de comunicació es provoquen al voltant de commits MySQL reals;
no simulen una partició de xarxa entre hosts.

### Reproducció i aïllament

El runner natiu només accepta `--disposable-container`, host fix `uc044-mysql`,
MySQL 8.4 i esquemes inexistents. Refusa qualsevol schema preexistent. Els noms
`sif_dev`/`web_dev` són fixtures dins aquest contenidor efímer, necessaris per
exercir el guard de parelles real; **no són connexions als entorns DEV del hosting**.
La capçalera del runner conté les ordres Docker. El job CI reprodueix el mateix
recorregut. No es processen dades reals ni s'utilitzen secrets de hosting.
Els flags sintètics del procés HTTP local desapareixen en aturar-lo.

## Estat i límits

**SUPERADA PER aquest document:** la menció del dossier 07 «43 proves PDO i
MySQL/HTTP NO EXECUTATS» només per a la candidata local aquí identificada.
Els logs i estats dels talls antics continuen sent històrics.

- DOCUMENTAT: contracte i recorregut a [dossier 01](01-manteniment-mapping-web-2026-10-16.md), increment i evidència aquí.
- IMPLEMENTAT: consulta, preview, confirmació MARK_REVIEW/VERIFY_LINK/REPAIR_GROUP,
  historial i recuperació, compostos sobre main en aquesta branca.
- PROVAT: 125 casos locals, incloent 18 amb MySQL/HTTP natius.
- VERIFICAT AL HOSTING / DESPLEGAT: **NO**. Migracions, comptes/grants efectius,
  sessió/ACL acadèmica real, navegador, TLS entre hosts i funcionament conjunt
  amb writer/worker al destí requereixen validació d'entorn.

[Issue #1293](https://github.com/orgmeriemprismacat-del/verifactu/issues/1293)
continua obert al writer compartit: evidència SIF NULL + grup conegut del mateix
origen. No s'ha duplicat ni sobreescrit aquest writer/planner. La política manual
UC-044 rebutja el grup indeterminat i les regressions pròpies ho comproven.
L'origen fiscal erroni es deriva a UC-074, històric a UC-011 i projecció absent
al writer/outbox. Aquests fronts no es declaren tancats aquí.

**Implementació pròpia preparada i provada localment; integració pendent de revisió.**
Cap migració del hosting, canvi de secrets, FTP, activació operativa o desplegament.

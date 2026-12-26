# DEC-INTRA-2023-IDENTITAT-MOODLE-LEGACY-2026-12-25-01

> **SUPERADA PARCIALMENT PER [DEC-INTRA-2023-MOODLE-INDEPENDENT-PAY-2026-12-25-01](DEC-INTRA-2023-MOODLE-INDEPENDENT-PAY-2026-12-25-01.md)**: no es requereix cap revisió manual del campus, ni coincidència de correu, ni bloqueig PAY per Moodle. Es manté la retirada del plugin. La resta és històric.

**ACORDADA (arquitectura):** Meriem, 25/12/2026: «doncs revisa com ho feia la intranet original i adapta la implementació mantenint l'arquitectura existent. elimina la carpeta moodle si no és necessària i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.»

Abast #2208/#2306/#2310, AL-002/003/025, UC-2023 i UC-1764/1765. **SUPERADA** la necessitat del plugin local/prismaidentity de [DEC-INTRA-2023-IDENTITAT-CAMPUS-REMOT-MYISAM-2026-12-25-01](DEC-INTRA-2023-IDENTITAT-CAMPUS-REMOT-MYISAM-2026-12-25-01.md). Es conserva la part MyISAM READ, la projecció acadèmica, el segell causal, els locks, els gates, la revocació PAY i la immutabilitat fiscal/històrica.

## Contrast amb l'original

- `original/intranet/ajax/alumnes/guardarDadesPersonals.php` i `guardarDadesPersonals_ConsultaInformacio.php` deleguen a `Intranet.php::guardarDadesPersonals_resultatCerca` (línia 6099) i `guardarDadesPersonals_modalsresultatCerca` (7473). Ambdós només escriuen WEB mitjançant ConnexioWeb.
- `mostrarTable_Alumnes_CorreuDiferentBDCampus` (20680) llegeix `mdl_user.email` amb `ConnexioMoodle`; `sendMsgAvisCorreuDiferentBDCampus` (20862) comunica discrepàncies a l'alumnat/Secretaria, no canvia el compte Moodle. `ConnexioMoodleAntic` és el connector de l'altre campus.
- No hi ha escriptor de correu Moodle ni invalidació remota de MUC/sessions en aquest circuit original. No es pot prometre invalidació automàtica sense una autoritat nativa disponible ni inferir-la de SQL.

## Implementació candidata amb arquitectura existent

1. Retirar els cinc fitxers del plugin i les sis claus runtime específiques de l'endpoint. Cap fitxer FTP nou al campus. Reutilitzar els dos connectors amb `IntranetLegacyDatabaseConfig` i els bindings de BD DEV ja existents. SELECT preparat de compte, correu, configuració d'identitat i empremta de servidor/BD; validar ambdós campus i descartar duplicats, admin/convidat, comptes no locals, suspesos o eliminats. No UPDATE/DELETE a Moodle ni nou secret/permisos d'escriptura. Requereix SELECT de mdl_user i mdl_config i mysqli mysqlnd; si no disponible, fail closed. No s'infereix que existeixin els campus DEV.
2. En la correcció local, res no canvia. En l'àmbit vinculat, es conserva la validació i es desen journal acadèmic, revocació PAY i segell SIF. Si cal canviar un correu de Moodle, PENDING es conserva com abans, però **no s'invoca cap escriptor ni es reprèn automàticament**. La V12 indica el campus i el correu a revisar.
3. El canvi de correu del compte, revisió/invalidació de sessions i memòria cau si escau es fan amb les eines natives del campus, sense instal·lar cap plugin ni modificar directament les taules. El botó explícit requereix confirmació de l'operador autoritzat amb ACL/CSRF. La intranet torna a llegir els dos campus i comprova correu exacte, compte i empremta d'identitat estable, absència de duplicats, membres i revisió acadèmica exactes abans del segell SUCCESS causal. El segell diferencia lectura DB verificada i sessions/cau declarades per l'operador (no comprovades automàticament). PAY continua bloquejat fins al segell causal; si alguna comprovació falla, no es tanca.
4. Si existeix una operació pendent de l'antic contracte de plugin, no queda automàticament confirmada: conciliació humana específica sense fabricar rebut. No s'ha acreditat que el plugin hagués estat desplegat ni que hi hagi pendents reals.
5. Sense canvi de flags, matrícula històrica, pagador independent, imports, factures o IDPAG. No activar ni desplegar. L'alternativa d'escriure directament mdl_user o eliminar sessions SQL és descartada: no equival a les API natives del campus.

## Estat

Codi candidat DEV sota gates existents. Proves de contracte de lectura i causalitat versionades; PHP/MySQL/Moodle/HTTP, sessions/caches reals i desplegament pendents. No GO per a activació fins a QA física. El mecanisme manual és l'adaptació conservadora, no acredita automatització de sessions/caches. Revalidar permís SELECT i configuració efectiva de cada campus.

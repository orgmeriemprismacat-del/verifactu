# Producció i retorn del circuit transitori

**Estat del 30/12/2026. Mantenir el servei actual.** Preparació de codi i procediment. No s'ha autoritzat desplegar, executar SQL, migrar, canviar rutes, activar flags ni obrir escriptures. La integració a main no canvia els servidors. [Migrador privat](../../sif/private/migration/produccio/README.md) · [Finestra i mesura](MIGRACIO-INCREMENTAL-2026-12-31.md) · [Transició WEB](../05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).

## Què es publica

| Canal | Funció i base prevista | Condició |
|---|---|---|
| WEB | gestio ara, web com a nova base comercial | Només estructura validada de web_pre i negoci real de gestio. Preparar params, secrets i recursos per separat. |
| PAY / SIF | pay.prisma.cat amb factures | Respectar documents, numeració, cobraments, intents, arxiu i cues existents. gestio.factures és la taula històrica d'origen. |
| INTRA | intranet.prisma.cat amb intranet_prisma | Conservar comptes, permisos i sessions segons política. Validar accés a WEB, API PAY i consulta històrica. Sense còpia d'intra_dev. |
| Desenvolupament | intranet-dev amb intra_dev, web_dev, gestio_dev i sif_dev | Mantenir les proves. Separar usuaris de BD, dominis, cookies, claus API, rutes, bústies, directoris, workers i callbacks. Bloquejar accessos creuats des de DEV. |

Són noms de projecte pendents de verificació física. No crear àlies de producció ni duplicar la intranet. Conservar gestio per a l'històric i l'administració que hi continua. Identificar versions compatibles dels tres canals, fitxers privats, dependències i canvis de BD en un manifest immutable amb SHA anterior i candidat per canal. Desplegar només paquets validats. Es pot mantenir el codi actual d'un canal si està provada la compatibilitat. Si la intranet antiga encara escriu a gestio per un circuit que passa a web, mantenir el circuit antic complet fins a adaptar-lo. No deixar dos escriptors de la mateixa operació.

## Condicions per decidir

1. Confirmar amb allotjament un executor privat, disponibilitat de còpies i restauració, temps de resposta i responsable de retorn. Amb FTP sol no es pot donar per fet que hi hagi PHP CLI. Contrastar esquemes, comptes i rutes reals amb el manifest. Verificar permisos mínims, compatibilitat dels lectors antics i disponibilitat del codi anterior.
2. Assajar en entorn segregat amb còpies autoritzades, sense sortides reals. Revisar diferències des del 30/10, incloses modificacions i baixes d'IDs antics. Mesurar càrrega inicial de web, incremental final, documents, conciliació, desplegament i restauració. Els volums DEV no són una mesura de PROD.
3. Per al 31/12 de 00:00 a 23:59 de Madrid hi ha 1.439 minuts. Fixar el límit d'abandonament restant de les 23:59 el temps assajat de retorn, verificació i marge. Si no es coneix aquest temps o el treball restant supera el disponible, ajornar el canvi. Cap inici automàtic a mitjanit.
4. Abans del tall futur registrar última matrícula, IDPAG, factures per emissor i sèrie, cadena fiscal, imports, pagaments i assignacions, ordres Redsys, callbacks, cues i expedients oberts. Aturar nous intents i escriptors del circuit, drenar treball en curs, mantenir recepció durable i deduplicada de notificacions externes. Si això no és possible, ajornar. Preservar les cues sense reenviar correus. Fer còpies consistents xifrades i registrar les empremtes i la prova de restauració. Invalidar l'autorització si canvia el tall.
5. Contrastar el 100% de les taules i excepcions amb el cens del tall, les 62 comprovacions WEB, les baixes, documents originals i rectificatius, cobertura prèvia i nova per ID, ponts per família, totals i saldos per factura, IDPAG i matrícula, preus, titularitats, devolucions, crèdits i ordres sense duplicats. Comprovar íntegrament el contingut de cues i estat fiscal contra el tall. El control de seqüències i recomptes del programa és parcial. Resoldre excepcions abans d'obrir.
6. Amb trànsit tancat comprovar accés i rols, consulta d'alumne, permisos sobre PDF, inscripcions CURS/PACK/GRUP, relacions de factures i comunicació autenticada amb PAY. Provar cobrament, reintents, factura manual, baixes i retorns en assaig aïllat. Cap alta fictícia en producció. Requerir aprovació operativa expressa i un únic escriptor per circuit. Retirar permisos temporals, invalidar rebuts i custodiar informes. Reobrir progressivament amb vigilància de cues, errors i conciliació.

## Retorn

| Moment o incident | Actuació |
|---|---|
| Abans de canviar el trànsit | Aturar el lot, identificar l'última unitat confirmada i posar web candidata en quarantena. Si no hi ha efectes compartits, verificar els pins anteriors i reprendre el servei anterior. |
| Després de canviar rutes sense escriptures reals | Bloquejar entrades, restaurar conjuntament versions, configuracions i rutes anteriors de WEB, PAY i INTRA. Verificar connexions, sessions, lectura de documents i destinació dels workers abans de reobrir. |
| Canvis a factures compartida, confirmació incerta o algun moviment real | Aturar nous moviments. Conservar totes dues versions, arxius i bases. Fer un segon tall i conciliar el delta amb el registre de lots, banc i Redsys. No restaurar damunt del SIF ni eliminar factures, rebobinar seqüències, reemetre o cobrar de nou. Mantenir el servei afectat en lectura fins a reparar endavant o provar compatibilitat amb el codi anterior. |
| Inconsistència fiscal o operació sense titularitat clara | Escalar a responsables tècnic i de facturació. Conservar evidències. Cap ajust fiscal automàtic. |

Per a cada intent conservar DS_ORDER i identificadors idempotents, relacionar cobrament, assignacions, factura i matrícula, confirmar una única aplicació abans de reprendre els callbacks i workers. Reconciliar també correus, Moodle i efectes externs ja produïts. Si hi ha escriptures exclusives de web, cal validar el retorn d'aquest delta abans de permetre de nou escriptures antigues. No hi ha sincronització inversa automàtica. Registrar hora, responsables, diferències i comprovacions de reobertura. El retorn no toca DEV.

# UC-117 · Implementació del preview i dependències de release · 16/10/2026

**Main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Estat global: PARCIAL; no implementació completa de UC-117 ni autorització de merge.**

## Canvis de runtime publicats als fronts propietaris

| Front | Commit propi | Canvi |
| --- | --- | --- |
| #957 | `17be72ff9d72e7105923cfa6703e4875b8740275` | Endpoint personal calcula VALID_NOW amb MySQL, el transmet i el helper el valida estrictament; vigència independent del fus PHP |
| #967 | `fa199061348284b6a1dec7a0f77b1395f8e2deda` | Declara els dos helpers de preview en webRuntimeFiles, preservant el fingerprint i el test concurrent afegit per un altre front |
| #943 | Aquest increment | Contracte de release reconeix webFiles **i** webRuntimeFiles; dossier i evidència es reconcilien |

Head de #967 observat després del nostre commit: `3f4e9596d51999590dc9d7489e152a46ef5d5dee`, descendent amb només un dossier nou addicional. Manifest comprovat: blob `0cb80ee990b9f5621ea12fa7926f84c39b392a50`. No s'ha sobreescrit cap commit concurrent ni fet force push.

**Propietat preservada:** #953 conserva trobades; #957 conserva el preview personal; #967 porta aquest delta de manifest. El candidat de paquet ha d'incorporar les fonts dels previews. La branca #967 sola no és un paquet complet amb aquests helpers. #976 porta un altre delta del manifest i #990 aporta dependències UC107: queda pendent la reconciliació final dels canvis compartits, sense esborrar-ne cap.

## Regla temporal implementada

`promocions.DATAI/DATAF` són TIMESTAMP. L'endpoint ara calcula:

```sql
CASE WHEN DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP
     THEN 1 ELSE 0 END AS VALID_NOW
```

El helper admet l'oferta només si el valor retornat per la BD és l'enter 1 o la cadena canònica "1". Un veredicte absent, NULL, booleà o text no canònic queda denegat. El document i el codi no es retornen; la resposta pública conserva onze camps, amb el quart sempre buit. El nou SELECT llegeix dotze columnes internes, que no s'han de confondre amb el format de resposta.

Això corregeix el FAIL de la regressió UTC de #943. No autentica el document declarat, no reclama el codi, no crea matrícula/factura ni cap pagament.

## Execucions de la continuació

| Prova | Resultat |
| --- | --- |
| Helper personal de #957 | **27/27 PASS** |
| Endpoint PHP complet de #957 amb connector substituït, 8 subprocessos | **8/8 PASS** |
| Regressió UTC de #943 contra #957 corregida | **PASS** |
| Lint endpoint, helper i dos tests de #957 | **4/4 PASS** |
| Contracte preview amb manifest corregit, fonts #953 i #957 | **6/6 PASS** |
| Contracte release del fingerprint de #967 | **7/7 PASS** |
| Guard real #967 amb doble mysqli, mateix runner de #943 | **20/20 PASS** |
| Sintaxi Node del contracte de preview | **PASS** |

Les fixtures de l'endpoint comproven SELECT i nombre de bind_result; no executen MySQL, HTTP, SMTP o sockets. L'overlay és selectiu, no una branca integrada ni un paquet complet. NO EXECUTAT: generació íntegra del paquet, concurrència MySQL, navegador, autenticació/rate-limit, hosting, Redsys/factures/PDF/QR/AEAT i E2E. Els tests d'entorn expressament ajornats continuen ajornats.

## Correcció de la conclusió sobre SMTP previ a INSERT

La reauditoria anterior qualificava massa àmpliament l'SMTP previ al claim com un defecte. **SUPERADA PER aquesta precisió**: la decisió vigent [DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01](../../../00-control/01-governanca/registre-decisions.md) diu que el primer SMTP intern de recuperació de dades "continua precedint els INSERT de la inscripció". Es preserva aquest comportament acordat.

Per tant, **no s'ha de moure en bloc tot SMTP rere el commit ni eliminar la recuperació**. El que queda per verificar és la separació entre recuperació de dades, notificació d'alta confirmada i incidència postcommit. No s'ha modificat `enviarInscripcio.php` ni `MailSMTPComvive.php` en aquest increment; tampoc s'han enviat correus.

## Contracte que impedeix acabar el cicle genèric

El codi actual i el legacy marquen USED=1 en acceptar la matrícula. UC-106 conserva aquesta matrícula encara impagada, sense caducitat automàtica. No hi ha encara una decisió canònica que converteixi aquesta marca en una **reserva fins al cobrament** ni que autoritzi l'alliberament quan falla o s'abandona el TPV.

Abans d'implementar un cicle diferent cal concretar, per als codis UNIQUE, una de dues regles:

| Alternativa per decidir | Efecte concret |
| --- | --- |
| Conservar el consum a l'alta | La matrícula acceptada gasta el codi; un pagament posterior reutilitza matrícula/IDPAG i oferta congelada, sense segona alta ni nou ús |
| Reserva a l'alta i consum després de pagament | La matrícula reté el codi sense disponibilitat per a una altra alta; només passa a consumit quan SIF acredita cobrament íntegre. El TPV KO o TTL no l'allibera ni caduca la matrícula |

**Cap alternativa queda aprovada per aquest document.** La primera conserva el comportament observable; la segona exigeix traça durable de reserva i transició postpagament. No s'ha creat una màquina d'estats sense contracte ni un gestor nominal desconnectat per aparentar completitud. La cancel·lació/restitució, múltiples usos, transferència, combinacions i preu net zero continuen amb el seu contracte particular pendent on no hi hagi regla aprovada. GIFT i NOVICE conserven els seus serveis i no es reconverteixen en cupons UNIQUE.

## Estat de lliurament

DOCUMENTAT i CODIFICAT: correcció temporal i manifest, als SHA anteriors. PROVAT: només execucions locals especificades, amb fonts exactes. INTEGRAT A MAIN: no. DESPLEGAT: no.

Queden el contracte de consum/reserva/restitució, la implementació dels trams genèrics acordats, reconciliació de branques/JS/manifest i les proves d'entorn. **Sense merge, desplegament, FTP, migracions, flags, escriptures fiscals o correus reals.**

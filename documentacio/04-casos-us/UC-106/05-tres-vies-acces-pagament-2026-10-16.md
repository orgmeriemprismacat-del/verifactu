> **Increment de codi posterior, 16/10/2026:** [productors portal/secretaria, autenticació, dependències i proves](07-acces-portal-secretaria-2026-10-16.md). CURS individual implementat en aquesta candidata; selector adaptat dins del front propietari #1004, commit `bdcac772516511504e5c25a7f61389cf8b4d2011`. Ratificació indexada al front #983, commit `912c3d17e8e7e8981b3f9cb3c19201d5ed322b1f`, encara **EN BRANQUES**. **SUPERADA PER aquest increment** la manca dels productors segurs d'aquest abast i el pendent d'indexació del tall anterior. Es conserven els antecedents; integració del menú/portal instal·lat, altres models i proves finals continuen pendents. Cap merge ni desplegament.

# UC-106 · Tres vies d'accés al pagament existent

**ID:** RAT-UC106-TRES-VIES-2026-10-16-01. **Estat funcional: RATIFICADA** per la responsable el 16/10/2026. Confirmació: còpia amb enllaç de pagament; secretaria proporciona l'enllaç generat des de la intranet si es demana; accés des dels cursos del portal de l'alumne. Motiu: conservar el recorregut existent, sense forçar a escollir un únic canal.

**SUPERADA PER aquesta ratificació** qualsevol afirmació d'aquesta auditoria que exigeixi decidir entre secretaria i portal o que presenti les tres vies històriques com a funcionalitat inexistent. No substitueix DEC-UC106-2026-10-16-01: pagament sobre la matrícula i IDPAG originals, sense alta duplicada ni caducitat acadèmica automàtica. UC-115 continua pausada.

## Fonts i recorregut comprovat

Tall main: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Revisió **estàtica**, no comprovació del hosting.

| Via | Font històrica i traça real | Classificació i límit |
| --- | --- | --- |
| Còpia de la inscripció | `original/web/ajax/enviarInscripcio.php`, blob `2c730d9193ff36b698d341e329a8f77273e3f089`: genera URL a L219, substitueix URL_PAGAMENT al text a L231, incorpora text al missatge a L354 i envia via MailSMTPComvive. | Writer canònic existent, adaptat; dependència #990 per journal, receipt i reintent segur. No s'ha provat SMTP. |
| Secretaria / intranet | `original/intranet/ajax/alumnes/mostraModalConsultaInformacio.php`, blob `f2c9e213689aba99902645f8913919efde038d28`, crida `Intranet::modalConsultaInformacio_resultatCerca()`. `original/intranet/Intranet.php`, blob `80ad7ade3df319607e3ce2bcf5a12d9326b4db13`: llegeix inscripció per ID, si pendent > 0 genera URL (L7250–7287) i la mostra al modal (L7447). I usa /pagament/; G/P, /pagaments/. | Generador històric comprovat; pendent de determinar/promoure l'adaptació general amb sessió, rol i consulta actual. #1004 cobreix un handoff USOC en branca, no acredita totes les tipologies. No restaurar guardarEnviarDadesPagament ni escriptures fiscals retirades. |
| Cursos del portal | `original/intranet-alumne/js/meus-cursos.js`, blob `3e836b1d944dac34d5dc949d11177c941973c704`: click .payInsc → GET cursos/obtenirUrlPagament.php amb idPag/tipusInsc → obre URL. Endpoint blob `7978b6f12bfe112e2d2c9a30cce97f368e5ae609` usa objecte de sessió → `IntranetAlumne::obtenirUrlPagament()`. | Pendent de promoció/adaptació. El directori canònic intranet-alumne del tall només conté un fitxer buit: no acredita aplicació executable. |

`original/intranet-alumne/IntranetAlumne.php` blob `cd54ba1ef2b36a1b320e71c11ca82ba1ad9c2ac4`: botons als cursos no acabats (L1045) i acabats (L1603); generador L2947. Comparat amb `codi-drive/intranet-alumne-actual/IntranetAlumne.php` blob `34627ef82f2502aeb47eaad95314cb43f5fe1e77`: el cos d'obtenirUrlPagament és idèntic. Endpoint i JS comparteixen també els SHA originals. La classe completa és diferent; això no prova un defecte. No s'ha copiat cap monòlit ni cap secret.

## Defecte concret a adaptar al portal

El llistat selecciona els cursos de l'usuari, però el generador rep idPag/tipusInsc de GET i només consulta keyEncriptar abans de xifrar-los. **No revalida la titularitat dins del generador ni de l'endpoint revisats.** La presència d'una sessió o d'un botó al llistat no demostra autorització per a un IDPAG manipulat.

La promoció necessita la identitat autenticada del servidor i una lectura vigent de matrícula/tipologia/pendent que autoritzi aquell accés abans d'emetre la credencial; rebutjar IDPAG aliè, matrícula inactiva i model incoherent. PACK/GRUP poden compartir legítimament IDPAG: no copiar la regla d'unicitat de CURS individual a aquests models. Reutilitzar el contracte de PAY i preservar la compatibilitat necessària, sense fer del token una autorització de cobrament ni restaurar criptografia/emissors antics a cegues.

Criteris de prova pendents: mateix alumne i curs; IDPAG d'un altre alumne; sessió absent; baixa acadèmica; deute ja satisfet; tipus alterat; enllaç perdut/caducat; curs acabat encara pendent; G/P segons contracte; entorns WEB/PAY coherents; recuperació sense segona matrícula ni doble càrrec.

## Dependències sense implementació competidora

- #990 a `948475e2c53193938b207dc54d0fa2a4dfeb2087`: journal, receipts i recuperació connectats als writers. Conté la contribució anterior `e71f09b574ba5ba11803bb2d1c9baf7eed9e3707`; no tornar a aquest head antic.
- #1004 a `964b6ed3d56873d1fc829d28116d7c37d17aa736`: substitueix #987 (tancada sense merge), handoff USOC i regeneració des de secretaria en branca. No duplicar LegacyPaymentToken ni el seu consumidor. No extrapolar cobertura USOC al portal complet.
- #957/#963: JS i recorregut ordinari; #954: PACK/GRUP i manifest. Revisar-ne el head abans de qualsevol canvi compartit.
- #983 modifica el registre canònic de decisions. **Pendent d'indexar-hi aquesta ratificació al front propietari**; no s'ha creat una edició competidora del registre. La confirmació queda versionada i indexada en aquest dossier.

## Estat separat

**DOCUMENTAT:** tres vies ratificades i traçades. **IMPLEMENTAT:** fonts històriques i canònic parcial, més desenvolupament dependent en branques; no accés complet dels tres canals acreditat a main. **PASS estàtic:** traça i comparació dels fitxers anteriors. **NO EXECUTAT:** HTTP, autorització amb sessió real, MySQL, SMTP i E2E; respectar ajornament de proves d'entorn fins al final del desenvolupament. No hi ha cap test runtime nou en aquest increment documental.

**UC-106 continua parcial.** La falta d'adaptació segura del portal és treball tècnic, no una elecció funcional pendent. Cap merge, desplegament, FTP, migració ni activació de flags.

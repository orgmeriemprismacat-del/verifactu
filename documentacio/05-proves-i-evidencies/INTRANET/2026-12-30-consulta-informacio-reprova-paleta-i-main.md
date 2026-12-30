# AL-002 · Reprova física de la paleta i reconciliació amb main (30/12/2026)

Abast: revalidació de Consulta informació, no Consulta alumne general. Sessió autenticada de DEV, només lectures, sense desar, generar documents ni operar sobre pagaments. Cap dada identificadora de l'alumne a l'evidència. Cap flag, ACL, configuració privada ni propietari de dades modificat.

## DEV real: comprovacions de la versió servida

La pàgina declara els actius CSS i JS acabats en `info-payment-recovery-20261230-modal-save-review-20261230` (les etapes de #2812 i #2823). No és verificació dels fitxers PHP de #2843 ni de les versions concurrents posteriors.

| Àmbit | Resultat observat |
|---|---|
| Modal V3 | Quatre pestanyes, 980 px d'ample al desktop, scrollWidth de contingut 980 px. Capçalera i Gestió de diners computen rgb(72,106,169) (#486aa9). Botons secundaris, Editar, Consultar descompte, Factures i Dades del curs computen rgb(240,248,255) (#f0f8ff). |
| Curs | En una matrícula ART de novembre 2026 i una històrica GEST de 2014, cinc accessos i les dades d'edició. Quatre accessos Moodle deshabilitats pel servei; a ART «Curs no localitzat al Moodle actual». No s'acredita un cas de vinculació positiva. |
| Dades del curs | Ruta del modal exacta `/curs/mostrar-curs/?any=2026&mes=11&curs=ART`. En sessió autenticada ja retorna «Consulta del curs», edició 2026ART11, les dues fonts acadèmiques separades i les dates d'inici/fi concordants. Es supera el símptoma anterior «Consulta no disponible» per l'edició provada; no s'acredita tota la funcionalitat CUR-002. |
| Dades personals | Pestanya i botó Editar visibles. Lectura de l'editor sense camps, error `AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT`, ref 2441fcb2c517b6ba. Recupera Editar i permet navegar a Inscripció; sense desar. |
| Inscripció | Certificat, GENERAT «No generat», seguiment i baixa visibles. Descompte de la matrícula exacta: Alumne PrisMa, Validat al WEB. Editor falla amb el mateix codi, ref fa2e36f55bb3d9c9; recupera Editar i no manté el modal bloquejat. |
| Pagament | 80,00 € a pagar, 80,00 € WEB, 0,00 € pendent amb estat pendent de conciliació; mètode No disponible i avís TPV parcial. El botó Torna a consultar el pagament reobre exactament la mateixa matrícula i pestanya i manté l'avís quan la font continua parcial. Gestió de diners primari; Factures i Consulta les gestions SIF secundaris. No s'ha afirmat disponibilitat d'edició de Pagament per aquesta matrícula parcial ni fet una operació. |

Les proves de canvi de curs i baixa històrica de [#2810](2026-12-30-consulta-informacio-revalidacio-dev.md) es conserven com a evidència prèvia, no com a noves proves d'aquesta candidata. Tampoc es certifica el desament real, una amplada mòbil o comparació píxel a píxel.

## Main vigent i resolució de la dependència d'auditoria

- #2823, #2833 i #2843 consten integrades. Main `8cc6a2b79817a691428d8d67704b2f7eda3aa5ed`: repetició independent dels fitxers actuals, 63/63 proves focals Node, 10/10 contextuals (async-race, economic-history, full-parity, v12-invoice-route) i `node --check` PASS. No es declara nova prova PHP ni MySQL en aquesta execució.
- [DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01](../../../00-control/01-governanca/DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01.md), incorporada a #2843, supera la part de la decisió anterior que exigia credencial exclusiva. La classe actual ja reutilitza **només** el perfil `SIF_LEGACY_INTRANET_DB` existent amb una sessió autocommit separada i comprovacions d'entorn, schema, taula, InnoDB i preparació de SELECT/INSERT/UPDATE. No exigeix un nou compte ni altera el mecanisme durable, ACL o flags. El codi d'error observat a DEV correspon al runtime anterior del journal. No s'ha de sol·licitar un compte exclusiu per resoldre'l ni retirar controls.
- El canvi de font històrica de factures WEB→GESTIÓ (#2833/#2843) es manté a main. En aquesta execució no es va provar el PDF o històric de factures posterior.
- Main també té noves versions concurrents CSS (`wallet-header-20261230`) i JS (`wallet-usoc-multi-resume-20261230`), preservades sense sobreescriptura. La paleta i controls observats són els del desplegament #2823, no una certificació de tots els canvis concurrents.

## Següent pas operatiu (sense activar flags)

Publicar de manera coordinada els cinc fitxers descrits a l'[evidència #2843](2026-12-30-consulta-informacio-reutilitzacio-intra.md), i també el lector d'històric si #2833 encara no és al hosting. Executar el preflight privat existent per verificar la taula d'auditoria amb el compte INTRA actual, sense mostrar valors de credencials. Provar obertura dels editors i desament/relectura auditable en una matrícula de prova autoritzada. Contrastar el selector TPV amb el propietari de PAY/SIF (#2006) i una matrícula amb vincle Moodle acreditat; no simular dades ni enllaços. Revalidar la candidata després de la publicació efectiva dels fitxers; no es declara desplegada només pel merge.

**GO:** codi transitori integrat, disseny V3 i lectura de les quatre pestanyes físicament verificats en el desplegament #2823, accés CUR-002 comprovat amb ART. **NO GO acceptació completa:** editor auditat a DEV posterior a #2843 i persistència, Moodle positiu, TPV parcial, històric/PDF posterior encara pendents. No es modifiquen fitxers runtime en aquesta PR documental perquè les correccions de codi ja són a main i no s'ha reproduït una regressió nova del codi focal.

# DEC-CUR010-PENDENT-AVIS-SECRETARIA-2026-12-28-01 — Avís intern PENDENT sense tutor

**Data:** 28/12/2026. **Estat:** ACORDADA EXPRESSAMENT per Meriem.

**Origen:** després de confirmar que l'original enviava dos correus dins de la selecció de tutor i que LING no havia generat cap comunicació, es va proposar: «Si vols que Secretaria rebi un avís encara que no hi hagi cap tutor assignat, també ho podem fer, però seria una millora respecte al comportament original.» Meriem respon «1. FEM-HO».

## Regla aprovada

- Quan una edició passa realment a PENDENT (ACTIU o ANUL·LAT → PENDENT pel gestor autoritzat), mantenir els lots existents per a cada tutor actiu elegible: correu corporatiu i resguard de Secretaria. Sense tercer correu.
- Si la selecció transaccional no troba cap tutor elegible (cap assignació o NOM PENDENT), seleccionar exactament un intent de tipus ARCHIVE_PENDING, sense tutor ni alumne fictici. Només al resguard de Secretaria del perfil compartit, amb Reply-To Secretaria. El missatge indica l'edició i que no hi havia tutor elegible en el moment del canvi; no afirma que els alumnes hagin estat avisats.
- Mateix gestor, selecció en memòria i enviament postcommit dins de la mateixa petició amb relectura de l'edició i fence. No enviar si no hi ha commit, si l'estat és obsolet, si ja és PENDENT o si l'operació és incerta. No reobrir LING ni reenviar automàticament casos anteriors. No vincular PAY, generar links ni alterar l'estat de baixes o avisar_tutor/correus d'alumnes pel nou avís intern.
- DEV redirigeix a la bústia QA existent només si el transport està autoritzat; QA no acredita ACK natural. Mateixa ACL, arquitectura i gates, cap flag activat, cap simulació operativa. Es mantenen els avisos dels alumnes a l'apartat corresponent. No es canvien ACTIU, ANUL·LAT, política fiscal ni destinatari natural.

**Motiu:** Secretaria ha de conèixer els canvis encara que no hi hagi tutor. Es descarten un correu intern duplicat per cada canvi amb tutor, destinatari postat pel navegador, un journal paral·lel i reenvia automàticament operacions prèvies.

**SUPERADA PARCIALMENT:** la conservació literal del comportament original de DEC-CUR010-ACTIU-PENDENT-2026-12-15-02 exclusivament quant a l'absència d'avís intern si no hi ha tutor, i l'apartat 3 del [runbook de migració DEV](../../documentacio/07-operacio-i-desplegaments/CUR010-DEV-MIGRACIO-I-AVISOS-2026-12-28.md) quant a aquest mateix cas. Totes les altres decisions i proves mantenen la seva vigència, inclòs el commit acadèmic primer del 16/12.

## Evidència i estat

- Implementació a Cur010ActivationPendingEffects, Cur010ActivationNoticeSnapshot, CourseStatusCommunicationPlanner, IntranetCourseStateManager i JS CUR-010. Clau determinista de l'intent intern, sense dades personals. La UI identifica el lot intern únic i mostra el resultat de comunicacions sense presentar QA com a natural.
- Proves PHP WASM: selecció sense tutor/placeholder, dos tutors, no-op, relectura obsoleta, un únic sobre ARCHIVE redirigit QA i dos sobres originals quan hi ha tutor, sense PAY ni escriptures d'ACK natural, composició transaccional, planner, contracte UI i envelope PASS. Node syntax PASS.
- MySQL, SMTP/QA i desplegament físic de DEV no verificats. La migració d'anul·lació continua pendent físicament. No es toca DDL ni flags.

# UC071 — Represa del punt de control verificat · 29/12/2026

**Abast:** AL-010/AL-011; correcció de la recuperació i vista V9.25.
Continua DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01 i el contracte del diari
UC071 existent. No nova regla fiscal ni autorització. El nou propietari
natiu FAC044 (#2718/#2719) continua exigint acreditació real; no el
modifiquem ni hi afegim cap prova simulada de producció.

- Abans, una fila impagada històrica COMPLETE sense resguard final podia
  projectar-se com UNPAID_NOTICE_PENDING amb botó Reprèn, però l'executor
  no podia avançar-la. Tant per a pagades/fiscals com per a impagades, COMPLETE
  només es presenta verificat amb el resguard natiu i la relació de destí.
  Absència, JSON invàlid o prova no coincident deixa REVIEW, sense represa.
- Una sol·licitud encara no preparada amb estat d'origen no elegible,
  certificat generat o baixa en tràmit no s'executa; no es cancel·la el
  diari ni es crea una altra sol·licitud. Fase desconeguda o incompatible
  amb la preparació = conciliació, no reexecució. Els punts PAY, Moodle,
  preparació fiscal i avisos reals admesos pels propietaris es mantenen.
- El mateix resultat governa el POST de represa/confirmació idempotent.
  Després d'un error d'avanç, només es rellegeix el punt persistent amb una
  connexió qualificada nova, després d'intentar rollback local. Si el
  resultat és verificat i recuperable, es conserva la fase i es demana
  revisió; si no es pot rellegir el diari, el modal no permet repetir sense
  reobrir-lo. No es reintenta cap operació automàticament.
- Vista V9.25: missatges específics en les mateixes alertes, conserva shell,
  icones, paleta, import i botons acordats. Cap refosa del CSS o altres
  apartats. Únic canvi a la pàgina compartida: versió JS UC071.

**PROVAT:** Node `--check`, `course-change-v9-read-review.cjs` i
`course-change-v9-partition.cjs` PASS; regressió DOM sense BD dels estats
terminals, font canviada, error de relectura, avís real pendent i represa
de Moodle. Proves PHP sense BD ampliades, no executades (PHP no disponible
a l'entorn de treball). No hi ha proves d'efectes físics.

**DEV:** última comprovació autenticada 28/12 a la 9.21 (disseny, selecció,
càlcul ordinari i previsualització observats). V9.25 no desplegada ni
validada. Tarifa 40 h INVALID i perfil d'escriptura WEB absent; acreditació
FAC044 real encara requerida. Historial de pagament, Moodle, correus,
cobraments/traspassos i confirmació final no acreditats de punta a punta.
NO GO operatiu fins a desplegament autoritzat, auditoria real de
`php intranet/scripts/audit-course-change-dev.php 40`, qualificació dels
propietaris i prova executiva en DEV. Cap flag, permís, migració o secret
modificat.

## Revalidació autenticada DEV · 29/12/2026 després de #2721

- Recàrrega real amb sessió iniciada: asset **9.24-uc071** (la nova 9.25 encara NV). No s'assumeix la versió dels PHP pel sol asset.
- Modal real: capçalera RGB(72,106,169), secundaris RGB(240,248,255), quatre títols amb una icona i creu; el text d'historial està disponible. Moodle indica «Accés a Moodle pendent de comprovar · Grup A (WEB)», no dedueix la baixa ni afirma accés real.
- Matrícula individual 40 h sense cobrament: any 2027, abril, 15 cursos, destí i tarifa d'alumne 80,00 €, ordinària 90,00 €, total i pendent 80,00 €. Tipus 4 encara mostra «L’import de la tarifa de gestió no és vàlid. Cal revisar el valor del paràmetre vigent a Intranet.» Continuar desactivat. Tipus 0, Continuar habilitat i revisió definitiva PASS; «Falta configurar el perfil d’escriptura de Canvi de curs a WEB.» Confirmació desactivada.
- Previsualització del correu a l'alumne generada i panell desplegable amb document de previsualització; no s'ha enviat res. Tutors encara pendents d'assignar, cap prova d'entrega SMTP.
- Dues consultes individuals addicionals: matrícula impagada 56,00 € i matrícula amb TPV pagat 80,00 €, reserva FAC044 en incidència, reservat i autoritzat 80,00 €, retornat zero. Ambdues mostren «Sense gestions de pagament registrades», no un error de lectura d'historial; no és prova d'historial poblat ni d'acreditació de fons traspassables.
- Cap matrícula confirmada ni canvi a WEB, PAY, SIF, Moodle o correus. V9.25 i la represa física continuen NV; NO GO operatiu per tarifa, perfil WEB i cobertura real FAC044.

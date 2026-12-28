# UC071 — Coincidència exacta de durada i tarifa de gestió · 28/12/2026

**Abast:** AL-010/AL-011, correcció del lector de despeses. Complement tècnic
de DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01; cap nova regla econòmica.
Manté el disseny V9, el shell, els propietaris i els gates vigents.

El lector anterior comparava tres claus textuals. Una durada de WEB `40`
no necessàriament trobava una clau INTRA `40.00` o `40,0000`; també podia
ometre una segona fila vigent equivalent i acceptar una tarifa ambigua.
La consulta preparada continua exclusivament a `ConnexioIntranet` / `params`,
`PARAM=despeses-gestio` amb el mateix interval de vigència. La coincidència
és decimal exacta, per text canònic; no aproxima durades ni imports.
Es rebutja més d'una fila coincident, encara que tingui el mateix import,
i es limita la lectura a 1001 files (més de 1000 és incidència).
Un VALOR nul d'una fila existent és INVALID, no MISSING. Es conserva el
parser d'import en cèntims i el diagnòstic de format sense divulgar dades.
No hi ha cap canvi del càlcul, titularitat, factura, executor o flags.

- **IMPLEMENTAT:** codi i regressions PHP sense BD; test de decimals, zeros,
  imports nuls, absència i duplicats de clau. No s'ha introduït cap tarifa.
- **PROVAT:** Node del circuit V9 (vegeu resultats del PR); PHP no disponible
  en aquest entorn, regressió PHP i consulta MySQL encara NV.
- **DEV:** darrera observació efectiva V9.21, tarifa 40 h INVALID i
  WRITER_PROFILE_MISSING. No s'ha acreditat que aquesta correcció resolgui
  exactament el format de la tarifa real. V9.22–V9.24 i aquesta correcció
  no estan verificades al hosting. Historial de condicions de pagament i
  confirmació completa tampoc acreditats.
- **NO GO:** obtenir el resultat read-only de
  `php intranet/scripts/audit-course-change-dev.php 40` al hosting DEV,
  qualificar l'escriptor i els propietaris; validar casos reals amb dades
  QA, sense activar cap flag ni desplegar des d'aquest PR.

## Revalidació autenticada DEV posterior a #2715

- Accés recuperat i asset observat **9.21-uc071**, no 9.24 ni prova d'execució del PHP integrat a #2715. Cap desplegament fet.
- Modal real: capçalera RGB(72,106,169), creu de tancament, secundaris RGB(240,248,255), quatre títols amb icona, historial amb icona, camp de curs de destí únic i panell econòmic amb ajust. Moodle mostra accés pendent de comprovació, no retirada deduïda. Sense banda genèrica al formulari.
- Matrícula individual de 40 h sense cobrament: any 2027, abril, catàleg real de 15 cursos, selecció de destí i dates PASS, tarifa d'alumne 80,00 €, ordinària 90,00 €, total i pendent 80,00 €. Tipus 4: missatge `L’import de la tarifa de gestió no és vàlid. Cal revisar el valor del paràmetre vigent a Intranet.` Tipus 0: Continuar habilitat, revisió origen/destí, efectes PAY/Moodle, previsualització de correu amb enviament desactivat. Botó final desactivat: `Falta configurar el perfil d’escriptura de Canvi de curs a WEB.`
- Matrícula de QA amb pagament TPV 80,00 € i expedient FAC044 en incidència; reservat/autoritzat 80,00 €, retornat zero. Previsualització del destí: `Revisa l’expedient de devolució abans de traspassar imports.` Continuar desactivat. No s'ha convertit una reserva en diners traspassables.
- Tancades les revisions sense confirmar, sense desar canvis ni enviar correus. No s'ha provat cap execució, cobrament, traspàs, rectificativa ni canvi Moodle real. No s'ha acreditat disponibilitat d'historial complet. **NO GO** operatiu: revisar la tarifa real i el perfil dedicat amb l'auditoria CLI i desplegar el codi revisat quan s'autoritzi.

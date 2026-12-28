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

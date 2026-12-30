# Revalidació WEB/PAY DEV — 30/12/2026

**Abast:** mode transitori, cap flag activat, cap cobrament bancari executat, cap simulació de callback. Proves de formulari amb dades sintètiques de QA.

| Circuit | Evidència real | Estat |
|---|---|---|
| CURS ordinari | Alta anterior 125472, IDPAG 3000065 | Alta verificada anteriorment; cobrament no verificat en aquesta ronda |
| CURS fraccionat | Reobertura de la confirmació PAY DEV, 70 EUR pendents; sol·licitud OTP real mostra camp i instrucció de correu | Enllaç i sol·licitud de codi verificats; recepció/validació del codi i pagament pendents |
| PACK | POST real, HTTP 409, ref. 868988a956bc51ff | Incert; no repetir ni suprimir intent; manca log d'aquesta referència i conciliació de matrícula |
| GRUP | Sessió nova: primer participant incorporat, segon retorna resultat incert; recuperació de vista no desbloqueja la pantalla | Alta final no verificada; recuperació específica implementada |
| REGAL | Darrera evidència prèvia ref. b1b777447e318df8, SIF_GIFT_LEGACY_DRAIN_INCOMPLETE abans de reserva | No acreditat desbloqueig: el gate exigeix cutover i drain quan la tanca comuna està activa. No modificar flags ni obrir callbacks retirats; cal verificar evidència efectiva de drain i una via de cobrament admesa abans de nova reserva. |

## Correcció GRUP

Recuperació explícita de la llista de sessió via POST/CSRF sense reconstruir el curs i sense reemetre un POST de participant, modificar cap rebut, reserva o inscripció. El resultat autoritatiu (igual o superior al recompte ja reconegut) s'ha de revisar abans de seguir; una resposta absent, antiga o regressiva manté el bloqueig. Es conserva la protecció de l'alta final i l'ACK després de persistència. Mirall privat PAY i SHA-256 actualitzats.

Provat localment: PHP 8.3 parse de les dues rutes; node --check dels dos scripts; test de regressió pur `node web/tests/uc118_roster_read_recovery_no_db.cjs`; dues empremtes del manifest correctes. No és una prova de desplegament ni de cobrament; pendent FTP i revalidació real del grup.

No afecta la funcionalitat de la intranet ni modifica criteri fiscal, cutover, OTP, HMAC, configuració efectiva, SMTP o BD. No requereix migracions. Manté les decisions de transició, conciliació i idempotència.

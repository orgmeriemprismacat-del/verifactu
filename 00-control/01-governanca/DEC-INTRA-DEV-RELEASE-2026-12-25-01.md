# DEC-INTRA-DEV-RELEASE-2026-12-25-01 — Release opt-in del workspace vinculat i entrada Passar pagaments

**ACORDADA expressament per Meriem, 25/12/2026:** «doncs resol tots els bloquejos de release de DEV i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag. Després indica'm exactament quins flags haig de tenir a 1 a cada runtime-secrets.»

## Abast i motiu
- Preparar l'accés DEV als terminals vinculats ja implementats (UC004, UC023 primera/posterior, cobrament sobre factura, compartits, històrics, rectificatives, TPV, correu i recuperació), sense promoure l'emissor llegat ni un contracte de cobrament alternatiu.
- **SUPERADA PARCIALMENT**, únicament per a l'entrada de DEV i l'admissió opt-in del workspace canònic, la decisió de preservar incondicionalment els 503 de Passar pagaments i els terminals vinculats de la reconciliació #1954 del 21/12. Es preserven els 503 dels AJAX genèrics antics, les rutes de registre bancari/fiscal sense workspace i els controls PRE/PROD. La ruta Passar pagaments verifica el seu ACL d'edició i redirigeix al workspace actual, que torna a verificar el seu ACL i CSRF. No es recupera la pantalla antiga amb dependències JS/fragment absents ni es reobre la via de saldos.
- A PAY s'afegeix **només** el switch de release `SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED` (0 a la mostra; absent/OFF denega). El gate DEV exigeix SIF_ENV, 0 explícit AEAT/QR, gate transversal comú, tall CURS i drenatge real, scope concret, configuració coincident i els controls de cada consumidor. HMAC, HTTPS host DEV, identitat física de BD, ACL viu exacte, rol d'operació, fingerprints, evidències i idempotència es conserven. Els valors PRE/PROD no obren DEV ni a la inversa.
- L'admissió de PAY revalida el rol de l'operador i l'ACL exacta del workspace per a noves mutacions vinculades DEV. Un rol normalitzat que no es pugui verificar a la fila vigent es denega. STATUS/recent continuen de lectura i els errors postcommit no autoritzen un segon cobrament.
- La protecció transversal reforçada PAY (lease sobre WEB i SIF/CURS/FLOW) s'aplica al nou release DEV quan s'activa conjuntament la porta mestra i les garanties reals; gate antic de DEV no s'inventa ni es qualifica automàticament.
- No s'activa cap flag efectiu, cap SMTP, AEAT, QR, saldo, escriptor llegat, cron, migració o desplegament. No s'autoritzen les operacions amb dades/TPV reals.

## Alternatives descartades
Posar TERMINAL_RELEASED a true per a tots els entorns; obrir les rutes antigues només perquè existeix codi; declarar drenatge per conveniència; substituir secrets/ACL, saltar les comprovacions de bloqueig o suprimir les garanties originals per evitar 503.

## Evidència i límits
Codi candidat revisat a partir de main `b5192501b9d17e2ce838599451e3d710ab68b658`, conciliació de l'inventari amb el main posterior. Node local: dev-linked-release-no-db, manual-workspace-uc023-execution-boundary, manual-workspace-uc004-later-atomic-boundary, manual-workspace-uc004-later-boundary i uc002-composed-release-fences PASS (5 scripts, estàtics). Matriu PHP ampliada i proves de contracte preparades però PHP CLI no disponible en l'executor. Sense QA física de MySQL8/HTTP/HMAC/concurrència/hosting/SMTP/Redsys; **NO GO operatiu** fins a preflight i proves de l'entorn aïllat. PENDENT VALIDACIÓ FISCAL del tractament del període transitori, inalterada.

[Guia de configuració DEV per canal i precondicions](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-RELEASE-FLAGS-2026-12-25.md).

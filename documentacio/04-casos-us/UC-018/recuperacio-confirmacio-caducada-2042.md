# UC-018 — Recuperació de confirmació caducada (#2042)

## Candidata parcial, sense ruta pública
El lector intern GiftRedemptionConfirmationRecoveryReader comprova únicament evidència existent: matrícula WEB vinculada a regal.USAT, identitat canònica del destinatari, dret CONSUMED, operació COMPLETED, compra i CHARGE confirmats, assignació de fons específica no revertida. Retorna només ID i estat, o null. No invoca redeem(), no emet token, no envia correu, no altera TTL ni cap registre fiscal o acadèmic.

## Integració pendent
- Secretaria/Intranet: aplicar permís explícit de recuperació, verificar titularitat amb procediment aprovat independentment del DNI/correu/codi, construir party key a partir de la identitat verificada, no d'un paràmetre lliure. Auditar actor, resultat i referència interna sense credencials ni PII en logs. Només després facilitar resguard existent per canal autoritzat.
- Si es decideix autoservei, OTP de propòsit UC-018 al correu registrat del destinatari, resposta neutra, rate limit, caducitat, repte d'un sol ús i revalidació al moment de reemissió; no reutilitzar OTP comprador. No acceptar bearer caducat. No connectar encara el lector a cap endpoint públic.
- Si no hi ha evidència inequívoca o existeix reversió, derivar a revisió manual; no reconstruir ni corregir registres en aquesta consulta. Les dades llegades i els canvis acadèmics posteriors poden impedir la verificació automàtica.
- La lectura de dues BD no és una transacció distribuïda; revalidar abans de lliurar el document. La recuperació no implica certificar estat acadèmic actual ni lliurament SMTP.

## QA ajornada
Provar token caducat, titular correcte/incorrecte, codi filtrat, matrícula no consumida, assignació absent/revertida, desajust d'identitat, múltiples registres, SIF/WEB no disponible, repeticions i concurrència, no mutacions. Validar SQL real MySQL8 i permisos Intranet, HTTP i proves de regressió quan es reprengui QA. Cap test executat, cap desplegament, ni activació. #2042 continua oberta.

## Segon tall 28/11/2026 — via Secretaria implementada en branca

Preval sobre l'apartat Integració pendent anterior: s'ha incorporat a Gestió REGAL existent, amb ACL VIEW+EDIT, sessió actual, CSRF, origen DEV, rols dedicats i verificació humana amb referència interna. El SIF revalida el dret consumit, la vinculació de matrícula, titularitat i assignació; emet un nou giftconf2 (900 s), fragment/POST existent, i registra auditoria abans de retornar el bearer. HMAC dedicat INTRA–PAY, independent del general; cap OTP públic ni correu nou. No es modifica TTL comercial ni matrícula, factura, dret o moviment. L'enllaç no acredita SMTP. Decisió: [DEC-UC018-RECUPERACIO-SECRETARIA-2026-11-28-01](../../../00-control/01-governanca/DEC-UC018-RECUPERACIO-SECRETARIA-2026-11-28-01.md). Els dos gates estan OFF per defecte; cal configurar rols i secrets privats, acreditar el procediment humà de verificació i conciliar amb les altres PR de gestió REGAL. Proves ajornades, no integrat ni desplegat. No es recupera el correu original ni un resguard PDF nou.

## Conciliació amb main i preparació DEV — 28/11/2026

Merge de branca `1ba5c1c9518bfd328a120fbe0ecec5cbb9a8eec8`, contra main `82e22eaa6e88d99e603440f487b450c2555e255c`. S'han preservat els 28 commits nous: els cinc fitxers modificats tenien el mateix blob al merge-base i a main; els quatre fitxers afegits no existien a main. Arbre creat sobre el de main amb únicament els nou blobs revisats. Comparació posterior: 13 ahead, 0 behind, nou paths. No s'ha fusionat a main.

### Preflight de permisos (només lectura, intra_dev)

```sql
SELECT DATABASE() AS bd;
SELECT URL, ROLS_VISUALITZAR, ROLS_EDITAR
FROM apartats
WHERE BINARY URL = BINARY '/regals-gestio.php';
```

Exigir una sola fila. Confirmar amb la responsable els IDs numèrics actuals de Secretaria amb VIEW+EDIT d'aquest apartat, sense deduir permisos pel nom de rol ni copiar rols de facturació. No fer UPDATE ni INSERT de permisos; la matriu actual no s'ha pogut verificar contra la BD live. La via normalitzada RBAC continua denegada per la porta existent de REGAL fins a conciliació de la política corresponent.

### Configuració privada, sense activació

INTRA-DEV (afegir al fitxer privat, sense substituir configuració existent):

```ini
INTRA_UC018_CONFIRMATION_RECOVERY_ENABLED=0
SIF_UC018_CONFIRMATION_RECOVERY_ROLES=""
SIF_UC018_RECOVERY_KEY_ID=""
SIF_UC018_RECOVERY_SECRET=""
```

PAY-DEV:

```ini
SIF_UC018_CONFIRMATION_RECOVERY_ENABLED=0
SIF_UC018_CONFIRMATION_RECOVERY_ROLES=""
SIF_UC018_RECOVERY_KEY_ID=""
SIF_UC018_RECOVERY_SECRET=""
```

Omplir en privat els mateixos rols autoritzats i el mateix parell HMAC dedicat als dos entorns DEV; generar secret aleatori de 32 bytes o més (p. ex. representació hexadecimal de 64 caràcters). No reutilitzar el secret o ID general; no afegir-lo a WEB. Preservar el secret existent de token giftconf2 a PAY. El loader INTRA admet explícitament els quatre camps i PAY admet SIF_*. La porta de Gestió REGAL existent ha d'estar disponible, no s'activa aquí. El gate públic del token utilitza fragment/POST i la còpia privada existent, sense modificar el manifest de checkout. No copiar cap valor real al repositori ni modificar runtime.

Pendent de QA: verificar el recorregut complet de forma controlada (sessió, ACL, titularitat humana, HMAC, consum, audit, fragment/POST, expiració, concurrència i no mutacions), confirmar rols i política de verificació. GitHub retorna mergeable=false a l'última consulta malgrat 0 behind; no afirmar que està autoritzada la fusió. Proves natives i Actions no executats.

## Seguiment postintegració #2080 — 28/11/2026

La #2080 és a main (merge 4cafd54368dacd10dde0ef3dfc71d9363ff991c9). Aquesta millora conserva la ruta de recuperació independent: no depèn de #1956 ni del lector informatiu de #2030. Es compten tots els vincles USAT abans dels predicats d'elegibilitat, s'exigeix compra/destí/dret i esdeveniment CONSUME inequívocs i es rellegeix el WEB abans de lliurar evidència. Les matrícules I/R derivades d'un canvi de curs no són un consum nou. La lectura informativa no autoritza una reemissió; només la verificació reforçada de #2080 i el permís dedicat. Proves de regressió preparades; QA, permisos, secrets, gates i activació pendents. Cap canvi de dades, SMTP ni TTL comercial.

## Estat consolidat i checklist preactivació — 28/11/2026

Preval sobre els estats històrics de branca: #2080 i #2096 integrades a main (4cafd543 i c0ab129b). La #1956 continua independent (lector informatiu #2030). No s'ha desplegat ni validat l'entorn live. No cal fusionar #1956 per recuperar una confirmació des de Gestió REGAL.

### Ordre de preparació (sense activar)

1. Confirmar que el codi desplegable correspon a main revisat i que existeix la ruta privada de Gestió REGAL. Comprovar PHP, configuració privada fora de public i còpia privada del token canònic; no publicar secrets.
2. A intra_dev, executar el SELECT d'ACL anterior. La ruta canònica de permisos és /regals-gestio.php, no la URL de navegació /regals/gestio/. Els camps ROLS_VISUALITZAR i ROLS_EDITAR separen IDs amb |; l'allowlist específica de recuperació els separa amb coma. Confirmar els rols reals amb la responsable; cal VIEW i EDIT de la sessió actual i almenys un rol específic. No assumir que tots els editors són Secretaria. Si INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED és truthy en PHP, la porta actual denega; no desactivar RBAC per saltar el control.
3. Executar per separat els diagnòstics SELECT-only de web_dev i sif_dev: web/database/diagnostics/UC018_RECOVERY_READ_ONLY_20261128.sql i sif/database/diagnostics/UC018_RECOVERY_READ_ONLY_20261128.sql. Primer validar esquema/columnes i índexs; aturar-se si hi ha discrepàncies. Les xifres són agregades i no autoritzen cap cas individual ni cap backfill. No executar en PROD ni compartir dades personals.
4. Mantenir INTRA_GIFT_CARD_RECOVERY_ENABLED i INTRA_UC018_CONFIRMATION_RECOVERY_ENABLED segons governança (no obrir Gestió REGAL per aquest pas), i SIF_UC018_CONFIRMATION_RECOVERY_ENABLED=0. Preparar allowlist i parell HMAC dedicat privat en INTRA/PAY, sense mostrar valors. Verificar coincidència de configuració entre entorns per operador autoritzat, no registrar secrets ni canviar el secret giftconf2 existent. Els flags OFF de la recuperació són obligatoris fins autorització de QA.
5. Confirmar procediment humà de titularitat independent de DNI/codi/correu: referència interna no personal, verificació de titularitat i canal de lliurament autoritzat. Si no es pot verificar, derivar a revisió; cap reemissió.

### Matriu mínima d'acceptació quan es reprengui QA

| Cas | Resultat esperat |
|---|---|
| Gates OFF, clau absent o clau general | Denegació, cap token |
| Sense VIEW/EDIT, rol dedicat absent, CSRF/origen incorrecte o sessió caducada | Denegació, cap token |
| HMAC invàlid o replay amb mateix request ID | Denegació, cap token |
| Titularitat no comprovada, identitat incorrecta, codi filtrat o token caducat aportat com a credencial | Denegació, cap token |
| Duplicat USAT inclòs no elegible, compra/dret/destí duplicat o CONSUME absent | Denegació, cap token |
| Cobrament/assignació absent o revertida, canvi de matrícula, indisponibilitat WEB/SIF | Denegació, cap token |
| Audit INSERT fallit | Cap token retornat |
| Consum original inequívoc i titular verificat | Enllaç de lectura nou, auditoria, 900 s; cap altra matrícula, cobrament o factura |
| Reintents i pestanyes, pèrdua de resposta, caducitat, sortida de pàgina | No repetir bescanvi; token expira, no restaurar credencial obsoleta |

Revisar abans/després que les úniques escriptures previstes són journal HMAC i auditoria. No enviar SMTP, no reemetre factura, no modificar drets, saldos, USAT o caducitat comercial. Els diagnòstics i la matriu no s'han executat. QA i activació requeriran autorització separada.

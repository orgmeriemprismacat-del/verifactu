# UC-111 #1109 — CLI de recuperació, remesa coherent i USUARI zero

27/10/2026 (Europe/Madrid). Continuació expressa «continua amb la implementacio».
[Encàrrec i límits](../../../00-control/01-governanca/DEC-UC111-CONTINUACIO-RECOVERY-2026-10-27-01.md).
Partida `d4bd3b80a`; main `159745089` incorporat només dins de la branca al
merge `3b540d524`. L'únic conflicte era documental: es conserven els registres
UC075 i UC111. La confirmació DNI/NIE i EXEMPT/0.00/E1 es manté.

## Implementació efectiva

### Consulta explícita de recuperació

Nova entrada `web/scripts/inspect-uc111-jasom-recovery.php`, amb
`--inspect --id=<ID_INSC>` estrictes, entorn DEV/TEST i gate de recovery existent.
Sense opció explícita o amb el gate OFF falla abans de BD. Arguments duplicats,
IDs no canònics/desbordats i `--retry` es rebutgen. No hi ha scheduler, endpoint
HTTP, ACK, alliberament de claims ni reintent de staging.

Carrega el client #1018 només del seu path canònic fix. Com que continua absent,
la CLI falla abans d'obrir WEB. No es copia ni substitueix el client del front
propietari. Amb dependències disponibles, reutilitza el preview existent i
retorna només classificació/manual_review: exit 0 si no hi ha acció, 4 si cal
revisió, 3 per indisponibilitat, 2 per arguments invàlids. Cap document, preu,
UUID, credencial o text del driver a la sortida.

`Uc111JasomStageWebConnection` concentra la connexió dedicada emprada per les
dues CLI: la frontera de host/esquema existent es valida abans del constructor;
charset i DATABASE()/autocommit reals després, amb cardinalitat exacta i cleanup
davant errors. No modifica sessió, esquema ni configuració. El servei de
recuperació aplica el guard Performance Schema existent abans/després de PAY.

### Continuïtat durant el lookup

El preview abans comparava només estat tècnic/origen. Ara el mateix SELECT
porta també número/tipus/país de document, nom/cognoms, USUARI, any/edició,
net/tipus/validació de descompte, estat acadèmic i snapshot comercial. Un
testimoni opac d'aquests valors es compara entre les dues lectures. Canvien
durant el lookup → falla sense classificació favorable ni segona petició.

És **continuïtat**, no aprovació d'identitat/preu: no genera una clau de persona,
no recalcula imports i admet observar estats de Secretaria avançats o històrics
NULL sense qualificar-los com a nova autoritat. El lookup #1018 només retorna
estat/UUIDs; no aporta una nova prova del snapshot fiscal acceptat. Per això no
s'implementa ACK automàtic ni reenviament a partir d'aquesta consulta. El PAY
lookup pot registrar auditoria interna d'autenticació; la CLI no modifica WEB.

### Selecció de remesa i compatibilitat UC087

`Uc111JasomStageBatchProcessor` comprova ara la sessió **abans de seleccionar** i
després de completar la selecció, fins i tot si és buida. Bufferitza el resultat
i exigeix num_rows, final de fetch sense errno i nombre real de files concordant
abans de despatxar la primera. Una lectura parcial no passa a PAY. Els límits,
ordre, CAS i política de reintents/incertesa vigents es preserven.

El testimoni acadèmic ja no exigeix USUARI positiu: UC087 conserva zero per als
dígits buits/tots zero. Accepta la representació canònica del rang INT existent,
inclòs zero, però continua detectant-ne canvis. No reconstrueix identitat a partir
del compte. Provat DNI vàlid `00000000T` amb compte zero i clau de persona completa
independent. No concedeix accés al campus ni inventa un username.

## Proves executades

[Ordres, sortides i 50 blobs exactes](../../05-proves-i-evidencies/UC-111/2026-10-27-recovery-cli-offline.txt).
Contenidor local sense xarxa i muntatges només lectura:

- PHP 8.4.24 `-n`: **50 lints i 23 runners WEB UC111**, exit 0.
- Remesa 78 PASS; testimoni acadèmic 89 PASS; connexió dedicada 27 PASS.
- CLI de consulta real: 18 casos de rebuig abans de BD. No s'ha executat la CLI
  positiva amb MySQL real ni el client al canal canònic.
- Preview/origen: 99 + 71 PASS, incloent canvis dels tretze camps de continuïtat.
- Factory real amb política aprovada: 15 PASS; DNI/NIE 77 PASS; fiscalitat 21 PASS;
  preu/outbox/lector 94 PASS. Classes de negoci reals, SQL simulat.
- Composició amb client HMAC #1018 real: **63 PASS**. Afegeix preview amb lookup
  signat, ACK concordant i document alterat durant lookup, sense degradar ACK
  ni reenviar staging. cURL/mysqli/sessió/testimoni acadèmic són dobles en aquesta
  composició; les classes reals tenen els seus runners independents.
- Regressions PHP pricing 33+19+10+21 PASS; selection/admission UC020b i validador
  UC087 executats. Node 39+27 PASS estructurals. SIF pur PHP 8.4.27: journal 10/10,
  recipient 13/13. No sumar comprovacions compartides com a cobertura independent.

**No executats:** MySQL real/Performance Schema/permisos/dues sessions,
HTTP/TLS/HMAC d'entorn, hosting, E2E, DDL/migracions, SMTP, Redsys o fiscalitat real.
El workflow s'amplia per cobrir la CLI nova; CI remota es verifica separadament
i no s'acredita a partir dels PASS locals.

## Estat i dependències

Implementació, proves offline i traça completades per aquest lot. Les dades de
negoci del proveïdor ja estan resoltes; #1018 continua OPEN/DRAFT i separada.
Esquemes UC111/UC087 preparats, no aplicats; gates sense activar. Secretaria #915,
custòdia #965/#1044, grants #1046 i qualificació real conserven els seus fronts.
Validació fiscal d'entorn quan pertoqui, sense afirmar dictamen extern.

DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT: sí. VERIFICAT AL HOSTING / DESPLEGAT:
no. Cap merge a main, migració executada, flag operatiu, correu o operació real.

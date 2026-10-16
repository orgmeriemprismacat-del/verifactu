# UC-107 · Extensió aplicada a TALLER i coordinació dels pendents

> **SUPERADA PARCIALMENT PER [08 · replay privat i escriptors compartits](08-replay-privat-i-escriptors-compartits-2026-10-16.md)** pel que fa al journal, recuperació, precheck, clients i aplicació als fronts propietaris. Històric preservat; no és estat de main.

**Candidata #990 / PARCIAL / NO-GO.** Continuació autoritzada per la responsable
amb «aplica». No s'interpreta com autorització de merge, desplegament, FTP,
migracions ni flags. `main` reconsultat sense canvis:
`b33d94f703ebfa86b2d2e3a61f114433cc859b9c`.
Head inicial de #990: `c3029ba0ee6049ab15b9516470693e4dfeb87683`.

## Canvi executable

`web/ajax/enviarInscripcioTaller.php` adopta el mateix
Uc107EnrollmentWriteScope dels writers ordinari i USOC. El DNI és el valor
normalitzat que es persistirà, CURS és codiTaller i ANY/MES provenen de
`info_taller` al servidor, no d'una edició enviada pel navegador.

Ordre efectiu: lectura de l'edició → lock acadèmic i consulta actual 0/1 →
reserva IDPAG → correus previs heretats → BEGIN → INSERT comprovat i ID positiu →
comprovació de propietat → COMMIT → confirmació i unlock → auxiliars/correus →
resposta de token. La resposta porta no-store.

En duplicat o fallada del lock, no hi ha una nova reserva IDPAG, SMTP o INSERT.
Els errors de persistència, lock o auxiliars postcommit van a un 409 genèric
que demana revisió de secretaria. El catch tracta Throwable, intenta rollback
abans de l'unlock i tanca la connexió. No exposa ID ni token d'una alta existent.
Es corregeixen també els tres usos de num_rows() pel contracte natiu de mysqli.

La consulta SQL del nou scope ara conserva les lletres/valors reals que
persistirà el writer. La normalització majúscula continua servint per calcular
el hash del lock. Això evita que una consulta forçada a majúscules no trobi
una fila minúscula en un schema sensible a caixa. Un lock més ampli serialitza
dues claus diferents en aquell schema, però la comparació SQL continua decidint
segons el collation real; no es redefineix la identitat de negoci.

## Fonts i procedència

| Font de TALLER al tall | Blob revisat | Classificació |
| --- | --- | --- |
| web/ajax/enviarInscripcioTaller.php | d0ed15ac52ee8da53a12b3f1c941c07f3d16f29b | Adaptat a #990 a partir de main |
| codi-drive/web-actual/ajax/enviarInscripcioTaller.php | 3aed806a108021aab84b9b941c0f042f63ea2417 | Referència de contrast; no substitueix main |
| original/web/ajax/enviarInscripcioTaller.php | efea58eb1bf67ce367c426de76b63155525fbc06 | Referència immutable |

S'aplica DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01. Es preserven TIPUS_INSC=T,
el contracte de token/enllaços existent i la persistència acadèmica.
No s'escriuen taules fiscals ni s'activa un checkout TALLER al lector CURS.

**Límit de preu observat:** aquest writer heretat encara pren preuTaller del
navegador. Aquest canvi de deduplicació no revalida ni modernitza la tarifa
TALLER i no acredita el canal com a comercialment segur. També conserva GET
amb dades personals i correus síncrons: transport, preu i recuperació durable
queden com a dependències explícites abans de qualsevol GO del recorregut.

## Fitxers d'altres fronts: defecte, prova i dependència

| Fitxer | Propietari revisat | Evidència i treball que li correspon |
| --- | --- | --- |
| web/ajax/enviarInscripcioPack.php | #954, head 41e91e546880c65bd2adf5e38f21ac851be64f84 | REQUEST_ID+hash evita repetir el mateix intent, però un REQUEST_ID diferent no consulta les claus acadèmiques de tots els components. Adoptar els mateixos locks UC107 en ordre determinista abans d'IDPAG/SMTP, conservar una IDPAG compartida i el retry legítim ja existent. Prova final: dos REQUEST_ID, mateix DNI i component/edició comuns; una alta o conflicte, mai dos components actius. També provar PACK contra alta ordinària concurrent. No hi ha patch competidor del writer a #990. |
| sif/config/pay-domain-deployment.json | #967 i #976 | No conté els tres helpers UC107 exigits pels require_once de #990. El propietari de reconciliació del manifest ha d'incloure'ls en el paquet WEB i comprovar el paquet complet, preservant els deltes fingerprint/GRUP de tots dos fronts. No hi ha un segon delta sobre el manifest. |
| README/decisió/registre UC107 | #983, head ff615a679c861adfe6b31faed6fca614b32dede1 | La seva rectificació postmerge continua oberta. Afegir el vincle al lot #990 quan es reconciliï; el wiring és candidat, no implementació integrada. |
| JS principal / preview promocional | #957/#963/#950 | Permisos del precheck, resposta específica de recuperació i POST amb dades personals encara requereixen reconciliació dels consumidors. El preview promocional no acredita la titularitat per recuperar una matrícula. |

També es revisen els diffs #868/#856/#932/#976: no posseeixen el writer
TALLER. #837 continua sent el front aparcat de REGAL. INTRANET/importacions
i canvis de curs no queden coberts automàticament pels tres writers de #990.

## Verificació i execució ajornada

**PASS executat:** PHP 8.3.6 `-n -l` dels tres writers, scope i test (5 PHP);
revisió estàtica de l'ordre lock/IDPAG/INSERT/COMMIT/ack/resposta, absència de
retorns intermedis després de prendre el scope i absència de num_rows().

El test `uc107_writer_scope_offline_test.php` ara inclou els callsites TALLER
i un model de collation sensible a caixa. **NO EXECUTAT**, com la resta del
paquet UC107 ajornat al final del desenvolupament. Els models no substitueixen
dues sessions MySQL ni les proves HTTP/SMTP/Redsys/AEAT/E2E.

Els cinc workflows del head inicial c3029ba... van fallar amb cinc jobs sense
cap step. És CI FAIL sense execució acreditada; no una regressió demostrada
ni un PASS. No s'ha rellançat CI manualment.

Es mantenen pendents els requisits de configuració/esquema del dossier 06:
BD WEB correcta, InnoDB, estats/defaults, permisos i semàntica dels named locks,
collation i conjunt d'identitats admès, indexació, dades sintètiques i SMTP
aïllat. No s'ha accedit a cap BD física ni canviat dades o configuració.

**Estat final d'aquest increment:** tres writers amb wiring EN BRANCA;
cap deduplicació universal verificada, cap recuperació autenticada implementada
i cap journal durable nou. Les proves i els altres escriptors continuen
pendents; la UC no es declara acabada.



## Continuació UC-106 · journal connectat i revisió assistida

[Traça durable, resultats SMTP, migració preparada i eina privada de reconciliació](../UC-106/04-journal-i-revisio-operativa-2026-10-16.md). Aquest increment continua **la mateixa PR #990**, sense duplicar els writers ni fer merge. SUPERADA PER aquest increment la manca de journal dels tres writers, només en branca; handoff autenticat i manifest de release continuen amb dependències obertes. Proves d'entorn diferides preservades.



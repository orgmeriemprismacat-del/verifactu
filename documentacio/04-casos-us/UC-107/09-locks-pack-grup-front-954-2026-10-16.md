# UC-107 · Locks acadèmics PACK/GRUP al front propietari #954

Continuació de #990, sense copiar aquests writers a una segona PR.
Fonts #954: enviarInscripcioPack.php blob c434609d5aefef2470703f90ae8aaa428832e959;
DescompteGrup.php blob 773661b8ef19ca21d5b296ae0e6425cca649f118.

Els components de PACK i participants de GRUP prenen Uc107EnrollmentBatchScope
sobre la mateixa connexió WEB i la mateixa clau DNI/CURS/ANY/MES 0/1 que les
altes individuals. Ordre dels locks determinista, abans d'IDPAG/SMTP, fins al
COMMIT. Es rebutgen participants/components repetits abans de reservar IDPAG.
Es conserven REQUEST_ID/hash/replay, journal GRUP, gp2 i IDPAG compartida.
Propietat rellegida abans d'INSERT i COMMIT; unwind dels locks en Throwable.
El codi afegit de num_rows respecta la propietat nativa de mysqli_stmt.

Dependència obligatòria de #990: Uc107EnrollmentMutex, MysqliEnrollmentMutexStore,
EnrollmentWriteScope i EnrollmentBatchScope. No executar el paquet de #954
sense els helpers ni donar per feta la reconciliació del manifest #967/#976.
La recuperació de notificacions pre-INSERT incertes dels lots conserva els
contractes UC015/016; el journal individual UC107 no s'hi presenta connectat.

PASS: sintaxi/revisió estàtica únicament. NO EXECUTAT: model de batch,
MySQL/concurrència, SMTP, Redsys/AEAT/E2E. Proves FIN-01/08/09/12/16/17 al
FINAL del desenvolupament, com s'ha acordat. Cap merge, DDL, dades, flags,
FTP o desplegament. No és tancament global UC107.


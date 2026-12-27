# FAC-001 · Recuperació de cobraments històrics TPV a DEV

Exclusivament PAY-DEV, base sif_dev, font gestio_dev.factures del mateix servidor MySQL. No canviar flags, ni executar SQL INSERT/UPDATE manualment. Requereix el main de referència compatible (974eb90d1e4e134bb2686d79092bd5ec39ec06d0), accés SELECT a les taules font, permisos del propietari SIF natiu i dependències habituals PAY. Si la connexió no pot llegir GESTIÓ, aturar i revisar abans d'escriure.

## FTP i cron

Promocionar només els dos fitxers nous de codi: `sif/src/Service/HistoricalTpvRecoveryPlan.php` i `sif/scripts/recover-historical-tpv-payments.php`, sota `htdocs/src/Service/` i `htdocs/scripts/` del PAY-DEV. No posar-los a public. El treball cron puntual usa la ruta absoluta real del hosting i el binari PHP CLI configurat.

1. Executar en mode lectura (cap argument o --list per enumerar candidats): 
   `php /RUTA_REAL/htdocs/scripts/recover-historical-tpv-payments.php --list`
   Revisar sortida privada, count, amount_cents, sha256 i cadascun dels IDs quan correspongui. El nombre pot ser inferior a 1.519 si DEV difereix o els controls conservadors exclouen files. No compartir logs complets: contenen identificadors econòmics.
2. Fer còpia de seguretat de SIF i GESTIÓ, assegurar finestra de manteniment DEV amb altres escriptors aturats, preservar el mode transitori i obtenir una nova previsualització. El bloqueig GET_LOCK protegeix únicament aquest importador, no tots els escriptors.
3. Amb el hash exacte de la previsualització executada en aquesta finestra:
   `php /RUTA_REAL/htdocs/scripts/recover-historical-tpv-payments.php --apply=HASH_SHA256_REAL --maintenance-confirmed --batch=100`
   Es confirma una transacció per cobrament. Sense --batch es processen fins a 1.519; recomanem lots de 100 amb revisió. Repetir previsualització per a cada lot perquè el manifest canvia. Si hi ha error o resultat de commit incert, parar, inspeccionar darrer ID i tornar a previsualitzar; no reexecutar a cegues. 
4. Verificar cobrament, assignació, reserva DS_ORDER, auditoria, import i data originals, estat HISTORICAL/NO_VERIFACTU preservat, estat econòmic i cap factura nova. Repassar CSV amb l'analitzador. Una previsualització final només informa els candidats encara elegibles. Desactivar el cron puntual i retirar els fitxers operatius si no són necessaris.

No s'assignen els 339 casos problemàtics de la consulta inicial. Tampoc s'infereix ni es fabrica cap notificació Redsys. PRE/PROD requereixen decisió, pins d'entorn i manifest propis; aquest script els rebutja. Les proves pures no són evidència d'execució real. 

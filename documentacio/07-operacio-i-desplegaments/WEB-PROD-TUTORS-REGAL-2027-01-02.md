# WEB PROD: cursos del docent i REGAL (02/01/2027)

## FTP selectiu

WEB, sota htdocs amb DocumentRoot public:
- app/RegalCurs.php
- app/inc/PublicTutorCourses.php (nou)
- app/inc/PublicTutorDetailPage.php
- public/css1619773569/tutor.min.css

PAY: a l'arrel **privada** efectiva de checkout definida per SIF_PAY_WEB_ROOT, promocionar RegalCurs.php i el manifest actualitzat de sif/private/checkout-release. No copiar a public ni restaurar ajax a l'arrel de WEB. El manifest és inventari de release, no configuration efectiva.

## Validació no destructiva

- GET fitxa pública de Cristina Carbonell Valls, contrastar tutories actives i curs vigent amb la web original; comprovar també autor sense tutorització i mòbil.
- Per al regal de prova amb referència 391d396931fe994d, comprovar si ja existeix una reserva creada abans de l'excepció, i contrastar custòdia/intent i notificació abans de repetir o cobrar. No eliminar ni recrear registres automàticament.
- PACK: obtenir des del log PAY PROD la línia `PAY_PACK_CONFIRMATION_FAILURE trace=afbda29e971e6901`, sense incloure tokens ni dades personals. No repetir pagament.
- Cap flag nou. Cap DML/migració ni desplegament executat per aquesta correcció.

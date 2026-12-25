<?php

/** Rutes fixes de lectura/navegació; els controladors mantenen la seva ACL. */
final class IntranetNavigationRoutes
{
    private const ROUTES = [
        '/gestio/devolucions/' => 'gestio-devolucions.php',
        '/alumnes/mostrar-alumne/' => 'alumnes-mostrar-alumne.php',
        '/alumnes/factura/' => 'alumnes-factura.php',
        '/facturacio/factures/crear-factura-manual/' => 'facturacio-crear-factura-manual.php',
        '/facturacio/analitzador-tpv/' => 'facturacio-analitzador-tpv.php',
        '/facturacio/morosos/' => 'facturacio-control-morosos.php',
        '/dades/nombre-alumnes/' => 'dades-nombre-alumnes.php',
        '/cursos/previ-inici-cursos/duplicats/' => 'cursos-previ-inici-cursos-duplicats.php',
        '/cursos/previ-inici-cursos/estat-cursos/' => 'cursos-previ-inici-cursos-estat-cursos.php',
        '/curs/mostrar-curs/' => 'curs-mostrar-curs.php',
        '/cursos/fi-cursos/curs-superat-no-superat/' => 'cursos-fi-cursos-curs-superat-no-superat.php',
        '/cursos/ultimes-tasques/fer-informes-educacio/' => 'cursos-ultimes-tasques-fer-informes-educacio.php',
        '/comunicats/a-punt-comencar/' => 'comunicat-a-punt-comencar.php',
        '/comunicats/aules-obertes/' => 'comunicat-aules-obertes.php',
        '/comunicats/obertura-aules/' => 'comunicat-presentacio-secretaria.php',
        '/comunicats/servei-atencio/' => 'comunicat-servei-atencio.php',
        '/comunicats/ia/' => 'comunicat-ia.php',
        '/comunicats/certificat/' => 'comunicat-certificat.php',
        '/comunicats/tancament-curs/' => 'comunicat-tancament-curs.php',
        '/cursos/fi-cursos/correu-comunicat-certificat/' => 'cursos-fi-cursos-correu-comunicat-certificat.php',
        '/tutors/proposta-tutoritzacio/' => 'tutors-proposta-tutoritzacio.php',
        '/tutors/confirmacio-tutoritzacio/' => 'tutors-confirmacio-tutoritzacio.php',
        '/cursos/cursos-nous/' => 'cursos-nous.php',
        '/cursos/afegir-edicions/' => 'cursos-afegir-edicions.php',
        '/cursos/cursos-oberts/' => 'cursos-cursos-oberts.php',
        '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/' => 'cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php',
        '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots/' => 'cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php',
        '/cursos/inici-cursos/comprovar-correus-diferents/' => 'cursos-inici-cursos-comprovar-correus-diferents.php',
        '/cursos/inici-cursos/foto-perfil/' => 'cursos-inici-cursos-foto-perfil.php',
        '/cursos/fi-cursos/curs-superat-no-superat-curs-aula/' => 'cursos-fi-cursos-curs-superat-no-superat-curs-aula.php',
        '/cursos/fi-cursos/canviar-forums-debat-simple/' => 'cursos-fi-cursos-canviar-forums-debat-simple.php',
        '/cursos/fi-cursos/pujar-aules-obertes/' => 'cursos-fi-cursos-pujar-aules-obertes.php',
        '/alumnes/genera-entitat/' => 'alumnes-genera-entitat.php',
        '/cursos/fi-cursos/pujar-gtaf/' => 'cursos-fi-cursos-pujar-gtaf.php',
        '/cursos/ultimes-tasques/fer-informes-fiss/' => 'cursos-ultimes-tasques-fer-informes-fiss.php',
        '/cursos/ultimes-tasques/bloquejar-cursos/' => 'cursos-ultimes-tasques-bloquejar-cursos.php',
        '/cursos/ultimes-tasques/curs-superat/' => 'cursos-ultimes-tasques-curs-superat.php',
        '/cursos/inici-cursos/generar-fitxer-pujada-alumnes/' => 'cursos-inici-cursos-pujar-alumnes.php',
    ];

    public static function href(string $route, string $root): ?string
    {
        // Menu discovery must not enable an operational gate.
        if ($route === '/gestio/devolucions/' && getenv('INTRA_PENDING_REFUNDS_DEV') !== '1') return null;
        $target = self::ROUTES[$route] ?? null;
        if ($target === null) return null;
        $file = $root . "/public/" . $target;
        $private = $root . "/app/pages/" . $target;
        return is_file($file) && !is_link($file) && is_file($private) && !is_link($private) ? $route : null;
    }
}

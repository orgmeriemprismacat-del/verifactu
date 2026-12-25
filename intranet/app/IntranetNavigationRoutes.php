<?php

/** Rutes fixes de lectura/navegació; els controladors mantenen la seva ACL. */
final class IntranetNavigationRoutes
{
    private const ROUTES = [
        '/gestio/devolucions/' => 'gestio-devolucions.php',
        '/facturacio/gestio-devolucions/' => 'gestio-devolucions.php',
        '/regals/gestio/' => 'regals-gestio.php',
        '/alumnes/validar-descomptes/' => 'alumnes-validar-descomptes.php',
        '/dades/historic/validacio-descomptes/' => 'dades-historic-validacio-descomptes.php',
        '/facturacio/gestio-pagaments/anullar-enllac-pagament/' => 'facturacio-sif-bloquejar-enllac.php',
        '/developer/gestionar-accessos/' => 'gestionar-accessos.php',
        '/alumnes/genera-factura-abans-pagar/' => 'alumnes-genera-factura-abans-pagar.php',
        '/alumnes/pagaments/' => 'alumnes-pagaments.php',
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

    // Existing public page gateways only. A matching visible catalog row is still
    // required by both menus; these are not new apartats or public endpoints.
    private const DIRECT_PAGES = [
        'administrar-descomptes-sensibles.php',
        'alumnes-autoritzar-pagador.php',
        'alumnes-baixa-sif.php',
        'alumnes-compensacio-saldo.php',
        'alumnes-descomptes-historics.php',
        'alumnes-devolucio-sif.php',
        'alumnes-factura.php',
        'alumnes-genera-entitat.php',
        'alumnes-mostrar-alumne.php',
        'alumnes-usoc-financament.php',
        'alumnes-validar-descomptes.php',
        'comunicat-a-punt-comencar.php',
        'comunicat-aules-obertes.php',
        'comunicat-certificat.php',
        'comunicat-ia.php',
        'comunicat-presentacio-secretaria.php',
        'comunicat-servei-atencio.php',
        'comunicat-tancament-curs.php',
        'confirmacio-matricula.php',
        'curs-mostrar-curs.php',
        'cursos-afegir-edicions.php',
        'cursos-cursos-oberts.php',
        'cursos-fi-cursos-canviar-forums-debat-simple.php',
        'cursos-fi-cursos-correu-comunicat-certificat.php',
        'cursos-fi-cursos-curs-superat-no-superat-curs-aula.php',
        'cursos-fi-cursos-curs-superat-no-superat.php',
        'cursos-fi-cursos-pujar-aules-obertes.php',
        'cursos-fi-cursos-pujar-gtaf.php',
        'cursos-inici-cursos-comprovar-correus-diferents.php',
        'cursos-inici-cursos-foto-perfil.php',
        'cursos-inici-cursos-pujar-alumnes.php',
        'cursos-nous.php',
        'cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php',
        'cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php',
        'cursos-previ-inici-cursos-duplicats.php',
        'cursos-previ-inici-cursos-estat-cursos.php',
        'cursos-ultimes-tasques-bloquejar-cursos.php',
        'cursos-ultimes-tasques-curs-superat.php',
        'cursos-ultimes-tasques-fer-informes-educacio.php',
        'cursos-ultimes-tasques-fer-informes-fiss.php',
        'dades-historic-validacio-descomptes.php',
        'dades-nombre-alumnes.php',
        'enllac-pagament-curs.php',
        'factura-tractament.php',
        'facturacio-analitzador-tpv.php',
        'facturacio-control-morosos.php',
        'facturacio-crear-factura-manual.php',
        'facturacio-relacions.php',
        'facturacio-sif-pagador-escola.php',
        'factures-historiques.php',
        'saldos-crear.php',
        'sif-acces-auditor.php',
        'sif-registre-fiscal.php',
        'sif-registres-aeat.php',
        'sif-verifactu.php',
        'tutors-confirmacio-tutoritzacio.php',
        'tutors-proposta-tutoritzacio.php',
        'uc030-revisio-capcal.php',
        'uc075-registre-anullacio.php',
        'uc076-registre-subsanacio.php',
        'uc090-aprovar-descompte.php',
        'uc090-autoritzar-pagador.php',
        'uc090-autoritzar-preu.php',
        'uc090-contacte-notificacio-familia.php',
        'uc090-correccio-fiscal.php',
        'uc090-familia-factures.php',
        'uc090-justificant.php',
        'uc090-liquidacio-devolucio-familia.php',
        'uc090-liquidacio-devolucio.php',
        'uc090-liquidacio-saldo-familia.php',
        'uc090-liquidacio-saldo.php',
        'uc090-mandat-pagador-familia.php',
        'uc090-pla-liquidacio-familia.php',
        'uc090-rectificatives-familia.php',
        'uc090-recuperar-notificacio-familia.php',
        'uc090-recuperar-notificacio.php',
        'uc090-repartiment-fiscal.php',
        'uc090-repartiment-pagadors.php',
        'uc090-revisio-pagadors-familia.php',
        'uc090-sollicitud-descompte.php',
        'uc116-justificants.php',
        'uc130-enrollment.php',
        'uc130-groups.php',
        'validar-descomptes-sensibles.php',
    ];
    private const ALIASES = [
        '/regals-gestio.php' => '/regals/gestio/',
        '/facturacio-sif-bloquejar-enllac.php' => '/facturacio/gestio-pagaments/anullar-enllac-pagament/',
        '/gestionar-accessos.php' => '/developer/gestionar-accessos/',
        '/superadministracio/gestionar-accessos/' => '/developer/gestionar-accessos/',
        '/alumnes-genera-factura-abans-pagar.php' => '/alumnes/genera-factura-abans-pagar/',
        '/alumnes-pagaments.php' => '/alumnes/pagaments/',
    ];

    /** Deliberately disabled pages remain identifiable even if their parent is absent. */
    public static function isKnown(string $route): bool
    {
        $route = self::ALIASES[$route] ?? $route;
        return isset(self::ROUTES[$route]) || in_array(ltrim($route, '/'), self::DIRECT_PAGES, true)
            && str_starts_with($route, '/') && !str_starts_with($route, '//');
    }

    /** Menu-only parent graph; malformed/deep ancestry cannot hide a visible page. */
    public static function reachesRoot(int $parent, array $parents, int $maxDepth): bool
    {
        $seen = [];
        while ($parent !== 0) {
            if ($maxDepth-- <= 0 || isset($seen[$parent]) || !array_key_exists($parent, $parents)) return false;
            $seen[$parent] = true;
            $parent = (int)$parents[$parent];
        }
        return true;
    }

    public static function href(string $route, string $root): ?string
    {
        $route = self::ALIASES[$route] ?? $route;
        // Menu discovery never enables an operational gate. Both FAC044 URLs
        // use the same controller and unique ACL catalog row.
        if (in_array($route, ['/gestio/devolucions/', '/facturacio/gestio-devolucions/'], true)
            && getenv('INTRA_PENDING_REFUNDS_DEV') !== '1') return null;
        if ($route === '/alumnes/pagaments/') {
            require_once __DIR__.'/Uc002PaymentAccess.php';
            if (!Uc002PaymentAccess::devEntryEnabled()) return null;
        }
        if ($route === '/alumnes/genera-factura-abans-pagar/') {
            require_once __DIR__ . '/SifInvoiceBeforePaymentAccess.php';
            if (!SifInvoiceBeforePaymentAccess::devEnabled()) return null;
        }
        if ($route === '/regals/gestio/' && (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_GIFT_CARD_RECOVERY_ENABLED') !== '1'
            || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED'))) return null;
        $target = self::ROUTES[$route] ?? null;
        if ($target === null && str_starts_with($route, '/') && !str_starts_with($route, '//')
            && in_array(substr($route, 1), self::DIRECT_PAGES, true)) $target = substr($route, 1);
        if ($target === null) return null;
        $file = $root . "/public/" . $target;
        $private = $root . "/app/pages/" . $target;
        return is_file($file) && !is_link($file) && is_file($private) && !is_link($private) ? $route : null;
    }
}

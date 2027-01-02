<?php
declare(strict_types=1);

/** Fixed gateways. Only explicitly released routes may leave DEV. */
final class IntranetPublicBoundary
{
    private const HOSTS = ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'];
    private const PREFIX = '/';

    public static function inspect(array $req, string $file): ?string
    {
        $root = realpath(dirname(__DIR__));
        $public = realpath(dirname(__DIR__) . '/public');
        $gateway = realpath($file);
        if ($root === false || $public === false || $gateway === false
            || is_link(dirname(__DIR__) . '/public') || is_link($file)
            || !is_file($gateway) || !str_starts_with($gateway, $public . DIRECTORY_SEPARATOR)) return 'GATEWAY_INVALID';
        $script = $req['SCRIPT_FILENAME'] ?? null;
        if (!is_string($script) || realpath($script) !== $gateway) return 'SCRIPT_MISMATCH';
        $value = $req['DOCUMENT_ROOT'] ?? null;
        $document = is_string($value) && $value !== '' ? realpath($value) : false;
        if ($document !== $public) return 'PRIVATE_DOCUMENT_ROOT';

        $uri = $req['REQUEST_URI'] ?? null;
        $path = is_string($uri) ? parse_url($uri, PHP_URL_PATH) : false;
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($gateway, strlen($public) + 1));
        $hosts=self::HOSTS;
        if (in_array($req['HTTP_HOST']??'',['intranet-pre.prisma.cat','intranet-pre.prisma.cat:443'],true)
            && in_array($relative,['alumnes-mostrar-alumne.php','ajax/alumnes/consulta.php',
                'alumnes-usoc-financament.php','ajax/alumnes/usocFinancament.php','ajax/alumnes/sifUsoc.php'],true)) {
            require_once __DIR__.'/IntranetRuntimeEnvironment.php';
            require_once __DIR__.'/EnrollmentCancellationRuntime.php';
            require_once __DIR__.'/TransitionalBusinessRuntime.php';
            try {
                IntranetRuntimeEnvironment::load();
                if (getenv('SIF_ENV')==='preproduction' && EnrollmentCancellationRuntime::transitionalEnabled()
                    && (!str_contains(strtolower($relative),'usoc') || TransitionalBusinessRuntime::enabled('USOC')))
                    $hosts=['intranet-pre.prisma.cat','intranet-pre.prisma.cat:443'];
            } catch (Throwable) {return 'HOST_ONLY';}
        }
        if (in_array($relative,['facturacio-crear-factura-manual.php','ajax/facturacio/facturaManual.php'],true)
            && !in_array($req['HTTP_HOST']??null,$hosts,true)) {
            require_once __DIR__.'/IntranetRuntimeEnvironment.php';
            require_once __DIR__.'/ManualLinkedRuntime.php';
            try {
                IntranetRuntimeEnvironment::load();
                if (ManualLinkedRuntime::readEnabled()) {$host=ManualLinkedRuntime::intraHost();$hosts=[$host,$host.':443'];}
            } catch (Throwable) {return 'HOST_ONLY';}
        }
        if (!in_array($req['HTTP_HOST']??null,$hosts,true)) return 'HOST_ONLY';
        $allowed = [self::PREFIX . $relative];
        switch ($relative) {
            case 'cursos-nous.php':
                $allowed[] = '/cursos/cursos-nous/';
                $allowed[] = '/cursos/cursos-nous';
                break;
            case 'cursos-afegir-edicions.php':
                $allowed[] = '/cursos/afegir-edicions/';
                $allowed[] = '/cursos/afegir-edicions';
                break;
            case 'cursos-cursos-oberts.php':
                $allowed[] = '/cursos/cursos-oberts/';
                $allowed[] = '/cursos/cursos-oberts';
                break;
            case 'cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php':
                $allowed[] = '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/';
                $allowed[] = '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents';
                break;
            case 'cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php':
                $allowed[] = '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots/';
                $allowed[] = '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots';
                break;
            case 'cursos-inici-cursos-comprovar-correus-diferents.php':
                $allowed[] = '/cursos/inici-cursos/comprovar-correus-diferents/';
                $allowed[] = '/cursos/inici-cursos/comprovar-correus-diferents';
                break;
            case 'cursos-inici-cursos-foto-perfil.php':
                $allowed[] = '/cursos/inici-cursos/foto-perfil/';
                $allowed[] = '/cursos/inici-cursos/foto-perfil';
                break;
            case 'cursos-fi-cursos-curs-superat-no-superat-curs-aula.php':
                $allowed[] = '/cursos/fi-cursos/curs-superat-no-superat-curs-aula/';
                $allowed[] = '/cursos/fi-cursos/curs-superat-no-superat-curs-aula';
                break;
            case 'cursos-fi-cursos-canviar-forums-debat-simple.php':
                $allowed[] = '/cursos/fi-cursos/canviar-forums-debat-simple/';
                $allowed[] = '/cursos/fi-cursos/canviar-forums-debat-simple';
                break;
            case 'cursos-fi-cursos-pujar-aules-obertes.php':
                $allowed[] = '/cursos/fi-cursos/pujar-aules-obertes/';
                $allowed[] = '/cursos/fi-cursos/pujar-aules-obertes';
                break;
            case 'alumnes-genera-factura-abans-pagar.php':
                $allowed[] = '/alumnes/genera-factura-abans-pagar/';
                $allowed[] = '/alumnes/genera-factura-abans-pagar';
                break;
            case 'alumnes-genera-entitat.php':
                $allowed[] = '/alumnes/genera-entitat/';
                $allowed[] = '/alumnes/genera-entitat';
                break;
            case 'cursos-fi-cursos-pujar-gtaf.php':
                $allowed[] = '/cursos/fi-cursos/pujar-gtaf/';
                $allowed[] = '/cursos/fi-cursos/pujar-gtaf';
                break;
            case 'cursos-ultimes-tasques-fer-informes-fiss.php':
                $allowed[] = '/cursos/ultimes-tasques/fer-informes-fiss/';
                $allowed[] = '/cursos/ultimes-tasques/fer-informes-fiss';
                break;
            case 'cursos-ultimes-tasques-bloquejar-cursos.php':
                $allowed[] = '/cursos/ultimes-tasques/bloquejar-cursos/';
                $allowed[] = '/cursos/ultimes-tasques/bloquejar-cursos';
                break;
            case 'cursos-ultimes-tasques-curs-superat.php':
                $allowed[] = '/cursos/ultimes-tasques/curs-superat/';
                $allowed[] = '/cursos/ultimes-tasques/curs-superat';
                break;
            case 'cursos-inici-cursos-pujar-alumnes.php':
                $allowed[] = '/cursos/inici-cursos/generar-fitxer-pujada-alumnes/';
                $allowed[] = '/cursos/inici-cursos/generar-fitxer-pujada-alumnes';
                break;
            case 'comunicat-a-punt-comencar.php':
                $allowed[] = '/comunicats/a-punt-comencar/';
                $allowed[] = '/comunicats/a-punt-comencar';
                break;
            case 'comunicat-aules-obertes.php':
                $allowed[] = '/comunicats/aules-obertes/';
                $allowed[] = '/comunicats/aules-obertes';
                break;
            case 'comunicat-presentacio-secretaria.php':
                $allowed[] = '/comunicats/obertura-aules/';
                $allowed[] = '/comunicats/obertura-aules';
                break;
            case 'comunicat-servei-atencio.php':
                $allowed[] = '/comunicats/servei-atencio/';
                $allowed[] = '/comunicats/servei-atencio';
                break;
            case 'comunicat-ia.php':
                $allowed[] = '/comunicats/ia/';
                $allowed[] = '/comunicats/ia';
                break;
            case 'comunicat-certificat.php':
                $allowed[] = '/comunicats/certificat/';
                $allowed[] = '/comunicats/certificat';
                break;
            case 'tutors-proposta-tutoritzacio.php':
                $allowed[] = '/tutors/proposta-tutoritzacio/';
                $allowed[] = '/tutors/proposta-tutoritzacio';
                break;
            case 'tutors-confirmacio-tutoritzacio.php':
                $allowed[] = '/tutors/confirmacio-tutoritzacio/';
                $allowed[] = '/tutors/confirmacio-tutoritzacio';
                break;
            case 'comunicat-tancament-curs.php':
                $allowed[] = '/comunicats/tancament-curs/';
                $allowed[] = '/comunicats/tancament-curs';
                break;
            case 'cursos-fi-cursos-correu-comunicat-certificat.php':
                $allowed[] = '/cursos/fi-cursos/correu-comunicat-certificat/';
                $allowed[] = '/cursos/fi-cursos/correu-comunicat-certificat';
                break;
            case 'cursos-fi-cursos-curs-superat-no-superat.php':
                $allowed[] = '/cursos/fi-cursos/curs-superat-no-superat/';
                $allowed[] = '/cursos/fi-cursos/curs-superat-no-superat';
                break;
            case 'gestionar-accessos.php':
                $allowed[] = '/developer/gestionar-accessos/';
                $allowed[] = '/developer/gestionar-accessos';
                $allowed[] = '/superadministracio/gestionar-accessos/';
                $allowed[] = '/superadministracio/gestionar-accessos';
                break;
            case 'gestio-devolucions.php':
                $allowed = ['/gestio/devolucions/', '/gestio/devolucions',
                    '/facturacio/gestio-devolucions/', '/facturacio/gestio-devolucions'];
                break;
            case 'alumnes-mostrar-alumne.php':
                $allowed[] = self::PREFIX . 'alumnes/mostrar-alumne';
                $allowed[] = self::PREFIX . 'alumnes/mostrar-alumne/';
                break;
            case 'regals-gestio.php':
                $allowed[] = '/regals/gestio';
                $allowed[] = '/regals/gestio/';
                break;
            case 'alumnes-factura.php':
                $allowed[] = self::PREFIX . 'alumnes/factura';
                $allowed[] = self::PREFIX . 'alumnes/factura/';
                break;
            case 'alumnes-pagaments.php':
                $allowed[] = self::PREFIX . 'alumnes/pagaments';
                $allowed[] = self::PREFIX . 'alumnes/pagaments/';
                break;
            case 'curs-mostrar-curs.php':
                $allowed[] = '/curs/mostrar-curs';
                $allowed[] = '/curs/mostrar-curs/';
                break;
            case 'cursos-previ-inici-cursos-estat-cursos.php':
                $allowed[] = '/cursos/previ-inici-cursos/estat-cursos';
                $allowed[] = '/cursos/previ-inici-cursos/estat-cursos/';
                break;
            case 'cursos-previ-inici-cursos-duplicats.php':
                $allowed[] = '/cursos/previ-inici-cursos/duplicats';
                $allowed[] = '/cursos/previ-inici-cursos/duplicats/';
                break;
            case 'alumnes-validar-descomptes.php':
                $allowed[] = self::PREFIX . 'alumnes/validar-descomptes';
                $allowed[] = self::PREFIX . 'alumnes/validar-descomptes/';
                break;
            case 'alumnes-validar-descomptes-alternatiu.php':
                $allowed[] = self::PREFIX . 'alumnes/validar-descomptes-alternatiu';
                $allowed[] = self::PREFIX . 'alumnes/validar-descomptes-alternatiu/';
                break;
            case 'dades-nombre-alumnes.php':
                $allowed[] = self::PREFIX . 'dades/nombre-alumnes';
                $allowed[] = self::PREFIX . 'dades/nombre-alumnes/';
                break;
            case 'dades-historic-validacio-descomptes.php':
                $allowed[] = self::PREFIX . 'dades/historic/validacio-descomptes';
                $allowed[] = self::PREFIX . 'dades/historic/validacio-descomptes/';
                break;
            case 'cursos-ultimes-tasques-fer-informes-educacio.php':
                $allowed[] = '/cursos/ultimes-tasques/fer-informes-educacio';
                $allowed[] = '/cursos/ultimes-tasques/fer-informes-educacio/';
                break;
            case 'facturacio-analitzador-tpv.php':
                $allowed[] = self::PREFIX . 'facturacio/analitzador-tpv';
                $allowed[] = self::PREFIX . 'facturacio/analitzador-tpv/';
                break;
            case 'facturacio-reclamacio-final.php':
                $allowed[] = '/facturacio/reclamacio-final';
                $allowed[] = '/facturacio/reclamacio-final/';
                break;
            case 'facturacio-crear-factura-manual.php':
                $allowed[] = self::PREFIX . 'facturacio/factures/crear-factura-manual';
                $allowed[] = self::PREFIX . 'facturacio/factures/crear-factura-manual/';
                break;
            case 'facturacio-control-morosos.php':
                $allowed[] = '/facturacio/morosos/';
                $allowed[] = '/facturacio/morosos';
                break;
            case 'facturacio-sif-bloquejar-enllac.php':
                // Same protected gateway for the clean menu URL. Never grant roles by a URL alias.
                $allowed[] = self::PREFIX . 'facturacio/gestio-pagaments/anullar-enllac-pagament';
                $allowed[] = self::PREFIX . 'facturacio/gestio-pagaments/anullar-enllac-pagament/';
                break;
        }
        if (!is_string($path) || !in_array($path, $allowed, true)) return 'PATH_ONLY';
        if (!in_array(strtolower((string) ($req['HTTPS'] ?? '')), ['on', '1'], true)
            && (string) ($req['SERVER_PORT'] ?? '') !== '443') return 'HTTPS_REQUIRED';
        return null;
    }

    /** Load only the operator's approved private configuration. No defaults,
     * no role grant, and no business gate is evaluated by this method. */
    private static function prepareRuntime(): void
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (in_array($_SERVER['HTTP_HOST'] ?? '', self::HOSTS, true)
            && getenv('SIF_ENV') !== false && getenv('SIF_ENV') !== 'development') {
            throw new RuntimeException('INTRA_RUNTIME_ENVIRONMENT_CONFLICT', 503);
        }
    }

    public static function enforce(string $gatewayFile): void
    {
        if (PHP_SAPI === 'cli') return;
        $rejection = self::inspect($_SERVER, $gatewayFile);
        if ($rejection !== null) {
            http_response_code(match ($rejection) {
                'HOST_ONLY', 'PATH_ONLY' => 404,
                'HTTPS_REQUIRED' => 426,
                default => 503,
            });
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            exit('INTRANET_RUNTIME_UNAVAILABLE');
        }
        // Several private controllers check a gate before their session
        // bootstrap. Load the INI after the public boundary but before any
        // controller, including AJAX that has no separate runtime loader.
        try {
            self::prepareRuntime();
        } catch (Throwable $error) {
            $ref = bin2hex(random_bytes(8));
            // Runtime rejects malformed/private paths. Log no path, key value,
            // query, payload, or exception message from an unknown exception.
            $code = $error instanceof RuntimeException
                && preg_match('/^INTRA_RUNTIME_[A-Z_]{1,60}$/D', $error->getMessage()) === 1
                ? $error->getMessage() : 'INTRA_RUNTIME_DEPENDENCY_UNAVAILABLE';
            error_log('INTRA_GATEWAY_RUNTIME ref=' . $ref . ' code=' . $code);
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            exit('INTRANET_RUNTIME_UNAVAILABLE · ' . $ref);
        }
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
    }
}

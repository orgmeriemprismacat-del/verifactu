<?php

namespace Prisma\Sif\Database;

final class ConnectionFactory
{
    public static function make(array $config): \PDO
    {
        if (self::sharedDevOwner($config)) return self::makeSharedDevSession($config,'db','sif_dev');
        return self::makePrimary($config,'db','SIF DB');
    }

    /** FAC-001 uses the existing GESTIO historical reader identity. No cross-schema grants. */
    public static function makeLegacyHistory(array $config): \PDO
    {
        if (($config['env'] ?? null)!=='development' || getenv('SIF_ENV')!=='development')
            throw new \RuntimeException('HISTORICAL_GESTIO_DEV_ONLY');
        $dsn=(string)getenv('SIF_LEGACY_HISTORY_DB_DSN');
        $user=(string)getenv('SIF_LEGACY_HISTORY_DB_USER');
        $password=(string)getenv('SIF_LEGACY_HISTORY_DB_PASSWORD');
        if (!str_starts_with($dsn,'mysql:') || $user==='' || $password==='')
            throw new \RuntimeException('HISTORICAL_GESTIO_CONNECTION_NOT_CONFIGURED');
        $options=[];
        foreach (explode(';',substr($dsn,6)) as $part) {
            if ($part==='') continue;
            if (!str_contains($part,'=')) throw new \RuntimeException('HISTORICAL_GESTIO_INVALID_DSN');
            [$key,$value]=array_map('trim',explode('=',$part,2));
            if (!in_array($key,['host','port','dbname','charset'],true)||isset($options[$key])||$value==='')
                throw new \RuntimeException('HISTORICAL_GESTIO_INVALID_DSN');
            $options[$key]=$value;
        }
        $port=$options['port']??'3306';
        if (($options['dbname']??null)!=='gestio_dev'||empty($options['host'])
            ||($options['charset']??'utf8mb4')!=='utf8mb4'||!ctype_digit($port)||(int)$port<1||(int)$port>65535)
            throw new \RuntimeException('HISTORICAL_GESTIO_INVALID_DSN');
        try {
            $db=self::makeFromConfig(['dsn'=>$dsn,'user'=>$user,'password'=>$password],'GESTIO historical reader');
            if ($db->query('SELECT DATABASE()')->fetchColumn()!=='gestio_dev')
                throw new \RuntimeException('HISTORICAL_GESTIO_WRONG_DATABASE');
            $db->exec('SET SESSION TRANSACTION READ ONLY');
            return $db;
        } catch (\PDOException) {
            throw new \RuntimeException('HISTORICAL_GESTIO_READER_UNAVAILABLE');
        }
    }

    public static function makeLegacy(array $config): \PDO
    {
        if (self::sharedDevOwner($config)
            && (($config['legacy_db_profile']??'reader')==='reader'
                || (($config['shared_dev_owner']??null)==='FAC044' && ($config['legacy_db_profile']??null)==='shared_projection')))
            {
                \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
                return self::makeSharedDevSession($config,'legacy_db','web_dev');
            }
        $db=self::makePrimary($config,'legacy_db','Legacy DB');
        if(self::crossChannelFenceRequested())TransitionalWebGrantBoundary::assertSession($db,'web',$config['legacy_db_profile']??'reader');
        return $db;
    }

    /**
     * The shared PROD WEB account is used only through an independent,
     * verified read-only session by the listed private CLI workers. The
     * general WEB reader and all other writers retain their grant fences.
     */
    public static function cronWebReaderContext(): bool
    {
        if (PHP_SAPI !== 'cli') return false;
        $root = dirname(__DIR__,2).'/scripts/';
        $allowed = [
            'comvive-redsys-queue-cron.php',
            'process-redsys-callback-queue.php',
            'preflight-redsys-callback-queue.php',
            'comvive-postpayment-course-mail.php',
            'process-course-notification-outbox.php',
            'comvive-postpayment-receipt-mail.php',
            'comvive-postpayment-denied-mail.php',
            'comvive-course-legacy-notice-mail.php',
            'comvive-manual-invoice-mail.php',
            'comvive-batch-discount-evidence-notices.php',
            'comvive-batch-usoc-secretary-notifications.php',
            'comvive-batch-novice-secretary-notifications.php',
            'process-discount-evidence-notices-batch.php',
            'process-usoc-secretary-notifications-batch.php',
            'process-uc111-secretary-outbox-batch.php',
            'comvive-aeat-incident-mail.php',
            'cron/alertes-errors-workers.php',
            'cron/supervisio/alertes-errors-workers.php',
        ];
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = $frame['file'] ?? null;
            if (!is_string($file) || is_link($file)) continue;
            $actual = realpath($file);
            foreach ($allowed as $name) {
                $expected = $root.$name;
                if ($actual === $expected && realpath($expected) === $expected) return true;
            }
        }
        return false;
    }

    /** No new flag; only the already authorized shared-account configuration. */
    public static function makeCronWebReader(array $config): \PDO
    {
        if (($config['env'] ?? null) !== 'production'
            || getenv('SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED') !== '1') {
            return self::makeLegacy($config);
        }
        if (!self::cronWebReaderContext() || getenv('SIF_ENV') !== 'production'
            || isset($config['shared_dev_owner']) || ($config['legacy_db_profile'] ?? 'reader') !== 'reader')
            throw new \RuntimeException('CRON_WEB_READER_CONTEXT');
        \Prisma\Sif\Service\TransitionalCronEnvironment::assertTransitional($config);
        \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
        try {
            $bundle = self::productionCourseReaderSettings($config);
            // Do not substitute configured credentials, even when the schema matches.
            foreach (['dsn'=>'DSN','user'=>'USER','password'=>'PASSWORD'] as $key=>$suffix) {
                if (($config['legacy_db'][$key] ?? null) !== getenv('SIF_LEGACY_DB_'.$suffix))
                    throw new \RuntimeException('CRON_WEB_READER_CONFIG');
            }
        } catch (\Throwable) { throw new \RuntimeException('CRON_WEB_READER_CONFIG'); }
        try {
            $db = self::makeFromConfig($bundle, 'Private cron WEB reader', [
                \PDO::ATTR_PERSISTENT=>false, \PDO::ATTR_EMULATE_PREPARES=>false,
                \PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,
            ]);
        } catch (\Throwable) { throw new \RuntimeException('CRON_WEB_READER_CONNECTION'); }
        try {
            \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'web');
            self::requireStudentReadOnlySession($db);
        } catch (\Throwable) { throw new \RuntimeException('CRON_WEB_READER_READ_ONLY'); }
        return $db;
    }

    /** PAY authorization/receipt readers only. Existing WEB DEV credentials,
     * no grant escalation or writer profile. Scope is limited to the exact
     * HTTPS PAY DEV service and verified fresh/OTP code paths. Other
     * environments and unqualified fence states keep their original policy.
     * PROD payment sources use the same disposable read-only session only
     * when their own production invitation gate and transitional fence qualify. */
    public static function makePaymentAccessWebReader(array $config, ?string $source = null): \PDO
    {
        if (getenv('SIF_ENV')==='production' && self::productionPaymentReaderEnabled($source)
            && self::crossChannelFenceRequested()) {
            self::assertProductionCourseReaderContext($config, $source);
            try {
                $bundle=self::productionCourseReaderSettings($config);
            } catch (\Throwable $error) {
                throw new \Prisma\Sif\Exception\SifException('PAY_ACCESS_WEB_READER_CONFIG',503,$error);
            }
            try {
                $db=self::makeFromConfig($bundle,'PAY payment WEB reader',[
                    \PDO::ATTR_PERSISTENT=>false,\PDO::ATTR_EMULATE_PREPARES=>false,
                    \PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
            } catch (\Throwable $error) {
                throw new \Prisma\Sif\Exception\SifException('PAY_ACCESS_WEB_READER_CONNECTION',503,$error);
            }
            try {
                \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'web');
                self::requireStudentReadOnlySession($db);
            } catch (\Throwable $error) {
                throw new \Prisma\Sif\Exception\SifException('PAY_ACCESS_WEB_READER_READ_ONLY',503,$error);
            }
            return $db;
        }
        if (getenv('SIF_ENV')!=='development') return self::makeLegacy($config);
        if (($config['env']??null)!=='development')
            throw \Prisma\Sif\Exception\SifException::unavailable('PAY_ACCESS_WEB_READER_CONTEXT');
        if (!self::crossChannelFenceRequested()) return self::makeLegacy($config);
        if (!\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)
            || isset($config['shared_dev_owner'])
            || ($config['legacy_db_profile']??'reader')!=='reader'
            || ($config['aeat']['send_enabled']??null)!==false
            || ($config['documents']['fiscal_qr_enabled']??null)!==false
            || (!\Prisma\Sif\Service\FreshConfirmationSession::enabled()
                && !\Prisma\Sif\Service\PaymentAccessOtpService::enabled()
                && !\Prisma\Sif\Service\GroupedPaymentAccessOtpService::enabled())) {
            throw \Prisma\Sif\Exception\SifException::unavailable('PAY_ACCESS_WEB_READER_CONTEXT');
        }
        \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        try {
            \SifDatabaseCredentialBoundary::assertSafe($config);
            $bundle=$config['legacy_db']??[];
            foreach (['dsn','user','password'] as $key)
                if (!is_string($bundle[$key]??null)||$bundle[$key]==='')
                    throw new \RuntimeException('Incomplete WEB credentials');
        } catch (\Throwable $error) {
            throw new \Prisma\Sif\Exception\SifException('PAY_ACCESS_WEB_READER_CONFIG',503,$error);
        }
        try {
            $db=self::makeSharedDevSession($config,'legacy_db','web_dev');
        } catch (\Throwable $error) {
            throw new \Prisma\Sif\Exception\SifException('PAY_ACCESS_WEB_READER_CONNECTION',503,$error);
        }
        try {
            \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'web');
            self::requireStudentReadOnlySession($db);
        } catch (\Throwable $error) {
            throw new \Prisma\Sif\Exception\SifException('PAY_ACCESS_WEB_READER_READ_ONLY',503,$error);
        }
        return $db;
    }

    /**
     * Signed CURS/PACK/GRUP and qualified PROD REGAL checkout, after HMAC and PAYMENT_CHANNEL.
     * Preserve every original grant fence outside the qualified paths.
     * Physical account permissions are unchanged; this disposable reader
     * constrains SQL in PHP and preserves the original locking reads.
     */
    public static function makePayCheckoutWebReader(array $config, array $actor, string $source, string $action): \PDO
    {
        $productionPayment = getenv('SIF_ENV') === 'production'
            && self::productionPaymentReaderEnabled($source)
            && in_array($source, ['CURS','PACK','GRUP','REGAL'], true)
            && in_array($action, in_array($source, ['CURS','REGAL'], true) ? ['intent'] : ['scope','intent'], true);
        if ((!$productionPayment && getenv('SIF_ENV') !== 'development') || !self::crossChannelFenceRequested()
            || getenv('PRISMA_UC130_ENABLED') === '1') {
            return self::makeLegacy($config);
        }
        if (($config['env'] ?? null) !== ($productionPayment ? 'production' : 'development')
            || !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)
            || ($_SERVER['REQUEST_METHOD'] ?? null) !== 'POST'
            || ($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($actor['request_id'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $actor['request_id']) !== 1
            || !in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)
            || !in_array($source, $productionPayment ? ['CURS','PACK','GRUP','REGAL'] : ['CURS','PACK','GRUP'], true)
            || !in_array($action, in_array($source, ['CURS','REGAL'], true) ? ['intent'] : ['scope','intent'], true)
            || isset($config['shared_dev_owner'])
            || ($config['legacy_db_profile'] ?? 'reader') !== 'reader'
            || ($config['aeat']['send_enabled'] ?? null) !== false
            || ($config['documents']['fiscal_qr_enabled'] ?? null) !== false) {
            throw \Prisma\Sif\Exception\SifException::unavailable('PAY_CHECKOUT_WEB_READER_CONTEXT');
        }
        \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        try {
            if ($productionPayment) {
                self::assertProductionCourseReaderContext($config, $source);
                $bundle=self::productionCourseReaderSettings($config);
                $schema=\SifDatabaseCredentialBoundary::runtimeDatabase('legacy_db');
            } else {
                $schema='web_dev';
                $bundle=self::sharedDevConnectionSettings($config,'legacy_db',$schema);
            }
        } catch (\Throwable $error) {
            throw new \Prisma\Sif\Exception\SifException('PAY_CHECKOUT_WEB_READER_CONFIG', 503, $error);
        }
        return new PayCheckoutWebReader($bundle['dsn'], $bundle['user'], $bundle['password'], $schema);
    }

    /** No new flag, account or schema fallback; this is a logical reader.
     * Each source retains its existing production OTP/cutover eligibility.
     * GROUPED is only for a historical locator whose exact member type is
     * resolved and re-authorized by HistoricalPaymentAccess. */
    public static function productionPaymentReaderEnabled(?string $source): bool
    {
        if (getenv('SIF_ENV') !== 'production'
            || !\Prisma\Sif\Service\TransitionalCronEnvironment::runtimeTransitional()) return false;
        return match ($source) {
            'CURS' => \Prisma\Sif\Service\PaymentAccessOtpService::courseProductionEnabled(),
            'PACK', 'GRUP' => \Prisma\Sif\Service\GroupedPaymentAccessOtpService::productionSource($source),
            'GROUPED' => \Prisma\Sif\Service\GroupedPaymentAccessOtpService::enabled(),
            'REGAL' => \Prisma\Sif\Service\PaymentAccessOtpService::giftEnabled(),
            default => false,
        };
    }

    private static function assertProductionCourseReaderContext(array $config, ?string $source = 'CURS'): void
    {
        if (getenv('SIF_ENV') !== 'production' || ($config['env'] ?? null) !== 'production'
            || !self::crossChannelFenceRequested()
            || !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)
            || isset($config['shared_dev_owner'])
            || ($config['legacy_db_profile'] ?? 'reader') !== 'reader'
            || ($config['aeat']['send_enabled'] ?? null) !== false
            || ($config['documents']['fiscal_qr_enabled'] ?? null) !== false
            || !self::productionPaymentReaderEnabled($source)) {
            throw \Prisma\Sif\Exception\SifException::unavailable('PAY_ACCESS_WEB_READER_CONTEXT');
        }
        \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
    }

    private static function productionCourseReaderSettings(array $config): array
    {
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        \SifDatabaseCredentialBoundary::assertSafe($config);
        $schema=\SifDatabaseCredentialBoundary::configuredDatabase($config,'legacy_db');
        if ($schema!==\SifDatabaseCredentialBoundary::runtimeDatabase('legacy_db'))
            throw new \RuntimeException('SIF_DATABASE_RUNTIME_SCHEMA_MISMATCH');
        return self::sharedDevConnectionSettings($config,'legacy_db',$schema);
    }

    public static function makeLegacyIntranet(array $config): \PDO
    {
        if (self::sharedDevOwner($config)) {
            \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
            return self::makeSharedDevSession($config,'legacy_intranet_db','intra_dev');
        }
        $db=self::makePrimary($config,'legacy_intranet_db','Legacy intranet DB');
        if(self::crossChannelFenceRequested())TransitionalWebGrantBoundary::assertSession($db,'intranet');
        return $db;
    }

    /**
     * WEB/INTRA reads for the explicit signed Consulta alumne DEV actions.
     * Independent from writer qualification: keep the configured credential
     * boundary, verify the real schema and require a fresh read-only session.
     * No shared-account exception, writer profile, PRE/PROD fallback or gate.
     */
    public static function makeStudentConsultationReader(array $config,string $kind,array $actor): \PDO
    {
        $targets=['intranet'=>'legacy_intranet_db','web'=>'legacy_db'];
        if (!isset($targets[$kind]) || ($config['env']??null)!=='development'
            || getenv('SIF_ENV')!=='development'
            || !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)
            || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')
            || ($actor['source_channel']??null)!=='INTERNAL_API'
            || !is_string($actor['request_id']??null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$actor['request_id'])!==1) {
            throw \Prisma\Sif\Exception\SifException::unavailable('STUDENT_READ_CONTEXT');
        }
        $target=$targets[$kind];
        $prefix=$kind==='intranet'?'STUDENT_READ_INTRA':'STUDENT_READ_WEB';
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        try {
            \SifDatabaseCredentialBoundary::assertSafe($config);
        } catch (\Throwable $error) {
            throw new \Prisma\Sif\Exception\SifException($prefix.'_CONFIG',503,$error);
        }
        $bundle=$config[$target]??[];
        foreach (['dsn','user','password'] as $key) {
            if (!is_string($bundle[$key]??null) || $bundle[$key]==='')
                throw \Prisma\Sif\Exception\SifException::unavailable($prefix.'_CONFIG');
        }
        try {
            $db=self::makeFromConfig($bundle,'Student consultation reader',[
                \PDO::ATTR_PERSISTENT=>false,\PDO::ATTR_EMULATE_PREPARES=>false]);
        } catch (\Throwable $error) {
            throw new \Prisma\Sif\Exception\SifException($prefix.'_CONNECTION',503,$error);
        }
        try {
            \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,$kind);
        } catch (\Throwable $error) {
            throw new \Prisma\Sif\Exception\SifException($prefix.'_SCHEMA',503,$error);
        }
        try {
            self::requireStudentReadOnlySession($db);
        } catch (\Throwable $error) {
            throw new \Prisma\Sif\Exception\SifException($prefix.'_READ_ONLY',503,$error);
        }
        return $db;
    }

    /** FAC028's exact signed route ACL uses the existing INTRA owner only
     * as a disposable read-only observer. No payment-projection qualification
     * is inferred from this connection; all source/write gates remain. */
    public static function makeFac028AuthorizationReader(array $config,array $actor): \PDO
    {
        if (($config['shared_dev_owner']??null)!=='FAC028' || !self::sharedDevOwner($config)
            || !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)
            || ($actor['source_channel']??null)!=='INTERNAL_API'
            || !is_string($actor['request_id']??null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$actor['request_id'])!==1)
            throw \Prisma\Sif\Exception\SifException::unavailable('FAC028_AUTHORIZATION_CONNECTION_CONTEXT');
        $db=self::makeSharedDevSession($config,'legacy_intranet_db','intra_dev');
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'intranet');
        self::requireStudentReadOnlySession($db);
        return $db;
    }

    /** A signed manual-workspace observation is not a payment writer.
     * Enforce the existing central DEV credential/schema boundary and a
     * verified read-only session even while the writer fence is qualifying.
     * The owner-specific write connections and gates remain unchanged. */
    public static function makeManualWorkspaceObservationReader(array $config,string $kind,array $actor): \PDO
    {
        $targets=['intranet'=>['legacy_intranet_db','intra_dev'],'web'=>['legacy_db','web_dev']];
        if (!isset($targets[$kind]) || ($config['env']??null)!=='development'
            || getenv('SIF_ENV')!=='development'
            || ($config['shared_dev_owner']??null)!=='MANUAL_WORKSPACE'
            || !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)
            || ($actor['source_channel']??null)!=='INTERNAL_API'
            || !is_string($actor['request_id']??null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$actor['request_id'])!==1)
            throw \Prisma\Sif\Exception\SifException::unavailable('MANUAL_OBSERVATION_CONTEXT');
        [$target,$schema]=$targets[$kind];
        if (self::sharedDevOwner($config)) {
            $db=self::makeSharedDevSession($config,$target,$schema);
        } else {
            require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
            \SifDatabaseCredentialBoundary::assertSafe($config);
            $db=self::makeFromConfig($config[$target]??[],'Manual workspace observation',[
                \PDO::ATTR_PERSISTENT=>false,\PDO::ATTR_EMULATE_PREPARES=>false]);
        }
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,$kind);
        self::requireStudentReadOnlySession($db);
        return $db;
    }

    /** Manual SMTP DEV cron reads WEB.params but does not own the payment
     * projection. Keep the existing credentials and isolate the read session
     * from the independently qualified invoice-link connection. */
    public static function makeManualMailWebReader(array $config): \PDO
    {
        $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
        if (PHP_SAPI!=='cli' || $policy::environment($config)!=='development'
            || !$policy::mailReady('MANUAL'))
            throw new \RuntimeException('MANUAL_SMTP_WEB_READER_CONTEXT');
        $policy::assertTransitional($config);
        return self::openDevMailReadOnlySession($config,'MANUAL_SMTP');
    }

    /**
     * One-shot synthetic post-payment QA only. Does not expose a PDO or
     * relax grants on any operational writer/worker. Credentials are read
     * from the same existing WEB DEV profile used by the manual mail cron.
     * The only credential query is the canonical dated payment profile.
     */
    public static function resolveQaPostpaymentSmtpProfile(array $config): array
    {
        $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
        $expected=array_filter([
            realpath(dirname(__DIR__,2).'/scripts/qa-postpayment-no-persist-20261230.php'),
            realpath(dirname(__DIR__,2).'/scripts/qa-fraction-postpayment-no-persist-20261231.php'),
        ],static fn($path)=>is_string($path));
        // Comvive may execute the private CLI script through an outer
        // launcher. SCRIPT_FILENAME identifies that launcher, not the
        // immediate code executing this call. Verify the canonical PHP
        // callsite instead, never a request parameter or caller argument.
        $frame=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]??[];
        $caller=is_string($frame['file']??null)?realpath($frame['file']):false;
        if ($caller===false || !in_array($caller,$expected,true))
            throw new \RuntimeException('QA_SMTP_WEB_READER_CONTEXT');
        if (PHP_SAPI!=='cli') throw new \RuntimeException('QA_SMTP_WEB_READER_CLI_REQUIRED');
        // The authorized runner itself enforces exactly one CLI argv
        // entry before this call, including when launched via require.
        try {
            if ($policy::environment($config)!=='development')
                throw new \RuntimeException('DEV required');
        } catch (\Throwable) {
            throw new \RuntimeException('QA_SMTP_WEB_READER_ENVIRONMENT');
        }
        if (!$policy::mailReady('RECEIPT'))
            throw new \RuntimeException('QA_SMTP_WEB_READER_MAIL_POLICY');
        if (($config['legacy_db_profile']??'reader')!=='reader' || isset($config['shared_dev_owner']))
            throw new \RuntimeException('QA_SMTP_WEB_READER_ROLE');
        try {
            $policy::assertTransitional($config);
        } catch (\Throwable) {
            throw new \RuntimeException('QA_SMTP_TRANSITIONAL_REQUIRED');
        }
        $web=self::openDevMailReadOnlySession($config,'QA_SMTP');
        try {
            return (new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())->resolve($web,'development');
        } catch (\Throwable $e) {
            // Fixed, code-owned error codes only: never reveal the raw
            // profile, the actual account, a SQL exception or credentials.
            throw new \RuntimeException(match($e->getMessage()) {
                'Legacy course SMTP source requires independent DEV read'=>'QA_SMTP_PROFILE_SOURCE_NOT_READONLY',
                'Legacy course SMTP WEB database target invalid'=>'QA_SMTP_WEB_DATABASE_MISMATCH',
                'Legacy course SMTP profile cannot be read'=>'QA_SMTP_PROFILE_QUERY_FAILED',
                'Legacy course SMTP profile missing or overlapping'=>'QA_SMTP_PROFILE_MISSING_OR_MULTIPLE',
                'Legacy course SMTP profile malformed'=>'QA_SMTP_PROFILE_FORMAT_INVALID',
                'Legacy course SMTP profile credentials invalid'=>'QA_SMTP_PROFILE_FIELDS_INVALID',
                default=>'QA_SMTP_PROFILE_SOURCE_READ_FAILED',
            });
        }
    }

    /** Common restricted session for the two private DEV SMTP consumers. */
    private static function openDevMailReadOnlySession(array $config,string $scope): \PDO
    {
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        try {
            // Do not admit owner-sharing overrides on a generic cron reader.
            if (isset($config['shared_dev_owner'])) throw new \RuntimeException('Unexpected owner');
            \SifDatabaseCredentialBoundary::assertSafe($config);
            $bundle=$config['legacy_db']??[];
            foreach (['dsn','user','password'] as $key)
                if (!is_string($bundle[$key]??null)||$bundle[$key]==='')
                    throw new \RuntimeException('Incomplete WEB credentials');
        } catch (\Throwable) {
            throw new \RuntimeException($scope.'_WEB_READER_CONFIG');
        }
        try {
            $db=self::makeFromConfig($bundle,'DEV private SMTP WEB reader',[
                \PDO::ATTR_PERSISTENT=>false,\PDO::ATTR_EMULATE_PREPARES=>false]);
        } catch (\Throwable) {
            throw new \RuntimeException($scope.'_WEB_CONNECTION_FAILED');
        }
        try {
            \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'web');
        } catch (\Throwable) {
            throw new \RuntimeException($scope.'_WEB_DATABASE_MISMATCH');
        }
        try {
            self::requireStudentReadOnlySession($db);
        } catch (\Throwable) {
            throw new \RuntimeException($scope.'_WEB_READ_ONLY_FAILED');
        }
        return $db;
    }

    /** Only the already-authorized direct invoice mail continuation uses
     * the same DEV application owner as UC004 issuance. The general SMTP
     * reader/outbox connection remains unchanged. Never promote PRE/PROD. */
    public static function makeUc004MailCollectionSessions(array $config): array
    {
        if (PHP_SAPI!=='cli'
            || !\Prisma\Sif\Service\TransitionalCronEnvironment::mailReady('MANUAL')
            || !\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::directEnabled()
            || !\Prisma\Sif\Service\InvoicePaymentLinkRuntime::enabled())
            throw \Prisma\Sif\Exception\SifException::unavailable('UC004 mail collection owner unavailable');
        return self::makeUc004CollectionPair($config);
    }

    /** Public checkout may reuse the UC004 owner only after an authentic
     * bearer selects a persisted direct UC004 root. No browser invoice ID,
     * no fallback for unrelated links, and the checkout itself still
     * rechecks token, scope, bank custody and original authorization. */
    public static function directUc004CheckoutSessions(array $config,\PDO $reader,string $token):?array
    {
        if (!\Prisma\Sif\Service\InvoicePaymentLinkRuntime::enabled()) return null;
        $proof=\Prisma\Sif\Service\InvoicePaymentLinkToken::verify($token,
            \Prisma\Sif\Service\InvoicePaymentLinkRuntime::key());
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($reader,'sif');
        $q=$reader->prepare("SELECT f.IDEMPOTENCY_KEY,f.TIPUS_FACTURA,f.EMESA_ABANS_COBRAMENT,l.VERSION_NO
            FROM invoice_payment_link l JOIN factura f ON BINARY f.UUID_FACTURA=BINARY l.UUID_FACTURA
            WHERE l.PUBLIC_ID=? LIMIT 2");
        $q->execute([$proof['public_id']]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        $f=$rows[0]??null;
        if(count($rows)!==1||(int)$f['VERSION_NO']!==$proof['version'])
            throw \Prisma\Sif\Exception\SifException::notFound('Invoice link unavailable');
        if($f['TIPUS_FACTURA']!=='F1'||(int)$f['EMESA_ABANS_COBRAMENT']!==1
            ||!\Prisma\Sif\Service\GroupedUc004Coverage::isCandidateKey($f['IDEMPOTENCY_KEY']))return null;
        return self::makeUc004CollectionPair($config);
    }

    private static function makeUc004CollectionPair(array $config):array
    {
        $owner=$config;
        $owner['shared_dev_owner']='UC004';
        if (!self::sharedDevOwner($owner))
            throw \Prisma\Sif\Exception\SifException::unavailable('UC004 collection owner unavailable');
        $sif=self::make($owner);
        $web=self::makeLegacy($owner);
        \Prisma\Sif\Service\InvoicePaymentLinkRuntime::assertAdmission($sif,$web);
        return [$sif,$web];
    }

    private static function requireStudentReadOnlySession(\PDO $db):void
    {
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $db->getAttribute(\PDO::ATTR_ERRMODE)!==\PDO::ERRMODE_EXCEPTION
            || !in_array($db->getAttribute(\PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || $db->exec('SET SESSION TRANSACTION READ ONLY')===false)
            throw new \RuntimeException('Student reader session could not be made read-only');
        // MySQL 8 and older MySQL/MariaDB use different names. Do not ignore
        // access or transport errors; only an unknown variable permits fallback.
        try {
            $state=$db->query('SELECT @@SESSION.transaction_read_only')->fetchColumn();
        } catch (\PDOException $error) {
            if ((int)($error->errorInfo[1]??0)!==1193) throw $error;
            $state=$db->query('SELECT @@SESSION.tx_read_only')->fetchColumn();
        }
        if (!in_array($state,[1,'1'],true))
            throw new \RuntimeException('Student reader session read-only state not verified');
    }

    /** The manually authorized DEV workspace already uses central MySQL
     * credentials. Only the UC023 original postcommit owner may open this
     * new WEB session; never a generic reader promotion or PRE/PROD fallback. */
    public static function sharedUc023Projection(array $config):bool
    {
        return ($config['shared_dev_owner']??null)==='MANUAL_WORKSPACE' && self::sharedDevOwner($config)
            && (\Prisma\Sif\Service\ManualLinkedRuntime::active('UC023',true)
                || \Prisma\Sif\Service\ManualLinkedRuntime::active('LATER',true)
                || \Prisma\Sif\Service\ManualLinkedRuntime::active('RECOVERY',true))
            && \Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled();
    }

    public static function makeUc023Projection(array $config,string $stage):\PDO
    {
        if (!self::sharedUc023Projection($config)
            || !match($stage){
                'payment'=>getenv('SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED')==='1',
                'summary'=>getenv('SIF_UC047_WEB_WRITE_ENABLED')==='1'
                    &&getenv('SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED')==='1',
                default=>false
            }) throw new \LogicException('UC023 central projection outside qualified workspace');
        return self::makeSharedDevSession($config,'legacy_db','web_dev');
    }

    /**
     * Exceptional UC-019 writer account, distinct from the shared readonly
     * SIF_LEGACY_DB credentials. DEV only; privileges limited to WEB.VALID_DESC.
     */
    public static function makeUsocSecretaryWriter(array $config): \PDO
    {
        if (!(($config['env'] ?? null)==='development' && getenv('SIF_ENV')==='development'
            && getenv('SIF_UC019_SECRETARIA_DEV_ENABLED')==='1')
            && !\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('USOC',$config)) {
            throw new \RuntimeException('UC-019 secretary writer unavailable');
        }
        $writer=$config['uc019_secretary_web_write_db'] ?? [];
        if (($config['env'] ?? null)!=='development' || self::crossChannelFenceRequested()) {
            $dsn=$writer['dsn']??'';
            if (!is_string($dsn) || !str_starts_with($dsn,'mysql:')
                || preg_match_all('/(?:^|;)\s*dbname\s*=\s*([^;]+)(?=;|$)/i',substr($dsn,6),$matches)!==1
                || trim($matches[1][0])!==\Prisma\Sif\Service\TransitionalBusinessRuntime::schema('web')
                || empty($writer['user']) || empty($writer['password']))
                throw new \RuntimeException('UC-019 dedicated writer required');
            foreach (['db','legacy_db','legacy_intranet_db'] as $role) {
                $reader=$config[$role]??[];
                if (($writer['user']??null)===($reader['user']??null)
                    || ($writer['password']??null)===($reader['password']??null))
                    throw new \RuntimeException('UC-019 dedicated writer required');
            }
        }
        $pdo=self::makeFromConfig($writer, 'UC-019 WEB writer');
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($pdo,'web');
        if(self::crossChannelFenceRequested())TransitionalWebGrantBoundary::assertSession($pdo,'web','usoc_secretary');
        return $pdo;
    }

    private static function crossChannelFenceRequested():bool
    {
        return \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested();
    }

    /** Separate reconciliation writer; never grant UPDATE to the reader. */
    public static function makeClaimProjectionWriter(array $config): \PDO
    {
        if(!\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled())
            throw new \LogicException('Claim projection writer requires qualified fence');
        $writer=['dsn'=>(string)getenv('SIF_CLAIM_WEB_WRITER_DSN'),
            'user'=>(string)getenv('SIF_CLAIM_WEB_WRITER_USER'),
            'password'=>(string)getenv('SIF_CLAIM_WEB_WRITER_PASSWORD')];
        self::assertDedicatedWebWriter($config,$writer);
        $config['legacy_db']=$writer;
        $config['legacy_db_profile']='claim_projection';
        return self::makeLegacy($config);
    }

    public static function makeRedsysProjectionWriter(array $config): \PDO
    {
        if(!\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled())
            throw new \LogicException('Redsys projection writer requires qualified fence');
        $writer=($config['env']??null)==='production'
            ? RedsysProductionWriters::settings($config,'SIF_REDSYS_WEB_WRITER')
            : ['dsn'=>(string)getenv('SIF_REDSYS_WEB_WRITER_DSN'),
            'user'=>(string)getenv('SIF_REDSYS_WEB_WRITER_USER'),
            'password'=>(string)getenv('SIF_REDSYS_WEB_WRITER_PASSWORD')];
        self::assertDedicatedWebWriter($config,$writer);
        $config['legacy_db']=$writer;
        $config['legacy_db_profile']='redsys_projection';
        return self::makeLegacy($config);
    }

    public static function assertDedicatedWebWriter(array $config,array $writer):void
    {
        if(empty($writer['dsn'])||empty($writer['user'])||empty($writer['password'])
            ||($writer['dsn']??null)!==($config['legacy_db']['dsn']??null))
            throw new \RuntimeException('Dedicated WEB writer configuration required');
        foreach(['db','legacy_db','legacy_intranet_db'] as $role){
            $other=$config[$role]??[];
            if($writer['user']===($other['user']??null)||$writer['password']===($other['password']??null))
                throw new \RuntimeException('Dedicated WEB writer credential reused');
        }
    }

    /** FAC027 uses the existing UC006 dedicated academic WEB account.
     * Never fall back to the shared SIF legacy readonly identity. This
     * composition remains behind the consolidated UC012 endpoint NO-GO. */
    public static function makeFinalAcademicWriter(array $config): \PDO
    {
        if (($config['env'] ?? null)!=='development' || getenv('SIF_ENV')!=='development'
            || getenv('SIF_ENROLLMENT_CANCELLATION_WEB_DATABASE')!=='web_dev') {
            throw new \RuntimeException('FINAL academic writer unavailable');
        }
        $prefix='SIF_ENROLLMENT_CANCELLATION_WEB_';
        $dsn=(string)getenv($prefix.'DSN'); $user=(string)getenv($prefix.'USER');
        $password=(string)getenv($prefix.'PASSWORD');
        if(!str_starts_with($dsn,'mysql:')||$user===''||$password==='') throw new \RuntimeException('FINAL academic writer unavailable');
        $options=[];
        foreach(explode(';',substr($dsn,6)) as $part) {
            if(!str_contains($part,'=')) throw new \RuntimeException('Invalid academic DSN');
            [$key,$value]=array_map('trim',explode('=',$part,2));
            if(!in_array($key,['host','port','dbname','charset'],true)||isset($options[$key])||$value==='') throw new \RuntimeException('Invalid academic DSN');
            $options[$key]=$value;
        }
        if(($options['dbname']??null)!=='web_dev'||($options['charset']??null)!=='utf8mb4'||empty($options['host']))
            throw new \RuntimeException('Invalid academic DB identity');
        foreach(['SIF_DB_USER','SIF_LEGACY_DB_USER','SIF_LEGACY_INTRANET_DB_USER'] as $other)
            if(strcasecmp($user,(string)getenv($other))===0) throw new \RuntimeException('Independent academic writer required');
        $db=self::makeFromConfig(['dsn'=>$dsn,'user'=>$user,'password'=>$password],'FINAL academic WEB');
        $db->setAttribute(\PDO::ATTR_EMULATE_PREPARES,false);
        if($db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') throw new \RuntimeException('Invalid academic DB identity');
        $db->exec("SET time_zone='+00:00'");
        return $db;
    }

    /** Reuse the two pre-existing DEV bundles only for the terms owner.
     * The INTRA session is an identity/read probe, never a second writer.
     * CourseTermsStorage qualifies the shared physical server and WEB session.
     */
    public static function makeCourseTermsSessions(array $config):array
    {
        if (($config['shared_dev_owner']??null)!=='COURSE_TERMS' || !self::sharedDevOwner($config)
            || getenv('SIF_COURSE_TERMS_DEV')!=='1')
            throw new \RuntimeException('Course terms owner unavailable');
        \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
        $web=self::makeSharedDevSession($config,'legacy_db','web_dev');
        $intra=self::makeSharedDevSession($config,'legacy_intranet_db','intra_dev');
        self::requireStudentReadOnlySession($intra);
        return [$web,$intra];
    }

    private static function sharedDevOwner(array $config):bool
    {
        if (!isset($config['shared_dev_owner'])) return false;
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        return \SifDatabaseCredentialBoundary::sharedDevOwner($config);
    }

    /** No claim of narrowly scoped MySQL grants: these existing owners have
     * an application boundary. Revalidate exact environment & physical schema. */
    private static function sharedDevConnectionSettings(array $config,string $role,string $schema):array
    {
        \SifDatabaseCredentialBoundary::assertSafe($config);
        $bundle=$config[$role]??[];
        foreach (['dsn','user','password'] as $key)
            if (!is_string($bundle[$key]??null)||trim($bundle[$key])===''||preg_match('/[\x00-\x1F\x7F]/',$bundle[$key])!==0)
                throw new \RuntimeException('Central DEV connection incomplete');
        $parts=[];
        foreach (explode(';',substr($bundle['dsn'],6)) as $part) {
            if ($part==='') continue;
            $pair=explode('=',$part,2);
            if(count($pair)!==2)throw new \RuntimeException('Central DEV DSN invalid');
            [$key,$value]=array_map('trim',$pair);
            if (!in_array($key,['host','port','dbname','charset'],true)||$value===''||isset($parts[$key]))
                throw new \RuntimeException('Central DEV DSN invalid');
            $parts[$key]=$value;
        }
        $host=$parts['host']??'';$port=$parts['port']??'3306';
        if (!str_starts_with($bundle['dsn'],'mysql:')||($parts['dbname']??null)!==$schema||$host===''
            ||str_starts_with(strtolower($host),'p:')||($parts['charset']??'utf8mb4')!=='utf8mb4'
            ||!ctype_digit($port)||(int)$port<1||(int)$port>65535)
            throw new \RuntimeException('Central DEV target invalid');
        return ['dsn'=>'mysql:host='.$host.';port='.$port.';dbname='.$schema.';charset=utf8mb4',
            'user'=>$bundle['user'],'password'=>$bundle['password']];
    }

    private static function makeSharedDevSession(array $config,string $role,string $schema):\PDO
    {
        $bundle=self::sharedDevConnectionSettings($config,$role,$schema);
        try {
            $db=new \PDO($bundle['dsn'],
                $bundle['user'],$bundle['password'],[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_PERSISTENT=>false,\PDO::ATTR_EMULATE_PREPARES=>false]);
            if ($db->query('SELECT DATABASE()')->fetchColumn()!==$schema) throw new \RuntimeException('Wrong database');
            $db->exec("SET time_zone='+00:00'");
            return $db;
        } catch (\Throwable) { throw new \RuntimeException('Central DEV database unavailable'); }
    }

    /** Core PROD connections are bound to their actual configured schema,
     * independently of the optional transitional writer fence. */
    private static function makePrimary(array $config,string $role,string $label): \PDO
    {
        $expected = null;
        if (($config['env'] ?? null) === 'production' || getenv('SIF_ENV') === 'production') {
            if (($config['env'] ?? null) !== 'production' || getenv('SIF_ENV') !== 'production') {
                throw new \RuntimeException('SIF_DATABASE_RUNTIME_ENVIRONMENT_MISMATCH');
            }
            require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
            \SifDatabaseCredentialBoundary::assertSafe($config);
            $expected = \SifDatabaseCredentialBoundary::configuredDatabase($config,$role);
            if ($expected !== \SifDatabaseCredentialBoundary::runtimeDatabase($role)) {
                throw new \RuntimeException('SIF_DATABASE_RUNTIME_SCHEMA_MISMATCH');
            }
        }
        $db = self::makeFromConfig($config[$role] ?? [],$label);
        if ($expected !== null && $db->query('SELECT DATABASE()')->fetchColumn() !== $expected) {
            throw new \RuntimeException('SIF_DATABASE_SESSION_IDENTITY_MISMATCH');
        }
        return $db;
    }

    private static function makeFromConfig(array $dbConfig, string $label, array $options=[]): \PDO
    {
        $dsn = (string) ($dbConfig['dsn'] ?? '');
        if ($dsn === '') {
            throw new \RuntimeException("{$label} DSN not configured");
        }

        $db = new \PDO(
            $dsn,
            (string) ($dbConfig['user'] ?? ''),
            (string) ($dbConfig['password'] ?? ''),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION] + $options
        );
        $db->exec('SET NAMES utf8mb4');

        return $db;
    }
}


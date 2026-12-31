<?php
require_once __DIR__ . '/inc/TransitionalLegacyWriterGuard.php';
require_once __DIR__ . '/inc/Cur010WebSharedWriter.php';
require_once __DIR__ . '/inc/TransitionalDedicatedWebWriter.php';
require_once __DIR__ . '/inc/WebDevEnrollmentWriter.php';
require_once __DIR__ . '/PrismaWebLayout.php';

/**
  * @class ConnexioBD
  * @brief Cont� tota la informaci� relacionada amb la connexi� a la base de dades
*/
class ConnexioBBDDSTMT {
   public $servidor; /**< string Nom de la maquina on es troba la BD, generalment es localhost */
   public $nomBD; /**< string Nom de la BD  */
   public $nomUsuari; /**< string Nom del usuari autoritzat a entrar a la BD  */
   public $numRows;
   public $port;
   private $transactionActive = false;
   private ?int $transactionThreadId = null;
   // Compatibility is disabled by default on all routes and enabled only
   // around the authenticated, read-only GROUP/PACK checkout GET.
   private static bool $groupedReadOnlyDuplicateCloseRecovery = false;
   private static bool $groupedReadOnlyDuplicateCloseReported = false;
   public $password; /**< string Contrasenyaa de l'usuari */

   public $connexio; /**< string La connexio a la base de dades. Ex: $connexio = mysqli_connect('localhost',$usuari,$pw,$bbdd);  */
   public $sentencia; /**< string La consultat a la base de dades. Ex: $result_dates = mysqli_query ($connexio, "SELECT XXX");  */


   /*********************************** FUNCIONS CONSTRUCTORS /***********************************/
   /*
   * @brief Constructor de la classe
   * @return Connexi� de la base de dades.
   */
   private ?string $writerProfile = null;
   private bool $readOnly = false;
   private ?WebReadOnlySession $reader = null;
   private ?mysqli $verifiedWriter = null;
   private ?int $verifiedWriterThread = null;
   private array $writerBase = [];

   public function __construct(?string $profile = null)
   {
      require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
      $this->readOnly = $profile === 'READ_ONLY';
      $this->writerBase = $this->readOnly ? WebDatabaseConfig::readOnly() : WebDatabaseConfig::read();
      $this->writerProfile = $this->readOnly ? null : $profile;
      $webConfig = $this->writerProfile === null ? $this->writerBase : WebDevEnrollmentWriter::settings($profile,$this->writerBase);
      $servidor = $webConfig['host'];
      $bbdd = $webConfig['name'];
      $usuari = $webConfig['user'];
      $pw = $webConfig['password'];
      $this->port = $webConfig['port'];

      $this->servidor=$servidor;
      $this->nomBD=$bbdd;
      $this->nomUsuari=$usuari;
      $this->password=$pw;
      $this->numRows=0;
   }

   /*
   * @brief Connexi� a la base de dades
   * @return S'ha connectat a la base de dades.
   */
   public function connectarBD()
   {
      /* Obrim la connexió */
      if ($this->readOnly) {
         require_once __DIR__ . '/inc/WebReadOnlySession.php';
         if ($this->reader !== null) throw new LogicException('WEB reader already connected');
         $this->reader = WebReadOnlySession::open();
         $this->connexio = $this->reader;
         return;
      }
      $this->transactionActive = false;
      $this->transactionThreadId = null;
      if (TransitionalDedicatedWebWriter::requested()) {
         if ($this->writerProfile === null) {
            TransitionalLegacyWriterGuard::assertWebConfig((string)$this->nomBD,(string)$this->servidor,(string)$this->nomUsuari);
         } else {
            $expected=WebDevEnrollmentWriter::settings($this->writerProfile,$this->writerBase);
            if ($this->nomBD!==$expected['name'] || $this->servidor!==$expected['host']
                || $this->nomUsuari!==$expected['user'] || $this->password!==$expected['password']
                || $this->port!==$expected['port']) throw new RuntimeException('Dedicated WEB configuration changed',503);
         }
      }
      $this->connexio = $this->writerProfile === null
         ? new mysqli($this->servidor,$this->nomUsuari,$this->password, $this->nomBD, $this->port)
         : WebDevEnrollmentWriter::connect($this->writerProfile, [
            'host'=>$this->servidor,'user'=>$this->nomUsuari,'password'=>$this->password,
            'name'=>$this->nomBD,'port'=>$this->port,
         ]);

      /* Comprovem la connexió */
      if (mysqli_connect_errno()) {
         throw new Exception("No es pot connectar: " . mysqli_connect_error());
      }

      $this->verifiedWriter = null;
      $this->verifiedWriterThread = null;
      if (TransitionalDedicatedWebWriter::requested() && $this->writerProfile !== null) {
         try { WebDevEnrollmentWriter::assertMysqli($this->connexio,$this->writerProfile); }
         catch (Throwable $e) { $this->connexio->close(); throw $e; }
         $this->verifiedWriter = $this->connexio;
         $this->verifiedWriterThread = (int)$this->connexio->thread_id;
      } else TransitionalLegacyWriterGuard::assertWebSession($this->connexio);
      if (!$this->connexio->set_charset("utf8mb4")) {
         throw new RuntimeException("WEB_DB_CHARSET_UTF8MB4_FAILED");
      }
   }

   /*
   * @brief Fer una consulta a la base de dades
   * @param $sentenciaSQL Consulta SQL que es vol fer a la base de dades.
   * @return Realitza la consulta a la base de dades.
   */
   function prepare($sentenciaSQL)
   {
      if ($this->readOnly) {
         if ($this->reader === null || $this->connexio !== $this->reader)
            throw new RuntimeException('WEB reader session unavailable',503);
         return $this->sentencia = $this->reader->prepare($sentenciaSQL);
      }
      if (TransitionalDedicatedWebWriter::requested() && $this->writerProfile !== null) {
         if ($this->verifiedWriter !== $this->connexio || $this->verifiedWriterThread !== (int)$this->connexio->thread_id)
            throw new RuntimeException('Dedicated WEB session changed',503);
         TransitionalDedicatedWebWriter::assertPrepared($sentenciaSQL,$this->writerProfile);
      } else {
         TransitionalLegacyWriterGuard::assertWebSession($this->connexio);
         TransitionalLegacyWriterGuard::assertSql($sentenciaSQL);
         $policy=Cur010WebSharedWriter::policy($sentenciaSQL);
         if ($policy!==null) return $this->sentencia=new Cur010ScopedLegacyStatement($this->connexio,$sentenciaSQL,$policy);
      }
      $this->sentencia =$this->connexio->prepare($sentenciaSQL);
      return $this->sentencia;
   }

   /*
   * @brief Torna el id de l'ultim registre inserit
   * @return Retorna el id de l'ultim registre inserit.
   */
   function lastInsertId()
   {
      if ($this->readOnly) throw new LogicException('WEB reader cannot perform writer operation');
      return $this->connexio->insert_id;
   }

   /*
   * @brief Inicia una transacció explícita sobre la connexió legacy.
   */
   function beginTransaction()
   {
      if ($this->readOnly) throw new LogicException('WEB reader cannot perform writer operation');
      if (!$this->connexio->begin_transaction()) {
         throw new Exception('No es pot iniciar la transacció');
      }
      $this->transactionActive = true;
      $this->transactionThreadId = (int) $this->connexio->thread_id;
   }

   /*
   * @brief Confirma la transacció activa.
   */
   function commitTransaction()
   {
      if ($this->readOnly) throw new LogicException('WEB reader cannot perform writer operation');
      if (!$this->connexio->commit()) {
         throw new Exception('No es pot confirmar la transacció');
      }
      $this->transactionActive = false;
      $this->transactionThreadId = null;
   }

   /*
   * @brief Reverteix la transacció activa. S'utilitza també en vies d'error.
   */
   function rollbackTransaction()
   {
      if ($this->readOnly) throw new LogicException('WEB reader cannot perform writer operation');
      try {
         if (isset($this->connexio) && $this->connexio) {
            $this->connexio->rollback();
         }
      } finally {
         $this->transactionActive = false;
         $this->transactionThreadId = null;
      }
   }

   /**
    * UC091: the same managed WEB connection must still own the transaction.
    * No performance_schema permissions are required. Querying a session
    * variable alone does NOT prove an active transaction: that is why
    * we also require the same owner, thread ID and begin/commit lifecycle.
    */
   public function assertActiveGroupTransaction(mysqli $db): void
   {
      if (!$this->transactionActive
         || !($this->connexio instanceof mysqli)
         || $this->connexio !== $db
         || $this->transactionThreadId === null
         || $this->transactionThreadId < 1
         || (int) $db->thread_id !== $this->transactionThreadId) {
         throw new RuntimeException('UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
      }

      $stmt = $db->prepare('SELECT @@SESSION.transaction_isolation');
      if (!$stmt) {
         throw new RuntimeException('UC091_GROUP_TRANSACTION_ISOLATION_UNAVAILABLE');
      }
      try {
         if (!$stmt->execute() || !$stmt->bind_result($isolation)) {
            throw new RuntimeException('UC091_GROUP_TRANSACTION_ISOLATION_UNAVAILABLE');
         }
         $first = $stmt->fetch();
         if ($first !== true || $stmt->errno !== 0) {
            throw new RuntimeException('UC091_GROUP_TRANSACTION_ISOLATION_UNAVAILABLE');
         }
         if (!is_string($isolation)
            || strtoupper(str_replace(' ', '-', trim($isolation))) !== 'REPEATABLE-READ') {
            throw new DomainException('UC091_GROUP_TRANSACTION_ISOLATION_MISMATCH');
         }
         if ($stmt->fetch() !== null || $stmt->errno !== 0) {
            throw new RuntimeException('UC091_GROUP_TRANSACTION_ISOLATION_UNAVAILABLE');
         }
      } finally {
         $stmt->close();
      }
   }

   /*
   * @brief Reserva un named lock MySQL per serialitzar una operació legacy.
   */
   function reserveNamedLock($lockName, $timeoutSeconds = 10)
   {
      if ($this->readOnly) throw new LogicException('WEB reader cannot perform writer operation');
      $lockName = (string) $lockName;
      if ($lockName === '' || strlen($lockName) > 64) {
         throw new Exception('Nom de lock invàlid');
      }

      $stmt = $this->connexio->prepare('SELECT GET_LOCK(?, ?)');
      if (!$stmt) {
         throw new Exception('No es pot preparar el named lock');
      }
      $stmt->bind_param('si', $lockName, $timeoutSeconds);
      $stmt->execute();
      $stmt->bind_result($locked);
      $stmt->fetch();
      $stmt->close();

      if ((int) $locked !== 1) {
         throw new Exception('No s\'ha pogut reservar el named lock');
      }
   }

   /*
   * @brief Allibera un named lock MySQL reservat a la connexió actual.
   */
   function releaseNamedLock($lockName)
   {
      if ($this->readOnly) throw new LogicException('WEB reader cannot perform writer operation');
      if (!isset($this->connexio) || !$this->connexio) {
         return;
      }

      $lockName = (string) $lockName;
      if ($lockName === '' || strlen($lockName) > 64) {
         return;
      }

      $stmt = $this->connexio->prepare('SELECT RELEASE_LOCK(?)');
      if (!$stmt) {
         return;
      }
      $stmt->bind_param('s', $lockName);
      $stmt->execute();
      $stmt->close();
   }

   /*
   * Reserva persistent d'IDPAG per operació, independent dels INSERT posteriors.
   * Requereix la migració web/database/migrations/2026_10_14_idpag_sequence.sql.
   * Reserva amb connexio dedicada: no depen de transaccions de negoci obertes.
   */
   function reserveIdPag($timeoutSeconds = 10)
   {
      if ($this->readOnly) throw new LogicException('WEB reader cannot perform writer operation');
      // La connexio de negoci pot tenir una transaccio oberta encara que
      // @@autocommit = 1; nomes una connexio nova garanteix el commit de reserva.
      if (TransitionalDedicatedWebWriter::requested()) {
         if ($this->writerProfile === null) throw new RuntimeException('IDPAG requires an authorized writer',503);
         $allocator = WebDevEnrollmentWriter::settings('WEB_ALLOCATOR',$this->writerBase);
         $db = WebDevEnrollmentWriter::connect('WEB_ALLOCATOR',$allocator);
      } else {
         $db = new mysqli($this->servidor, $this->nomUsuari, $this->password, $this->nomBD, $this->port);
      }
      if ($db->connect_errno) {
         throw new Exception('No es pot obrir connexio independent per reservar IDPAG');
      }
      $lockName = 'prisma_inscripcions_idpag_allocator';
      $lockHeld = false;
      try {
         WebDevEnrollmentWriter::assertMysqli($db,'WEB_ALLOCATOR');
         if (!$db->set_charset('utf8mb4')) {
            throw new Exception('No es pot configurar charset IDPAG');
         }
         $autocommitResult = $db->query('SELECT @@autocommit AS enabled');
         if (!$autocommitResult) {
            throw new Exception('No es pot comprovar autocommit IDPAG');
         }
         try {
            $autocommitRow = $autocommitResult->fetch_assoc();
         } finally {
            $autocommitResult->free();
         }
         if ((int) ($autocommitRow['enabled'] ?? 0) !== 1) {
            throw new Exception('Connexio de reserva IDPAG sense autocommit');
         }

         $stmt = $db->prepare('SELECT GET_LOCK(?, ?)');
         if (!$stmt) {
            throw new Exception('No es pot preparar el lock IDPAG');
         }
         try {
            $stmt->bind_param('si', $lockName, $timeoutSeconds);
            $stmt->execute();
            $stmt->bind_result($locked);
            $stmt->fetch();
         } finally {
            $stmt->close();
         }
         if ((int) $locked !== 1) {
            throw new Exception('No s\'ha pogut reservar IDPAG');
         }
         $lockHeld = true;

         // Increment autocommit, durable abans de qualsevol SMTP o INSERT posterior.
         $sql = 'UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID(' .
             'LAST_IDPAG + 1) WHERE ID = 1';
         if (!$db->query($sql) || $db->affected_rows !== 1) {
            throw new Exception('No es pot actualitzar la reserva persistent IDPAG');
         }
         $result = $db->query('SELECT LAST_INSERT_ID() AS idpag');
         if (!$result) {
            throw new Exception('No es pot llegir IDPAG reservat');
         }
         try {
            $record = $result->fetch_assoc();
         } finally {
            $result->free();
         }
         $idPag = $record['idpag'] ?? null;
         if (!is_numeric($idPag) || (int) $idPag <= 0) {
            throw new Exception('IDPAG reservat no valid');
         }
         return (int) $idPag;
      } finally {
         try {
            if ($lockHeld) {
               $unlock = $db->prepare('SELECT RELEASE_LOCK(?)');
               if ($unlock) {
                  try {
                     $unlock->bind_param('s', $lockName);
                     $unlock->execute();
                  } finally {
                     $unlock->close();
                  }
               }
            }
         } finally {
            // Tanca la sessio (i el lock si RELEASE_LOCK ha fallat).
            $db->close();
         }
      }
   }

   /*
   * Allibera el named lock compartit per a l'allocator IDPAG.
   */
   function releaseIdPag()
   {
      if ($this->readOnly) throw new LogicException('WEB reader cannot perform writer operation');
      if (!isset($this->connexio) || !$this->connexio) {
         return;
      }
      $lockName = 'prisma_inscripcions_idpag_allocator';
      $stmt = $this->connexio->prepare('SELECT RELEASE_LOCK(?)');
      if (!$stmt) {
         return;
      }
      $stmt->bind_param('s', $lockName);
      $stmt->execute();
      $stmt->close();
   }

   /*
   * @brief Tanca la sessió de la base de dades
   * @return Tanca la sessió de la base de dades
   */
   /**
    * Scope a legacy duplicate-close compatibility exception to the
    * authenticated grouped-payment GET only. Not an implicit global recovery:
    * all mutation and non-group routes keep the original close semantics.
    */
   public static function setGroupedReadOnlyDuplicateCloseRecovery(bool $enabled): void
   {
      self::$groupedReadOnlyDuplicateCloseRecovery = $enabled;
      if (!$enabled) {
         self::$groupedReadOnlyDuplicateCloseReported = false;
      }
   }

   function closeStmt()
   {
      try {
         $this->sentencia->close();
      } catch (Error $error) {
         // A second close has no DB effect. Do not turn a read-only payment
         // view into HTTP 503 for exactly this already-closed condition.
         // Never suppress other Error, mysqli_sql_exception, or bad prepares.
         if (!self::$groupedReadOnlyDuplicateCloseRecovery
            || !str_contains($error->getMessage(), 'mysqli_stmt object is already closed')) {
            throw $error;
         }
         if (!self::$groupedReadOnlyDuplicateCloseReported) {
            self::$groupedReadOnlyDuplicateCloseReported = true;
            // A bounded, argument-free trace: the first frame is the exact
            // legacy caller of closeStmt(), not the internal mysqli error.
            $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
            $frame = $frames[0] ?? [];
            $name = basename((string) ($frame['file'] ?? ''));
            $safe = [
               'PagamentGrupAutomatic.php', 'Edicio.php', 'EdicioPack.php',
               'Curs.php', 'Info.php', 'InfoPack.php',
               'Perfil.php', 'Video.php', 'Imatge.php', 'Url.php', 'Text.php',
            ];
            $caller = in_array($name, $safe, true) ? $name : 'OTHER';
            $line = max(0, (int) ($frame['line'] ?? 0));
            error_log('PAY_GROUP_VIEW_ALREADY_CLOSED_STMT_RECOVERED caller='
               . $caller . ':' . $line);
         }
      }
   }

   /*
   * @brief Desconnexi� de la base de dades
   * @return Es desconnecta la connexi� a la BD.
   */
   function desconectarBD()
   {
      if ($this->readOnly) {
         if ($this->reader !== null) {
            try { $this->reader->close(); }
            finally { $this->reader = null; $this->connexio = null; }
         }
         return;
      }
      try {
         $this->connexio->close();
      } finally {
         $this->transactionActive = false;
         $this->transactionThreadId = null;
      }
   }
}
?>

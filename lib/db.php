<?php
/**
 * ADNCAR - Capa de persistencia sobre MySQL (PDO), sin dependencias externas.
 * Mantiene la misma API que la versión CSV para no alterar las páginas.
 */
declare(strict_types=1);

/** Conexión PDO singleton a MySQL. */
function adncar_pdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function adncar_table_columns(string $table): array
{
    if (!isset(adncar_schema()[$table])) {
        throw new RuntimeException("Tabla desconocida: {$table}");
    }
    return adncar_schema()[$table];
}

/** Valida que el nombre de tabla exista (evita inyección SQL por nombre). */
function adncar_assert_table(string $table): void
{
    adncar_table_columns($table);
}

/** Crea la base de datos y las tablas si no existen. */
function adncar_ensure_schema(): void
{
    $pdo = adncar_pdo();
    $pdo->exec("CREATE TABLE IF NOT EXISTS negocio (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        ruc VARCHAR(20) NULL,
        razon_social VARCHAR(150) NULL,
        nombre_comercial VARCHAR(150) NOT NULL DEFAULT 'ADNCAR',
        nombre_tienda VARCHAR(150) NULL,
        direccion VARCHAR(255) NULL,
        telefono VARCHAR(30) NULL,
        logo_mime VARCHAR(50) NULL,
        logo_data MEDIUMBLOB NULL,
        logo_updated_at INT UNSIGNED NULL,
        creado_en DATETIME NULL,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario VARCHAR(50) NOT NULL,
        nombre VARCHAR(100) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        rol ENUM('admin','mecanico') NOT NULL DEFAULT 'mecanico',
        creado_en DATETIME NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        UNIQUE KEY uq_usuario (usuario)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_intentos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        ip VARCHAR(45) NOT NULL,
        usuario VARCHAR(50) NOT NULL,
        intento_en DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_ip_time (ip, intento_en)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS marcas_modelos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        marca VARCHAR(100) NOT NULL,
        modelo VARCHAR(100) NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_marca_modelo (marca, modelo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migración segura si marcas_modelos ya existía sin columna id
    $hasId = $pdo->query("SHOW COLUMNS FROM marcas_modelos LIKE 'id'")->fetch();
    if (!$hasId) {
        $pdo->exec("ALTER TABLE marcas_modelos ADD COLUMN id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS vehiculos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        marca VARCHAR(100) NOT NULL,
        modelo VARCHAR(100) NOT NULL,
        placa VARCHAR(7) NOT NULL,
        creado_en DATETIME NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        UNIQUE KEY uq_placa (placa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migración segura: ampliar placa a VARCHAR(7) para formato XXX-XXX
    $placaCol = $pdo->query("SHOW COLUMNS FROM vehiculos LIKE 'placa'")->fetch();
    if ($placaCol && stripos((string)($placaCol['Type'] ?? ''), 'varchar(6)') !== false) {
        $pdo->exec("ALTER TABLE vehiculos MODIFY COLUMN placa VARCHAR(7) NOT NULL");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS clientes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        documento VARCHAR(11) NULL,
        nombre VARCHAR(100) NOT NULL,
        telefono VARCHAR(11) NOT NULL,
        creado_en DATETIME NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS vehiculos_clientes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        id_vehiculo INT UNSIGNED NOT NULL,
        id_cliente INT UNSIGNED NOT NULL,
        rol VARCHAR(50) NULL,
        creado_en DATETIME NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        KEY idx_veh (id_vehiculo),
        KEY idx_cli (id_cliente)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS visitas (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        fecha DATE NOT NULL,
        id_vehiculo INT UNSIGNED NOT NULL,
        id_cliente INT UNSIGNED NOT NULL,
        kilometraje INT UNSIGNED NOT NULL DEFAULT 0,
        atencion VARCHAR(255) NOT NULL,
        recomendaciones VARCHAR(255) NOT NULL,
        monto_gastado DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        monto DECIMAL(10,2) NOT NULL DEFAULT 0,
        creado_en DATETIME NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        KEY idx_veh (id_vehiculo),
        KEY idx_cli (id_cliente),
        KEY idx_fecha (fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migración segura: agregar kilometraje y monto_gastado si la tabla ya existía
    if (!$pdo->query("SHOW COLUMNS FROM visitas LIKE 'kilometraje'")->fetch()) {
        $pdo->exec("ALTER TABLE visitas ADD COLUMN kilometraje INT UNSIGNED NOT NULL DEFAULT 0 AFTER id_cliente");
    }
    if (!$pdo->query("SHOW COLUMNS FROM visitas LIKE 'monto_gastado'")->fetch()) {
        $pdo->exec("ALTER TABLE visitas ADD COLUMN monto_gastado DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER recomendaciones");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS meta (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        clave VARCHAR(50) NOT NULL,
        valor VARCHAR(255) NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_clave (clave)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Inicializa esquema y siembra marcas/modelos y usuario admin inicial si están vacías. */
function adncar_bootstrap(): void
{
    adncar_ensure_schema();
    $pdo = adncar_pdo();
    $n = (int)$pdo->query('SELECT COUNT(*) FROM marcas_modelos')->fetchColumn();
    if ($n === 0) {
        foreach (adncar_seed_brands() as $row) {
            adncar_insert('marcas_modelos', [
                'marca'  => $row[0],
                'modelo' => $row[1],
            ]);
        }
    }
    $u = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    if ($u === 0) {
        adncar_insert('usuarios', [
            'usuario'       => strtolower(DEFAULT_ADMIN_USER),
            'nombre'        => 'Administrador',
            'password_hash' => password_hash(DEFAULT_ADMIN_PASS, PASSWORD_DEFAULT),
            'rol'           => 'admin',
            'creado_en'     => date('Y-m-d H:i:s'),
            'activo'        => '1',
        ]);
    }
    $neg = (int)$pdo->query('SELECT COUNT(*) FROM negocio')->fetchColumn();
    if ($neg === 0) {
        adncar_insert('negocio', [
            'nombre_comercial' => APP_NAME,
            'creado_en'        => date('Y-m-d H:i:s'),
        ]);
    }
}

/** Lectura completa de una tabla (array asociativo). */
function adncar_read(string $table): array
{
    adncar_assert_table($table);
    $cols = implode(',', array_map(fn($c) => "`$c`", adncar_table_columns($table)));
    $order = in_array('id', adncar_table_columns($table), true) ? ' ORDER BY id ASC' : '';
    $stmt = adncar_pdo()->query("SELECT {$cols} FROM `{$table}`{$order}");
    return $stmt ? $stmt->fetchAll() : [];
}

function adncar_find_by(string $table, string $column, $value): ?array
{
    adncar_assert_table($table);
    if (!in_array($column, adncar_table_columns($table), true)) {
        return null;
    }
    $stmt = adncar_pdo()->prepare("SELECT * FROM `{$table}` WHERE `{$column}` = ? LIMIT 1");
    $stmt->execute([(string)$value]);
    $row = $stmt->fetch();
    return $row !== false ? $row : null;
}

function adncar_find(string $table, int $id): ?array
{
    return adncar_find_by($table, 'id', $id);
}

/** Registros activos (activo=1). */
function adncar_active(string $table): array
{
    adncar_assert_table($table);
    $stmt = adncar_pdo()->query("SELECT * FROM `{$table}` WHERE activo = 1 ORDER BY id ASC");
    return $stmt ? $stmt->fetchAll() : [];
}

function adncar_next_id(string $table): int
{
    adncar_assert_table($table);
    if (in_array('id', adncar_table_columns($table), true)) {
        $stmt = adncar_pdo()->query("SELECT COALESCE(MAX(id),0)+1 FROM `{$table}`");
        return (int)$stmt->fetchColumn();
    }
    return 1;
}

/** Inserta una fila asociativa y devuelve su id (o el indicado). */
function adncar_insert(string $table, array $data): int
{
    adncar_assert_table($table);
    $cols = adncar_table_columns($table);
    $fields = [];
    foreach ($cols as $c) {
        if (array_key_exists($c, $data) && $data[$c] !== null && $data[$c] !== '') {
            if ($c === 'id') {
                continue; // dejar que AUTO_INCREMENT asigne, salvo id explícito
            }
            $fields[$c] = $data[$c];
        }
    }
    if (array_key_exists('id', $data) && $data['id'] !== '' && $data['id'] !== null) {
        $fields['id'] = $data['id'];
    }
    if (!$fields) {
        return 0;
    }
    $sql = 'INSERT INTO `' . $table . '` (' . implode(',', array_map(fn($c) => "`$c`", array_keys($fields))) . ') VALUES (' . rtrim(str_repeat('?,', count($fields)), ',') . ')';
    $pdo = adncar_pdo();
    $pdo->prepare($sql)->execute(array_values($fields));
    if (isset($fields['id'])) {
        return (int)$fields['id'];
    }
    return (int)$pdo->lastInsertId();
}

/** Inserta una fila (asociativa o posicional). Uso interno para la semilla. */
function adncar_insert_raw(string $table, array $row): void
{
    $cols = adncar_table_columns($table);
    $data = [];
    if (array_is_list($row)) {
        foreach ($cols as $i => $c) {
            $data[$c] = $row[$i] ?? null;
        }
    } else {
        $data = $row;
    }
    adncar_insert($table, $data);
}

/** Actualiza (por id) una o varias columnas. */
function adncar_update(string $table, int $id, array $data): bool
{
    adncar_assert_table($table);
    $cols = adncar_table_columns($table);
    if (!in_array('id', $cols, true)) {
        return false;
    }
    $sets = [];
    $vals = [];
    foreach ($data as $k => $v) {
        if ($k !== 'id' && in_array($k, $cols, true)) {
            $sets[] = "`$k` = ?";
            $vals[] = $v;
        }
    }
    if (!$sets) {
        return false;
    }
    $vals[] = $id;
    $stmt = adncar_pdo()->prepare("UPDATE `{$table}` SET " . implode(', ', $sets) . ' WHERE id = ?');
    $stmt->execute($vals);
    return true;
}

/** Archiva (soft-delete) o reactiva. */
function adncar_toggle(string $table, int $id, bool $active): bool
{
    return adncar_update($table, $id, ['activo' => $active ? '1' : '0']);
}

/** Elimina físicamente una fila por id. */
function adncar_delete(string $table, int $id): bool
{
    adncar_assert_table($table);
    if (!in_array('id', adncar_table_columns($table), true)) {
        return false;
    }
    $stmt = adncar_pdo()->prepare("DELETE FROM `{$table}` WHERE id = ?");
    return $stmt->execute([$id]);
}

/** Lee o escribe una clave de la tabla meta. */
function adncar_meta(string $key, ?string $value = null): ?string
{
    $pdo = adncar_pdo();
    if ($value !== null) {
        $stmt = $pdo->prepare('INSERT INTO meta (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
        $stmt->execute([$key, $value]);
        return $value;
    }
    $stmt = $pdo->prepare('SELECT valor FROM meta WHERE clave = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return $row !== false ? $row['valor'] : null;
}
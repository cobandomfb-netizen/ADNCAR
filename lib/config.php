<?php
/**
 * ADNCAR - Configuración global
 * Persistencia en MySQL (PDO), sin dependencias externas.
 */
declare(strict_types=1);

// Permite sobrescribir credenciales en producción sin modificar este archivo.
if (is_file(__DIR__ . DIRECTORY_SEPARATOR . 'config.local.php')) {
    require __DIR__ . DIRECTORY_SEPARATOR . 'config.local.php';
}

if (!defined('APP_NAME')) define('APP_NAME', 'ADNCAR');
if (!defined('APP_ROOT')) define('APP_ROOT', dirname(__DIR__));
if (!defined('DATA_DIR')) define('DATA_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'data');
if (!defined('DEFAULT_ADMIN_USER')) define('DEFAULT_ADMIN_USER', 'admin');
if (!defined('DEFAULT_ADMIN_PASS')) define('DEFAULT_ADMIN_PASS', '789456123');
if (!defined('TIMEZONE')) define('TIMEZONE', 'America/Lima');
if (!defined('UPLOAD_LIMIT')) define('UPLOAD_LIMIT', 2 * 1024 * 1024);
if (!defined('ALLOWED_LOGO_EXT')) define('ALLOWED_LOGO_EXT', ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp']);
// Soporte automático de variables de entorno (Railway / Docker / cloud)
$_dbUrl = getenv('MYSQL_URL') ?: getenv('DATABASE_URL') ?: '';
if ($_dbUrl !== '') {
    $_parts = parse_url($_dbUrl);
    if (is_array($_parts)) {
        if (!defined('DB_HOST') && !empty($_parts['host'])) define('DB_HOST', (string)$_parts['host']);
        if (!defined('DB_PORT') && !empty($_parts['port'])) define('DB_PORT', (string)$_parts['port']);
        if (!defined('DB_USER') && isset($_parts['user'])) define('DB_USER', urldecode((string)$_parts['user']));
        if (!defined('DB_PASS') && isset($_parts['pass'])) define('DB_PASS', urldecode((string)$_parts['pass']));
        if (!defined('DB_NAME') && !empty($_parts['path'])) define('DB_NAME', ltrim((string)$_parts['path'], '/'));
    }
}
unset($_dbUrl, $_parts);

if (!defined('DB_HOST')) define('DB_HOST', getenv('MYSQLHOST') ?: getenv('DB_HOST') ?: '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', (string)(getenv('MYSQLPORT') ?: getenv('DB_PORT') ?: '3306'));
if (!defined('DB_USER')) define('DB_USER', getenv('MYSQLUSER') ?: getenv('DB_USER') ?: 'root');
if (!defined('DB_PASS')) define('DB_PASS', getenv('MYSQLPASSWORD') !== false ? (string)getenv('MYSQLPASSWORD') : (getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : ''));
if (!defined('DB_NAME')) define('DB_NAME', getenv('MYSQLDATABASE') ?: getenv('DB_NAME') ?: 'adncar');

const ADNCAR_ROLES = [
    'admin'    => 'Administrador',
    'mecanico' => 'Mecánico',
];

date_default_timezone_set(TIMEZONE);
mb_internal_encoding('UTF-8');

/**
 * Esquema de las tablas MySQL.
 * El primer campo SIEMPRE es la clave primaria.
 */
function adncar_schema(): array
{
    return [
        'negocio'             => ['id', 'ruc', 'razon_social', 'nombre_comercial', 'nombre_tienda', 'direccion', 'telefono', 'logo_mime', 'logo_data', 'logo_updated_at', 'creado_en'],
        'usuarios'            => ['id', 'usuario', 'nombre', 'password_hash', 'rol', 'creado_en', 'activo'],
        'vehiculos'           => ['id', 'marca', 'modelo', 'placa', 'creado_en', 'activo'],
        'clientes'            => ['id', 'documento', 'nombre', 'telefono', 'creado_en', 'activo'],
        'vehiculos_clientes'  => ['id', 'id_vehiculo', 'id_cliente', 'rol', 'creado_en', 'activo'],
        'visitas'             => ['id', 'fecha', 'id_vehiculo', 'id_cliente', 'kilometraje', 'atencion', 'recomendaciones', 'monto_gastado', 'monto', 'creado_en', 'activo'],
        'marcas_modelos'      => ['id', 'marca', 'modelo'],
        'meta'                => ['id', 'clave', 'valor'],
        'login_intentos'      => ['id', 'ip', 'usuario', 'intento_en'],
    ];
}

/**
 * Semilla de marcas y modelos (solo se inserta si la tabla está vacía).
 */
function adncar_seed_brands(): array
{
    return [
        ['Toyota', 'Corolla'], ['Toyota', 'Camry'], ['Toyota', 'Hilux'], ['Toyota', 'Yaris'], ['Toyota', 'RAV4'], ['Toyota', 'Fortuner'],
        ['Honda', 'Civic'], ['Honda', 'CR-V'], ['Honda', 'HR-V'], ['Honda', 'Accord'], ['Honda', 'Pilot'],
        ['Ford', 'Focus'], ['Ford', 'Escape'], ['Ford', 'Ranger'], ['Ford', 'Fiesta'], ['Ford', 'Explorer'],
        ['Chevrolet', 'Sail'], ['Chevrolet', 'Onix'], ['Chevrolet', 'Trailblazer'], ['Chevrolet', 'Spark'], ['Chevrolet', 'Camaro'],
        ['Volkswagen', 'Golf'], ['Volkswagen', 'Passat'], ['Volkswagen', 'Tiguan'], ['Volkswagen', 'Jetta'], ['Volkswagen', 'Amarok'],
        ['Nissan', 'Sentra'], ['Nissan', 'Versa'], ['Nissan', 'Frontier'], ['Nissan', 'X-Trail'], ['Nissan', 'March'],
        ['Hyundai', 'Elantra'], ['Hyundai', 'Tucson'], ['Hyundai', 'Santa Fe'], ['Hyundai', 'Accent'], ['Hyundai', 'Creta'],
        ['Kia', 'Sportage'], ['Kia', 'Picanto'], ['Kia', 'Rio'], ['Kia', 'Sorento'], ['Kia', 'Cerato'],
        ['Mazda', 'Mazda3'], ['Mazda', 'Mazda6'], ['Mazda', 'CX-5'], ['Mazda', 'CX-30'], ['Mazda', 'MX-5'],
        ['Suzuki', 'Swift'], ['Suzuki', 'Vitara'], ['Suzuki', 'Jimny'], ['Suzuki', 'S-Cross'], ['Suzuki', 'Celerio'],
        ['Renault', 'Duster'], ['Renault', 'Logan'], ['Renault', 'Sandero'], ['Renault', 'Captur'], ['Renault', 'Kangoo'],
        ['Peugeot', '208'], ['Peugeot', '2008'], ['Peugeot', '3008'], ['Peugeot', '5008'], ['Peugeot', 'Rifter'],
        ['Fiat', 'Argo'], ['Fiat', 'Cronos'], ['Fiat', 'Strada'], ['Fiat', 'Toro'], ['Fiat', 'Mobi'],
        ['Mitsubishi', 'L200'], ['Mitsubishi', 'Outlander'], ['Mitsubishi', 'Montero Sport'], ['Mitsubishi', 'ASX'],
        ['Changan', 'CS35'], ['Changan', 'CS55'], ['Changan', 'Alsvin'],
        ['Chery', 'Tiggo 2'], ['Chery', 'Tiggo 7'], ['Chery', 'Arrizo 5'],
        ['MG', 'ZS'], ['MG', 'MG3'], ['MG', 'MG5'], ['MG', 'HS'],
        ['Geely', 'Coolray'], ['Geely', 'Azkarra'], ['Geely', 'Emgrand'],
        ['BMW', 'Serie 1'], ['BMW', 'Serie 3'], ['BMW', 'X3'], ['BMW', 'X5'],
        ['Mercedes-Benz', 'Clase A'], ['Mercedes-Benz', 'Clase C'], ['Mercedes-Benz', 'GLA'], ['Mercedes-Benz', 'GLC'],
        ['Audi', 'A3'], ['Audi', 'A4'], ['Audi', 'Q3'], ['Audi', 'Q5'],
        ['Isuzu', 'D-Max'], ['Isuzu', 'Mu-X'],
        ['Daihatsu', 'Terios'], ['Daihatsu', 'Sirion'],
    ];
}

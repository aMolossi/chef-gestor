<?php
declare(strict_types=1);

date_default_timezone_set('America/Cuiaba');
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/pedidos.php';
require_once __DIR__ . '/entrega.php';
require_once __DIR__ . '/operacao.php';
require_once __DIR__ . '/precificacao.php';
require_once __DIR__ . '/financeiro.php';
require_once __DIR__ . '/estoque.php';
require_once __DIR__ . '/indicadores.php';
require_once __DIR__ . '/integracao.php';
require_once __DIR__ . '/cardapio.php';
require_once __DIR__ . '/painel.php';
require_once __DIR__ . '/graficos.php';
require_once __DIR__ . '/balcao.php';
require_once __DIR__ . '/clientes.php';
require_once __DIR__ . '/custos.php';
require_once __DIR__ . '/comparativos.php';
require_once __DIR__ . '/planejamento-custos.php';

function config(): array
{
    static $config;
    if ($config === null) {
        $file = dirname(__DIR__) . '/config/local.php';
        $config = require is_file($file) ? $file : dirname(__DIR__) . '/config/example.php';
        $config['dsn'] = getenv('HLD_DB_DSN') ?: $config['dsn'];
        $config['username'] = getenv('HLD_DB_USER') ?: $config['username'];
        $password = getenv('HLD_DB_PASSWORD');
        if ($password !== false) {
            $config['password'] = $password;
        }
    }
    return $config;
}

function db(): PDO
{
    static $db;
    if ($db === null) {
        $config = config();
        $db = new PDO($config['dsn'], $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $db;
}

function start_session(): void
{
    session_name('hld_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start(['use_strict_mode' => true]);
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function valid_csrf(): bool
{
    return isset($_POST['csrf']) && is_string($_POST['csrf'])
        && hash_equals(csrf_token(), $_POST['csrf']);
}

function redirect(string $route): never
{
    header('Location: ' . url($route), true, 303);
    exit;
}

function user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $query = db()->prepare('SELECT id, login, nome FROM usuarios WHERE id = ? AND ativo = 1');
    $query->execute([$_SESSION['user_id']]);
    return $query->fetch() ?: null;
}

function view(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    require __DIR__ . '/views/' . $name . '.php';
}

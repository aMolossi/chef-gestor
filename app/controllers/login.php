<?php
declare(strict_types=1);
$error = '';
$login = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = input_string($_POST, 'login');
    $password = input_string($_POST, 'password');
    $query = db()->prepare('SELECT id, senha_hash FROM usuarios WHERE login = ? AND ativo = 1');
    $query->execute([$login]);
    $account = $query->fetch();
    if ($account && password_verify($password, $account['senha_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $account['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['estoque_popup_pendente']=true;
        redirect('painel');
    }
    http_response_code(401);
    $error = 'Usuário ou senha incorretos. Confira e tente novamente.';
}
view('login', ['error' => $error, 'login' => $login]);

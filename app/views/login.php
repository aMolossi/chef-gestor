<!doctype html>
<html lang="pt-BR">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#286449"><title>Entrar · Chef Gestor</title><link rel="icon" href="assets/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="assets/app.css"></head>
<body class="login-page">
<main class="login-shell">
<section class="login-story">
<a class="brand" href="<?= e(url('login')) ?>"><span class="brand-symbol"><?= icon('brand') ?></span><span>Chef Gestor<span class="brand-sub">PEDIDOS, COZINHA E RESULTADOS</span></span></a>
<div><p class="eyebrow">DO PRIMEIRO PEDIDO À ÚLTIMA ENTREGA</p><h1>O almoço tem hora. <br>Sua operação <br><em>tem lugar.</em></h1><p class="story-copy">Pedidos, preparo e atendimento no mesmo ritmo. Entre para acompanhar o dia da marmitaria.</p></div>
<p class="demo-caption">Ambiente de demonstração · dados fictícios</p>
</section>
<section class="login-panel">
<div class="login-form-wrap"><span class="section-label">BEM-VINDO À OPERAÇÃO</span><h2>Vamos começar o dia.</h2><p>Entre com seu usuário e senha.</p>
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="<?= e(url('login')) ?>">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label for="login">Usuário</label><input id="login" name="login" autocomplete="username" required maxlength="60" value="<?= e($login) ?>" autofocus>
<label for="password">Senha</label><input id="password" name="password" type="password" autocomplete="current-password" required maxlength="200">
<button class="primary" type="submit">Entrar na operação <?= icon('arrow') ?></button>
</form>
<?php if (config()['demo']): ?><div class="demo-access"><span>Acesso para avaliação</span><p>Usuário <strong>admin</strong><span class="separator">/</span>Senha <strong>definida na instalação</strong></p></div><?php endif; ?>
</div></section>
</main>
</body></html>

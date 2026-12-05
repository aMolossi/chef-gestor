<!doctype html>
<html lang="pt-BR">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#286449"><title><?= e($title) ?> · Chef Gestor</title><link rel="icon" href="assets/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="assets/app.css"><script src="assets/interface.js" defer></script></head>
<body><a class="skip-link" href="#main">Ir para o conteúdo</a>
<div class="app-shell"><aside class="sidebar">
<a class="brand" href="<?= e(url('painel')) ?>"><span class="brand-symbol"><?= icon('brand') ?></span><span>Chef Gestor<span class="brand-sub">PEDIDOS, COZINHA E RESULTADOS</span></span></a>
<p class="nav-label">OPERAÇÃO</p><nav aria-label="Menu principal">
<?php foreach (['painel'=>'Visão geral','hoje' => 'Hoje', 'cozinha'=>'Cozinha', 'cardapio' => 'Cardápio', 'clientes' => 'Clientes', 'financeiro'=>'Financeiro','custos'=>'Custos operacionais', 'indicadores'=>'Indicadores','precificacao'=>'Precificação'] as $key => $label): ?>
<a href="<?= e(url($key)) ?>" <?= ($route === $key || ($route === 'pedido' && $key === 'hoje')) ? 'aria-current="page"' : '' ?>><?= icon($key) ?><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
<div class="sidebar-bottom"><div class="profile"><span class="initials">AD</span><div><strong><?= e($currentUser['nome']) ?></strong><small><?= config()['demo'] ? 'Conta de demonstração' : 'Operador' ?></small></div></div>
<form action="<?= e(url('logout')) ?>" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button class="logout" type="submit"><?= icon('logout') ?> Sair da conta</button></form></div>
</aside>
<div class="content"><header class="topbar"><span>Minha marmitaria <span class="topbar-divider">/</span> <?= e($title) ?></span><span class="demo-indicator">Demonstração</span></header>
<main id="main"><?php if ($flash): ?><p class="alert <?= e($flashKind) ?>" role="<?= $flashKind==='success'?'status':'alert' ?>"><?= e($flash) ?></p><?php endif; ?><?php require __DIR__ . '/' . $route . '.php'; ?></main>
<footer class="app-footer">Chef Gestor <span>Pedidos, cozinha e resultados</span></footer>
<?php require __DIR__.'/ajuda-dialog.php';if($stockPopup)require __DIR__.'/estoque-dialog.php'; ?>
</div></div></body></html>

<?php if ($demoDate && $demoDate!==$date): ?><p class="alert"><strong>Amostra de 100 marmitas em <?= e(date('d/m/Y',strtotime($demoDate))) ?>.</strong> <a href="<?= e(url('hoje',['data'=>$demoDate])) ?>">Ver pedidos da demonstração →</a></p><?php endif; ?>
<div class="page-heading"><div><p class="eyebrow">BALCÃO & ATENDIMENTO</p><h1>O dia começa aqui.</h1><p>Acompanhe os pedidos e o que precisa de atenção.</p></div><div class="date-block"><span><?= e((new DateTimeImmutable($date))->format('d/m/Y')) ?></span><small><?= $date === date('Y-m-d') ? 'Operação de hoje' : 'Histórico da operação' ?></small></div></div>
<section id="notifications" class="notification-panel" data-cursor="<?= $eventCursor ?>" data-pending="<?= e(json_encode(array_map('intval',db()->query('SELECT id FROM pedidos WHERE estado IN ("recebido","aguardando_cliente")')->fetchAll(PDO::FETCH_COLUMN)))) ?>" aria-label="Novos pedidos"><p id="notification-status" role="status">Acompanhando novos pedidos.</p><div id="notification-links"></div><a id="refresh-queue" class="secondary" href="<?= e(url('hoje',['data'=>$date,'estado'=>$state,'q'=>$search])) ?>" hidden>Atualizar fila</a></section>
<p><a class="secondary" target="_blank" rel="noopener" href="<?= e(url('simulador')) ?>">Simular pedido do WhatsApp ↗</a></p>
<p><a class="primary"  href="<?= e(url("novo")) ?>">Lançar pedido</a></p>
<div class="summary-grid">
<?php foreach (['recebido' => 'Para conferir', 'aguardando_cliente' => 'Aguardando cliente', 'em_producao' => 'Em produção', 'pronto' => 'Prontos para sair'] as $key => $label): ?>
<a class="summary-card <?= e($key) ?>" href="<?= e(url('hoje', ['data' => $date, 'estado' => $key])) ?>"><span><?= e($label) ?></span><strong><?= $counts[$key] ?></strong><small>Ver pedidos <?= icon('arrow') ?></small></a>
<?php endforeach; ?>
</div>
<section class="queue-panel"><div class="panel-heading"><div><h2>Fila de pedidos</h2><p><?= count($orders) ?> <?= count($orders) === 1 ? 'pedido encontrado' : 'pedidos encontrados' ?></p></div><span class="subtle">Valores em reais</span></div>
<form class="filters" method="get">
<input type="hidden" name="r" value="hoje">
<div><label for="q">Buscar pedido ou cliente</label><input id="q" name="q" value="<?= e($search) ?>" placeholder="Nome, número ou item" maxlength="150"></div>
<div><label for="data">Data</label><input type="date" name="data" id="data" value="<?= e($date) ?>" required></div>
<div><label for="estado">Estado</label><select name="estado" id="estado"><option value="todos">Todos os estados</option><?php foreach (ESTADOS as $key => $label): ?><option value="<?= e($key) ?>" <?= $state === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<button class="secondary" type="submit"><?= icon('search') ?> Filtrar</button><a class="clear-link" href="<?= e(url()) ?>">Limpar</a>
</form>
<div class="order-list">
<?php foreach ($orders as $row): ?>
<a class="order-row" href="<?= e(url('pedido', ['id' => $row['id'], 'data' => $date, 'estado' => $state, 'q' => $search])) ?>">
<div class="order-number"><strong>#<?= str_pad((string) $row['id'], 3, '0', STR_PAD_LEFT) ?></strong><span><?= e(date('H:i', strtotime($row['criado_em']))) ?></span></div>
<div class="order-client"><strong><?= e($row['cliente_nome']) ?></strong><span><?= e($row['itens_resumo']) ?></span><small><?= e($row['origem']) ?> <span>·</span> <?= $row['atendimento'] === 'retirada' ? 'Retirada no balcão' : 'Entrega' ?></small></div>
<div class="order-state"><span class="status <?= e($row['estado']) ?>"><?= e(ESTADOS[$row['estado']]) ?></span><?php if (!in_array($row['estado'], ['entregue','recusado','cancelado'], true)): ?><small><?= icon('clock') ?> <?= e(elapsed($row['criado_em'])) ?> desde o pedido</small><?php endif; ?></div>
<div class="order-price"><strong><?= e(money((int) $row['total_centavos'])) ?></strong><small><?= e(ucfirst($row['pagamento_previsto'])) ?></small></div><?= icon('arrow') ?>
</a>
<?php endforeach; ?>
<?php if (!$orders): ?><div class="empty-state"><?= icon('box') ?><h3>Nenhum pedido neste filtro.</h3><p>Escolha outro estado, data ou termo de busca.</p><a class="secondary" href="<?= e(url()) ?>">Ver a operação de hoje</a></div><?php endif; ?>
</div></section>
<script src="assets/notifications.js" defer></script>

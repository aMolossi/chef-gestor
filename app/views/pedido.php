<a class="back-link" href="<?= e(url('hoje', ['data' => $date, 'estado' => $state, 'q' => $search])) ?>">← Voltar à fila</a>
<div class="page-heading"><div><p class="eyebrow">CONFERÊNCIA DO PEDIDO</p><h1>Pedido #<?= str_pad((string) $order['id'], 3, '0', STR_PAD_LEFT) ?></h1><p><?= e($order['cliente_nome']) ?> · <?= e($order['origem']) ?></p></div><span class="status <?= e($order['estado']) ?>"><?= e(ESTADOS[$order['estado']]) ?></span></div>
<div class="detail-grid"><section class="queue-panel"><div class="panel-heading"><h2>O que foi solicitado</h2></div>
<?php foreach ($order['itens'] as $line): ?>
<div class="item-line"><span class="quantity"><?= (int) $line['quantidade'] ?>×</span><div><strong><?= e($line['rotulo']) ?></strong><small><?= e(money((int) $line['preco_centavos'])) ?> por unidade</small>
<?php if($line['composicao']): ?><small><?= e($line['composicao']) ?></small><?php endif; ?>
<?php if($line['personalizacao']): ?><p class="customization-note"><b>Alteração:</b> <?= e($line['personalizacao']) ?></p><?php endif; ?>
<?php if (in_array($order['estado'], ['recebido','aguardando_cliente'], true)): ?>
<?php if (!$line['ativo'] || !$line['disponivel_hoje']): ?><p class="stock-warning">Item indisponível para aceite.</p>
<?php elseif ($line['controla_estoque'] && $line['saldo'] < $line['quantidade']): ?><p class="stock-warning">Conferir disponibilidade · <?= (int) $line['saldo'] ?> unidade(s) em estoque.</p>
<?php else: ?><small class="stock-ok">Disponibilidade para conferência<?= $line['controla_estoque'] ? ' · ' . (int) $line['saldo'] . ' unidade(s)' : '' ?></small><?php endif; ?>
<?php endif; ?></div><strong><?= e(money($line['quantidade'] * $line['preco_centavos'])) ?></strong></div>
<?php endforeach; ?>
<div class="total-line"><span>Total do pedido</span><strong><?= e(money((int) $order['total_centavos'])) ?></strong></div>
<?php if($order['desconto_centavos']>0): ?><p class="order-discount">Desconto de <?= e(money($order['desconto_centavos'])) ?> · <?= e($order['desconto_motivo']) ?></p><?php endif; ?>
<?php if ($order['observacao']): ?><div class="order-note"><span>Observação do cliente</span><p><?= e($order['observacao']) ?></p></div><?php endif; ?>
</section>
<aside class="queue-panel fulfillment"><h2>Atendimento</h2><dl><dt>Cliente</dt><dd><?= e($order['cliente_nome']) ?></dd><dt>Modalidade</dt><dd><?= $order['atendimento'] === 'entrega' ? 'Entrega' : 'Retirada no balcão' ?></dd><?php if ($order['endereco']): ?><dt>Endereço</dt><dd><?= e($order['endereco']) ?></dd><?php if ($order["distancia_metros"]!==null): ?><dt>Distância de referência do bairro</dt><dd><?= e(number_format($order["distancia_metros"]/1000,1,",",".")) ?> km · estimativa</dd><?php endif; ?><dt>Taxa de entrega</dt><dd><?= e(money((int)$order["taxa_centavos"])) ?></dd><?php endif; ?><dt>Pagamento previsto</dt><dd><?= e(ucfirst($order['pagamento_previsto'])) ?></dd><dt>Pedido recebido</dt><dd><?= e(date('d/m/Y · H:i', strtotime($order['criado_em']))) ?></dd></dl><p class="subtle">A forma prevista indica a preferência do cliente. A confirmação de recebimento será feita no financeiro.</p></aside></div>
<section class="queue-panel timeline"><h2>Histórico do pedido</h2><?php foreach ($order['eventos'] as $event): ?><div><span class="timeline-dot"></span><p><strong><?= e(ESTADOS[$event['estado']]) ?></strong><small><?= e(date('d/m/Y · H:i', strtotime($event['criado_em']))) ?> · <?= e($event['autor']) ?></small><span><?= e($event['descricao']) ?></span></p></div><?php endforeach; ?></section>

<?php if (in_array($order['estado'],['recebido','aguardando_cliente'],true)): ?>
<section class="queue-panel action-panel"><h2>Conferir e encaminhar</h2>
<?php if ($order['atendimento']==='entrega' && delivery_fee($order['distancia_metros'])===null): ?>
<p class="stock-warning">Rota pendente ou fora da área atendida. Confira o endereço ou combine retirada.</p>
<?php endif; ?>
<p><a class="secondary" href="<?= e(url('novo',['id'=>$order['id']])) ?>">Revisar itens e combinar troca</a></p>
<form method="post" action="<?= e(url('mudar_estado')) ?>">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $order['id'] ?>"><input type="hidden" name="versao" value="<?= $order['versao'] ?>">
<button class="primary" name="acao" value="aceitar">Aceitar e enviar à cozinha</button>
<label for="motivo">Motivo para aguardar ou recusar</label><input id="motivo" name="motivo" maxlength="500">
<div class="action-buttons"><?php if ($order['estado']==='recebido'): ?><button class="secondary" name="acao" value="negociar">Aguardar cliente</button><?php endif; ?>
<button class="secondary" name="acao" value="recusar">Recusar pedido</button></div></form></section>
<?php elseif (in_array($order['estado'],['em_producao','pronto'],true)): ?>
<section class="queue-panel action-panel"><form method="post" action="<?= e(url('mudar_estado')) ?>"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $order['id'] ?>"><input type="hidden" name="versao" value="<?= $order['versao'] ?>"><button class="primary" name="acao" value="<?= $order['estado']==='em_producao'?'pronto':'entregar' ?>"><?= $order['estado']==='em_producao'?'Marcar pronto':'Confirmar entrega ou retirada' ?></button></form></section>
<?php endif; ?>
<?php if ($order['original_json']): $original=json_decode($order['original_json'],true); ?>
<details class="queue-panel action-panel"><summary>Solicitação original</summary>
<?php foreach ($original['itens'] as $line): ?><p><?= (int)$line['quantidade'] ?> × <?= e($line['rotulo']) ?></p><?php if($line['personalizacao']??''): ?><p class="customization-note"><?= e($line['personalizacao']) ?></p><?php endif; ?><?php endforeach; ?>
<p>Total originalmente informado <?= e(money((int)$original['total'])) ?></p></details>
<?php endif; ?>

<?php
$receipt=null;$refund=null;
foreach($payments as $payment) {
    if($payment['tipo']==='recebimento') $receipt=$payment;
    if($payment['tipo']==='devolucao') $refund=$payment;
}
?>
<section class="queue-panel action-panel"><h2>Pagamento do pedido</h2>
<?php if($receipt): ?><p>Recebido <?= e(money($receipt['valor_centavos'])) ?> em <?= e(date('d/m/Y',strtotime($receipt['data']))) ?> por <?= e($receipt['forma']) ?>.</p>
<?php elseif($order['total_centavos']===0): ?><p>Pedido sem saldo a receber.</p>
<?php elseif(in_array($order['estado'],['em_producao','pronto','entregue'],true)): ?>
<form class="management-form" method="post" action="<?= e(url('receber')) ?>"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $order['id'] ?>"><label for="recebido-data">Data efetiva do recebimento</label><input id="recebido-data" name="data" type="date" value="<?= date('Y-m-d') ?>" required><label for="forma">Forma recebida</label><select id="forma" name="forma"><option>Pix</option><option>dinheiro</option><option>crédito</option><option>débito</option></select><button class="primary">Confirmar recebimento integral</button></form>
<?php else: ?><p>O pagamento poderá ser registrado após o aceite.</p><?php endif; ?>
<?php if($order['estado']==='cancelado' && $receipt): ?>
<?php if($refund): ?><p>Devolução registrada em <?= e(date('d/m/Y',strtotime($refund['data']))) ?>.</p><?php else: ?><p class="stock-warning">Valor recebido aguarda devolução ao cliente.</p><form class="management-form" method="post" action="<?= e(url('devolver')) ?>"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $order['id'] ?>"><label for="devolucao-data">Data da devolução efetiva</label><input id="devolucao-data" type="date" name="data" value="<?= date('Y-m-d') ?>" required><button class="secondary">Registrar devolução integral</button></form><?php endif; ?>
<?php endif; ?></section>
<?php if(in_array($order['estado'],['em_producao','pronto'],true)): ?>
<details class="queue-panel action-panel"><summary>Cancelar pedido aceito</summary><form class="management-form" method="post" action="<?= e(url('cancelar')) ?>"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $order['id'] ?>"><input type="hidden" name="versao" value="<?= $order['versao'] ?>">
<p>Marque as bebidas e adicionais que voltaram integralmente ao estoque. Os itens já consumidos permanecem registrados como perda.</p>
<?php foreach($order['itens'] as $line): if(!$line['controla_estoque'] || $line['categoria']==='marmita')continue; ?><label class="checkbox"><input type="checkbox" name="devolver_itens[<?= $line['id'] ?>]" value="1"> Devolver <?= $line['quantidade'] ?> × <?= e($line['rotulo']) ?></label><?php endforeach; ?>
<label for="cancel-motivo">Motivo do cancelamento</label><input id="cancel-motivo" name="motivo" required maxlength="500"><button class="secondary">Confirmar cancelamento</button></form></details>
<?php endif; ?>

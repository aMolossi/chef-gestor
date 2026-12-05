<?php $a=$comparison['a'];$b=$comparison['b'];$categoryLabels=['todos'=>'Toda a operação','marmita'=>'Marmitas','bebida'=>'Bebidas','adicional'=>'Adicionais','entrega'=>'Taxas de entrega'];$presetLabels=['dia'=>'Dia','semana'=>'Semana','mes'=>'Mês','trimestre'=>'Trimestre','semestre'=>'Semestre','ano'=>'Ano','personalizado'=>'Personalizado']; ?>
<?php
$periodNames = ['a'=>period_label('a', $a), 'b'=>period_label('b', $b)];
$isMoney = $chartMetric === 'receita';
$selection = chart_selection($comparisonFilters, $compareDishes, $compareProducts, $isMoney);
$dailySeries = [];
foreach ($comparison as $key => $data) {
    $values = $data['daily'];
    if (!$isMoney) {
        $values = array_fill_keys(array_keys($values), 0);
        foreach ($data['groups'] as $group) {
            foreach ($group['daily'] as $day=>$quantity) $values[$day] += $quantity;
        }
    }
    $dailySeries[$periodNames[$key]] = $values;
}
?>
<div class="page-heading"><div><p class="eyebrow">VISÃO APROFUNDADA</p><h1>Compare para decidir o próximo cardápio.</h1><p>Dois períodos, os mesmos filtros e os valores reais de cada linha vendida.</p></div><a class="secondary" href="<?= e(url('painel')) ?>">Visão geral</a></div>
<form class="queue-panel comparison-filter" method="get"><input type="hidden" name="r" value="indicadores">
<div class="period-pair"><?php foreach($ranges as $key=>$range): $values=$range['input']; ?><fieldset><legend>Período <?= strtoupper($key) ?></legend><div class="period-fields"><div><label for="<?= $key ?>-period">Intervalo <?= strtoupper($key) ?></label><select id="<?= $key ?>-period" name="<?= $key ?>[periodo]"><?php foreach($presetLabels as $preset=>$label): ?><option value="<?= $preset ?>" <?= input_string($values,'periodo')===$preset?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><div><label for="<?= $key ?>-reference">Referência <?= strtoupper($key) ?></label><input id="<?= $key ?>-reference" type="date" name="<?= $key ?>[referencia]" value="<?= e(input_string($values,'referencia')) ?>" required></div><div><label for="<?= $key ?>-from">Início personalizado <?= strtoupper($key) ?></label><input id="<?= $key ?>-from" type="date" name="<?= $key ?>[inicio]" value="<?= e($range['from']) ?>"></div><div><label for="<?= $key ?>-to">Fim personalizado <?= strtoupper($key) ?></label><input id="<?= $key ?>-to" type="date" name="<?= $key ?>[fim]" value="<?= e($range['to']) ?>"></div></div><small><?= e(date('d/m/Y',strtotime($range['from'])).' a '.date('d/m/Y',strtotime($range['to']))) ?></small></fieldset><?php endforeach; ?></div>
<div class="comparison-controls"><div><label for="compare-group">Agrupar marmitas</label><select id="compare-group" name="agrupar"><option value="prato" <?= $comparisonFilters['agrupar']==='prato'?'selected':'' ?>>Um resultado por prato</option><option value="tamanho" <?= $comparisonFilters['agrupar']==='tamanho'?'selected':'' ?>>Prato e tamanho separados</option></select></div><div><label for="compare-category">Categoria a comparar</label><select id="compare-category" name="categoria"><?php foreach($categoryLabels as $value=>$label): ?><option value="<?= $value ?>" <?= $comparisonFilters['categoria']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><div><label for="compare-metric">Medida do gráfico</label><select id="compare-metric" name="metrica"><option value="receita" <?= $chartMetric==='receita'?'selected':'' ?>>Faturamento líquido</option><option value="unidades" <?= $chartMetric==='unidades'?'selected':'' ?>>Quantidade vendida</option></select><small>Taxas de entrega são comparadas em reais.</small></div><div><label for="compare-chart">Visualização diária</label><select id="compare-chart" name="grafico"><option value="linha" <?= $chartStyle==='linha'?'selected':'' ?>>Linhas</option><option value="barras" <?= $chartStyle==='barras'?'selected':'' ?>>Barras</option></select></div></div>
<details class="comparison-options" <?= $comparisonFilters['pratos']||$comparisonFilters['produtos']||$comparisonFilters['tamanhos']?'open':'' ?>><summary>Escolher pratos, tamanhos, bebidas e adicionais</summary><p class="subtle">Sem seleção significa todos. Pratos e tamanhos filtram marmitas; a lista de produtos filtra bebidas e adicionais. Em “Toda a operação”, as outras categorias continuam incluídas.</p><div class="selection-columns"><fieldset><legend>Pratos</legend><?php foreach($compareDishes as $item): ?><label class="check-option"><input type="checkbox" name="pratos[]" value="<?= $item['id'] ?>" <?= in_array((string)$item['id'],$comparisonFilters['pratos'],true)?'checked':'' ?>><?= e($item['nome']) ?></label><?php endforeach; ?></fieldset><fieldset><legend>Tamanhos</legend><?php foreach(['P','M','G'] as $item): ?><label class="check-option"><input type="checkbox" name="tamanhos[]" value="<?= $item ?>" <?= in_array($item,$comparisonFilters['tamanhos'],true)?'checked':'' ?>>Marmita <?= $item ?></label><?php endforeach; ?></fieldset><fieldset><legend>Bebidas e adicionais</legend><?php foreach($compareProducts as $item): ?><label class="check-option"><input type="checkbox" name="produtos[]" value="<?= $item['id'] ?>" <?= in_array((string)$item['id'],$comparisonFilters['produtos'],true)?'checked':'' ?>><?= e($item['nome']) ?></label><?php endforeach; ?></fieldset></div></details><button class="primary">Comparar períodos</button><a class="text-link" href="<?= e(url('indicadores')) ?>">Limpar filtros</a></form>
<nav class="chart-jump" aria-label="Ir para um gráfico"><a href="#grafico-diario">Gráfico da seleção</a><?php if (in_array($comparisonFilters['categoria'], ['todos','marmita'], true)): ?><a href="#grafico-tamanhos">Tamanhos</a><?php endif; ?><a href="#grafico-produtos">Comparar produtos</a></nav>
<section class="queue-panel action-panel"><h2>Resultado geral de cada período</h2><p class="subtle">Toda a operação, antes dos filtros de produtos. Resultado = vendas líquidas − custo histórico dos itens − despesas operacionais pagas. Compras de estoque já estão no custo dos itens e não são subtraídas novamente.</p><?php require __DIR__.'/legenda-periodos.php'; ?><div class="plot-window" tabindex="0" role="region" aria-label="Resultado geral por período"><?= result_comparison_chart($a['overall'],$b['overall']) ?></div><div class="table-scroll"><table class="compact-stock-table"><thead><tr><th>Indicador</th><th>Período A</th><th>Período B</th><th>Variação B / A</th></tr></thead><tbody><?php foreach(['pedidos'=>'Pedidos','receita'=>'Faturamento','custo'=>'Custo dos itens','despesas'=>'Despesas operacionais','resultado'=>'Resultado estimado'] as $key=>$label): ?><tr><th><?= e($label) ?></th><td><?= $key==='pedidos'?$a['overall'][$key]:e(money($a['overall'][$key])) ?></td><td><?= $key==='pedidos'?$b['overall'][$key]:e(money($b['overall'][$key])) ?></td><td><?= e(comparison_change($a['overall'][$key],$b['overall'][$key])) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="queue-panel action-panel"><h2>De onde vem o faturamento</h2><p class="subtle">Receita líquida de toda a operação em cada período.</p><div class="table-scroll"><table class="compact-stock-table"><thead><tr><th>Categoria</th><th>Período A</th><th>Período B</th><th>Variação</th></tr></thead><tbody><?php foreach(['marmita','entrega','bebida','adicional'] as $key): ?><tr><th><?= e($categoryLabels[$key]) ?></th><td><?= e(money($a['categories'][$key])) ?></td><td><?= e(money($b['categories'][$key])) ?></td><td><?= e(comparison_change($a['categories'][$key],$b['categories'][$key])) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<div class="summary-grid report-summary"><?php foreach(['units'=>'Unidades selecionadas','revenue'=>'Receita selecionada','contribution'=>'Contribuição antes de despesas'] as $key=>$label): $av=$key==='contribution'?$a['revenue']-$a['cost']:$a[$key];$bv=$key==='contribution'?$b['revenue']-$b['cost']:$b[$key]; ?><div class="summary-card"><span><?= e($label) ?></span><strong><?= $key==='units'?$bv:e(money($bv)) ?></strong><small>Período A · <?= $key==='units'?$av:e(money($av)) ?> · <?= e(comparison_change($av,$bv)) ?></small></div><?php endforeach; ?></div>
<section class="queue-panel chart-panel" id="grafico-diario">
<div class="panel-heading"><div><p class="eyebrow"><?= e($categoryLabels[$comparisonFilters['categoria']]) ?></p>
<h2><?= $isMoney ? 'Faturamento' : 'Quantidade' ?> dia a dia</h2></div></div>
<div class="plot-key"><p><strong>Total da seleção</strong> · <?= e($selection) ?></p>
<div class="period-key">
<?php foreach ($dailySeries as $name=>$values): $first = $name === $periodNames['a']; ?>
<span><i aria-hidden="true" class="series-mark chart-line-<?= $first ? 0 : 1 ?><?= !$first && $chartStyle==='linha' ? ' dashed' : '' ?>"></i>
<?= e($name) ?> <strong><?= $isMoney ? e(money(array_sum($values))) : array_sum($values).' un.' ?></strong></span>
<?php endforeach; ?></div></div>
<div class="plot-window" tabindex="0" role="region" aria-label="Comparativo diário da seleção">
<?= $chartStyle === 'barras'
    ? daily_bars($dailySeries[$periodNames['a']], $dailySeries[$periodNames['b']], $isMoney, array_values($periodNames))
    : line_chart($dailySeries, $isMoney, true, [$periodNames['b']=>'chart-line-1 dashed']) ?></div>
<p class="chart-caption">Cada posição corresponde a um dia desde o início do período. Um dia sem venda vale zero. A série termina no último dia do intervalo.</p><details class="chart-table"><summary>Conferir valores diários</summary><div class="table-scroll"><table><thead><tr><th>Dia</th><th>Data A</th><th>A</th><th>Data B</th><th>B</th></tr></thead><tbody><?php $da=array_keys($dailySeries[$periodNames['a']]);$dbb=array_keys($dailySeries[$periodNames['b']]);$va=array_values($dailySeries[$periodNames['a']]);$vb=array_values($dailySeries[$periodNames['b']]);for($i=0;$i<max(count($da),count($dbb));$i++): ?><tr><td><?= $i+1 ?></td><td><?= isset($da[$i]) ? e(date('d/m/Y',strtotime($da[$i]))) : '—' ?></td><td><?= isset($va[$i])?($chartMetric==='receita'?e(money($va[$i])):$va[$i]):'—' ?></td><td><?= isset($dbb[$i]) ? e(date('d/m/Y',strtotime($dbb[$i]))) : '—' ?></td><td><?= isset($vb[$i])?($chartMetric==='receita'?e(money($vb[$i])):$vb[$i]):'—' ?></td></tr><?php endfor; ?></tbody></table></div></details></section>
<?php if (in_array($comparisonFilters['categoria'], ['todos','marmita'], true)):
    $sizeSeries = $styles = [];
    foreach ($comparison as $key=>$data) {
        foreach ($data['sizeDaily'] as $size=>$values) {
            if ($comparisonFilters['tamanhos'] && !in_array($size, $comparisonFilters['tamanhos'], true)) continue;
            $name = 'Marmita '.$size.' · '.$periodNames[$key];
            $sizeSeries[$name] = $values;
            $styles[$name] = 'chart-line-'.['P'=>0, 'M'=>1, 'G'=>3][$size].($key==='b' ? ' dashed' : '');
        }
    }
?>
<section class="queue-panel chart-panel" id="grafico-tamanhos"><div class="panel-heading"><div><p class="eyebrow">MARMITAS POR TAMANHO</p><h2>Quantidade diária por tamanho</h2></div></div>
<div class="plot-key"><p><strong>Pratos na comparação</strong> · <?= e(chart_selection(array_merge($comparisonFilters, ['categoria'=>'marmita']), $compareDishes, [], false)) ?></p>
<div class="series-legend"><?php foreach ($sizeSeries as $name=>$values): ?>
<span><i aria-hidden="true" class="series-mark <?= e($styles[$name]) ?>"></i><?= e($name) ?> <strong><?= array_sum($values) ?> un.</strong></span>
<?php endforeach; ?></div></div>
<div class="plot-window" tabindex="0" role="region" aria-label="Quantidade diária por tamanho"><?= line_chart($sizeSeries, false, true, $styles) ?></div>
<p class="chart-caption">Cada cor representa um tamanho. A linha contínua mostra o período A e a tracejada, o B.</p><details class="chart-table"><summary>Conferir tamanhos por dia</summary><div class="table-scroll"><table><thead><tr><th>Dia relativo</th><?php foreach($sizeSeries as $name=>$values): ?><th><?= e($name) ?></th><?php endforeach; ?></tr></thead><tbody><?php $sizeRows=array_map('array_values',$sizeSeries);$length=max(array_map('count',$sizeRows));for($i=0;$i<$length;$i++): ?><tr><td><?= $i+1 ?></td><?php foreach($sizeRows as $values): ?><td><?= $values[$i]??'—' ?></td><?php endforeach; ?></tr><?php endfor; ?></tbody></table></div></details></section><?php endif; ?>
<section class="queue-panel action-panel" id="grafico-produtos"><h2>Comparação por prato, tamanho ou produto</h2><?php require __DIR__.'/legenda-periodos.php'; ?><p class="subtle">As barras mostram unidades de produto ou, no frete, reais. A contribuição é a receita líquida menos o custo histórico do item. A aceitação de um prato também depende de quantos dias ele foi oferecido.</p><?php $groupKeys=array_unique([...array_keys($a['groups']),...array_keys($b['groups'])]);usort($groupKeys,static fn($x,$y)=>(($a['groups'][$y]['unidades']??0)+($b['groups'][$y]['unidades']??0))<=>(($a['groups'][$x]['unidades']??0)+($b['groups'][$x]['unidades']??0)));$maxUnits=1;foreach($comparison as $data)foreach($data['groups'] as $group)$maxUnits=max($maxUnits,$group['unidades']); ?>
<div class="comparison-items">
<?php foreach ($groupKeys as $key):
    $empty = ['unidades'=>0, 'receita'=>0, 'custo'=>0];
    $groups = ['a'=>$a['groups'][$key] ?? $empty, 'b'=>$b['groups'][$key] ?? $empty];
    $name = $groups['a']['nome'] ?? $groups['b']['nome'];
    $freight = $key === 'entrega';
    $scale = $freight ? max(1, $groups['a']['receita'], $groups['b']['receita']) : $maxUnits;
?>
    <article><h3><?= e($name) ?></h3>
    <?php foreach ($groups as $period=>$group): ?>
        <div class="payment-row"><div>
            <span><?= strtoupper($period) ?> · <?= $freight ? 'Frete líquido' : $group['unidades'].' un.' ?></span>
            <strong><?= e(money($group['receita'])) ?></strong></div>
            <?= amount_bar($group[$freight ? 'receita' : 'unidades'], $scale, $period==='b' ? 'bar-pending' : '') ?>
        </div>
    <?php endforeach; ?>
    <?php $measure = $freight ? 'receita' : 'unidades'; ?>
    <p class="subtle"><?= $freight ? 'Frete' : 'Quantidade' ?> · <?= e(comparison_change($groups['a'][$measure], $groups['b'][$measure])) ?>
    <?php if (!$freight): ?> · Contribuição A <?= e(money($groups['a']['receita']-$groups['a']['custo'])) ?> / B <?= e(money($groups['b']['receita']-$groups['b']['custo'])) ?><?php endif; ?></p>
    </article>
<?php endforeach; ?>
</div>
<?php if (!$groupKeys): ?><p class="empty-inline">Nenhuma venda para estes produtos. Escolha outros filtros ou períodos.</p><?php endif; ?>
</section>

<?php
declare(strict_types=1);

function daily_chart_grid(int $maximum, int $ticks, bool $currency, int $right): string
{
    $grid = '';
    for ($tick = 0; $tick <= $ticks; $tick++) {
        $y = 25 + $tick * 220 / $ticks;
        $value = (int)round($maximum * (1 - $tick / $ticks));
        $label = $currency ? money($value) : (string)$value;
        $grid .= '<path class="chart-grid" d="M100 '.$y.'H'.$right.'"/>';
        $grid .= '<text x="8" y="'.($y + 4).'">'.e($label).'</text>';
    }
    return $grid;
}

function svg_number(float $value): string
{
    return number_format($value, 2, '.', '');
}

function chart_point_label(string $name, string $date, int $value, bool $currency): string
{
    $amount = $currency ? money($value) : $value.' un.';
    return e($name.' · '.date('d/m/Y', strtotime($date)).' · '.$amount);
}

function line_chart(array $series, bool $currency=true, bool $relative=false, array $styles=[]): string
{
    $colors=['chart-line-0','chart-line-1','chart-line-2','chart-line-3','chart-line-4','chart-line-5'];
    $maximum = $currency ? 100 : 1;
    $longest = [];
    foreach ($series as $values) {
        if ($values) $maximum = max($maximum, max($values));
        if (count($values) > count($longest)) $longest = $values;
    }
    if ($currency) $maximum = (int)ceil($maximum / 100) * 100;
    $count = max(1, count($longest));
    $html='<svg class="line-chart" viewBox="0 0 960 300" role="img" aria-label="Evolução diária; valores completos na tabela abaixo">';
    $ticks = $currency ? 4 : min(4, $maximum);
    if (!$currency) $maximum = (int)ceil($maximum / $ticks) * $ticks;
    $html .= daily_chart_grid($maximum, $ticks, $currency, 935);
    $index = 0;
    foreach($series as $name=>$values) {
        $points = [];
        $position = 0;
        $class = $styles[$name] ?? $colors[$index % count($colors)];
        $index++;
        foreach($values as $date=>$value) {
            $x = 100 + ($count === 1 ? 417 : $position * 835 / ($count - 1));
            $y = 245 - $value / $maximum * 220;
            $points[]=svg_number($x).','.svg_number($y);
            $html.='<circle class="'.$class.'" cx="'.svg_number($x).'" cy="'.svg_number($y).'" r="2.8"><title>'.chart_point_label((string)$name, $date, (int)$value, $currency).'</title></circle>';
            $position++;
        }
        $html.='<polyline class="'.$class.'" points="'.implode(' ',$points).'"/>';
    }
    $keys=array_keys($longest);
    $interval=max(1,(int)ceil(count($keys)/7));
    foreach($keys as $position=>$date) {
        $last = count($keys)-1;
        if ($position !== 0 && $position !== $last && ($position % $interval !== 0 || $last-$position < $interval/2)) continue;
        $x=100+($count===1?417:$position*835/($count-1));
        $html.='<text x="'.svg_number($x).'" y="278" text-anchor="middle">'.e($relative?(string)($position+1):substr((string)$date,-2)).'</text>';
    }
    return $html.'</svg>';
}

function amount_bar(int $value, int $maximum, string $class=''): string
{
    $width=max(0,min(100,$maximum>0?$value/$maximum*100:0));
    return '<svg class="amount-bar '.e($class).'" viewBox="0 0 300 8" preserveAspectRatio="none" aria-hidden="true"><rect class="bar-background" width="300" height="8" rx="4"/><rect width="'.svg_number($width*3).'" height="8" rx="4"/></svg>';
}

function daily_bars(array $a, array $b, bool $currency=true, array $names=['A','B']): string
{
    $count = max(count($a), count($b), 1);
    $max = max(1, ...array_values($a), ...array_values($b));
    $html='<svg class="comparison-bars" viewBox="0 0 960 290" role="img" aria-label="Comparação diária A e B; dados completos na tabela">';
    $ticks = $currency ? 4 : min(4, $max);
    if (!$currency) $max = (int)ceil($max / $ticks) * $ticks;
    $html .= daily_chart_grid($max, $ticks, $currency, 940);
    $step = 840 / $count;
    $values = [array_values($a), array_values($b)];
    $dates = [array_keys($a), array_keys($b)];
    for($day=0;$day<$count;$day++) {
        foreach([0,1] as $period) {
            if (!isset($values[$period][$day])) continue;
            $value = $values[$period][$day];
            $height = $value / $max * 220;
            $html.='<rect class="chart-line-'.$period.'" x="'.svg_number(100+$day*$step+$period*$step*.38).'" y="'.svg_number(245-$height).'" width="'.svg_number($step*.32).'" height="'.svg_number($height).'"><title>'.chart_point_label($names[$period], $dates[$period][$day], $value, $currency).'</title></rect>';
        }
        if($day%max(1,(int)ceil($count/8))===0)$html.='<text x="'.svg_number(100+$day*$step).'" y="277">'.($day+1).'</text>';
    }
    return $html.'</svg>';
}

function result_comparison_chart(array $a, array $b): string
{
    $metrics=['receita'=>'Faturamento','custo'=>'Custo dos itens','despesas'=>'Despesas','resultado'=>'Resultado estimado'];
    $maximum=max(100,...array_map('abs',array_values(array_intersect_key($a,$metrics))),...array_map('abs',array_values(array_intersect_key($b,$metrics))));
    $minimum=min(0,$a['resultado'],$b['resultado']);$span=$maximum-$minimum;$zero=25+$maximum/$span*210;
    $html='<svg class="comparison-bars result-chart" viewBox="0 0 960 310" role="img" aria-label="Faturamento, custos, despesas e resultado dos períodos A e B; valores na tabela seguinte">';
    for($i=0;$i<=4;$i++){$value=$maximum-$span*$i/4;$y=25+$i*52.5;$html.='<path class="chart-grid" d="M110 '.$y.'H940"/><text x="8" y="'.($y+4).'">'.e(money((int)round($value))).'</text>';}
    $html.='<path class="chart-zero" d="M110 '.svg_number($zero).'H940"/>';
    $x = 140;
    foreach ($metrics as $key=>$label) {
        foreach ([$a, $b] as $period=>$totals) {
            $value = $totals[$key];
            $end = 25 + ($maximum - $value) / $span * 210;
            $title = ($period ? 'B' : 'A').' · '.$label.' · '.money($value);
            $html .= '<rect class="chart-line-'.$period.'" x="'.($x+$period*58).'"'
                .' y="'.svg_number(min($zero, $end)).'" width="48" height="'.svg_number(abs($zero-$end)).'">'
                .'<title>'.e($title).'</title></rect>';
        }
        $html .= '<text x="'.($x+50).'" y="275" text-anchor="middle">'.e($label).'</text>';
        $x += 200;
    }
    return $html.'</svg>';
}

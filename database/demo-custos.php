<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
if(!config()['demo'])throw new RuntimeException('Carga restrita à demonstração.');
$db=db();$marker='seed_custos_revisao_v2';$q=$db->prepare('SELECT version FROM schema_migrations WHERE version=?');$q->execute([$marker]);
if($q->fetch()){echo "Custos da revisão já aplicados; edições preservadas.\n";exit;}
$first=$db->query('SELECT MIN(DATE(aceito_em)) FROM pedidos WHERE lote_demo="chef-realista-v1"')->fetchColumn();
if(!$first)throw new RuntimeException('Execute demo-realista.php primeiro.');
$start=new DateTimeImmutable(substr($first,0,7).'-01');$months=[$start,$start->modify('+1 month')];$annualRevenue=0;
foreach($months as $month){$q=$db->prepare('SELECT COALESCE(SUM(total_centavos),0) FROM pedidos WHERE aceito_em>=? AND aceito_em<? AND estado NOT IN ("cancelado","recusado")');$q->execute([$month->format('Y-m-d').' 00:00:00',$month->modify('+1 month')->format('Y-m-d').' 00:00:00']);$annualRevenue+=(int)$q->fetchColumn();}
$annualRevenue*=6;$taxRate=simples_rate_bp($annualRevenue);
$premise='Premissa informada pelo responsável, para demonstração. Valor editável.';
$budget='Reserva ilustrativa de planejamento; substituir por orçamento ou comprovante local.';
$plans=[
 ['Aluguel','fixo','mes',200000,0,$premise],['Salário · 2 cozinheiras','fixo','mes',600000,0,'2 cozinheiras × R$ 3.000; salário-base informado.'],['Salário · atendente','fixo','mes',160000,0,'Salário-base informado R$ 1.600; validar piso e encargos antes do uso real.'],
 ['Contador','fixo','mes',10000,0,$premise],['Sistema Chef Gestor','fixo','mes',30000,0,'Custo proposto da versão completa: R$ 300/mês.'],['Energia','variavel','mes',40000,0,$premise],['Água','variavel','mes',10000,0,$premise],['Gás','variavel','mes',49000,0,$premise],
 ['Entregadores · 3 diárias','variavel','dia_operacao',24000,0,'3 entregadores × R$ 80 por dia de segunda a sábado; não inclui adicionais contratuais.'],['Internet','fixo','mes',10000,0,$budget],['Limpeza e higiene','variavel','mes',20000,0,$budget],['Manutenção','variavel','mes',15000,0,$budget],['Marketing','variavel','mes',35000,0,$budget],
 ['Alvará de funcionamento','fixo','ano',93750,0,'Referência histórica: restaurante até 100 m², 250 UR (LC 109/2014, item 16.46) × UR 2025 R$ 3,75 = R$ 937,50/ano. Cenário sem descontos, sujeito ao enquadramento e à guia/UR 2026.'],
 ['Licença sanitária','fixo','ano',75000,0,'Reserva anual fictícia de R$ 750; não é média confirmada. LC 096/2013, arts. 404–405: taxa anual em UR, conforme enquadramento. Confirmar guia municipal.'],
 ['Controle de pragas','fixo','ano',60000,0,$budget],['Reserva de pessoal','fixo','mes',150000,0,'Reserva gerencial ilustrativa para férias, 13º e encargos. Não representa cálculo de folha; editar com o contador.'],
 ['Imposto · cenário Simples','variavel','percentual',0,$taxRate,'Anexo I, alíquota efetiva estimada sobre média dos dois meses completos × 12 = '.money($annualRevenue).'. Segregação fiscal de bebidas e RBT12 real devem ser validados pelo contador.'],
 ['Tarifas de cartão','variavel','percentual',0,0,'Defina a taxa efetiva média ponderada sobre TODAS as vendas, conforme contrato; 0% até informar. Não é taxa nominal da maquininha.']
];
$db->beginTransaction();
try {
 foreach($plans as $entry)$db->prepare('INSERT INTO custos_planejados (nome,natureza,ciclo,valor_centavos,aliquota_bp,fonte) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id')->execute($entry);
 $put=$db->prepare('INSERT INTO financeiro_movimentos (tipo,valor_centavos,data,categoria,forma,descricao,chave,natureza) VALUES ("despesa",?,?,?,"manual",?,?,?) ON DUPLICATE KEY UPDATE id=id');
 foreach([$start,$start->modify('+1 month'),$start->modify('+2 months')] as $month) {
  $ym=$month->format('Y-m');
  foreach([['Aluguel','fixo',250000,200000],['Energia','variavel',78000,40000],['Gás','variavel',56000,49000],['Salário · cozinheiro','fixo',270000,600000],['Salário · atendente','fixo',170000,160000],['Sistema','fixo',7900,30000],['Contador','fixo',24000,10000]] as [$category,$nature,$old,$amount]){
   $db->prepare('UPDATE financeiro_movimentos SET valor_centavos=?,descricao=? WHERE chave=? AND tipo="despesa" AND valor_centavos=? AND descricao=?')->execute([$amount,$category.' · demonstração revisada',md5('custo-demo-'.$ym.'-'.$category),$old,$category.' · demonstração']);
  }
  foreach([['Entregadores',120000],['Alvará',4500]] as [$category,$old])$db->prepare('DELETE FROM financeiro_movimentos WHERE chave=? AND tipo="despesa" AND valor_centavos=? AND descricao=?')->execute([md5('custo-demo-'.$ym.'-'.$category),$old,$category.' · demonstração']);
  $last=min($month->modify('last day of this month')->format('Y-m-d'),date('Y-m-d',strtotime('yesterday')));
  if($last<$month->format('Y-m-d'))continue;
  foreach(new DatePeriod($month,new DateInterval('P1D'),(new DateTimeImmutable($last))->modify('+1 day')) as $day)if($day->format('N')!=='7')$put->execute([24000,$day->format('Y-m-d'),'Entregadores','3 entregadores × R$ 80 · demonstração',md5('diaria-demo-'.$day->format('Y-m-d')),'variavel']);
  foreach([['Água','variavel',10000],['Internet','fixo',10000],['Limpeza e higiene','variavel',20000],['Manutenção','variavel',15000]] as [$category,$nature,$amount])$put->execute([$amount,$month->format('Y-m-d'),$category,$category.' · demonstração revisada',md5('revisao-custo-'.$ym.'-'.$category),$nature]);
  if($last===$month->modify('last day of this month')->format('Y-m-d')){
   $q=$db->prepare('SELECT COALESCE(SUM(total_centavos),0) FROM pedidos WHERE aceito_em>=? AND aceito_em<? AND estado NOT IN ("cancelado","recusado")');$q->execute([$month->format('Y-m-d').' 00:00:00',$month->modify('+1 month')->format('Y-m-d').' 00:00:00']);$tax=intdiv((int)$q->fetchColumn()*$taxRate+5000,10000);
   if($tax>0)$put->execute([$tax,$last,'Impostos','Imposto simulado · não é DAS apurado',md5('imposto-demo-'.$ym),'variavel']);
  }
 }

 foreach([['Alvará',93750],['Licença sanitária',75000]] as [$category,$amount])$put->execute([$amount,$start->format('Y-m-d'),$category,$category.' anual · reserva fictícia paga na simulação',md5('anual-demo-'.$start->format('Y').'-'.$category),'fixo']);
 $clients=$db->query('SELECT DISTINCT c.* FROM clientes c JOIN pedidos p ON p.cliente_id=c.id WHERE p.lote_demo="chef-realista-v1" ORDER BY c.id')->fetchAll();
 foreach($clients as $index=>$client){if($client['logradouro']!==''||$client['versao']!==1)continue;$street=trim(explode(',',$client['endereco'])[0])?:'Rua Demonstrativa';$number=(string)(10+$index);$doc=$client['documento']?:($client['tipo']==='PF'?sprintf('0000000%04d',$index+1):null);$db->prepare('UPDATE clientes SET logradouro=?,numero=?,complemento=?,endereco=?,cidade="Sinop",uf="MT",documento=COALESCE(documento,?),observacoes=CONCAT(observacoes,?) WHERE id=?')->execute([$street,$number,$index%5===0?'Casa B':'',implode(', ',array_filter([$street,$number,$index%5===0?'Casa B':''])),$doc,' · Dados fiscais e endereço fictícios para demonstração.',$client['id']]);}
 $db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,?)')->execute([$marker,date('Y-m-d H:i:s')]);$db->commit();
 echo json_encode(['previsoes'=>count($plans),'rbt12_simulado_centavos'=>$annualRevenue,'aliquota_bp'=>$taxRate,'meses'=>array_map(fn($d)=>$d->format('Y-m'),$months)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
}catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}

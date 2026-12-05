<?php
declare(strict_types=1);

function customer_fields(array $input, array $defaults=[]): array
{
    $limits=['nome'=>100,'telefone'=>25,'endereco'=>250,'bairro'=>100,'observacoes'=>2000,'documento'=>20,'cep'=>10,
        'logradouro'=>180,'numero'=>20,'complemento'=>100,'cidade'=>100,'uf'=>2,'email'=>150,'razao_social'=>150,'inscricao_estadual'=>30,'tipo'=>2];
    $data=[];
    foreach($limits as $key=>$limit){$data[$key]=integration_text($input,$key,$limit,(string)($defaults[$key]??match($key){'tipo'=>'PF','cidade'=>'Sinop','uf'=>'MT',default=>''}));}
    $data['telefone']=preg_replace('/\D/','',$data['telefone']);
    if(in_array(strlen($data['telefone']),[10,11],true))$data['telefone']='55'.$data['telefone'];
    $data['documento']=strtoupper(preg_replace('/[^A-Za-z0-9]/','',$data['documento']));
    $data['cep']=preg_replace('/\D/','',$data['cep']);$data['uf']=strtoupper($data['uf']);
    if($data['nome']===''||($data['telefone']!==''&&!preg_match('/^55[0-9]{10,11}$/',$data['telefone'])))throw new DomainException('Confira nome e telefone com DDD.');
    if(!in_array($data['tipo'],['PF','PJ'],true)||($data['documento']!==''&&!preg_match($data['tipo']==='PF'?'/^[0-9]{11}$/':'/^[A-Z0-9]{14}$/',$data['documento'])))throw new DomainException('Confira o tipo de cliente e o formato do CPF/CNPJ.');
    if(($data['cep']!==''&&strlen($data['cep'])!==8)||!preg_match('/^[A-Z]{2}$/',$data['uf'])||($data['email']!==''&&!filter_var($data['email'],FILTER_VALIDATE_EMAIL)))throw new DomainException('Confira CEP, UF e e-mail.');
    if($data['logradouro']!=='')$data['endereco']=implode(', ',array_filter([$data['logradouro'],$data['numero'],$data['complemento']]));
    if(strlen($data['endereco'])>250)throw new DomainException('Reduza o endereço para até 250 caracteres.');
    $data['telefone']=$data['telefone']?:null;$data['documento']=$data['documento']?:null;
    return $data;
}

function create_customer(PDO $db, array $input): int
{
    $data=customer_fields($input);
    try {
        $fields=array_keys($data);
        $db->prepare('INSERT INTO clientes ('.implode(',',$fields).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).')')->execute(array_values($data));
        return (int)$db->lastInsertId();
    }catch(PDOException $error){if(($error->errorInfo[1]??0)===1062)throw new DomainException('Este telefone ou CPF/CNPJ já possui cadastro. Pesquise na lista de clientes.');throw $error;}
}

function customer_return_url(string $target): ?string
{
    $parts=parse_url($target);
    if(!$parts||isset($parts['scheme'])||isset($parts['host'])||($parts['path']??'')!=='index.php')return null;
    parse_str($parts['query']??'',$params);$route=input_string($params,'r');
    if(!in_array($route,['painel','hoje','cozinha','cardapio','clientes','financeiro','custos','indicadores','precificacao','cliente','cliente_novo','pedido','novo','simulador'],true))return null;
    unset($params['r']);return url($route,$params);
}
